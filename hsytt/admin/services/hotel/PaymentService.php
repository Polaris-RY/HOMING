<?php
/**
 * 收退款流水服务（仅记录实际已确认的收付款，支持严格退款余额与幂等校验）
 */
class PaymentService
{
    public static function recordPayment(array $payload, $operatorId)
    {
        $rk = trim((string)($payload['request_key'] ?? ''));
        if ($rk === '') {
            throw new HotelException('缺少请求标识 request_key', 422, array('request_key' => '缺少请求标识'));
        }
        $orderId = (int)($payload['order_id'] ?? 0);
        $direction = trim((string)($payload['direction'] ?? ''));
        $purpose = trim((string)($payload['purpose'] ?? ''));
        $amount = trim((string)($payload['amount'] ?? ''));
        $method = trim((string)($payload['method'] ?? ''));
        $extRef = isset($payload['external_reference']) ? trim((string)$payload['external_reference']) : null;
        $origPayId = !empty($payload['original_payment_id']) ? (int)$payload['original_payment_id'] : null;
        $remark = isset($payload['remark']) ? trim((string)$payload['remark']) : null;
        $billId = !empty($payload['bill_id']) ? (int)$payload['bill_id'] : null;

        if ($existing = self::checkIdempotency($rk, $orderId, $direction, $purpose, $amount, $origPayId)) {
            return $existing;
        }

        $tx = HotelTransaction::begin();
        try {
            if (!empty($payload['stage'])) {
                $due = self::stageDue($orderId);
                if ($direction!=='receipt' || $purpose!=='settlement' || !is_numeric($amount) || HotelMoney::cmp($amount,$due)!==0) {
                    throw new HotelException('本期应收已变化，请重新核对',409);
                }
                $remark = '住中结算 · 截至 '.HotelDate::getOpenBusinessDate().' 已入账费用';
            }
            $pay = self::recordInTransaction($orderId, $direction, $purpose, $amount, $method, $extRef, $origPayId, $remark, $rk, $operatorId, $billId);
            $tx->commit();
            return $pay->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('settlement', 'record_payment', 'orders', $orderId, $e->getMessage());
            throw $e;
        }
    }

    /**
     * 在调用方事务内写入收退款流水（供入住押金与独立收退款共用）
     */
    public static function recordInTransaction($orderId, $direction, $purpose, $amount, $method, $extRef, $origPayId, $remark, $requestKey, $operatorId, $billId = null)
    {
        if ($existing = self::checkIdempotency($requestKey, $orderId, $direction, $purpose, $amount, $origPayId)) {
            return HotelPayment::model()->findByPk((int)$existing['id']);
        }
        self::validatePairingAndAmount($direction, $purpose, $amount, $method, $remark);
        $orderRow = Yii::app()->db->createCommand('SELECT id, status FROM orders WHERE id=:id FOR UPDATE')->queryRow(true, array(':id' => (int)$orderId));
        if (!$orderRow) {
            throw new HotelException('订单不存在', 404);
        }
        if (in_array($orderRow['status'], array(HotelOrder::STATUS_CHECKED_OUT, HotelOrder::STATUS_CANCELLED), true)) {
            throw new HotelException('已退房或已取消订单禁止再登记资金流水', 409);
        }
        $settledBill = HotelBill::model()->find('order_id=:oid AND status=:st', array(':oid' => $orderId, ':st' => HotelBill::STATUS_SETTLED));
        if ($settledBill) {
            throw new HotelException('订单已结账，禁止新增收退款', 409);
        }

        if ($billId !== null) {
            $bill = HotelBill::model()->findByPk((int)$billId);
            if (!$bill || (int)$bill->order_id !== (int)$orderId) { throw new HotelException('账单不属于本订单', 422); }
        }

        $normAmount = HotelMoney::normalize($amount);
        if ($direction === HotelPayment::DIR_REFUND) {
            self::assertRefundAllowed($orderId, $origPayId, $normAmount);
        }

        $pay = new HotelPayment();
        $pay->payment_no = HotelCodeGenerator::nextCode('PAY');
        $pay->request_key = $requestKey;
        $pay->order_id = (int)$orderId;
        $pay->bill_id = $billId;
        $pay->direction = $direction;
        $pay->purpose = $purpose;
        $pay->amount = $normAmount;
        $pay->method = $method;
        $pay->external_reference = $extRef ?: null;
        $pay->original_payment_id = $origPayId;
        $pay->paid_at = HotelDate::now();
        $pay->operator_id = $operatorId;
        $pay->remark = $remark ?: null;
        $pay->saveOrFail();
        OperationLogService::recordSuccess('settlement', 'record_payment', 'payments', $pay->id, null, array('order_id' => $orderId, 'direction' => $direction, 'purpose' => $purpose, 'amount' => $normAmount));
        return $pay;
    }

