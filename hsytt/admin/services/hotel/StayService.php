<?php
/**
 * 入住、换房、续住与分段推进服务
 */
class StayService
{
    /**
     * 办理整单入住（登记分段住客 + 可选押金收款 + 房态更新，全事务提交）
     */
    public static function checkIn($orderId, array $guestsBySegment, $depositData = null, $operatorId = null, $simulateFault = false, array $assignments = [], $groupName = null)
    {
        // 先校验整单所有住客，再锁房、写档案和收款。
        $day = HotelDate::getOpenBusinessDate();
        $guestsBySegment = self::validateGuests($guestsBySegment, $day);
        if ($groupName !== null) {
            $groupName = GuestInput::text($groupName, 'group_name', '团体名称', 100);
        }
        $tx = HotelTransaction::begin();
        try {
            $order = self::lockOrder($orderId);
            if ($order->status !== HotelOrder::STATUS_RESERVED) {
                throw new HotelException('仅“已预订”状态的订单可办理入住', 409);
            }
            if ($groupName !== null) {
                $order->order_type = $groupName === '' ? 'individual' : 'group';
                $order->group_name = $groupName === '' ? null : $groupName;
            }
            foreach ($assignments as $segmentId=>$roomId) {
                RoomAssignmentService::assignOne($order,
                    GuestInput::positiveId($segmentId, 'assignments', '入住分段'),
                    GuestInput::positiveId($roomId, 'assignments', '分配房号'));
            }
            $segments = HotelOrderRoom::model()->findAll('order_id=:oid AND status=:st ORDER BY room_id ASC', array(
                ':oid' => $order->id,
                ':st' => HotelOrderRoom::STATUS_RESERVED,
            ));
            if (empty($segments)) {
                throw new HotelException('订单缺少可入住的房间分段', 409);
            }
            if ($order->planned_checkin_date !== $day || $day !== HotelDate::getOpenBusinessDate()) {
                throw new HotelException('入住须在预订入住营业日办理；迟到请调整预订', 409);
            }
            foreach ($segments as $seg) {
                if (!$seg->room_id) { throw new HotelException('请先为每个名额分配房号', 409); }
            }
            $roomIds = array_map(function ($s) { return (int)$s->room_id; }, $segments);
            $lockedRooms = RoomAvailabilityService::lockAndAssertAvailable($roomIds, $order->planned_checkin_date, $order->planned_checkout_date, $order->id, true);

            $now = HotelDate::now();
            self::activateSegments($segments, $guestsBySegment, $now, $operatorId);

            self::recordCheckInDeposit($order, $depositData, $operatorId);
            if ($simulateFault && !empty(Yii::app()->params['hotel']['business']['enable_test_fault_injection'])) {
                throw new HotelException('测试故障注入：模拟入住事务中途异常', 500);
            }

            $order->status = HotelOrder::STATUS_CHECKED_IN;
            $order->actual_checkin_at = $now;
            $order->updated_by = $operatorId;
            $order->save(false);
            OperationLogService::recordSuccess('reservation', 'check_in', 'orders', $order->id, array('status' => 'reserved'), array('status' => 'checked_in', 'rooms' => array_keys($lockedRooms)));
            $tx->commit();
            return ReservationService::formatOrderSummary($order->id);
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('reservation', 'check_in', 'orders', (int)$orderId, $e->getMessage());
            throw $e;
        }
    }

