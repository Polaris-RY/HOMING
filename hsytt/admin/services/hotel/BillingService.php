<?php
/**
 * 费用计算、夜审/退房房费生成与冲销服务
 */
class BillingService
{
    public static function roomChargeKey($segmentId, $nightDate)
    {
        return 'ROOM:' . (int)$segmentId . ':' . $nightDate;
    }

    /**
     * 十进制定点费用计算（ROUND_HALF_UP 至分）
     */
    public static function calculateLine($quantity, $unitPrice, $discountRate = '1.0000')
    {
        $original = HotelMoney::mulRound($quantity, $unitPrice, 2);
        $receivable = HotelMoney::mulRound($original, $discountRate, 2);
        $discount = HotelMoney::sub($original, $receivable);
        return array(
            'original_amount' => $original,
            'discount_amount' => $discount,
            'receivable_amount' => $receivable,
        );
    }

    /**
     * 幂等生成单房晚房费（夜审与退房补记共用）
     */
    public static function ensureRoomNightCharge(HotelOrderRoom $seg, $nightDate, $businessDate, $source, $operatorId, $nightAuditId = null)
    {
        $chargeKey = self::roomChargeKey($seg->id, $nightDate);
        $exists = Yii::app()->db->createCommand('SELECT id FROM expense_items WHERE charge_key=:ck LIMIT 1')
            ->queryScalar(array(':ck' => $chargeKey));
        if ($exists) {
            return null;
        }
        $calc = self::calculateLine('1.00', $seg->nightly_rate, '1.0000');
        $item = new HotelExpenseItem();
        $item->expense_no = HotelCodeGenerator::nextCode('EXP');
        $item->request_key = HotelCodeGenerator::requestId();
        $item->order_id = $seg->order_id;
        $item->order_room_id = $seg->id;
        $item->night_audit_id = $nightAuditId;
        $item->entry_type = HotelExpenseItem::ENTRY_CHARGE;
        $item->category = HotelExpenseItem::CAT_ROOM;
        $item->item_name = $seg->room_no_snapshot . ' 房费 (' . $nightDate . ')';
        $item->business_date = $businessDate;
        $item->service_date = $nightDate;
        $item->quantity = '1.00';
        $item->unit_price = $seg->nightly_rate;
        $item->original_amount = $calc['original_amount'];
        $item->discount_rate = '1.0000';
        $item->discount_amount = $calc['discount_amount'];
        $item->receivable_amount = $calc['receivable_amount'];
        $item->charge_key = $chargeKey;
        $item->source = $source;
        $item->created_by = $operatorId;
        if (!$item->save()) {
            throw new HotelException('房费记账失败: ' . $item->getFirstErrorMessage(), 500);
        }
        return $item;
    }

    /**
     * 前台手工记账（餐饮 / 杂费，严格服务端计价，不打会员折）
     */
    public static function addManualExpense(array $payload, $operatorId)
    {
        $rk = trim((string)($payload['request_key'] ?? ''));
        if ($rk === '') {
            throw new HotelException('缺少请求标识 request_key', 422);
        }
        $orderId = (int)($payload['order_id'] ?? 0);
        $category = trim((string)($payload['category'] ?? ''));
        $itemName = trim((string)($payload['item_name'] ?? ''));
        $qty = trim((string)($payload['quantity'] ?? ''));
        $unitPrice = trim((string)($payload['unit_price'] ?? ''));
        self::validateManualInput($category, $itemName, $qty, $unitPrice);

        if ($existing = self::checkManualIdempotency($rk, $orderId, $category, $itemName, $qty, $unitPrice)) {
            return $existing;
        }

        $tx = HotelTransaction::begin();
        try {
            $order = self::lockOpenOrder($orderId);
            if ($order->status !== 'checked_in') { throw new HotelException('仅在住订单可挂账消费', 409); }
            if ($existing = self::checkManualIdempotency($rk, $orderId, $category, $itemName, $qty, $unitPrice)) { $tx->commit(); return $existing; }
            $segId = !empty($payload['order_room_id']) ? (int)$payload['order_room_id'] : null;
            $srvId = !empty($payload['service_record_id']) ? (int)$payload['service_record_id'] : null;
            self::assertOrderRelations($order->id, $segId, $srvId);

            $openDate = HotelDate::getOpenBusinessDate();
            $serviceDate = !empty($payload['service_date']) && HotelDate::isValidDate($payload['service_date']) ? $payload['service_date'] : $openDate;
            $calc = self::calculateLine($qty, $unitPrice, '1.0000');

            $item = self::createManualItem($order, $rk, $segId, $srvId, $category, $itemName, $openDate, $serviceDate, $qty, $unitPrice, $calc, $payload, $operatorId);
            OperationLogService::recordSuccess('settlement', 'add_expense', 'expense_items', $item->id, null, array('order_id' => $order->id, 'receivable' => $item->receivable_amount));
            $tx->commit();
            return $item->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('settlement', 'add_expense', 'orders', $orderId, $e->getMessage());
            throw $e;
        }
    }

