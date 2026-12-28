<?php
/** 预订一间一段名额；room_id 为空表示到店待分房。 */
class ReservationService
{
    /** 先对订单分页，再批量取这一页的分段。历史查询可同时读取脱敏住客。 */
    public static function segmentsByOrder(array $orderIds, $withGuests = false)
    {
        if (!$orderIds) { return []; }
        $ids = implode(',', array_map('intval', $orderIds));
        $fields = $withGuests ? ',g.name,g.document_no_masked' : '';
        $join = $withGuests ? 'LEFT JOIN guests g ON g.order_room_id=s.id' : '';
        $sort = $withGuests ? 's.id,g.id' : 's.id';
        $rows = Yii::app()->db->createCommand("SELECT s.id,s.order_id,s.room_no_snapshot,s.room_type_name_snapshot,
            s.segment_reason,s.nightly_rate,s.status $fields FROM order_rooms s $join
            WHERE s.order_id IN ($ids) ORDER BY $sort")->queryAll();
        $segments = [];
        foreach ($rows as $row) { $segments[$row['order_id']][] = $row; }
        return $segments;
    }

    public static function createReservation(array $payload, $actorType = 'staff', $actorId = null)
    {
        return self::reserve($payload, $actorType, $actorId);
    }

    /** 演示收款不依赖外部网关，订单、库存和预付可以在一次本地事务中提交。 */
    public static function bookWithPrepayment(array $payload, $customerId, $paymentKey)
    {
        $key = GuestInput::text($paymentKey, 'request_key', '支付请求标识', 64, true);
        return self::reserve($payload, 'customer', $customerId, $key);
    }

    private static function reserve(array $payload, $actorType, $actorId, $paymentKey = null)
    {
        $clean = self::validateCreateInput($payload, $actorType, $actorId);
        $rk = GuestInput::text($payload['request_key'] ?? '', 'request_key', '请求标识', 64, true);
        if ($rk === '' || strlen($rk) > 64) { throw new HotelException('请求标识须为1至64字节', 422); }
        $fingerprint = hash('sha256', json_encode(array($actorType, (int)$actorId, $clean)));
        $tx = HotelTransaction::begin();
        try {
            $order = HotelOrder::model()->find('request_key=:k', [':k'=>$rk]);
            if ($order) {
                if ($order->request_fingerprint !== $fingerprint) {
                    throw new HotelException('请求标识已被使用，不能更换用户或参数', 409);
                }
                if ($paymentKey !== null) {
                    $payment = HotelPayment::model()->find("order_id=:id AND request_key=:k AND purpose='prepayment'", [':id'=>$order->id,':k'=>$paymentKey]);
                    if (!$payment) { throw new HotelException('订单已提交，请在我的订单中核对付款记录',409); }
                    $deposit = $payment->amount;
                }
            } else {
                if ($clean['planned_checkin_date'] < HotelDate::getOpenBusinessDate()) {
                    throw new HotelException('不能预订已关闭营业日', 422);
                }
                $order = self::insertOrder($clean, $rk, $fingerprint, $actorType, $actorId);
                $deposit = '0.00';
                foreach ($clean['slots'] as $slot) {
                    $amount = self::insertSlot($order, $slot, $order->created_by);
                    if ($paymentKey !== null) { $deposit = HotelMoney::add($deposit, $amount); }
                }
                OperationLogService::recordSuccess('reservation','create_reservation','orders',
                    $order->id, null, ['actor_type'=>$actorType,'actor_id'=>$actorId]);
                if ($paymentKey !== null) {
                    PaymentService::recordInTransaction($order->id,'receipt','prepayment',$deposit,'transfer',
                        'DEMO-PAY-'.$order->order_no,null,'客户在线演示预付',$paymentKey,null);
                }
            }
            $result = $paymentKey === null ? self::formatOrderSummary($order->id)
                : ['order_id'=>(int)$order->id,'order_no'=>$order->order_no,'deposit'=>$deposit];
            $tx->commit();
            return $result;
        } catch (Throwable $e) { if ($tx->active) $tx->rollback(); throw $e; }
    }

    private static function validateCreateInput(array $p, $actorType, $actorId)
    {
        $clean = [
            'contact_name'=>GuestInput::text($p['contact_name'] ?? '', 'contact_name', '联系人', 50, true),
            'contact_phone'=>GuestInput::phone($p['contact_phone'] ?? '', true, 'contact_phone'),
            'planned_checkin_date'=>GuestInput::text($p['planned_checkin_date'] ?? '', 'planned_checkin_date', '入住日期', 10, true),
            'planned_checkout_date'=>GuestInput::text($p['planned_checkout_date'] ?? '', 'planned_checkout_date', '离店日期', 10, true),
        ];
        RoomTypeInventoryService::validateDates($clean['planned_checkin_date'], $clean['planned_checkout_date']);
        $clean['order_type'] = $p['order_type'] ?? 'individual';
        $clean['group_name'] = $clean['order_type'] === 'group'
            ? GuestInput::text($p['group_name'] ?? '', 'group_name', '团队名称', 100, true) : null;
        if (!in_array($clean['order_type'], array('individual','group'), true)) {
            throw new HotelException('订单类型不正确', 422);
        }
        $clean['source'] = $p['source'] ?? 'frontdesk';
        $clean['member_id'] = !empty($p['member_id']) ? GuestInput::positiveId($p['member_id'], 'member_id', '会员') : null;
        $clean['customer_account_id'] = null;
        if ($actorType === 'customer') {
            $acc = HotelCustomerAccount::model()->findByPk((int)$actorId);
            if (!$acc || $acc->status !== 'active') { throw new HotelException('客户账号无效', 403); }
            if (!empty($p['room_ids'])) { throw new HotelException('线上请选择房型，房号到店分配', 422); }
            $clean['source'] = 'online';
            $clean['customer_account_id'] = (int)$acc->id;
            $clean['member_id'] = $acc->member_id;
        } elseif ($actorType !== 'staff') { throw new HotelException('操作身份无效', 403); }
        if (!in_array($clean['source'], array('frontdesk','phone','online'), true)) {
            throw new HotelException('预订来源无效', 422);
        }
        $clean['remark'] = GuestInput::text($p['remark'] ?? '', 'remark', '预订备注', 500) ?: null;
        $arrival = GuestInput::text($p['expected_arrival_time'] ?? '', 'expected_arrival_time', '预计抵达时间', 5);
        if ($arrival !== '' && !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $arrival)) {
            throw new HotelException('预计抵达时间请填写 24 小时制时分，例如 18:30', 422);
        }
        $clean['expected_arrival_time'] = $arrival ?: null;
        $clean['slots'] = self::normalizeSlots($p);
        return $clean;
    }