    /**
     * 换房费用预览
     */
    public static function previewRoomChange($orderId, $fromSegmentId, $toRoomId, $effectiveDate)
    {
        $order = HotelOrder::model()->findByPk((int)$orderId);
        $fromSeg = HotelOrderRoom::model()->findByPk((int)$fromSegmentId);
        $toRoom = HotelRoom::model()->with('roomType')->findByPk((int)$toRoomId);
        if (!$order || !$fromSeg || (int)$fromSeg->order_id !== (int)$order->id || !$toRoom) {
            throw new HotelException('订单、原房间分段或目标房间不存在', 404);
        }
        if ($fromSeg->status !== HotelOrderRoom::STATUS_ACTIVE) {
            throw new HotelException('仅在住分段可办理换房', 409);
        }
        if (!HotelDate::isValidDate($effectiveDate) || $effectiveDate !== HotelDate::getOpenBusinessDate() || $effectiveDate >= $order->planned_checkout_date) {
            throw new HotelException('换房生效日必须在当前开放营业日与原计划离店日之间', 422);
        }
        $nights = HotelDate::nightsBetween($effectiveDate, $order->planned_checkout_date);
        $oldCalc = BillingService::calculateLine($nights, $fromSeg->nightly_rate, $fromSeg->discount_rate);
        $newCalc = BillingService::calculateLine($nights, $toRoom->roomType->base_price, '1.0000');
        return array(
            'effective_date' => $effectiveDate,
            'remaining_nights' => $nights,
            'old_room_no' => $fromSeg->room_no_snapshot,
            'old_nightly_rate' => $fromSeg->nightly_rate,
            'old_remaining_receivable' => $oldCalc['receivable_amount'],
            'new_room_no' => $toRoom->room_no,
            'new_room_type' => $toRoom->roomType->type_name,
            'new_nightly_rate' => $toRoom->roomType->base_price,
            'new_remaining_receivable' => $newCalc['receivable_amount'],
            'difference' => HotelMoney::sub($newCalc['receivable_amount'], $oldCalc['receivable_amount']),
        );
    }

    /**
     * 确认换房（结束旧段、冲销开放营业日当天旧段房费、建新段并迁移住客、旧房转待清扫）
     */
    public static function changeRoom($orderId, $fromSegmentId, $toRoomId, $effectiveDate, $reason, $operatorId)
    {
        $reason = trim((string)$reason);
        if ($reason === '') {
            throw new HotelException('请填写换房原因', 422, array('change_reason' => '换房原因不能为空'));
        }
        $tx = HotelTransaction::begin();
        try {
            $order = self::lockOrder($orderId);
            $fromSeg = HotelOrderRoom::model()->findByPk((int)$fromSegmentId);
            if (!$fromSeg || (int)$fromSeg->order_id !== (int)$order->id || $fromSeg->status !== HotelOrderRoom::STATUS_ACTIVE) {
                throw new HotelException('原住宿分段无效或非在住状态', 409);
            }
            $moveEnd = $order->planned_checkout_date;
            $openDate = HotelDate::getOpenBusinessDate();
            if (!HotelDate::isValidDate($effectiveDate) || $effectiveDate !== $openDate || $effectiveDate >= $moveEnd) {
                throw new HotelException('换房生效日非法或已跨过关闭营业日', 422);
            }
            $lockedRooms = RoomAvailabilityService::lockRoomsAscending(array((int)$fromSeg->room_id, (int)$toRoomId));
            $toRoom = $lockedRooms[(int)$toRoomId];
            if (HotelRoom::pmsCode($toRoom) !== 'VC') {
                throw new HotelException("目标房间 {$toRoom['room_no']} 非可用空闲状态", 409);
            }
            if (RoomAvailabilityService::hasSegmentConflict((int)$toRoomId, $effectiveDate, $moveEnd)) {
                throw new HotelException("目标房间 {$toRoom['room_no']} 在剩余日期存在冲突", 409);
            }

            list($existingGuests, $newType) = self::validateMoveTarget($fromSeg, $toRoom, $effectiveDate, $moveEnd);
            // 若当天房费已入账且处于开放营业日，先冲销原分段当天房费
            self::reverseTodayChargeIfPosted($fromSeg, $effectiveDate, $openDate, $operatorId);

            $newSeg = self::moveStay($order, $fromSeg, $toRoom, $newType, $existingGuests, $effectiveDate, $moveEnd, $reason, $operatorId);

            OperationLogService::recordSuccess('reservation', 'change_room', 'orders', $order->id, array('from_room' => $fromSeg->room_no_snapshot), array('to_room' => $newSeg->room_no_snapshot, 'effective_date' => $effectiveDate));
            $tx->commit();
            return array('new_segment_id' => (int)$newSeg->id, 'order_id' => (int)$order->id);
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('reservation', 'change_room', 'orders', (int)$orderId, $e->getMessage());
            throw $e;
        }
    }

