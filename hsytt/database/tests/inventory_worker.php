<?php
require __DIR__ . '/bootstrap.php';
$_SESSION[HotelAuth::SESSION_STAFF_ID] = 2;
try {
    if (($argv[1] ?? '') === 'cancel') {
        ReservationService::cancelReservation((int)$argv[2], '并发测试清理', 'staff', 2);
        exit("cancelled\n");
    }
    $start = HotelDate::addDays(HotelDate::getOpenBusinessDate(),7);
    $result = ReservationService::createReservation(array('request_key'=>$argv[1],
        'contact_name'=>'并发测试','contact_phone'=>'13900019999',
        'planned_checkin_date'=>$start, 'planned_checkout_date'=>HotelDate::addDays($start,1),
        'room_requests'=>array(array('room_type_id'=>2,'quantity'=>1))), 'staff',2);
    echo json_encode(array('status'=>201,'order_id'=>$result['id']));
} catch (HotelException $e) { echo json_encode(array('status'=>$e->httpStatus)); }