    private static function normalizeSlots(array $p)
    {
        $slots = array();
        if (!empty($p['room_ids'])) {
            if (!empty($p['room_requests'])) { throw new HotelException('房型数量和预分房不能同时提交', 422); }
            if (!is_array($p['room_ids']) || count($p['room_ids']) > 100) {
                throw new HotelException('请选择 1 至 100 间客房', 422);
            }
            $ids = array_map(static fn($id)=>GuestInput::positiveId($id, 'room_ids', '房号'), $p['room_ids']);
            if (count($ids) !== count(array_unique($ids))) { throw new HotelException('房号不能重复', 422); }
            sort($ids);
            foreach ($ids as $id) {
                $room = HotelRoom::model()->findByPk($id);
                if (!$room) { throw new HotelException('房间不存在', 422); }
                $slots[] = array('room_type_id'=>(int)$room->room_type_id, 'room_id'=>$id);
            }
        } else {
            $counts = array();
            $total = 0;
            if (!is_array($p['room_requests'] ?? null)) { throw new HotelException('请选择房型和间数', 422); }
            foreach ($p['room_requests'] as $row) {
                $id = GuestInput::positiveId($row['room_type_id'] ?? null, 'room_requests', '房型');
                $count = GuestInput::positiveId($row['quantity'] ?? null, 'room_requests', '间数');
                $total += $count;
                if ($total > 100) { throw new HotelException('每单最多预订 100 间客房', 422); }
                $counts[$id] = ($counts[$id] ?? 0) + $count;
            }
            ksort($counts);
            foreach ($counts as $id=>$count) {
                for ($i=0; $i<$count; $i++) { $slots[] = array('room_type_id'=>$id, 'room_id'=>null); }
            }
        }
        if (count($slots) < 1 || count($slots) > 100) { throw new HotelException('每单需要1至100间客房', 422); }
        return $slots;
    }

    private static function insertOrder(array $clean, $rk, $fingerprint, $actorType, $actorId)
    {
        $order = new HotelOrder();
        foreach ($clean as $key=>$value) { if ($key !== 'slots') { $order->$key = $value; } }
        if ($order->member_id) {
            $member = HotelMember::model()->findByPk($order->member_id);
            if (!$member || $member->status !== 'active') { throw new HotelException('会员无效或已停用', 422); }
        }
        $order->order_no = HotelCodeGenerator::nextCode('ORD');
        $order->request_key = $rk;
        $order->request_fingerprint = $fingerprint;
        $order->discount_rate = '1.0000';
        $order->status = 'reserved';
        $order->created_by = $actorType === 'staff' ? $actorId : null;
        $order->updated_by = $order->created_by;
        if (!$order->save()) { throw new HotelException($order->getFirstErrorMessage(), 422); }
        return $order;
    }

