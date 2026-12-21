<?php
/** 预订一间一段名额；room_id 为空表示到店待分房。 */
class ReservationService
{
    public static function createReservation(array $payload, $actorType = 'staff', $actorId = null)
    {
        $clean = self::validateCreateInput($payload, $actorType, $actorId);
        $rk = trim((string)($payload['request_key'] ?? ''));
        if ($rk === '' || strlen($rk) > 64) { throw new HotelException('请求标识须为1至64字节', 422); }
        $fingerprint = hash('sha256', json_encode(array($actorType, (int)$actorId, $clean)));
        $tx = HotelTransaction::begin();
        try {
            $existing = HotelOrder::model()->find('request_key=:k', array(':k'=>$rk));
            if ($existing) {
                if ($existing->request_fingerprint !== $fingerprint) {
                    throw new HotelException('请求标识已被使用，不能更换用户或参数', 409);
                }
                $tx->commit();
                return self::formatOrderSummary($existing->id);
            }
            if ($clean['planned_checkin_date'] < HotelDate::getOpenBusinessDate()) {
                throw new HotelException('不能预订已关闭营业日', 422);
            }
            $order = self::insertOrder($clean, $rk, $fingerprint, $actorType, $actorId);
            foreach ($clean['slots'] as $slot) { self::insertSlot($order, $slot, $order->created_by); }
            OperationLogService::recordSuccess('reservation','create_reservation','orders',
                $order->id, null, array('actor_type'=>$actorType,'actor_id'=>$actorId));
            $tx->commit();
            return self::formatOrderSummary($order->id);
        } catch (Exception $e) { $tx->rollback(); throw $e; }
    }

    private static function validateCreateInput(array $p, $actorType, $actorId)
    {
        $clean = array();
        foreach (array('contact_name','contact_phone','planned_checkin_date','planned_checkout_date') as $key) {
            $clean[$key] = trim((string)($p[$key] ?? ''));
            if ($clean[$key] === '') { throw new HotelException('缺少字段：' . $key, 422); }
        }
        RoomTypeInventoryService::validateDates($clean['planned_checkin_date'], $clean['planned_checkout_date']);
        $clean['order_type'] = $p['order_type'] ?? 'individual';
        $clean['group_name'] = trim((string)($p['group_name'] ?? '')) ?: null;
        if (!in_array($clean['order_type'], array('individual','group'), true)
            || ($clean['order_type'] === 'group' && !$clean['group_name'])) {
            throw new HotelException('团队订单须填写名称，订单类型须合法', 422);
        }
        $clean['source'] = $p['source'] ?? 'frontdesk';
        $clean['member_id'] = !empty($p['member_id']) ? (int)$p['member_id'] : null;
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
        $clean['remark'] = trim((string)($p['remark'] ?? '')) ?: null;
        $clean['expected_arrival_time'] = trim((string)($p['expected_arrival_time'] ?? '')) ?: null;
        $clean['slots'] = self::normalizeSlots($p);
        return $clean;
    }

    private static function normalizeSlots(array $p)
    {
        $slots = array();
        if (!empty($p['room_ids'])) {
            if (!empty($p['room_requests'])) { throw new HotelException('房型数量和预分房不能同时提交', 422); }
            $ids = array_map('intval', (array)$p['room_ids']);
            if (count($ids) !== count(array_unique($ids))) { throw new HotelException('房号不能重复', 422); }
            sort($ids);
            foreach ($ids as $id) {
                $room = HotelRoom::model()->findByPk($id);
                if (!$room) { throw new HotelException('房间不存在', 422); }
                $slots[] = array('room_type_id'=>(int)$room->room_type_id, 'room_id'=>$id);
            }
        } else {
            $counts = array();
            foreach ((array)($p['room_requests'] ?? array()) as $row) {
                $id = filter_var($row['room_type_id'] ?? 0, FILTER_VALIDATE_INT);
                $count = filter_var($row['quantity'] ?? 0, FILTER_VALIDATE_INT);
                if (!$id || $id < 1 || !$count || $count < 1 || $count > 100) {
                    throw new HotelException('房型和间数须为正整数，单项最多100间', 422);
                }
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
        $seg->nightly_rate = $type->base_price;
        $seg->discount_rate = '1.0000';
        $seg->status = 'reserved';
        $seg->created_by = $operatorId;
        if (!$seg->save()) { throw new HotelException($seg->getFirstErrorMessage(), 422); }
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