    /**
     * 冲销费用（独立事务入口）
     */
    public static function reverseExpense($expenseId, $reason, $requestKey, $operatorId)
    {
        $tx = HotelTransaction::begin();
        try {
            $rev = self::reverseInTransaction($expenseId, $reason, $requestKey, $operatorId);
            $tx->commit();
            return $rev->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('settlement', 'reverse_expense', 'expense_items', (int)$expenseId, $e->getMessage());
            throw $e;
        }
    }

    /**
     * 在已有事务中全额冲销一条正常费用
     */
    public static function reverseInTransaction($expenseId, $reason, $requestKey, $operatorId)
    {
        $reason = trim((string)$reason);
        if ($reason === '') {
            throw new HotelException('冲销必须填写原因', 422, array('remark' => '冲销原因不能为空'));
        }
        $existingByRk = HotelExpenseItem::model()->find('request_key=:rk', array(':rk' => $requestKey));
        if ($existingByRk) {
            if ((int)$existingByRk->reversal_of_id !== (int)$expenseId) {
                throw new HotelException('重复请求标识参数冲突', 409);
            }
            return $existingByRk;
        }

        $orig = HotelExpenseItem::model()->findByPk((int)$expenseId);
        if (!$orig) {
            throw new HotelException('原费用记录不存在', 404);
        }
        self::lockOpenOrder($orig->order_id);
        if ($orig->entry_type !== HotelExpenseItem::ENTRY_CHARGE) {
            throw new HotelException('冲销记录不可再次冲销', 409);
        }
        if ($orig->business_date !== HotelDate::getOpenBusinessDate()) {
            throw new HotelException('仅开放营业日内的费用允许冲销', 409);
        }
        $already = HotelExpenseItem::model()->find('reversal_of_id=:oid', array(':oid' => $orig->id));
        if ($already) {
            throw new HotelException('该笔费用已全额冲销，不能重复冲销', 409);
        }

        if ($orig->charge_key !== null) {
            $oldCk = $orig->charge_key;
            $orig->charge_key = null;
            $orig->save(false);
            OperationLogService::recordSuccess('settlement', 'release_charge_key', 'expense_items', $orig->id, array('charge_key' => $oldCk), array('charge_key' => null), '冲销释放房费唯一键');
        }

        $rev = self::createReversalItem($orig, $reason, $requestKey, $operatorId);
        OperationLogService::recordSuccess('settlement', 'reverse_expense', 'expense_items', $rev->id, array('reversal_of_id' => $orig->id), array('receivable_amount' => $rev->receivable_amount), $reason);
        return $rev;
    }

    /**
     * 汇总订单全部费用（包含正数消费与负数冲销）
     */
    public static function summarizeOrderExpenses($orderId)
    {
        $items = HotelExpenseItem::model()->findAll('order_id=:oid', array(':oid' => (int)$orderId));
        return self::expenseTotals($items);
    }

    /** 已加载的费用记录和退房预览的待入账明细共用金额汇总。 */
    public static function expenseTotals(array $items)
    {
        $orig = '0.00';
        $disc = '0.00';
        $recv = '0.00';
        foreach ($items as $it) {
            $orig = HotelMoney::add($orig, $it['original_amount']);
            $disc = HotelMoney::add($disc, $it['discount_amount']);
            $recv = HotelMoney::add($recv, $it['receivable_amount']);
        }
        return array(
            'original_total' => $orig,
            'discount_total' => $disc,
            'receivable_total' => $recv,
        );
    }

    /** 在完工事务内记账，唯一键绑定原始送餐工单。 */
    public static function postMeal($service, $amount, $operatorId)
    {
        $seg = HotelOrderRoom::model()->findByPk($service->order_room_id);
        if (!$seg || $seg->room_id != $service->room_id) { throw new HotelException('送餐必须关联原住宿记录',422); }
        $order = self::lockOpenOrder($seg->order_id);
        if ($order->status !== 'checked_in') { throw new HotelException('仅在住订单可以挂账',409); }
        self::validateManualInput('food','客房送餐','1',$amount);
        $day = HotelDate::getOpenBusinessDate();
        $item = self::createManualItem($order, 'meal-'.$service->id, $seg->id, $service->id, 'food',
            '客房送餐 · '.$seg->room_no_snapshot, $day, $day, '1', $amount, self::calculateLine('1',$amount), [], $operatorId);
        OperationLogService::recordSuccess('settlement','meal_charge','expense_items',$item->id,null,
            ['order_id'=>$order->id,'service_id'=>$service->id,'amount'=>$item->receivable_amount]);
    }

