<?php
class StayRatePolicyService
{
    public static function current()
    {
        return Yii::app()->db->createCommand('SELECT * FROM stay_rate_policies WHERE id=1')->queryRow(true) ?: [
            'checkin_time'=>'14:00:00','checkout_time'=>'12:00:00','late_grace_time'=>'18:00:00','late_charge_mode'=>'next_night','service_fee_rate'=>'0.0000'];
    }
    /** 返回入住/退房时间按酒店规则应计的住宿晚数。日期晚数仍以订单 [入住日,离店日) 为基础。 */
    public static function chargeUnits($plannedNights,$actualCheckin,$actualCheckout)
    {
        $policy=self::current(); $units=(int)$plannedNights;
        if(!$actualCheckout || $policy['late_charge_mode']!=='next_night')return $units;
        $time=date('H:i:s',strtotime($actualCheckout));
        if($time>$policy['late_grace_time'])$units++;
        return $units;
    }
}