    public static function stageDue($orderId)
    {
        if (!HotelOrder::model()->exists("id=:id AND status='checked_in'",[':id'=>$orderId])) {
            throw new HotelException('仅在住订单可做阶段结算',409);
        }
        $paid = Yii::app()->db->createCommand("SELECT COALESCE(SUM(IF(p.direction='receipt',p.amount,-p.amount)),0)
            FROM payments p LEFT JOIN payments orig ON orig.id=p.original_payment_id
            WHERE p.order_id=:id AND COALESCE(orig.purpose,p.purpose)<>'deposit'")->queryScalar([':id'=>$orderId]);
        $due = HotelMoney::sub(BillingService::summarizeOrderExpenses($orderId)['receivable_total'],$paid);
        return HotelMoney::cmp($due,'0')>0 ? $due : '0.00';
    }

    public static function summarizeOrderPayments($orderId)
    {
        $rows = HotelPayment::model()->findAll('order_id=:oid', array(':oid' => (int)$orderId));
        return self::paymentTotals($rows);
    }

    public static function paymentTotals(array $rows)
    {
        $receipt = '0.00';
        $refund = '0.00';
        foreach ($rows as $r) {
            if ($r->direction === HotelPayment::DIR_RECEIPT) {
                $receipt = HotelMoney::add($receipt, $r->amount);
            } else {
                $refund = HotelMoney::add($refund, $r->amount);
            }
        }
        return array(
            'receipt_total' => $receipt,
            'refund_total' => $refund,
            'net_received_total' => HotelMoney::sub($receipt, $refund),
        );
    }

    private static function assertRefundAllowed($orderId, $origPayId, $refundAmount)
    {
        if (!$origPayId) {
            throw new HotelException('退款必须关联原收款流水', 422, array('original_payment_id' => '请选择原收款流水'));
        }
        $orig = Yii::app()->db->createCommand('SELECT * FROM payments WHERE id=:id FOR UPDATE')->queryRow(true, array(':id' => (int)$origPayId));
        if (!$orig || (int)$orig['order_id'] !== (int)$orderId || $orig['direction'] !== HotelPayment::DIR_RECEIPT) {
            throw new HotelException('关联的原收款流水无效', 422, array('original_payment_id' => '原收款无效'));
        }
        $refundedSum = Yii::app()->db->createCommand(
            "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE original_payment_id=:oid AND direction='refund'"
        )->queryScalar(array(':oid' => (int)$origPayId));
        $remaining = HotelMoney::sub($orig['amount'], $refundedSum);
        if (HotelMoney::cmp($refundAmount, $remaining) > 0) {
            throw new HotelException("退款金额超限：该笔收款剩余可退 ¥{$remaining}", 422, array('amount' => "最多可退 ¥{$remaining}"));
        }
        $sum = self::summarizeOrderPayments($orderId);
        if (HotelMoney::cmp($refundAmount, $sum['net_received_total']) > 0) {
            throw new HotelException("订单净收款不足（当前净收 ¥{$sum['net_received_total']}）", 422, array('amount' => '超出订单净收款'));
        }
    }

    private static function validatePairingAndAmount($direction, $purpose, $amount, $method, $remark)
    {
        if (!preg_match('/^\d+(\.\d{1,2})?$/', (string)$amount) || bccomp((string)$amount, '0', 2) <= 0) {
            throw new HotelException('收退款金额必须大于 0', 422, array('amount' => '金额必须大于 0'));
        }
        $validMap = array(
            HotelPayment::DIR_RECEIPT => array(HotelPayment::PURPOSE_PREPAYMENT, HotelPayment::PURPOSE_DEPOSIT, HotelPayment::PURPOSE_SETTLEMENT),
            HotelPayment::DIR_REFUND => array(HotelPayment::PURPOSE_DEPOSIT_RETURN, HotelPayment::PURPOSE_CANCELLATION_REFUND),
        );
        if (!isset($validMap[$direction]) || !in_array($purpose, $validMap[$direction], true)) {
            throw new HotelException('收付方向与用途不匹配', 422, array('purpose' => '用途与收付方向不匹配'));
        }
        if (!in_array($method, array(HotelPayment::METHOD_CASH, HotelPayment::METHOD_BANK_CARD, HotelPayment::METHOD_TRANSFER), true)) {
            throw new HotelException('支付方式无效', 422, array('method' => '支付方式无效'));
        }
        if ($direction === HotelPayment::DIR_REFUND && trim((string)$remark) === '') {
            throw new HotelException('退款必须填写说明原因', 422, array('remark' => '退款说明不能为空'));
        }
    }

    private static function checkIdempotency($rk, $orderId, $direction, $purpose, $amount, $origPayId)
    {
        $ex = HotelPayment::model()->find('request_key=:rk', array(':rk' => $rk));
        if (!$ex) {
            return null;
        }
        if ((int)$ex->order_id !== (int)$orderId || $ex->direction !== $direction || $ex->purpose !== $purpose
            || HotelMoney::cmp($ex->amount, $amount) !== 0 || (int)$ex->original_payment_id !== (int)$origPayId) {
            throw new HotelException('重复请求标识不允许携带不同收退款参数', 409);
        }
        return $ex->attributes;
    }
}
