<?php
/**
 * 实时房态控制器
 */
class HotelRoomStatusController extends HotelBaseController
{
    public function actionIndex($floor = '')
    {
        $staff = $this->requirePerm('room_status.view');
        $this->pageTitle = '实时房态';
        $openDate = HotelDate::getOpenBusinessDate();

        $rooms = Yii::app()->db->createCommand(
            "SELECT r.*,rt.type_name,rt.type_code,COALESCE(s.nightly_rate,rt.base_price) price,
                o.id order_id,o.order_no,o.order_type,o.planned_checkout_date,g.name guest,
                w.repair,w.cleaning,book.next_day,book.arrival,
                COALESCE(e.total,0)-COALESCE(p.net,0) due
             FROM rooms r JOIN room_types rt ON rt.id=r.room_type_id
             LEFT JOIN order_rooms s ON s.room_id=r.id AND s.status='active'
             LEFT JOIN orders o ON o.id=s.order_id
             LEFT JOIN guests g ON g.order_room_id=s.id AND g.is_primary=1 AND g.checkout_at IS NULL
             LEFT JOIN (SELECT room_id,MIN(planned_start_date) next_day,
                MAX(IF(planned_start_date=:d,order_id,NULL)) arrival FROM order_rooms WHERE status='reserved' GROUP BY room_id) book ON book.room_id=r.id
             LEFT JOIN (SELECT room_id,MAX(IF(service_type='maintenance',IF(status='processing',2,1),0)) repair,
                MAX(IF(service_type='cleaning',IF(status='processing',2,1),0)) cleaning FROM service_records
                WHERE status IN ('pending','processing') GROUP BY room_id) w ON w.room_id=r.id
             LEFT JOIN (SELECT order_id,SUM(receivable_amount) total FROM expense_items GROUP BY order_id) e ON e.order_id=o.id
             LEFT JOIN (SELECT order_id,SUM(IF(direction='receipt',amount,-amount)) net FROM payments GROUP BY order_id) p ON p.order_id=o.id
             ORDER BY CAST(r.floor AS UNSIGNED),r.room_no"
        )->queryAll(true, [':d'=>$openDate]);

        $floors = array();
        foreach ($rooms as $r) {
            $fl = $r['floor'] ?: '其他';
            $floors[$fl] = true;
        }
        $selectedFloor = trim((string)$floor);

        $this->render('index', array(
            'staff' => $staff,
            'rooms' => $rooms,
            'floors' => array_keys($floors),
            'selectedFloor' => $selectedFloor,
            'openDate' => $openDate,
            'arrivals'=>HotelAuth::can('stay.write',$staff) ? Yii::app()->db->createCommand("SELECT DISTINCT s.room_type_id,o.id,o.contact_name FROM orders o JOIN order_rooms s ON s.order_id=o.id WHERE o.status='reserved' AND o.planned_checkin_date=:d AND s.room_id IS NULL")->queryAll(true,[':d'=>$openDate]) : [],
        ));
    }

    public function actionInspectRoom()
    {
        $staff = $this->requirePerm('room_status.maintain');
        try {
            RoomStatusService::inspectRoom((int)($this->getRequestPayload()['room_id'] ?? 0),$staff->id);
            $this->renderJsonSuccess(null,'查房通过');
        } catch (Exception $e) { $this->respondException($e); }
    }

    public function actionSetMaintenance()
    {
        $staff = $this->requirePerm('room_status.maintain');
        $p = $this->getRequestPayload();
        $roomId = (int)($p['room_id'] ?? 0);
        $desc = trim($p['description'] ?? '客房工程维修');
        try {
            $room = HotelRoom::model()->findByPk($roomId);
            if (!$room) {
                throw new HotelException('客房不存在', 404);
            }
            if ($room->current_status === HotelRoom::STATUS_OCCUPIED) {
                throw new HotelException('在住房间不可直接置为维修，请先换房或退房', 409);
            }
            $res = RoomStatusService::createService(array(
                'request_key' => $p['request_key'] ?? HotelCodeGenerator::nextCode('RK'),
                'room_id' => $roomId,
                'service_type' => HotelServiceRecord::TYPE_MAINTENANCE,
                'service_scene' => HotelServiceRecord::SCENE_VACANT_ROOM,
                'description' => $desc,
                'priority' => $p['priority'] ?? 'urgent',
            ), $staff->id);
            $this->renderJsonSuccess($res, '已创建维修工单并将房间设为维修中');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }
}
