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
            "SELECT r.*, rt.type_name, rt.base_price, rt.max_guests,
                    (SELECT o.contact_name FROM order_rooms s INNER JOIN orders o ON o.id=s.order_id
                     WHERE s.room_id=r.id AND s.status='active' LIMIT 1) AS active_guest,
                    (SELECT o.order_no FROM order_rooms s INNER JOIN orders o ON o.id=s.order_id
                     WHERE s.room_id=r.id AND s.status='active' LIMIT 1) AS active_order_no,
                    (SELECT o.id FROM order_rooms s INNER JOIN orders o ON o.id=s.order_id
                     WHERE s.room_id=r.id AND s.status='active' LIMIT 1) AS active_order_id,
                    (SELECT o.contact_name FROM order_rooms s INNER JOIN orders o ON o.id=s.order_id
                     WHERE s.room_id=r.id AND s.status='reserved' AND s.planned_start_date=:d LIMIT 1) AS arriving_today_guest
             FROM rooms r
             INNER JOIN room_types rt ON rt.id = r.room_type_id
             ORDER BY CAST(COALESCE(r.floor, '0') AS UNSIGNED) DESC, r.room_no ASC"
        )->queryAll(true, array(':d' => $openDate));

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
        ));
    }

    public function actionSetMaintenance()
    {
        $staff = $this->requirePerm('room_status.maintain');
        $p = $this->getRequestPayload();
        $roomId = (int)($p['room_id'] ?? 0);
        $desc = trim((string)($p['description'] ?? '客房工程维修'));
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
