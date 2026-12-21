<?php
/** 结账房费优惠单独入账，绝不改写已关闭营业日的房费或日报。 */
class MemberSettlementService
{
    public static function quote(HotelOrder $order, array $pending = array())
    {
        $member = $order->member_id ? HotelMember::model()->findByPk($order->member_id) : null;
        $rate = $member && $member->status === 'active' ? $member->discount_rate : '1.0000';
        $roomTotal = Yii::app()->db->createCommand("SELECT COALESCE(SUM(original_amount),0)
            FROM expense_items WHERE order_id=:id AND category='room'")
            ->queryScalar(array(':id'=>$order->id));
        foreach ($pending as $item) { $roomTotal = HotelMoney::add($roomTotal, $item['original_amount']); }
        $discount = HotelMoney::sub($roomTotal, HotelMoney::mulRound($roomTotal, $rate, 2));
        // 兼容升级前已记入的会员优惠，只补差，避免重复优惠。
        $already = Yii::app()->db->createCommand("SELECT COALESCE(SUM(discount_amount),0)
            FROM expense_items WHERE order_id=:id AND category IN ('room','adjustment')")
            ->queryScalar(array(':id'=>$order->id));
        return array('rate'=>$rate, 'level'=>$member && $member->status === 'active' ? $member->level_code : null,
            'room_total'=>HotelMoney::normalize($roomTotal),
            'additional_discount'=>HotelMoney::sub($discount, $already));
    }

    public static function applyPreview(HotelOrder $order, array $summary, array $pending)
    {
        if ($order->status === 'checked_out') { return $summary; }
        $quote = self::quote($order, $pending);
        $summary['discount_total'] = HotelMoney::add($summary['discount_total'], $quote['additional_discount']);
        $summary['receivable_total'] = HotelMoney::sub($summary['receivable_total'], $quote['additional_discount']);
        $summary['member_discount_rate'] = $quote['rate'];
        return $summary;
    }

    public static function post(HotelOrder $order, $operatorId)
    {
        $quote = self::quote($order);
        $order->discount_rate = $quote['rate'];
        $order->member_level_snapshot = $quote['level'];
        $order->save(false);
        if (HotelMoney::cmp($quote['additional_discount'], '0') === 0) { return; }
        $item = new HotelExpenseItem();
        $item->expense_no = HotelCodeGenerator::nextCode('DISC');
        $item->request_key = 'MEMBER:' . $order->id;
        $item->charge_key = $item->request_key;
        $item->order_id = $order->id;
        $item->entry_type = 'discount';
        $item->category = 'adjustment';
        $item->item_name = '退房会员房费优惠结算';
        $item->business_date = HotelDate::getOpenBusinessDate();
        $item->service_date = $item->business_date;
        $item->quantity = '1.00';
        $item->unit_price = '0.00';
        $item->original_amount = '0.00';
        $item->discount_rate = $quote['rate'];
        $item->discount_amount = $quote['additional_discount'];
        $item->receivable_amount = HotelMoney::negate($quote['additional_discount']);
        $item->source = 'checkout';
        $item->created_by = $operatorId;
        $item->save(false);
    }
}
