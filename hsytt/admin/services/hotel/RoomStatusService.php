<?php
/**
 * 客房服务工单与房态转换服务
 */
class RoomStatusService
{
    /**
     * 创建工单（支持幂等请求键）
     */
    public static function createService(array $payload, $operatorId)
    {
        $rk = trim((string)($payload['request_key'] ?? ''));
        if ($rk === '') {
            throw new HotelException('缺少请求标识 request_key', 422);
        }
        $existing = HotelServiceRecord::model()->find('request_key=:rk', array(':rk' => $rk));
        if ($existing) {
            return $existing->attributes;
        }
        $roomId = (int)($payload['room_id'] ?? 0);
        $room = HotelRoom::model()->findByPk($roomId);
        if (!$room) {
            throw new HotelException('客房不存在', 404);
        }
        $segId = !empty($payload['order_room_id']) ? (int)$payload['order_room_id'] : null;
        if ($segId !== null) {
            $seg = HotelOrderRoom::model()->findByPk($segId);
            if (!$seg || (int)$seg->room_id !== $roomId) {
                throw new HotelException('住宿分段与目标客房不一致', 422);
            }
        }

        $tx = HotelTransaction::begin();
        try {
            $existing = HotelServiceRecord::model()->find('request_key=:rk', array(':rk'=>$rk));
            if ($existing) { $tx->commit(); return $existing->attributes; }
            $room = HotelRoom::model()->findByPk($roomId);
            if ($segId) {
                $seg = HotelOrderRoom::model()->findByPk($segId);
                if (!$seg || $seg->status !== 'active') { throw new HotelException('住中工单必须关联有效在住分段', 409); }
            }
            $srv = self::insertRequestedService($payload, $rk, $roomId, $segId, $operatorId);
            if ($srv->service_type === HotelServiceRecord::TYPE_MAINTENANCE && $room->current_status !== HotelRoom::STATUS_OCCUPIED) {
                $room->current_status = HotelRoom::STATUS_MAINTENANCE;
                $room->updated_by = $operatorId;
                $room->save(false);
                RoomTypeInventoryService::assertHealthy($room->room_type_id);
            }
            OperationLogService::recordSuccess('service', 'create_service', 'service_records', $srv->id, null, array('room_no' => $room->room_no, 'type' => $srv->service_type));
            $tx->commit();
            return $srv->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('service', 'create_service', 'rooms', $roomId, $e->getMessage());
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
            $srv = self::lockService((int)$serviceId);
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
    public static function completeService($serviceId, $resultNote, $operatorId, $needsCleaningAfterMaintenance = false)
    {
        $tx = HotelTransaction::begin();
        try {
            $srv = self::lockService((int)$serviceId);
            if ($srv->status === HotelServiceRecord::STATUS_COMPLETED) {
                $tx->commit();
                return $srv->attributes;
            }
            if (!in_array($srv->status, array(HotelServiceRecord::STATUS_PENDING, HotelServiceRecord::STATUS_PROCESSING), true)) {
                throw new HotelException('已取消工单不可再标记完成', 409);
            }
            $rooms = RoomAvailabilityService::lockRoomsAscending(array((int)$srv->room_id));
            $room = HotelRoom::model()->findByPk((int)$srv->room_id);

            $srv->status = HotelServiceRecord::STATUS_COMPLETED;
            $srv->started_at = $srv->started_at ?: HotelDate::now();
            $srv->completed_at = HotelDate::now();
            $srv->handled_by = $operatorId;
            $srv->result_note = trim((string)$resultNote) ?: '已完成';
            $srv->save(false);

            self::syncRoomStatusAfterCompletion($room, $srv, $needsCleaningAfterMaintenance, $operatorId);
            OperationLogService::recordSuccess('service', 'complete_service', 'service_records', $srv->id, null, array('status' => 'completed', 'room_status' => $room->current_status));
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
            $srv = self::lockService((int)$serviceId);
            if ($srv->status === HotelServiceRecord::STATUS_CANCELLED) {
                $tx->commit();
                return $srv->attributes;
            }
            if ($srv->status === HotelServiceRecord::STATUS_COMPLETED) {
                throw new HotelException('已完成工单不可取消', 409);
            }
            $srv->status = HotelServiceRecord::STATUS_CANCELLED;
            $srv->cancelled_at = HotelDate::now();
            $srv->handled_by = $operatorId;
            $srv->result_note = $reason;
            $srv->save(false);
            OperationLogService::recordSuccess('service', 'cancel_service', 'service_records', $srv->id, null, array('status' => 'cancelled', 'reason' => $reason));
            $tx->commit();
            return $srv->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            throw $e;
        }
    }

    /**
     * 恢复空净仅在：无在住分段 AND 无未完成维修单 时执行
     */
    private static function syncRoomStatusAfterCompletion(HotelRoom $room, HotelServiceRecord $srv, $needsCleaningAfterMaintenance, $operatorId)
    {
        $hasActiveSeg = HotelOrderRoom::model()->exists('room_id=:rid AND status=:st', array(
            ':rid' => $room->id, ':st' => HotelOrderRoom::STATUS_ACTIVE,
        ));
        if ($hasActiveSeg) {
            return; // TC-SERV-02: 住中服务不改变 occupied 房态
        }
        $openMaint = HotelServiceRecord::model()->exists(
            "room_id=:rid AND service_type='maintenance' AND status IN ('pending','processing')",
            array(':rid' => $room->id)
        );
        if ($openMaint) {
            $room->current_status = HotelRoom::STATUS_MAINTENANCE;
            $room->updated_by = $operatorId;
            $room->save(false);
            return; // TC-SERV-04: 存在未完成维修单时禁止恢复空闲
        }
        $openCleaning = HotelServiceRecord::model()->exists(
            "room_id=:rid AND service_type='cleaning' AND status IN ('pending','processing')",
            array(':rid' => $room->id)
        );
        if ($srv->service_type === HotelServiceRecord::TYPE_MAINTENANCE && $needsCleaningAfterMaintenance) {
            $room->current_status = HotelRoom::STATUS_CLEANING;
            $room->updated_by = $operatorId;
            $room->save(false);
            if (!$openCleaning) {
                self::createSystemCleaningTask($room->id, null, '维修后例行清扫：' . $room->room_no, $operatorId);
            }
            return;
        }
        if (!$openCleaning && in_array($room->current_status, array(HotelRoom::STATUS_CLEANING, HotelRoom::STATUS_MAINTENANCE), true)) {
            $room->current_status = HotelRoom::STATUS_VACANT;
            $room->updated_by = $operatorId;
            $room->save(false);
        }
    }

    private static function lockService($serviceId)
    {
        $id = Yii::app()->db->createCommand('SELECT id FROM service_records WHERE id=:id FOR UPDATE')->queryScalar(array(':id' => (int)$serviceId));
        if (!$id) {
            throw new HotelException('服务工单不存在', 404);
        }
        return HotelServiceRecord::model()->findByPk((int)$serviceId);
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
        if (!$srv->save()) {
            throw new HotelException($srv->getFirstErrorMessage(), 422, $srv->getFlatErrors());
        }
        return $srv;
    }
}
