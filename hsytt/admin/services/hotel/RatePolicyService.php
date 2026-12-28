<?php
class RatePolicyService
{
    public static function ratesFor(array $typeIds, $date)
    {
        if (!$typeIds) { return []; }
        $ids = implode(',', array_map('intval', $typeIds));
        $rows = Yii::app()->db->createCommand("SELECT t.id, COALESCE((
            SELECT rate FROM room_rate_rules WHERE room_type_id=t.id AND day_of_week=:day
              AND effective_from<=:date AND (effective_to IS NULL OR effective_to>=:date)
            ORDER BY effective_from DESC LIMIT 1), t.base_price) rate
            FROM room_types t WHERE t.id IN ($ids)")
            ->queryAll(true, [':day'=>(int)date('N',strtotime($date)), ':date'=>$date]);
        return array_map([HotelMoney::class,'normalize'], array_column($rows,'rate','id'));
    }

    public static function rateFor($roomTypeId, $date)
    {
        $id = (int)$roomTypeId;
        return self::ratesFor([$id], $date)[$id];
    }
    public static function seedForTypes($operatorId,$from)
    {
        foreach(HotelRoomType::model()->findAll("status='active'") as $type){
            for($day=1;$day<=7;$day++){
                $rate=HotelMoney::mulRound($type->base_price,$day>=6?'1.15':'1.00',2);
                Yii::app()->db->createCommand()->insert('room_rate_rules',[
                    'room_type_id'=>$type->id,'day_of_week'=>$day,'season_code'=>'normal','rate'=>$rate,'effective_from'=>$from,'updated_by'=>$operatorId,
                ]);
            }
        }
    }
}