    /**
     * 续住办理（检查整单所有房间无冲突后，延长同价段或创建变价后续分段）
     */
    public static function extendStay($orderId, $newCheckoutDate, $confirmedRates = array(), $reason = '客人续住', $operatorId = null)
    {
        $tx = HotelTransaction::begin();
        try {
            $order = self::lockOrder($orderId);
            if ($order->status !== HotelOrder::STATUS_CHECKED_IN) {
                throw new HotelException('仅在住订单可办理续住', 409);
            }
            if (!HotelDate::isValidDate($newCheckoutDate) || $newCheckoutDate <= $order->planned_checkout_date) {
                throw new HotelException('续住新离店日必须晚于原计划离店日', 422, array('planned_checkout_date' => '新离店日必须晚于原离店日'));
            }
            $oldCheckout = $order->planned_checkout_date;
            $tailSegs = HotelOrderRoom::model()->findAll(
                "order_id=:oid AND status IN ('active','reserved') AND planned_end_date=:endd ORDER BY room_id ASC",
                array(':oid' => $order->id, ':endd' => $oldCheckout)
            );
            if (empty($tailSegs)) {
                throw new HotelException('未找到可延续的住宿分段', 409);
            }
            $roomIds = array_map(function ($s) { return (int)$s->room_id; }, $tailSegs);
            $lockedRooms = RoomAvailabilityService::lockRoomsAscending($roomIds);
            foreach ($tailSegs as $seg) {
                if (RoomAvailabilityService::hasSegmentConflict((int)$seg->room_id, $oldCheckout, $newCheckoutDate, $order->id)) {
                    throw new HotelException("房间 {$seg->room_no_snapshot} 在续住区间存在其他预订，请考虑换房", 409);
                }
            }
            self::extendSegments($order, $tailSegs, $lockedRooms, $oldCheckout, $newCheckoutDate, $confirmedRates, $reason, $operatorId);
            $order->planned_checkout_date = $newCheckoutDate;
            $order->updated_by = $operatorId;
            $order->save(false);
            OperationLogService::recordSuccess('reservation', 'extend_stay', 'orders', $order->id, array('old_checkout' => $oldCheckout), array('new_checkout' => $newCheckoutDate));
            $tx->commit();
            return ReservationService::formatOrderSummary($order->id);
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('reservation', 'extend_stay', 'orders', (int)$orderId, $e->getMessage());
            throw $e;
        }
    }

    /**
     * 推进已到期的续住分段（结束上一段、激活新分段、迁移住客，不改变房态也不生成清扫工单）
     */
    public static function advanceDueExtensions($businessDate, $operatorId = null)
    {
        $dueSegs = HotelOrderRoom::model()->findAll(
            "segment_reason = :rs AND status = :st AND planned_start_date <= :bd ORDER BY id ASC",
            array(':rs' => HotelOrderRoom::REASON_EXTENSION, ':st' => HotelOrderRoom::STATUS_RESERVED, ':bd' => $businessDate)
        );
        $now = HotelDate::now();
        foreach ($dueSegs as $nextSeg) {
            $prevSeg = HotelOrderRoom::model()->findByPk((int)$nextSeg->previous_segment_id);
            if (!$prevSeg || $prevSeg->status !== HotelOrderRoom::STATUS_ACTIVE) {
                continue;
            }
            $prevSeg->status = HotelOrderRoom::STATUS_ENDED;
            $prevSeg->actual_checkout_at = $now;
            $prevSeg->save(false);

            $nextSeg->status = HotelOrderRoom::STATUS_ACTIVE;
            $nextSeg->actual_checkin_at = $now;
            $nextSeg->save(false);

            $guests = HotelGuest::model()->findAll('order_room_id=:sid', array(':sid' => $prevSeg->id));
            self::migrateGuests($guests, $nextSeg, $now, $operatorId ?: (int)$nextSeg->created_by);
        }
    }

