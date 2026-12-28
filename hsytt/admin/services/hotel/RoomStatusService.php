<?php
/**
 * 客房服务工单与房态转换服务
 */
class RoomStatusService
{
    /** 客户只能对自己已付款、已办理入住且当前实际占用的房间提单。按订单核算，部分退押金仍可用。 */
    public static function customerRooms($customerId, $orderId = null)
    {
        $params = [':customer'=>$customerId];
        $condition = '';
        if ($orderId !== null) {
            $condition = ' AND o.id=:orderId';
            $params[':orderId'] = $orderId;
        }
        $rows = Yii::app()->db->createCommand("SELECT s.id,s.order_id,s.room_id,s.room_no_snapshot,s.room_type_name_snapshot
            FROM orders o JOIN order_rooms s ON s.order_id=o.id JOIN rooms r ON r.id=s.room_id
            WHERE o.customer_account_id=:customer AND o.status='checked_in' AND s.status='active'
              AND r.current_status='occupied' AND o.actual_checkin_at IS NOT NULL AND o.actual_checkout_at IS NULL
              AND s.actual_checkin_at IS NOT NULL AND s.actual_checkout_at IS NULL $condition
              AND (SELECT SUM(IF(p.direction='receipt',p.amount,-p.amount)) FROM payments p WHERE p.order_id=o.id)>0
            ORDER BY s.room_no_snapshot,s.id")->queryAll(true,$params);
        $rooms = [];
        foreach ($rows as $row) { $rooms[$row['order_id']][$row['id']] = $row; }
        return $rooms;
    }

    public static function customerRoom($customerId, $orderId, $segmentId)
    {
        $rooms = self::customerRooms($customerId, $orderId)[$orderId] ?? [];
        if (!$rooms) { throw new HotelException('该订单当前无法申请客房服务，请核对付款和入住状态。',409); }
        if (!isset($rooms[$segmentId])) { throw new HotelException('请选择本订单当前在住的房间。换房后请刷新订单。',422); }
        return $rooms[$segmentId];
    }

    private static function hasOpenTask($roomId, $type)
    {
        return HotelServiceRecord::model()->exists(
            "room_id=:room AND service_type=:type AND status IN ('pending','processing')",
            [':room'=>$roomId, ':type'=>$type]
        );
    }

    /** 离店和换房都要重新清扫；原房若仍在检修，先显示 OO。调用方持有住宿事务。 */
    public static function releaseForCleaning(HotelOrderRoom $segment, $reason, $operatorId)
    {
        $roomId = (int)$segment->room_id;
        $maintenance = self::hasOpenTask($roomId, 'maintenance');
        HotelRoom::model()->updateByPk($roomId, [
            'current_status'=>$maintenance ? HotelRoom::STATUS_MAINTENANCE : HotelRoom::STATUS_CLEANING,
            'care_status'=>'dirty', 'updated_by'=>$operatorId, 'updated_at'=>HotelDate::now(),
        ]);
        self::createSystemCleaningTask($roomId, $segment->id, $reason.'：'.$segment->room_no_snapshot, $operatorId);
        if ($maintenance) { RoomTypeInventoryService::assertHealthy($segment->room_type_id); }
    }

    /** 查房是对空净房的验收标记，不能绕过未完成的清扫和维修。 */
    public static function inspectRoom($roomId, $operatorId)
    {
        $tx = HotelTransaction::begin();
        try {
            $room = HotelRoom::model()->findByPk($roomId);
            if (!$room) { throw new HotelException('找不到房间',404); }
            if (HotelRoom::pmsCode($room)!=='VC' || self::hasOpenTask($roomId,'cleaning') || self::hasOpenTask($roomId,'maintenance')) {
                throw new HotelException('仅可验收没有待处理清扫或维修的空净房',409);
            }
            if ($room->care_status!=='inspected') {
                $room->care_status = 'inspected';
                $room->updated_by = $operatorId;
                $room->save(false);
                OperationLogService::recordSuccess('service','inspect_room','rooms',$roomId,['care_status'=>'clean'],['care_status'=>'inspected']);
            }
            $tx->commit();
        } catch (Throwable $e) { $tx->rollback(); throw $e; }
    }

    /**
     * 创建工单（支持幂等请求键）
     */
    public static function createService(array $payload, $operatorId)
    {
        $customerId = $payload['requested_customer_id'] ?? null;
        if ($operatorId !== null && $customerId !== null) {
            throw new HotelException('员工工单不能指定客户提交人',422);
        }
        $rk = trim((string)($payload['request_key'] ?? ''));
        if ($rk === '') {
            throw new HotelException('缺少请求标识 request_key', 422);
        }
        $roomId = !empty($payload['room_id']) ? (int)$payload['room_id'] : null;
        $segId = !empty($payload['order_room_id']) ? (int)$payload['order_room_id'] : null;
        $tx = HotelTransaction::begin();
        try {
            $seg = $segId ? HotelOrderRoom::model()->findByPk($segId) : null;
            if ($segId && (!$seg || ($roomId && (int)$seg->room_id !== $roomId))) {
                throw new HotelException('住宿分段与目标客房不一致', 422);
            }
            if ($seg && !$roomId) { $roomId = (int)$seg->room_id; }
            $room = $roomId ? HotelRoom::model()->findByPk($roomId) : null;
            if ($roomId && !$room) { throw new HotelException('客房不存在', 404); }
            // 与退款、换房和退房共用业务锁，防止旧页面把工单发到原房间。
            if ($operatorId === null) {
                $customerId = GuestInput::positiveId($customerId,'requested_customer_id','宾客账号');
                $orderId = GuestInput::positiveId($payload['order_id'] ?? null,'order_id','订单');
                self::customerRoom($customerId,$orderId,$segId);
            }
            $existing = HotelServiceRecord::model()->find('request_key=:rk', array(':rk'=>$rk));
            if ($existing) {
                if ($existing->requested_by!=$operatorId || $existing->requested_customer_id != ($payload['requested_customer_id'] ?? null) || $existing->room_id!=$roomId || $existing->order_room_id!=$segId ||
                    $existing->service_type!==($payload['service_type'] ?? 'cleaning')) {
                    throw new HotelException('工单请求标识已使用',409);
                }
                $tx->commit(); return $existing->attributes;
            }
            if ($seg && $seg->status !== HotelOrderRoom::STATUS_ACTIVE) {
                throw new HotelException('住中工单必须关联有效在住分段', 409);
            }
            $srv = self::insertRequestedService($payload, $rk, $roomId, $segId, $operatorId);
            if ($room && in_array($srv->service_type,['maintenance','cleaning'],true)) {
                $occupied = $room->current_status === HotelRoom::STATUS_OCCUPIED;
                if ($srv->service_type === 'cleaning') {
                    $room->care_status = 'dirty';
                    if (!$occupied && $room->current_status !== 'maintenance') {
                        $room->current_status = HotelRoom::STATUS_CLEANING;
                    }
                } elseif (!$occupied) {
                    $room->current_status = HotelRoom::STATUS_MAINTENANCE;
                    if ($room->care_status==='inspected') { $room->care_status='clean'; }
                }
                // 客户报扫没有经办员工，保留最近一次员工维护人。
                if ($operatorId) { $room->updated_by = $operatorId; }
                $room->save(false);
                if (!$occupied) { RoomTypeInventoryService::assertHealthy($room->room_type_id); }
            }
            OperationLogService::recordSuccess('service', 'create_service', 'service_records', $srv->id, null, array('room_no' => $room ? $room->room_no : null, 'type' => $srv->service_type));
            if ($customerId !== null) {
                OperationLogService::recordSuccess('portal','submit_complaint','service_records',$srv->id,null,
                    ['type'=>$srv->complaint_type,'order_id'=>$orderId,'order_room_id'=>$segId]);
            }
            $tx->commit();
            return $srv->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('service', 'create_service', 'service_records', null, $e->getMessage());
            throw $e;
        }
    }

    /**
     * 系统在退房或换房事务内创建离店清扫单
     */
    public static function createSystemCleaningTask($roomId, $orderRoomId, $desc, $operatorId)
    {
        $srv = new HotelServiceRecord();
        $srv->service_no = HotelCodeGenerator::nextCode('SRV');
        $srv->request_key = 'SYS-CLN-' . (int)$roomId . '-' . (int)$orderRoomId . '-' . bin2hex(random_bytes(3));
        $srv->room_id = (int)$roomId;
        $srv->order_room_id = $orderRoomId ? (int)$orderRoomId : null;
        $srv->service_type = HotelServiceRecord::TYPE_CLEANING;
        $srv->service_scene = HotelServiceRecord::SCENE_CHECKOUT_CLEANING;
        $srv->description = $desc;
        $srv->priority = 'normal';
        $srv->status = HotelServiceRecord::STATUS_PENDING;
        $srv->requested_by = $operatorId;
        $srv->save(false);
        return $srv;
    }

    /**
     * 客房部接单开始处理
     */
    public static function startService($serviceId, $operatorId)
    {
        $tx = HotelTransaction::begin();
        try {
            $srv = self::lockService((int)$serviceId,$operatorId);
            if ($srv->status === HotelServiceRecord::STATUS_PROCESSING) {
                $tx->commit();
                return $srv->attributes;
            }
            if ($srv->status !== HotelServiceRecord::STATUS_PENDING) {
                throw new HotelException('仅待处理工单可接单处理', 409);
            }
            $srv->status = HotelServiceRecord::STATUS_PROCESSING;
            $srv->started_at = HotelDate::now();
            $srv->assigned_to = $srv->assigned_to ?: $operatorId;
            $srv->handled_by = $operatorId;
            $srv->save(false);
            OperationLogService::recordSuccess('service', 'start_service', 'service_records', $srv->id, null, array('status' => 'processing'));
            $tx->commit();
            return $srv->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            throw $e;
        }
    }

    /**
     * 完成工单，并严格按规则复核客房是否可恢复空净（TC-SERV-02/03/04）
     */
    public static function completeService($serviceId, $resultNote, $operatorId, $needsCleaningAfterMaintenance = false, $amount = '0')
    {
        $tx = HotelTransaction::begin();
        try {
            $srv = self::lockService((int)$serviceId,$operatorId);
            if ($srv->status === HotelServiceRecord::STATUS_COMPLETED) {
                $tx->commit();
                return $srv->attributes;
            }
            if (!in_array($srv->status, array(HotelServiceRecord::STATUS_PENDING, HotelServiceRecord::STATUS_PROCESSING), true)) {
                throw new HotelException('已取消工单不可再标记完成', 409);
            }
            $room = $srv->room_id ? HotelRoom::model()->findByPk((int)$srv->room_id) : null;
            if ($room) { RoomAvailabilityService::lockRoomsAscending(array((int)$srv->room_id)); }

            $srv->status = HotelServiceRecord::STATUS_COMPLETED;
            $srv->started_at = $srv->started_at ?: HotelDate::now();
            $srv->completed_at = HotelDate::now();
            $srv->handled_by = $operatorId;
            $srv->result_note = trim((string)$resultNote) ?: '已完成';
            $srv->save(false);
            if ($srv->service_type==='meal' && $amount !== '0' && $amount !== '0.00') {
                BillingService::postMeal($srv,$amount,$operatorId);
            }

            if ($room) { self::syncRoomStatusAfterCompletion($room, $srv, $needsCleaningAfterMaintenance, $operatorId); }
            OperationLogService::recordSuccess('service', 'complete_service', 'service_records', $srv->id, null,
                ['status'=>'completed','room_status'=>$room->current_status ?? null,'pms_code'=>$room ? HotelRoom::pmsCode($room) : null]);
            $tx->commit();
            return $srv->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('service', 'complete_service', 'service_records', (int)$serviceId, $e->getMessage());
            throw $e;
        }
    }

    public static function cancelService($serviceId, $reason, $operatorId)
    {
        $reason = trim((string)$reason);
        if ($reason === '') {
            throw new HotelException('取消工单必须填写原因', 422);
        }
        $tx = HotelTransaction::begin();
        try {
            $srv = self::lockService((int)$serviceId,$operatorId);
            if ($srv->status === HotelServiceRecord::STATUS_CANCELLED) {
                $tx->commit();
                return $srv->attributes;
            }
            if ($srv->status === HotelServiceRecord::STATUS_COMPLETED) {
                throw new HotelException('已完成工单不可取消', 409);
            }
            if ($srv->service_scene==='checkout_cleaning') { throw new HotelException('离店清扫须实际完成',409); }
            $srv->status = HotelServiceRecord::STATUS_CANCELLED;
            $srv->cancelled_at = HotelDate::now();
            $srv->handled_by = $operatorId;
            $srv->result_note = $reason;
            $srv->save(false);
            if ($srv->room_id) { self::syncRoomStatusAfterCompletion(HotelRoom::model()->findByPk($srv->room_id), $srv, false, $operatorId); }
            OperationLogService::recordSuccess('service', 'cancel_service', 'service_records', $srv->id, null, array('status' => 'cancelled', 'reason' => $reason));
            $tx->commit();
            return $srv->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            throw $e;
        }
    }

    /** 取消不代表已清扫；多张清扫单需全部结束且最后一次为完工，才算净房。 */
    private static function syncRoomStatusAfterCompletion(HotelRoom $room, HotelServiceRecord $srv, $needsCleaningAfterMaintenance, $operatorId)
    {
        if (!in_array($srv->service_type,['cleaning','maintenance'],true)) { return; }
        $active = HotelOrderRoom::model()->find("room_id=:rid AND status='active'",[':rid'=>$room->id]);
        $openCleaning = self::hasOpenTask($room->id,'cleaning');
        if ($srv->service_type==='maintenance' && $needsCleaningAfterMaintenance && !$openCleaning) {
            $desc = '维修后清扫：'.$room->room_no;
            if ($active) {
                self::insertRequestedService(['service_type'=>'cleaning','service_scene'=>'in_stay','description'=>$desc],
                    'AFTER-REPAIR-'.$srv->id,$room->id,$active->id,$operatorId);
            } else {
                self::createSystemCleaningTask($room->id,null,$desc,$operatorId);
            }
            $openCleaning = true;
        }
        if ($openCleaning) {
            $room->care_status = 'dirty';
        } elseif ($srv->service_type==='cleaning' && $srv->status==='completed') {
            $room->care_status = 'clean';
        }
        if ($active) {
            $room->current_status = HotelRoom::STATUS_OCCUPIED;
        } elseif (self::hasOpenTask($room->id,'maintenance')) {
            $room->current_status = HotelRoom::STATUS_MAINTENANCE;
        } else {
            $room->current_status = $room->care_status==='dirty' ? HotelRoom::STATUS_CLEANING : HotelRoom::STATUS_VACANT;
        }
        $room->updated_by = $operatorId;
        $room->save(false);
    }

    private static function lockService($serviceId,$operatorId)
    {
        $id = Yii::app()->db->createCommand('SELECT id FROM service_records WHERE id=:id FOR UPDATE')->queryScalar(array(':id' => (int)$serviceId));
        if (!$id) {
            throw new HotelException('服务工单不存在', 404);
        }
        $record = HotelServiceRecord::model()->findByPk((int)$serviceId);
        $staff = HotelUser::model()->findByPk((int)$operatorId);
        if (!$staff || $staff->status!=='active' || !HotelAuth::can('service.handle',$staff)) {
            throw new HotelException('该工单不属于当前岗位',403);
        }
        return $record;
    }

    private static function insertRequestedService($payload, $rk, $roomId, $segId, $operatorId)
    {
        $srv = new HotelServiceRecord();
        $srv->service_no = HotelCodeGenerator::nextCode('SRV');
        $srv->request_key = $rk;
        $srv->room_id = $roomId;
        $srv->order_room_id = $segId;
        $srv->service_type = trim((string)($payload['service_type'] ?? 'cleaning'));
        $srv->service_scene = trim((string)($payload['service_scene'] ?? 'in_stay'));
        $srv->scheduled_time = !empty($payload['scheduled_time']) ? trim((string)$payload['scheduled_time']) : null;
        $srv->description = trim((string)($payload['description'] ?? ''));
        $srv->priority = trim((string)($payload['priority'] ?? 'normal'));
        $srv->status = HotelServiceRecord::STATUS_PENDING;
        $srv->assigned_to = !empty($payload['assigned_to']) ? (int)$payload['assigned_to'] : null;
        $srv->requested_by = $operatorId;
        $srv->requested_customer_id = !empty($payload['requested_customer_id']) ? (int)$payload['requested_customer_id'] : null;
        $srv->complaint_type = $payload['complaint_type'] ?? null;
        $srv->problem_location = trim((string)($payload['problem_location'] ?? '')) ?: null;
        $srv->photo_path = trim((string)($payload['photo_path'] ?? '')) ?: null;
        $srv->customer_visible = !empty($payload['customer_visible']) ? 1 : 0;
        $srv->saveOrFail();
        return $srv;
    }
}
