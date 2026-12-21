<?php
/**
 * 预订管理控制器（查房、散客/团队预订、取消）
 */
class HotelReservationController extends HotelBaseController
{
    public function actionIndex($status = '', $q = '')
    {
        $staff = $this->requirePerm('reservation.view');
        $this->pageTitle = '预订管理';
        $openDate = HotelDate::getOpenBusinessDate();

        $where = array('1=1');
        $params = array();
        if ($status === 'today') {
            $where[] = "o.planned_checkin_date = :d AND o.status = 'reserved'";
            $params[':d'] = $openDate;
        } elseif ($status !== '') {
            $where[] = 'o.status = :st';
            $params[':st'] = $status;
        }
        if (trim((string)$q) !== '') {
            $where[] = '(o.order_no LIKE :q OR o.contact_name LIKE :q OR o.contact_phone LIKE :q OR o.group_name LIKE :q)';
            $params[':q'] = '%' . trim((string)$q) . '%';
        }
        $orders = Yii::app()->db->createCommand(
            "SELECT o.*, m.member_no, u.real_name AS butler_name,
                    (SELECT COALESCE(SUM(p.amount * CASE WHEN p.direction='receipt' THEN 1 ELSE -1 END), 0)
                     FROM payments p WHERE p.order_id = o.id) AS net_received
             FROM orders o
             LEFT JOIN members m ON m.id = o.member_id
             LEFT JOIN users u ON u.id = o.butler_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY o.id DESC LIMIT 100"
        )->queryAll(true, $params);

        foreach ($orders as &$ord) {
            $ord['segments'] = Yii::app()->db->createCommand(
                "SELECT * FROM order_rooms WHERE order_id=:oid ORDER BY id ASC"
            )->queryAll(true, array(':oid' => $ord['id']));
        }
        unset($ord);

        $roomTypes = HotelRoomType::model()->findAll("status='active' ORDER BY id ASC");
        $members = HotelMember::model()->findAll("status='active' ORDER BY id ASC");
        $butlers = HotelUser::model()->findAll("status='active' ORDER BY id ASC");

        $this->render('index', array(
            'staff' => $staff,
            'orders' => $orders,
            'roomTypes' => $roomTypes,
            'members' => $members,
            'butlers' => $butlers,
            'openDate' => $openDate,
            'statusFilter' => $status,
            'queryText' => $q,
        ));
    }

    public function actionAvailable($checkin = '', $checkout = '', $room_type_id = '')
    {
        $this->requirePerm('reservation.view');
        try {
            $rooms = RoomAvailabilityService::findAvailableRooms(
                trim((string)$checkin),
                trim((string)$checkout),
                $room_type_id !== '' ? (int)$room_type_id : null
            );
            $nights = HotelDate::nightsBetween($checkin, $checkout);
            $this->renderJsonSuccess(array('nights' => $nights, 'rooms' => $rooms), '查询成功');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionCreate()
    {
        $staff = $this->requirePerm('reservation.write');
        $p = $this->getRequestPayload();
        try {
            $res = ReservationService::createReservation($p, 'staff', $staff->id);
            $this->renderJsonSuccess($res, '预订创建成功', 201);
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionCancel()
    {
        $staff = $this->requirePerm('reservation.write');
        $p = $this->getRequestPayload();
        try {
            $res = ReservationService::cancelReservation(
                (int)($p['order_id'] ?? 0),
                $p['cancel_reason'] ?? '',
                'staff',
                $staff->id
            );
            $this->renderJsonSuccess($res, '订单已取消');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }
}