    private static function validateGuests(array $bySegment, $day)
    {
        $seen = [];
        foreach ($bySegment as $sid=>$rows) {
            if (!is_array($rows)) { throw new HotelException('住客列表格式不正确', 422); }
            foreach ($rows as $index=>$g) {
                if (!is_array($g)) { throw new HotelException('住客资料格式不正确', 422); }
                $type = $g['document_type'] ?? null;
                $number = GuestInput::stayDocument($g, $day);
                $hash = HotelCrypto::hashDocument($type, $number);
                if (isset($seen[$hash])) { throw new HotelException('同一订单中不能重复登记同一证件', 422); }
                $seen[$hash] = true;
                $primary = $g['is_primary'] ?? 0;
                if (!in_array($primary, [0, 1, '0', '1', false, true], true)) {
                    throw new HotelException('主要住客标记不正确', 422);
                }
                $bySegment[$sid][$index] = [
                    'name'=>GuestInput::text($g['name'] ?? '', 'name', '住客姓名', 50, true),
                    'document_type'=>$type, 'document_no'=>$number, 'document_no_hash'=>$hash,
                    'phone'=>GuestInput::phone($g['phone'] ?? ''),
                    'note'=>GuestInput::text($g['note'] ?? '', 'note', '入住备注', 300),
                    'is_primary'=>(int)$primary,
                ];
            }
        }
        return $bySegment;
    }

    private static function registerGuestsForSegment(HotelOrderRoom $seg, array $guestList, $now, $operatorId)
    {
        if (empty($guestList)) {
            throw new HotelException("房间 {$seg->room_no_snapshot} 至少需要登记一位住客", 422);
        }
        if (count($guestList) > (int)$seg->max_guests_snapshot) {
            throw new HotelException("房间 {$seg->room_no_snapshot} 住客人数超过上限 {$seg->max_guests_snapshot} 人", 422);
        }
        if (array_sum(array_column($guestList, 'is_primary')) !== 1) {
            throw new HotelException("房间 {$seg->room_no_snapshot} 必须且仅能指定一位主要住客", 422);
        }
        foreach ($guestList as $g) {
            $hash = $g['document_no_hash'];
            $docNo = $g['document_no'];
            if (HotelGuest::model()->exists('document_no_hash=:h AND checkout_at IS NULL', array(':h'=>$hash))) {
                throw new HotelException('该证件已有未结束的入住登记', 409);
            }
            $profile = GuestIdentityService::profileForVerifiedGuest($hash, $g['name'], $g['phone'], $operatorId);
            $guest = new HotelGuest();
            $guest->order_room_id = $seg->id;
            $guest->name = $g['name'];
            $guest->document_type = $g['document_type'];
            $guest->document_no_encrypted = HotelCrypto::encryptDocument($docNo);
            $guest->document_no_hash = $hash;
            $guest->document_no_masked = HotelCrypto::maskDocument($docNo);
            $guest->phone = $g['phone'];
            $guest->is_primary = $g['is_primary'];
            $guest->checkin_at = $now;
            $guest->guest_profile_id = $profile ? (int)$profile->id : null;
            $guest->created_by = $operatorId;
            if (!$guest->save()) {
                throw new HotelException($guest->getFirstErrorMessage(), 422);
            }
            if ($g['note'] !== '') {
                Yii::app()->db->createCommand()->insert('guest_notes',['guest_id'=>$guest->id,'author_id'=>$operatorId,'note'=>$g['note']]);
            }
        }
    }

    private static function migrateGuests(array $oldGuests, HotelOrderRoom $newSeg, $now, $operatorId)
    {
        foreach ($oldGuests as $og) {
            $og->checkout_at = $now;
            $og->save(false);

            $ng = new HotelGuest();
            $ng->order_room_id = $newSeg->id;
            $ng->name = $og->name;
            $ng->document_type = $og->document_type;
            $ng->document_no_encrypted = $og->document_no_encrypted;
            $ng->document_no_hash = $og->document_no_hash;
            $ng->document_no_masked = $og->document_no_masked;
            $ng->phone = $og->phone;
            $ng->is_primary = $og->is_primary;
            $ng->checkin_at = $now;
            $ng->previous_guest_id = $og->id;
            $ng->guest_profile_id = $og->guest_profile_id;
            $ng->created_by = $operatorId;
            $ng->save(false);
        }
    }

