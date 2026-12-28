<?php
/**
 * 退房预览、账单生成与整单结账服务
 */
class CheckoutService
{
    /**
     * 退房预览（计算预计补记房费、未完工单提示、费用/收付款汇总及待收退差额）
     */
    public static function previewCheckout($orderId)
    {
        $order = HotelOrder::model()->with('segments', 'expenses', 'payments', 'bill')->findByPk((int)$orderId);
        if (!$order) {
            throw new HotelException('订单不存在', 404);
        }
        $openDate = HotelDate::getOpenBusinessDate();
        $pendingRoomCharges = self::collectPendingRoomNights($order, $openDate);
        // 每个未冲销的分段房费键对应一个间夜；提前离店不计未来日期。
        $postedNights = array_filter($order->expenses, static fn($item) =>
            $item->category === HotelExpenseItem::CAT_ROOM && $item->entry_type === HotelExpenseItem::ENTRY_CHARGE && $item->charge_key !== null);
        $unresolvedServices = self::findUnresolvedServices($order->id);

        $expSum = BillingService::expenseTotals(array_merge($order->expenses, $pendingRoomCharges));
        $expSum = MemberSettlementService::applyPreview($order, $expSum, $pendingRoomCharges);
        $paySum = PaymentService::paymentTotals($order->payments);
        $balance = HotelMoney::sub($expSum['receivable_total'], $paySum['net_received_total']);

        return array(
            'order' => $order,
            'open_business_date' => $openDate,
            'pending_room_charges' => $pendingRoomCharges,
            'room_nights' => count($postedNights) + count($pendingRoomCharges),
            'unresolved_services' => $unresolvedServices,
            'expense_summary' => $expSum,
            'payment_summary' => $paySum,
            'balance_due' => $balance,
            'rate_policy' => StayRatePolicyService::current(),
            'charge_units' => StayRatePolicyService::chargeUnits(
                HotelDate::nightsBetween($order->planned_checkin_date,$order->planned_checkout_date),
                $order->actual_checkin_at,$order->actual_checkout_at
            ),
        );
    }

    /**
     * 创建或刷新 draft 账单（确保退房结账前唯一账单存在）
     */
    public static function ensureDraftBill($orderId, $operatorId)
    {
        $preview = self::previewCheckout($orderId);
        $bill = HotelBill::model()->find('order_id=:oid', array(':oid' => (int)$orderId));
        if ($bill && $bill->status === HotelBill::STATUS_SETTLED) {
            return $bill;
        }
        if (!$bill) {
            $bill = new HotelBill();
            $bill->bill_no = HotelCodeGenerator::nextCode('BIL');
            $bill->order_id = (int)$orderId;
            $bill->status = HotelBill::STATUS_DRAFT;
            $bill->prepared_by = $operatorId;
        }
        $bill->original_total = $preview['expense_summary']['original_total'];
        $bill->discount_total = $preview['expense_summary']['discount_total'];
        $bill->receivable_total = $preview['expense_summary']['receivable_total'];
        $bill->receipt_total = $preview['payment_summary']['receipt_total'];
        $bill->refund_total = $preview['payment_summary']['refund_total'];
        $bill->net_received_total = $preview['payment_summary']['net_received_total'];
        $bill->save(false);
        return $bill;
    }