    private static function insertSlot(HotelOrder $order, array $slot, $operatorId)
    {
        $type = RoomTypeInventoryService::assertCapacity($slot['room_type_id'],
            $order->planned_checkin_date, $order->planned_checkout_date);
        $roomNo = null;
        if ($slot['room_id']) {
            $rooms = RoomAvailabilityService::lockAndAssertAvailable(array($slot['room_id']),
                $order->planned_checkin_date, $order->planned_checkout_date);
            $roomNo = $rooms[$slot['room_id']]['room_no'];
        }
        $seg = new HotelOrderRoom();
        $seg->order_id = $order->id;
        $seg->room_id = $slot['room_id'];
        $seg->room_no_snapshot = $roomNo;
        $seg->room_type_id = $type->id;
        $seg->room_type_name_snapshot = $type->type_name;
        $seg->max_guests_snapshot = $type->max_guests;
        $seg->segment_reason = 'initial';
        $seg->planned_start_date = $order->planned_checkin_date;
        $seg->planned_end_date = $order->planned_checkout_date;
        $seg->nightly_rate = RatePolicyService::rateFor($type->id,$order->planned_checkin_date);
        $seg->discount_rate = '1.0000';
        $seg->status = 'reserved';
        $seg->created_by = $operatorId;
        if (!$seg->save()) { throw new HotelException($seg->getFirstErrorMessage(), 422); }
        return $type->default_deposit;
    }

    public static function cancelReservation($orderId, $reason, $actorType = 'staff', $actorId = null)
    {
        $reason = trim((string)$reason);
        if ($reason === '') { throw new HotelException('取消须填写原因', 422); }
        $tx = HotelTransaction::begin();
        try {
            $order = HotelOrder::model()->findByPk((int)$orderId);
            self::assertOwnership($order, $actorType, $actorId);
            if (!in_array($order->status, array('reserved','cancelled'), true)) {
                throw new HotelException('仅预订订单可以取消', 409);
            }
            $sum = PaymentService::summarizeOrderPayments($orderId);
            if (HotelMoney::cmp($sum['net_received_total'], '0') > 0) {
                throw new HotelException('请先由前台办理退款，再取消订单', 409);
            }
            $order->status = 'cancelled';
            $order->cancelled_at = $order->cancelled_at ?: HotelDate::now();
            $order->cancel_reason = $reason;
            $order->save(false);
            HotelOrderRoom::model()->updateAll(array('status'=>'cancelled'),
                "order_id=:id AND status='reserved'", array(':id'=>$orderId));
            OperationLogService::recordSuccess('reservation','cancel_reservation','orders',
                $orderId, null, array('actor_type'=>$actorType,'actor_id'=>$actorId), $reason);
            $tx->commit();
            return self::formatOrderSummary($orderId);
        } catch (Exception $e) { $tx->rollback(); throw $e; }
    }

    public static function assertOwnership($order, $actorType, $actorId)
    {
        if (!$order || ($actorType === 'customer' && (int)$order->customer_account_id !== (int)$actorId)) {
            throw new HotelException('订单不存在或无权访问', 404);
        }
    }

    public static function formatOrderSummary($orderId)
    {
        $order = HotelOrder::model()->with('segments')->findByPk((int)$orderId);
        if (!$order) { throw new HotelException('订单不存在', 404); }
        $result = $order->attributes;
        unset($result['request_fingerprint'], $result['request_key']);
        $result['segments'] = array();
        $total = '0.00';
        foreach ($order->segments as $seg) {
            $row = $seg->attributes;
            $row['segment_id'] = (int)$seg->id;
            $row['room_no'] = $seg->room_no_snapshot;
            $row['room_type_name'] = $seg->room_type_name_snapshot;
            $result['segments'][] = $row;
            if ($seg->status !== 'cancelled') {
                $total = HotelMoney::add($total, HotelMoney::mulRound(
                    HotelDate::nightsBetween($seg->planned_start_date, $seg->planned_end_date), $seg->nightly_rate, 2));
            }
        }
        $result['estimated_receivable_total'] = $total;
        $result['estimate_note'] = '房费原价估算；会员优惠在最终结账时核定';
        return $result;
    }
}