    private static function reverseTodayChargeIfPosted(HotelOrderRoom $fromSeg, $effectiveDate, $openDate, $operatorId)
    {
        $chargeKey = BillingService::roomChargeKey($fromSeg->id, $effectiveDate);
        $posted = HotelExpenseItem::model()->find('charge_key=:ck', array(':ck' => $chargeKey));
        if (!$posted) {
            return;
        }
        if ($posted->business_date !== $openDate) {
            throw new HotelException('当日房费已随关闭营业日入账，不可回改分段', 409);
        }
        BillingService::reverseInTransaction($posted->id, '换房自动冲销当日原房间房费', 'REV-CHG-' . $fromSeg->id . '-' . $effectiveDate, $operatorId);
    }

    private static function createFollowSegment($order, $prevSeg, $room, $rt, $start, $end, $reasonType, $status, $actualCheckin, $reasonText, $operatorId, $overrideRate = null)
    {
        $seg = new HotelOrderRoom();
        $seg->order_id = $order->id;
        $seg->room_id = (int)$room['id'];
        $seg->room_type_id = (int)$rt->id;
        $seg->room_no_snapshot = $room['room_no'];
        $seg->room_type_name_snapshot = $rt->type_name;
        $seg->max_guests_snapshot = (int)$rt->max_guests;
        $seg->previous_segment_id = $prevSeg->id;
        $seg->segment_reason = $reasonType;
        $seg->planned_start_date = $start;
        $seg->planned_end_date = $end;
        $seg->actual_checkin_at = $actualCheckin;
        $seg->nightly_rate = $overrideRate !== null ? $overrideRate : $rt->base_price;
        $seg->discount_rate = '1.0000';
        $seg->status = $status;
        $seg->change_reason = $reasonText;
        $seg->created_by = $operatorId;
        $seg->save(false);
        return $seg;
    }



    private static function assertNoOtherActiveSegment($roomId, $currentSegId)
    {
        $other = HotelOrderRoom::model()->find('room_id=:rid AND status=:st AND id<>:sid', array(
            ':rid' => $roomId, ':st' => HotelOrderRoom::STATUS_ACTIVE, ':sid' => $currentSegId,
        ));
        if ($other) {
            throw new HotelException('客房存在未结束的在住分段', 409);
        }
    }

    private static function occupyCleanRoom($roomId, $operatorId)
    {
        HotelRoom::model()->updateByPk((int)$roomId, array(
            'current_status' => HotelRoom::STATUS_OCCUPIED,
            'care_status' => 'clean',
            'updated_by' => $operatorId,
            'updated_at' => HotelDate::now(),
        ));
    }

    private static function lockOrder($orderId)
    {
        $id = Yii::app()->db->createCommand('SELECT id FROM orders WHERE id=:id FOR UPDATE')->queryScalar(array(':id' => (int)$orderId));
        if (!$id) {
            throw new HotelException('订单不存在', 404);
        }
        return HotelOrder::model()->findByPk((int)$orderId);
    }