    /**
     * 最终整单结账退房（幂等、补记已消费房费、平账校验、关闭分段与住客、置房间为待清扫并生成清扫单）
     */
    public static function settleCheckout($orderId, $settleRequestKey, $operatorId, $remark = '')
    {
        $rk = trim((string)$settleRequestKey);
        if ($rk === '') {
            throw new HotelException('缺少结账请求标识', 422);
        }
        if ($existing = self::settledRequest($orderId, $rk)) { return $existing; }

        $tx = HotelTransaction::begin();
        try {
            $orderRow = Yii::app()->db->createCommand('SELECT id, status FROM orders WHERE id=:id FOR UPDATE')->queryRow(true, array(':id' => (int)$orderId));
            if (!$orderRow) {
                throw new HotelException('订单不存在', 404);
            }
            StayService::advanceDueExtensions(HotelDate::getOpenBusinessDate(), $operatorId);
            $order = HotelOrder::model()->with('segments')->findByPk((int)$orderId);
            if ($order->status === HotelOrder::STATUS_CHECKED_OUT) {
                $settled = HotelBill::model()->find('order_id=:oid AND status=:st', array(':oid' => $order->id, ':st' => HotelBill::STATUS_SETTLED));
                $tx->commit();
                return $settled ? $settled->attributes : array('order_id' => $order->id, 'status' => 'settled');
            }
            if ($order->status !== HotelOrder::STATUS_CHECKED_IN) {
                throw new HotelException('仅在住订单可办理退房结账', 409);
            }

            $unresolved = self::findUnresolvedServices($order->id);
            if (!empty($unresolved)) {
                throw new HotelException('存在未完成或未取消的住中服务工单，请先处理后再结账', 409);
            }

            $openDate = HotelDate::getOpenBusinessDate();
            self::postMissingCheckoutRoomCharges($order, $openDate, $operatorId);

            $bill = self::postAndFinalizeBill($order, $rk, $operatorId, $remark);
            self::closeStayAndRooms($order, $openDate, $operatorId);

            OperationLogService::recordSuccess('settlement', 'checkout_settle', 'bills', $bill->id, array('order_id' => $order->id), array('bill_no' => $bill->bill_no, 'receivable_total' => $bill->receivable_total));
            $tx->commit();
            return $bill->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('settlement', 'checkout_settle', 'orders', (int)$orderId, $e->getMessage());
            throw $e;
        }
    }

    private static function collectPendingRoomNights(HotelOrder $order, $openDate)
    {
        $pending = array();
        foreach ($order->segments as $seg) {
            if (!in_array($seg->status, array(HotelOrderRoom::STATUS_ACTIVE, HotelOrderRoom::STATUS_ENDED), true)) {
                continue;
            }
            $nights = self::targetNightsForSegment($seg, $openDate);
            foreach ($nights as $nightDate) {
                $ck = BillingService::roomChargeKey($seg->id, $nightDate);
                $exists = Yii::app()->db->createCommand('SELECT id FROM expense_items WHERE charge_key=:ck LIMIT 1')->queryScalar(array(':ck' => $ck));
                if (!$exists) {
                    $calc = BillingService::calculateLine('1.00', $seg->nightly_rate, '1.0000');
                    $pending[] = array(
                        'segment_id' => (int)$seg->id,
                        'room_no' => $seg->room_no_snapshot,
                        'night_date' => $nightDate,
                        'original_amount' => $calc['original_amount'],
                        'discount_amount' => $calc['discount_amount'],
                        'receivable_amount' => $calc['receivable_amount'],
                    );
                }
            }
        }
        return $pending;
    }

    private static function targetNightsForSegment(HotelOrderRoom $seg, $openDate)
    {
        $endBound = ($openDate < $seg->planned_end_date) ? $openDate : $seg->planned_end_date;
        if ($endBound > $seg->planned_start_date) {
            return HotelDate::eachNight($seg->planned_start_date, $endBound);
        }
        // D05: 当日入住又当日退房按一晚计费
        if ($seg->status === HotelOrderRoom::STATUS_ACTIVE && $openDate <= $seg->planned_start_date) {
            return array($seg->planned_start_date);
        }
        return array();
    }

    private static function postMissingCheckoutRoomCharges(HotelOrder $order, $openDate, $operatorId)
    {
        foreach ($order->segments as $seg) {
            if (!in_array($seg->status, array(HotelOrderRoom::STATUS_ACTIVE, HotelOrderRoom::STATUS_ENDED), true)) {
                continue;
            }
            foreach (self::targetNightsForSegment($seg, $openDate) as $nightDate) {
                BillingService::ensureRoomNightCharge($seg, $nightDate, $openDate, HotelExpenseItem::SRC_CHECKOUT, $operatorId);
            }
        }
    }

    private static function findUnresolvedServices($orderId)
    {
        // 普通投诉保留发生时的房号供离店后跟进，不属于必须在退房前完成的房务操作。
        $sql = "SELECT sr.*, r.room_no
                FROM service_records sr
                INNER JOIN order_rooms seg ON seg.id = sr.order_room_id
                INNER JOIN rooms r ON r.id = sr.room_id
                WHERE seg.order_id = :oid
                  AND sr.service_scene='in_stay' AND sr.status IN ('pending', 'processing')
                  AND NOT (sr.service_type='complaint' AND sr.requested_customer_id IS NOT NULL)";
        return Yii::app()->db->createCommand($sql)->queryAll(true, array(':oid' => (int)$orderId));
    }

