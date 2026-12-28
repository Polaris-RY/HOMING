<?php
/**
 * 预订管理控制器（查房、散客/团队预订、取消）
 */
class HotelReservationController extends HotelBaseController
{
    public function actionIndex($status = '', $q = '', $page = 1)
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
        $q = HotelSearch::keyword($q);
        if ($q !== '') {
            $where[] = HotelSearch::orderCondition();
            $params[':kw'] = HotelSearch::like($q);
        }
        $paging = HotelSearch::page($page);
        $orders = HotelSearch::queryPage(
            "SELECT o.*, m.member_no,
                    (SELECT COALESCE(SUM(p.amount * CASE WHEN p.direction='receipt' THEN 1 ELSE -1 END), 0)
                     FROM payments p WHERE p.order_id = o.id) AS net_received
             FROM orders o
             LEFT JOIN members m ON m.id = o.member_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY o.id DESC", $params, $paging);
        $segments = ReservationService::segmentsByOrder(array_column($orders,'id'));
        foreach ($orders as &$ord) { $ord['segments'] = $segments[$ord['id']] ?? []; }
        unset($ord);

        $roomTypes = HotelRoomType::model()->findAll("status='active' ORDER BY id ASC");
        $members = HotelMember::model()->findAll("status='active' ORDER BY id ASC");

        $this->render('index', array(
            'staff' => $staff,
            'orders' => $orders,
            'paging'=>$paging,
            'roomTypes' => $roomTypes,
            'members' => $members,
            'openDate' => $openDate,
            'statusFilter' => $status,
            'queryText' => $q,
        ));
    }

    public function actionAvailable($checkin = '', $checkout = '', $room_type_id = '')
    {
        $this->requirePerm('reservation.view');
        try {
            $checkin = trim((string)$checkin);
            $checkout = trim((string)$checkout);
            RoomTypeInventoryService::validateDates($checkin, $checkout);
            if ($checkin < HotelDate::getOpenBusinessDate()) {
                throw new HotelException('不能预订已关闭营业日', 422);
            }
            $rooms = RoomAvailabilityService::findAvailableRooms(
                $checkin,
                $checkout,
                $room_type_id !== '' ? (int)$room_type_id : null
            );
            // 未分房的订单也占用房型名额；可选房号数不等同于可预订间数。
            $types = RoomTypeInventoryService::quotes(array_column($rooms,'room_type_id'), $checkin, $checkout);
            $nights = HotelDate::nightsBetween($checkin, $checkout);
            $this->renderJsonSuccess(['nights'=>$nights, 'rooms'=>$rooms, 'room_types'=>$types], '查询成功');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionCreate()
    {
        $this->runStaffAction('reservation.write', static fn($p,$id) =>
            ReservationService::createReservation($p, 'staff', $id), '预订创建成功', 201);
    }

    public function actionCancel()
    {
        $this->runStaffAction('reservation.write', static fn($p,$id) => ReservationService::cancelReservation(
            (int)($p['order_id'] ?? 0), $p['cancel_reason'] ?? '', 'staff', $id
        ), '订单已取消');
    }
}