    private static function recordCheckInDeposit(HotelOrder $order, $depositData, $operatorId)
    {
        if ($depositData === null) { return; }
        $amount = $depositData['amount'] ?? null;
        if ((!is_string($amount) && !is_int($amount) && !is_float($amount))
            || !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', (string)$amount)) {
            throw new HotelException('押金须为非负金额，最多两位小数', 422);
        }
        if (HotelMoney::cmp($amount, '0.00') > 0) {
            PaymentService::recordInTransaction(
                $order->id,
                HotelPayment::DIR_RECEIPT,
                HotelPayment::PURPOSE_DEPOSIT,
                $amount,
                $depositData['method'] ?? null,
                GuestInput::text($depositData['external_reference'] ?? '', 'external_reference', '外部凭证号', 100),
                null,
                GuestInput::text($depositData['remark'] ?? '入住押金', 'remark', '押金备注', 500),
                GuestInput::text($depositData['request_key'] ?? '', 'request_key', '押金请求标识', 64, true),
                $operatorId
            );
        }
    }
    private static function validateMoveTarget($fromSeg, $toRoom, $effectiveDate, $moveEnd)
    {
        $existingGuests = HotelGuest::model()->findAll('order_room_id=:sid', array(':sid' => $fromSeg->id));
        $newType = HotelRoomType::model()->findByPk((int)$toRoom['room_type_id']);
        if (count($existingGuests) > (int)$newType->max_guests) {
            throw new HotelException("目标房型最多入住 {$newType->max_guests} 人，当前住客人数超出容量", 422);
        }

        if ((int)$newType->id !== (int)$fromSeg->room_type_id) {
            RoomTypeInventoryService::assertCapacity($newType->id, $effectiveDate, $moveEnd);
        }
        return array($existingGuests, $newType);
    }
    private static function extendSegments($order, $tailSegs, $lockedRooms, $oldCheckout, $newCheckoutDate, $confirmedRates, $reason, $operatorId)
    {
        foreach ($tailSegs as $seg) {
            RoomTypeInventoryService::assertCapacity($seg->room_type_id, $oldCheckout, $newCheckoutDate, 1, $seg->id);
            $room = $lockedRooms[(int)$seg->room_id];
            $rt = HotelRoomType::model()->findByPk((int)$room['room_type_id']);
            $targetRate = isset($confirmedRates[$seg->id]) ? HotelMoney::normalize($confirmedRates[$seg->id]) : $rt->base_price;
            if (HotelMoney::cmp($targetRate, '0') < 0) { throw new HotelException('房价不能为负数', 422); }
            if (HotelMoney::cmp($targetRate, $seg->nightly_rate) === 0) {
                $seg->planned_end_date = $newCheckoutDate;
                $seg->change_reason = trim((string)$reason) ?: '同价续住';
                $seg->save(false);
            } else {
                self::createFollowSegment($order, $seg, $room, $rt, $oldCheckout, $newCheckoutDate, HotelOrderRoom::REASON_EXTENSION, HotelOrderRoom::STATUS_RESERVED, null, $reason, $operatorId, $targetRate);
            }
        }
    }
    private static function activateSegments($segments, $guestsBySegment, $now, $operatorId)
    {
        foreach ($segments as $seg) {
            self::assertNoOtherActiveSegment((int)$seg->room_id, (int)$seg->id);
            $guestList = isset($guestsBySegment[$seg->id]) ? $guestsBySegment[$seg->id] : (isset($guestsBySegment['default']) ? $guestsBySegment['default'] : array());
            self::registerGuestsForSegment($seg, $guestList, $now, $operatorId);
            $seg->status = HotelOrderRoom::STATUS_ACTIVE;
            $seg->actual_checkin_at = $now;
            $seg->save(false);
            self::occupyCleanRoom((int)$seg->room_id, $operatorId);
        }
    }
    private static function moveStay($order, $fromSeg, $toRoom, $newType, $existingGuests, $effectiveDate, $moveEnd, $reason, $operatorId)
    {
        $now = HotelDate::now();
        $origEnd = $moveEnd;
        HotelOrderRoom::model()->updateAll(array('status'=>'cancelled'),
            "order_id=:o AND room_id=:r AND status='reserved' AND segment_reason='extension'",
            array(':o'=>$order->id, ':r'=>$fromSeg->room_id));
        $fromSeg->planned_end_date = $effectiveDate;
        $fromSeg->actual_checkout_at = $now;
        $fromSeg->status = HotelOrderRoom::STATUS_ENDED;
        $fromSeg->change_reason = $reason;
        $fromSeg->save(false);

        $newSeg = self::createFollowSegment($order, $fromSeg, $toRoom, $newType, $effectiveDate, $origEnd, HotelOrderRoom::REASON_ROOM_CHANGE, HotelOrderRoom::STATUS_ACTIVE, $now, $reason, $operatorId);
        self::migrateGuests($existingGuests, $newSeg, $now, $operatorId);

        self::occupyCleanRoom((int)$toRoom['id'], $operatorId);
        RoomStatusService::releaseForCleaning($fromSeg, '换房退房清扫', $operatorId);
        return $newSeg;
    }
}