    private static function validateManualInput($category, $itemName, $qty, $unitPrice)
    {
        if (!in_array($category, array(HotelExpenseItem::CAT_FOOD, HotelExpenseItem::CAT_MISC), true)) {
            throw new HotelException('手工记账仅支持餐饮或杂费类别', 422, array('category' => '类别无效'));
        }
        if ($itemName === '') {
            throw new HotelException('消费项目名称不能为空', 422, array('item_name' => '项目名称不能为空'));
        }
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $qty) || bccomp($qty, '0', 2) <= 0) {
            throw new HotelException('数量必须大于 0', 422, array('quantity' => '数量必须大于 0'));
        }
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $unitPrice) || bccomp($unitPrice, '0', 2) < 0) {
            throw new HotelException('单价不能小于 0', 422, array('unit_price' => '单价非法'));
        }
    }

    private static function checkManualIdempotency($rk, $orderId, $cat, $name, $qty, $price)
    {
        $ex = HotelExpenseItem::model()->find('request_key=:rk', array(':rk' => $rk));
        if (!$ex) {
            return null;
        }
        if ((int)$ex->order_id !== $orderId || $ex->category !== $cat || $ex->item_name !== $name
            || HotelMoney::cmp($ex->unit_price, $price) !== 0 || HotelMoney::cmp($ex->quantity, $qty) !== 0) {
            throw new HotelException('重复请求标识不允许修改费用参数', 409);
        }
        return $ex->attributes;
    }

    private static function lockOpenOrder($orderId)
    {
        $row = Yii::app()->db->createCommand('SELECT id, status FROM orders WHERE id=:id FOR UPDATE')->queryRow(true, array(':id' => (int)$orderId));
        if (!$row) {
            throw new HotelException('订单不存在', 404);
        }
        if (in_array($row['status'], array(HotelOrder::STATUS_CHECKED_OUT, HotelOrder::STATUS_CANCELLED), true)) {
            throw new HotelException('已退房或已取消订单禁止增改费用', 409);
        }
        $bill = HotelBill::model()->find('order_id=:oid AND status=:st', array(':oid' => $row['id'], ':st' => HotelBill::STATUS_SETTLED));
        if ($bill) {
            throw new HotelException('订单账单已结账，禁止修改费用', 409);
        }
        return HotelOrder::model()->findByPk((int)$row['id']);
    }

    private static function assertOrderRelations($orderId, $segId, $srvId)
    {
        if ($segId !== null) {
            $seg = HotelOrderRoom::model()->findByPk($segId);
            if (!$seg || (int)$seg->order_id !== (int)$orderId) {
                throw new HotelException('所选房间分段不属于当前订单', 422);
            }
        }
        if ($srvId !== null) {
            $srv = HotelServiceRecord::model()->findByPk($srvId);
            if (!$srv) {
                throw new HotelException('关联服务工单不存在', 422);
            }
            $segOk = HotelOrderRoom::model()->find('order_id=:oid AND room_id=:rid', array(':oid' => $orderId, ':rid' => $srv->room_id));
            if (!$segOk) {
                throw new HotelException('服务工单与当前订单房间不匹配', 422);
            }
        }
    }

    private static function createManualItem($order, $rk, $segId, $srvId, $category, $itemName, $openDate, $serviceDate, $qty, $unitPrice, $calc, $payload, $operatorId)
    {
        $item = new HotelExpenseItem();
        $item->expense_no = HotelCodeGenerator::nextCode('EXP');
        $item->request_key = $rk;
        $item->order_id = $order->id;
        $item->order_room_id = $segId;
        $item->service_record_id = $srvId;
        $item->entry_type = HotelExpenseItem::ENTRY_CHARGE;
        $item->category = $category;
        $item->item_name = $itemName;
        $item->business_date = $openDate;
        $item->service_date = $serviceDate;
        $item->quantity = HotelMoney::normalize($qty);
        $item->unit_price = HotelMoney::normalize($unitPrice);
        $item->original_amount = $calc['original_amount'];
        $item->discount_rate = '1.0000';
        $item->discount_amount = $calc['discount_amount'];
        $item->receivable_amount = $calc['receivable_amount'];
        $item->source = HotelExpenseItem::SRC_MANUAL;
        $item->remark = isset($payload['remark']) ? trim((string)$payload['remark']) : null;
        $item->created_by = $operatorId;
        $item->save(false);
        return $item;
    }

    private static function createReversalItem($orig, $reason, $requestKey, $operatorId)
    {
        $rev = new HotelExpenseItem();
        $rev->expense_no = HotelCodeGenerator::nextCode('REV');
        $rev->request_key = $requestKey;
        $rev->order_id = $orig->order_id;
        $rev->order_room_id = $orig->order_room_id;
        $rev->service_record_id = $orig->service_record_id;
        $rev->entry_type = HotelExpenseItem::ENTRY_REVERSAL;
        $rev->reversal_of_id = $orig->id;
        $rev->category = $orig->category;
        $rev->item_name = '[冲销] ' . $orig->item_name;
        $rev->business_date = HotelDate::getOpenBusinessDate();
        $rev->service_date = $orig->service_date;
        $rev->quantity = $orig->quantity;
        $rev->unit_price = $orig->unit_price;
        $rev->original_amount = HotelMoney::negate($orig->original_amount);
        $rev->discount_rate = $orig->discount_rate;
        $rev->discount_amount = HotelMoney::negate($orig->discount_amount);
        $rev->receivable_amount = HotelMoney::negate($orig->receivable_amount);
        $rev->source = HotelExpenseItem::SRC_REVERSAL;
        $rev->remark = $reason;
        $rev->created_by = $operatorId;
        $rev->save(false);
        return $rev;
    }
}
