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
        $quotes = self::quotes(array_column($types,'id'), $start, $end);
        foreach ($types as &$type) {
            $quote = $quotes[$type['id']];
            $type['available_count'] = $quote['available_count'];
            $type['base_price'] = $quote['nightly_rate'];
        }
        return $types;
    }

    /** 客户查房和前台选房共用入住日价格、整段住期最少余量。 */
    public static function quotes(array $typeIds, $start, $end)
    {
        $typeIds = array_unique(array_map('intval', $typeIds));
        if (!$typeIds) { return []; }
        $rates = RatePolicyService::ratesFor($typeIds, $start);
        $available = self::remainingByType($typeIds, $start, $end);
        $quotes = [];
        foreach ($typeIds as $id) {
            $quotes[$id] = ['nightly_rate'=>$rates[$id], 'available_count'=>max(0,$available[$id])];
        }
        return $quotes;
    }

    public static function minimumAvailable($typeId, $start, $end, $excludeSegmentId = 0, $raw = false)
    {
        $minimum = self::remainingByType([(int)$typeId], $start, $end, $excludeSegmentId)[(int)$typeId];
        return $raw ? $minimum : max(0, $minimum);
    }

    /** 仅在入住、离店日改变占用量；同日先合计增减，保证 [入住, 离店) 相邻不重叠。 */
    private static function remainingByType(array $typeIds, $start, $end, $excludeSegmentId = 0)
    {
        $db = Yii::app()->db;
        $ids = implode(',', array_map('intval', $typeIds));
        $rooms = $db->createCommand("SELECT room_type_id, COUNT(*) capacity FROM rooms
            WHERE room_type_id IN ($ids) AND is_enabled=1 AND current_status<>'maintenance' GROUP BY room_type_id")->queryAll();
        $capacity = array_column($rooms,'capacity','room_type_id');
        // 已过离店日而未退房的住客继续占用，已安排续住段的除外。
        $stays = $db->createCommand("SELECT s.room_type_id, s.planned_start_date,
                IF(s.status='active' AND s.planned_end_date<=:open AND NOT EXISTS (
                    SELECT 1 FROM order_rooms n WHERE n.previous_segment_id=s.id AND n.status='reserved'
                ), :end, s.planned_end_date) AS occupied_until
            FROM order_rooms s JOIN orders o ON o.id=s.order_id
            WHERE s.room_type_id IN ($ids) AND s.id<>:excluded AND s.planned_start_date<:end
              AND s.status IN ('reserved','active') AND o.status IN ('reserved','checked_in')
            HAVING occupied_until>:start")->queryAll(true, [':open'=>HotelDate::getOpenBusinessDate(),
                ':start'=>$start, ':end'=>$end, ':excluded'=>$excludeSegmentId]);
        $changes = [];
        foreach ($stays as $stay) {
            $id = $stay['room_type_id'];
            $in = max($start, $stay['planned_start_date']);
            $out = $stay['occupied_until'];
            if ($in >= $out) { continue; }
            $changes[$id][$in] = ($changes[$id][$in] ?? 0) + 1;
            $changes[$id][$out] = ($changes[$id][$out] ?? 0) - 1;
        }
        $remaining = [];
        foreach ($typeIds as $id) {
            $byDate = $changes[$id] ?? [];
            ksort($byDate);
            $held = $peak = 0;
            foreach ($byDate as $delta) {
                $held += $delta;
                $peak = max($peak, $held);
            }
            $remaining[$id] = (int)($capacity[$id] ?? 0) - $peak;
        }
        return $remaining;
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
