<?php
/**
 * 客房可用性与并发锁定服务
 */
class RoomAvailabilityService
{
    /**
     * 查询指定半开区间 [startDate, endDate) 内可用的客房列表
     */
    public static function findAvailableRooms($startDate, $endDate, $roomTypeId = null, $excludeOrderId = null)
    {
        self::assertDateRange($startDate, $endDate);
        $params = array(':s' => $startDate, ':e' => $endDate, ':open'=>HotelDate::getOpenBusinessDate());
        $sql = "SELECT r.*, rt.type_code, rt.type_name, rt.bed_description, rt.max_guests, rt.base_price, rt.default_deposit
                FROM rooms r
                INNER JOIN room_types rt ON rt.id = r.room_type_id
                WHERE r.is_enabled = 1
                  AND rt.status = 'active'
                  AND r.current_status NOT IN ('cleaning', 'maintenance')";
        if ($roomTypeId !== null && (int)$roomTypeId > 0) {
            $sql .= " AND r.room_type_id = :rtId";
            $params[':rtId'] = (int)$roomTypeId;
        }
        $excludeClause = $excludeOrderId ? " AND seg.order_id <> :exOrderId" : "";
        if ($excludeOrderId) {
            $params[':exOrderId'] = (int)$excludeOrderId;
        }
        $sql .= " AND NOT EXISTS (
                    SELECT 1 FROM order_rooms seg
                    WHERE seg.room_id = r.id
                      AND seg.status IN ('reserved', 'active')
                      {$excludeClause}
                      AND (
                        (seg.planned_start_date < :e AND seg.planned_end_date > :s)
                        OR (seg.status = 'active' AND seg.planned_end_date <= :open)
                      )
                  )
                  ORDER BY r.floor ASC, r.room_no ASC";
        return Yii::app()->db->createCommand($sql)->queryAll(true, $params);
    }

    /**
     * 在事务中按 room_id 升序加排他锁并复核区间可用性
     */
    public static function lockAndAssertAvailable(array $roomIds, $startDate, $endDate, $excludeOrderId = null, $requireVacantNow = false)
    {
        self::assertDateRange($startDate, $endDate);
        $ids = self::normalizeRoomIds($roomIds);
        $rooms = self::lockRoomsAscending($ids);
        foreach ($rooms as $room) {
            self::assertSingleRoomAvailable($room, $startDate, $endDate, $excludeOrderId, $requireVacantNow);
        }
        return $rooms;
    }

    /**
     * 按 ID 升序锁定 rooms 行（防止并发死锁）
     */
    public static function lockRoomsAscending(array $roomIds)
    {
        $ids = self::normalizeRoomIds($roomIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT * FROM rooms WHERE id IN ({$placeholders}) ORDER BY id ASC FOR UPDATE";
        $rows = Yii::app()->db->createCommand($sql)->queryAll(true, $ids);
        if (count($rows) !== count($ids)) {
            throw new HotelException('所选客房不存在', 404, array('room_ids' => '包含无效房号'));
        }
        $byId = array();
        foreach ($rows as $row) {
            $byId[(int)$row['id']] = $row;
        }
        return $byId;
    }

    private static function assertSingleRoomAvailable($room, $startDate, $endDate, $excludeOrderId, $requireVacantNow)
    {
        if ((int)$room['is_enabled'] !== 1) {
            throw new HotelException("房间 {$room['room_no']} 已停用", 409);
        }
        $rt = HotelRoomType::model()->findByPk((int)$room['room_type_id']);
        if (!$rt || $rt->status !== HotelRoomType::STATUS_ACTIVE) {
            throw new HotelException("房间 {$room['room_no']} 所属房型已停用", 409);
        }
        if (in_array($room['current_status'], array(HotelRoom::STATUS_CLEANING, HotelRoom::STATUS_MAINTENANCE), true)) {
            throw new HotelException("房间 {$room['room_no']} 当前处于清扫或维修中，不可预订/使用", 409);
        }
        if ($requireVacantNow && $room['current_status'] !== HotelRoom::STATUS_VACANT) {
            throw new HotelException("房间 {$room['room_no']} 当前非空闲状态", 409);
        }
        if (self::hasSegmentConflict((int)$room['id'], $startDate, $endDate, $excludeOrderId)) {
            throw new HotelException("房间 {$room['room_no']} 在所选日期存在预订或在住冲突", 409, array('room_ids' => "房间 {$room['room_no']} 日期冲突"));
        }
    }

    public static function hasSegmentConflict($roomId, $startDate, $endDate, $excludeOrderId = null)
    {
        $params = array(':rid' => (int)$roomId, ':s' => $startDate, ':e' => $endDate, ':open'=>HotelDate::getOpenBusinessDate());
        $exSql = '';
        if ($excludeOrderId !== null) {
            $exSql = ' AND order_id <> :exOrderId';
            $params[':exOrderId'] = (int)$excludeOrderId;
        }
        $sql = "SELECT id FROM order_rooms
                WHERE room_id = :rid
                  AND status IN ('reserved', 'active')
                  {$exSql}
                  AND (
                    (planned_start_date < :e AND planned_end_date > :s)
                    OR (status = 'active' AND planned_end_date <= :open)
                  )
                LIMIT 1 FOR UPDATE";
        $hit = Yii::app()->db->createCommand($sql)->queryScalar($params);
        return !empty($hit);
    }

    private static function normalizeRoomIds(array $roomIds)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $roomIds), function ($v) {
            return $v > 0;
        })));
        if (empty($ids)) {
            throw new HotelException('请至少选择一间客房', 422, array('room_ids' => '请选择客房'));
        }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private static function assertDateRange($startDate, $endDate)
    {
        $errors = array();
        if (!HotelDate::isValidDate($startDate)) {
            $errors['planned_checkin_date'] = '入住日期格式非法';
        }
        if (!HotelDate::isValidDate($endDate)) {
            $errors['planned_checkout_date'] = '离店日期格式非法';
        }
        if (empty($errors) && $startDate >= $endDate) {
            $errors['planned_checkout_date'] = '离店日期必须晚于入住日期';
        }
        if (!empty($errors)) {
            throw new HotelException(reset($errors), 422, $errors);
        }
    }
}
