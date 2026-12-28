<?php
/**
 * 核心业务集成测试（针对独立测试库 hotel_management_test，先重置 F01 后执行 E2E 与异常场景）
 * 运行前请确认本地 hotel_config.php 数据库账号密码可用:
 *   php hsytt/database/tests/integration_tests.php
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
date_default_timezone_set('Asia/Shanghai');

putenv('HOTEL_ENV=test');

$rootPath = dirname(dirname(__DIR__));
defined('ROOT_PATH') or define('ROOT_PATH', $rootPath);
require_once($rootPath . '/framework/yii.php');

$cfg = require($rootPath . '/admin/config/hotel.php');
$cfg['params']['hotel']['business']['enable_test_fault_injection'] = true;
Yii::createWebApplication($cfg);

$passed = 0;
$failed = 0;
function check($cond, $label) {
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

try {
    Yii::app()->db->setActive(true);
    if (Yii::app()->db->createCommand('SELECT DATABASE()')->queryScalar() !== 'hotel_management_test') {
        throw new RuntimeException('Refused: isolated test database required.');
    }
} catch (Exception $e) {
    fwrite(STDERR, "SKIP: Unable to connect to test database: " . $e->getMessage() . "\n");
    exit(2);
}

// 1. E2E-01: 九折会员 M001 预订 301 [D, D+2) -> 入住押金 500 -> 餐费 80 -> D/D+1 夜审 -> 退房补 120 -> 清扫
$frontA = HotelUser::model()->find("username='test_front_a'");
$house = HotelUser::model()->find("username='test_house'");
$mgr = HotelUser::model()->find("username='test_manager'");
$r301 = HotelRoom::model()->find("room_no='301'");
$r303 = HotelRoom::model()->find("room_no='303'");
$r401 = HotelRoom::model()->find("room_no='401'");
$r402 = HotelRoom::model()->find("room_no='402'");
$m001 = HotelMember::model()->find("member_no='M001'");

$_SESSION[HotelAuth::SESSION_STAFF_ID] = (int)$frontA->id;
$booking = array(
    'request_key' => 'e2e1-res-1',
    'order_type' => 'individual',
    'contact_name' => $m001->name,
    'contact_phone' => $m001->phone,
    'member_id' => $m001->id,
    'planned_checkin_date' => '2027-01-10',
    'planned_checkout_date' => '2027-01-12',
    'room_ids' => array($r301->id),
);
$res1 = ReservationService::createReservation($booking, 'staff', $frontA->id);
check($res1['estimated_receivable_total'] === '600.00', 'E2E-01 estimated gross 600.00');

// 重复幂等提交
$res1Dup = ReservationService::createReservation($booking, 'staff', $frontA->id);
check($res1Dup['id'] === $res1['id'], 'E2E-01 idempotent reservation');

// 入住 + 押金 500
$segId = $res1['segments'][0]['segment_id'];
$invalidGuest = ['name'=>'周亦舒', 'document_type'=>'id_card', 'document_no'=>'BAD-ID', 'is_primary'=>0];
$primary = ['name'=>$m001->name,'document_type'=>'other','document_no'=>'DEMO-HOMING-01',
    'birth_date'=>'1995-01-13','phone'=>$m001->phone,'is_primary'=>1];
try {
    GuestCareService::welcome(['segment_id'=>$segId] + $invalidGuest);
    check(false, 'Invalid ID must not return guest history');
} catch (HotelException $e) {
    check($e->httpStatus === 422 && isset($e->fieldErrors['document_no']), 'Reject invalid ID before profile lookup');
}
try {
    StayService::checkIn($res1['id'], [$segId=>[
        $primary,
        $invalidGuest,
    ]], ['amount'=>'500.00', 'method'=>'cash', 'request_key'=>'invalid-guest-deposit'], $frontA->id);
    check(false, 'Invalid companion ID must prevent check-in');
} catch (HotelException $e) {
    check($e->httpStatus === 422 && !str_contains($e->getMessage(), $invalidGuest['document_no']), 'Reject invalid companion without echoing ID');
    check(HotelOrder::model()->findByPk($res1['id'])->status === 'reserved'
        && HotelRoom::model()->findByPk($r301->id)->current_status === 'vacant'
        && !HotelGuest::model()->exists('order_room_id=:sid', [':sid'=>$segId])
        && !HotelPayment::model()->exists('order_id=:oid', [':oid'=>$res1['id']]), 'Invalid companion leaves room, order and payment untouched');
}
$minor = ['name'=>'周亦舒','document_type'=>'passport','document_no'=>'PX18204','birth_date'=>'2009-01-11','is_primary'=>0];
try {
    StayService::checkIn($res1['id'], [$segId=>[$primary,$minor]], ['amount'=>'500','method'=>'cash','request_key'=>'invalid-age'], $frontA->id);
    check(false,'A minor in a second row must block the whole check-in');
} catch (HotelException $e) {
    check($e->httpStatus===422 && isset($e->fieldErrors['birth_date']), 'One day under 18 is rejected');
    check(HotelOrder::model()->findByPk($res1['id'])->status==='reserved'
        && !HotelGuest::model()->exists('order_room_id=:id',[':id'=>$segId])
        && !HotelPayment::model()->exists('order_id=:id',[':id'=>$res1['id']]),'Age rejection leaves no guests or deposit');
}
StayService::checkIn($res1['id'], [$segId=>[$primary]],
    ['amount'=>'500.00','method'=>'cash','request_key'=>'e2e1-dep-1'], $frontA->id);
check(HotelRoom::model()->findByPk($r301->id)->current_status === 'occupied', 'E2E-01 301 occupied');

// 餐饮 80
BillingService::addManualExpense(array(
    'request_key' => 'e2e1-food-1',
    'order_id' => $res1['id'],
    'order_room_id' => $segId,
    'category' => 'food',
    'item_name' => '房内送餐',
    'quantity' => '1',
    'unit_price' => '80.00',
), $frontA->id);

// D & D+1 夜审
$_SESSION[HotelAuth::SESSION_STAFF_ID] = (int)$mgr->id;
$na1 = NightAuditService::run($mgr->id, '2027-01-10');
$na2 = NightAuditService::run($mgr->id, '2027-01-11');
check($na1['generated_receivable_total'] === '300.00', 'E2E-01 D gross night audit 300.00');
check($na2['generated_receivable_total'] === '300.00', 'E2E-01 D+1 gross night audit 300.00');

// 退房预览 & 补收 120 & 结账
$_SESSION[HotelAuth::SESSION_STAFF_ID] = (int)$frontA->id;
$prev = CheckoutService::previewCheckout($res1['id']);
check($prev['room_nights']===2, 'Two audited nights count once each; meals are excluded');
check($prev['expense_summary']['receivable_total'] === '620.00', 'E2E-01 checkout receivable 620.00');
check($prev['balance_due'] === '120.00', 'E2E-01 balance due 120.00');

PaymentService::recordPayment(array(
    'request_key' => 'e2e1-settle-pay-1',
    'order_id' => $res1['id'],
    'direction' => 'receipt',
    'purpose' => 'settlement',
    'amount' => '120.00',
    'method' => 'bank_card',
), $frontA->id);

$bill = CheckoutService::settleCheckout($res1['id'], 'e2e1-settle-1', $frontA->id);
check($bill['status'] === 'settled' && $bill['net_received_total'] === '620.00', 'E2E-01 settled 620.00');
check(HotelRoom::model()->findByPk($r301->id)->current_status === 'cleaning', 'E2E-01 301 cleaning');

// 连住两晚只计一次预订；从早已结清的流水、账单和房号都能找回同一订单。
$typeSales = ReportService::roomTypeSales('2027-01-10','2027-01-12');
check(count($typeSales)===1 && (int)$typeSales[0]['orders']===1 && (int)$typeSales[0]['rooms']===1,'One booking across two charged nights');
check(ReportService::roomTypeSales('2027-01-11','2027-01-12')===[], 'Arrival ranking excludes carry-over stays');
$posted = ReportService::postedRoomSales('2027-01-10','2027-01-12');
check(count($posted)===1 && (int)$posted[0]['room_nights']===2, 'Posted room nights counted separately');
$paymentNo = HotelPayment::model()->find('order_id=:o',[':o'=>$res1['id']])->payment_no;
foreach ([$bill['bill_no'],$paymentNo,'301'] as $keyword) {
    $matches = ReportService::searchGuestHistory($keyword,'','',['status'=>'settled']);
    check(count($matches)===1 && $matches[0]['order_id']==$res1['id'] && $matches[0]['settled_at']
        && !str_contains($matches[0]['guests_masked'],'DEMO-HOMING-01'), 'Find settled order without exposing document');
}
check(ReportService::searchGuestHistory('%')===[], 'Literal keyword is not a wildcard');

// 客房部完成清扫恢复空净
$_SESSION[HotelAuth::SESSION_STAFF_ID] = (int)$house->id;
$cleanSrv = HotelServiceRecord::model()->find("room_id=:rid AND service_scene='checkout_cleaning' AND status='pending'", array(':rid' => $r301->id));
check($cleanSrv !== null, 'E2E-01 checkout cleaning task created');
RoomStatusService::completeService($cleanSrv->id, '已清扫验收', $house->id);
check(HotelRoom::model()->findByPk($r301->id)->current_status === 'vacant', 'E2E-01 301 vacant after cleaning');

// 2. TC-SERV-04: 402 有未完成维修单时禁止恢复空闲
$srv402 = HotelServiceRecord::model()->find("service_no='SRV-F01-402'");
check($srv402 !== null && $srv402->status==='pending' && HotelRoom::pmsCode($r402)==='OO', '402 remains unavailable during maintenance');

// 相邻订单在同一天交接；跨整个区间查房，按同时占用峰值计算，而不是把订单数相加。
$first = '2027-02-01'; $middle = '2027-02-03'; $last = '2027-02-05';
$adjacent = [];
foreach ([[$first,$middle],[$middle,$last]] as [$start,$end]) {
    $adjacent[] = ReservationService::createReservation([
        'request_key'=>'adjacent-'.$start, 'planned_checkin_date'=>$start, 'planned_checkout_date'=>$end,
    ] + $booking, 'staff', $frontA->id);
}
$type = (int)$r301->room_type_id;
$quotes = RoomTypeInventoryService::quotes([$type,$type,$r401->room_type_id],$first,$last);
check(count($quotes)===2 && $quotes[$type]['available_count']===2, 'Same-day handover does not double count room inventory');
check(RoomTypeInventoryService::minimumAvailable($type,$first,$middle,$adjacent[0]['segments'][0]['id'])===3,
    'Extension check excludes only the specified segment');
check(RoomTypeInventoryService::minimumAvailable($type,$last,HotelDate::addDays($last,1))===3, 'Checkout date is available again');
foreach ($adjacent as $reservation) { ReservationService::cancelReservation($reservation['id'],'释放测试房间','staff',$frontA->id); }

echo "Integration tests finished: passed={$passed}, failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