    private static function finalizeBill($orderId, array $expSum, array $paySum, $rk, $operatorId, $remark)
    {
        $bill = HotelBill::model()->find('order_id=:oid', array(':oid' => (int)$orderId));
        if (!$bill) {
            $bill = new HotelBill();
            $bill->bill_no = HotelCodeGenerator::nextCode('BIL');
            $bill->order_id = (int)$orderId;
            $bill->prepared_by = $operatorId;
        }
        if ($bill->status === HotelBill::STATUS_SETTLED) {
            throw new HotelException('账单已结账', 409);
        }
        $bill->status = HotelBill::STATUS_SETTLED;
        $bill->original_total = $expSum['original_total'];
        $bill->discount_total = $expSum['discount_total'];
        $bill->receivable_total = $expSum['receivable_total'];
        $bill->receipt_total = $paySum['receipt_total'];
        $bill->refund_total = $paySum['refund_total'];
        $bill->net_received_total = $paySum['net_received_total'];
        $bill->settled_by = $operatorId;
        $bill->settled_at = HotelDate::now();
        $bill->settle_request_key = $rk;
        $bill->remark = trim((string)$remark) ?: $bill->remark;
        $bill->save(false);

        HotelPayment::model()->updateAll(
            array('bill_id' => $bill->id, 'updated_at' => HotelDate::now()),
            'order_id=:oid AND bill_id IS NULL',
            array(':oid' => $orderId)
        );
        return $bill;
    }

    private static function closeStayAndRooms(HotelOrder $order, $openDate, $operatorId)
    {
        $now = HotelDate::now();
        $activeRoomIds = array();
        foreach ($order->segments as $seg) {
            if ($seg->status === HotelOrderRoom::STATUS_ACTIVE) {
                $activeRoomIds[] = (int)$seg->room_id;
            }
        }
        if (!empty($activeRoomIds)) {
            RoomAvailabilityService::lockRoomsAscending($activeRoomIds);
        }
        foreach ($order->segments as $seg) {
            if ($seg->status === HotelOrderRoom::STATUS_ACTIVE) {
                // 提前退房时调整分段结束日期以释放未消费的未来占房
                if ($openDate < $seg->planned_end_date) {
                    $seg->planned_end_date = ($openDate > $seg->planned_start_date) ? $openDate : HotelDate::addDays($seg->planned_start_date, 1);
                    $seg->change_reason = $seg->change_reason ?: '提前离店释放未来日期';
                }
                $seg->status = HotelOrderRoom::STATUS_ENDED;
                $seg->actual_checkout_at = $now;
                $seg->save(false);
                HotelGuest::model()->updateAll(
                    array('checkout_at' => $now, 'updated_at' => $now),
                    'order_room_id=:sid AND checkout_at IS NULL',
                    array(':sid' => $seg->id)
                );
                RoomStatusService::releaseForCleaning($seg, '退房离店清扫', $operatorId);
            } elseif ($seg->status === HotelOrderRoom::STATUS_RESERVED) {
                $seg->status = HotelOrderRoom::STATUS_CANCELLED;
                $seg->save(false);
            }
        }
        $order->status = HotelOrder::STATUS_CHECKED_OUT;
        $order->actual_checkout_at = $now;
        $order->updated_by = $operatorId;
        $order->save(false);
    }

    private static function postAndFinalizeBill($order, $rk, $operatorId, $remark)
    {
        MemberSettlementService::post($order, $operatorId);
        $expSum = BillingService::summarizeOrderExpenses($order->id);
        $paySum = PaymentService::summarizeOrderPayments($order->id);
        if (HotelMoney::cmp($expSum['receivable_total'], $paySum['net_received_total']) !== 0) {
            $diff = HotelMoney::sub($expSum['receivable_total'], $paySum['net_received_total']);
            throw new HotelException("账目未平（待处理差额 ¥{$diff}），请先完成补收或退款后再结账", 409);
        }

        $bill = self::finalizeBill($order->id, $expSum, $paySum, $rk, $operatorId, $remark);
        return $bill;
    }
    private static function settledRequest($orderId, $rk)
    {
        $existingBill = HotelBill::model()->find('settle_request_key=:rk', array(':rk' => $rk));
        if ($existingBill) {
            if ((int)$existingBill->order_id !== (int)$orderId) {
                throw new HotelException('结账请求标识与订单不匹配', 409);
            }
            return $existingBill->attributes;
        }

        return null;
    }
}
