<?php
/** 房型名额按晚统计；清扫不扣未来房量，停用/维修保守地全日期停售。 */
class RoomTypeInventoryService
{
    public static function validateDates($start, $end)
    {
        if (!HotelDate::isValidDate($start) || !HotelDate::isValidDate($end)
            || $end <= $start || HotelDate::nightsBetween($start, $end) > 365) {
            throw new HotelException('日期须有效，离店晚于入住，单次最多365晚', 422);
        }
    }

    public static function available($start, $end)
    {
        self::validateDates($start, $end);
        $types = Yii::app()->db->createCommand("SELECT id,type_code,type_name,
            bed_description,max_guests,base_price,default_deposit,description FROM room_types
            WHERE status='active' ORDER BY id")->queryAll();
        foreach ($types as &$type) {
            $type['available_count'] = self::minimumAvailable($type['id'], $start, $end);
        }
        return $types;
    }

    public static function minimumAvailable($typeId, $start, $end, $excludeSegmentId = 0, $raw = false)
    {
        $capacity = (int)Yii::app()->db->createCommand("SELECT COUNT(*) FROM rooms
            WHERE room_type_id=:t AND is_enabled=1 AND current_status<>'maintenance'")
            ->queryScalar(array(':t'=>$typeId));
        $minimum = $capacity;
        foreach (HotelDate::eachNight($start, $end) as $date) {
            $held = (int)Yii::app()->db->createCommand("SELECT COUNT(*) FROM order_rooms s
                JOIN orders o ON o.id=s.order_id WHERE s.room_type_id=:t AND s.id<>:x
                AND o.status IN ('reserved','checked_in') AND s.status IN ('reserved','active')
                AND s.planned_start_date<=:d AND (s.planned_end_date>:d
                  OR (s.status='active' AND s.planned_end_date<=:open AND NOT EXISTS (SELECT 1 FROM order_rooms n
                    WHERE n.previous_segment_id=s.id AND n.status='reserved')))")
                ->queryScalar(array(':t'=>$typeId, ':x'=>$excludeSegmentId, ':d'=>$date, ':open'=>HotelDate::getOpenBusinessDate()));
            $minimum = min($minimum, $capacity - $held);
        }
        return $raw ? $minimum : max(0, $minimum);
    }

    public static function assertCapacity($typeId, $start, $end, $quantity = 1, $excludeSegmentId = 0)
    {
        self::validateDates($start, $end);
        $type = HotelRoomType::model()->findByPk((int)$typeId);
        if (!$type || $type->status !== 'active') {
            throw new HotelException('房型不存在或已停售', 422);
        }
        if (self::minimumAvailable($typeId, $start, $end, $excludeSegmentId) < $quantity) {
            throw new HotelException('所选日期房型余量不足，请重新查询', 409);
        }
        return $type;
    }
    public static function assertHealthy($typeId)
    {
        $open = HotelDate::getOpenBusinessDate();
        $end = Yii::app()->db->createCommand("SELECT MAX(planned_end_date) FROM order_rooms
            WHERE room_type_id=:t AND status IN ('reserved','active')")
            ->queryScalar(array(':t'=>$typeId));
        if ($end && $end > $open && self::minimumAvailable($typeId, $open, $end, 0, true) < 0) {
            throw new HotelException('减少房量将影响已接受的预订，请先协调取消或调整预订', 409);
        }
    }
}
