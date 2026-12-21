<?php
class RoomAssignmentService
{
    public static function assign($orderId, array $assignments, $operatorId)
    {
        $tx = HotelTransaction::begin();
        try {
            $order = HotelOrder::model()->findByPk((int)$orderId);
            if (!$order || $order->status !== 'reserved') {
                throw new HotelException('仅已预订订单可分房', 409);
            }
            if (!$assignments) { throw new HotelException('请提供分段与房号的对应关系', 422); }
            foreach ($assignments as $segmentId=>$roomId) {
                self::assignOne($order, (int)$segmentId, (int)$roomId);
            }
            OperationLogService::recordSuccess('reservation','assign_rooms','orders',
                $order->id, null, array('assignments'=>$assignments,'operator_id'=>$operatorId));
            $tx->commit();
            return ReservationService::formatOrderSummary($orderId);
        } catch (Exception $e) { $tx->rollback(); throw $e; }
    }

    private static function assignOne(HotelOrder $order, $segmentId, $roomId)
    {
        $seg = HotelOrderRoom::model()->findByPk($segmentId);
        if (!$seg || (int)$seg->order_id !== (int)$order->id || $seg->status !== 'reserved') {
            throw new HotelException('分段不属于本订单或状态不允许分房', 422);
        }
        if ((int)$seg->room_id === $roomId && $roomId > 0) { return; }
        // 不排除整单：同一团队的其他分段也不能占用相同房间。
        $rooms = RoomAvailabilityService::lockAndAssertAvailable(array($roomId),
            $seg->planned_start_date, $seg->planned_end_date);
        $room = $rooms[$roomId];
        if ((int)$room['room_type_id'] !== (int)$seg->room_type_id) {
            throw new HotelException('分配房号必须属于预订房型；升降级请另行调整预订', 422);
        }
        $seg->room_id = $roomId;
        $seg->room_no_snapshot = $room['room_no'];
        $seg->save(false);
    }
}
