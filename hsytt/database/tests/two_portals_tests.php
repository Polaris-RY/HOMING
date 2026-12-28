<?php
// 先对独立测试库 init_db.php --env=test --reset，再运行本脚本。
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
putenv('HOTEL_ENV=test');
define('ROOT_PATH', dirname(dirname(__DIR__)));
require ROOT_PATH . '/framework/yii.php';
$cfg = require ROOT_PATH . '/admin/config/hotel.php';
$cfg['params']['hotel']['business']['enable_test_fault_injection'] = true;
Yii::createWebApplication($cfg);
if (Yii::app()->db->createCommand('SELECT DATABASE()')->queryScalar() !== 'hotel_management_test') {
    exit("Refused: test database required.\n");
}
$passed = 0;
$failed = 0;
function expect($ok, $label) {
    global $passed, $failed;
    if ($ok) { $passed++; echo "PASS $label\n"; }
    else { $failed++; echo "FAIL $label\n"; }
}
function rejects($fn, $status, $label) {
    try { $fn(); expect(false, $label); }
    catch (HotelException $e) { expect($e->httpStatus === $status, $label . ' [' . $e->httpStatus . ']'); }
}
function booking($key, $start, $end, $type = 1, $quantity = 1) {
    return array('request_key'=>$key, 'contact_name'=>'程知遥','contact_phone'=>'10000001001',
        'planned_checkin_date'=>$start,'planned_checkout_date'=>$end,
        'room_requests'=>array(array('room_type_id'=>$type,'quantity'=>$quantity)));
}
function guests($segmentId, $suffix = '01') {
    $people = ['01'=>['程知遥','1995-01-13'], 'move'=>['乔予安','1990-03-15'],
        'team1'=>['季清和','1986-09-04'], 'team2'=>['许之南','1998-02-28']];
    [$name,$birthday] = $people[$suffix];
    return [$segmentId=>[['name'=>$name,'document_type'=>'other','birth_date'=>$birthday,
        'document_no'=>'TEST-V2-'.$suffix,'phone'=>'10000001001','is_primary'=>1]]];
}
try {
    $db = Yii::app()->db;
    $d = HotelDate::getOpenBusinessDate();
    $d1 = HotelDate::addDays($d,1);
    $d2 = HotelDate::addDays($d,2);
    $_SESSION[HotelAuth::SESSION_STAFF_ID] = 2;
    $avail = RoomTypeInventoryService::available($d,$d2);
    expect($avail[0]['available_count'] === 3, 'Cleaning rooms remain in type inventory');
    expect($avail[1]['available_count'] === 1, 'Maintenance and disabled rooms excluded');
    $payload = booking('v2-main',$d,$d2);
    $res = ReservationService::createReservation($payload,'customer',1);
    $id = $res['id']; $sid = $res['segments'][0]['segment_id'];
    expect($res['segments'][0]['room_id'] === null, 'Online reservation has no physical room');
    expect($res['estimated_receivable_total'] === '600.00', 'Booking estimate is gross, no advance discount');
    expect(ReservationService::createReservation($payload,'customer',1)['id'] == $id, 'Same request is idempotent');
    rejects(function() use ($payload) { ReservationService::createReservation($payload,'customer',2); },409,'Request key cannot cross customer ownership');
    rejects(function() use ($payload) { $payload['remark']='changed'; ReservationService::createReservation($payload,'customer',1); },409,'Same request cannot change payload');
    rejects(function() use ($id) { ReservationService::cancelReservation($id,'cancel','customer',2); },404,'Cannot cancel another customer order');
    $group = booking('v2-group',$d,$d2,1,2);
    $group['order_type']='group'; $group['group_name']='知行建筑考察团';
    $g = ReservationService::createReservation($group,'staff',2);
    expect(count($g['segments'])===2,'Group creates two shared-structure room slots');
    rejects(function() use ($d,$d2) { ReservationService::createReservation(booking('v2-full',$d,$d2),'customer',2); },409,'Room-type inventory cannot oversell');
    ReservationService::cancelReservation($g['id'],'测试释放库存','staff',2);
    expect(RoomTypeInventoryService::available($d,$d2)[0]['available_count']===2,'Cancellation releases all group slots');
    rejects(function() use ($id,$sid) { StayService::checkIn($id,guests($sid),null,2); },409,'Must assign room before check-in');
    rejects(function() use ($id,$sid) { RoomAssignmentService::assign($id,array($sid=>4),2); },422,'Assignment must match booked type');
    rejects(function() use ($id,$sid) { RoomAssignmentService::assign($id,array($sid=>3),2); },409,'Cleaning room cannot be handed out');
    RoomAssignmentService::assign($id,array($sid=>1),2);
    rejects(function() use ($id,$sid) { StayService::checkIn($id,guests($sid),null,2,true); },500,'Check-in injected failure');
    expect(HotelOrder::model()->findByPk($id)->status==='reserved' && HotelGuest::model()->count('order_room_id=:s',array(':s'=>$sid))==0,'Check-in failure rolls back guest, room and order');
    StayService::checkIn($id,guests($sid),array('amount'=>'500','method'=>'cash','request_key'=>'v2-deposit'),2);
    BillingService::addManualExpense(array('request_key'=>'v2-food','order_id'=>$id,'order_room_id'=>$sid,
        'category'=>'food','item_name'=>'晚餐','quantity'=>'1','unit_price'=>'80'),2);
    expect(HotelRoom::model()->findByPk(1)->current_status==='occupied','Physical room becomes occupied');
    $_SESSION[HotelAuth::SESSION_STAFF_ID] = 5;
    rejects(function() use ($d) { NightAuditService::run(5,$d,true); },500,'Night audit injected failure');
    expect($db->createCommand('SELECT COUNT(*) FROM daily_statements')->queryScalar()==0,'Failed audit has no statements');
    expect(HotelExpenseItem::model()->count("category='room'")==0,'Failed audit has no partial room charges');
    $audit = NightAuditService::run(5,$d);
    expect((int)$audit['attempt_count']===2,'Failed audit plus successful retry counts two attempts');
    expect($audit['generated_receivable_total']==='300.00','Night audit posts gross room fee');
    expect(HotelDate::getOpenBusinessDate()===$d1,'Successful audit advances business date');
    expect(NightAuditService::run(5,$d)['id']==$audit['id'],'Completed audit replay is idempotent');
    $statements = DailyStatementService::forCustomer($id,1);
    expect(count($statements)===1 && $statements[0]['receivable_total']==='380.00','Customer daily statement contains room plus food');
    rejects(function() use ($id) { DailyStatementService::forCustomer($id,2); },404,'Daily statement ownership enforced');
    expect($db->createCommand('SELECT COUNT(*) FROM customer_notifications')->queryScalar()==1,'One in-app notification after audit');
    NightAuditService::run(5,$d1);
    $_SESSION[HotelAuth::SESSION_STAFF_ID] = 2;
    $preview = CheckoutService::previewCheckout($id);
    expect($preview['expense_summary']['receivable_total']==='620.00','Checkout: 600 room * 90% + 80 food = 620');
    expect($preview['balance_due']==='120.00','Deposit is net receipt, remaining balance 120');
    rejects(function() use ($id) { CheckoutService::settleCheckout($id,'v2-settle',2); },409,'Unbalanced checkout rejected');
    $account = HotelCustomerAccount::model()->findByPk(1);
    $other = HotelCustomerAccount::model()->findByPk(2);
    expect(DepartureService::summary($account)['points'] === 0, 'Failed settlement gives no points');
    rejects(function() use ($account,$id) { DepartureService::review($account,$id,5,''); },404,'Cannot review before departure');
    expect(HotelExpenseItem::model()->count("category='adjustment'")==0,'Failed checkout rolls back discount');
    PaymentService::recordPayment(array('request_key'=>'v2-balance','order_id'=>$id,'direction'=>'receipt',
        'purpose'=>'settlement','amount'=>'120','method'=>'cash'),2);
    $bill = CheckoutService::settleCheckout($id,'v2-settle',2);
    expect($bill['receivable_total']==='620.00' && $bill['discount_total']==='60.00','Final bill freezes actual membership discount');
    expect(CheckoutService::settleCheckout($id,'v2-settle',2)['id']==$bill['id'],'Checkout replay does not duplicate bill');
    $notes = DepartureService::notifications($account);
    $receipts = array_values(array_filter($notes, function($n) { return $n['kind'] === 'departure'; }));
    expect(count($receipts)===1 && $receipts[0]['points']===620 && DepartureService::summary($account)['points']===620,
        'Only one receipt and one net point award after retry');
    expect((int)$receipts[0]['nights']===2 && str_contains($receipts[0]['rooms'],'301'), 'Card lists actual rooms and distinct nights');
    expect(DepartureService::growth(1999)['remaining']===1 && DepartureService::growth(2000)['title']==='常来'
        && DepartureService::growth(10000)['next']===null, 'Growth badges switch exactly at thresholds');
    $noteId = $receipts[0]['id'];
    rejects(function() use ($other,$noteId) { DepartureService::markRead($other,$noteId); },404,'Receipt belongs to booking customer');
    rejects(function() use ($other,$id) { DepartureService::review($other,$id,5,''); },404,'Other customer cannot review');
    rejects(function() use ($account,$id) { DepartureService::review($account,$id,6,''); },422,'Out of range review rejected');
    $unread = DepartureService::summary($account)['unread'];
    DepartureService::markRead($account,$noteId);
    DepartureService::markRead($account,$noteId);
    expect(DepartureService::summary($account)['unread']===$unread-1,'Reading receipt twice leaves nightly messages unread');
    DepartureService::review($account,$id,4,'愿意再来');
    rejects(function() use ($account,$id) { DepartureService::review($account,$id,5,''); },409,'Only one review per order');
    expect(DepartureService::summary($account)['points']===620,'Reviews do not change points');
    expect(DailyStatementService::forCustomer($id,1)[0]['receivable_total']==='380.00','Final discount does not rewrite historical daily statement');
    expect(HotelRoom::model()->findByPk(1)->current_status==='cleaning','Checkout creates dirty room');
    $task = HotelServiceRecord::model()->find("room_id=1 AND service_scene='checkout_cleaning' AND status='pending'");
    $item = ['request_key'=>'found-umbrella', 'item_name'=>'蓝色折叠伞', 'storage_location'=>'柜台B2', 'service_id'=>$task->id];
    $found = LostItemService::register($item,4);
    expect(LostItemService::register($item,4)===$found && count(LostItemService::pending())===1,'Duplicate registration creates one item');
    expect(LostItemService::unread(1)===1 && LostItemService::unread(2)===0 && !isset(LostItemService::notices(1)[0]['item_name']), 'Only original booking receives private collection reminder');
    rejects(function() use ($found) { LostItemService::markRead($found,2); },404,'Other customers cannot read collection notice');
    rejects(function() use ($found) { LostItemService::advance($found,'return',2); },409,'Contact before return');
    LostItemService::advance($found,'contact',2);
    LostItemService::advance($found,'return',2);
    expect(!LostItemService::pending() && LostItemService::unread(1)===0,'Returned item leaves queue and badge');
    RoomStatusService::completeService($task->id,'验收完成',4);
    expect(HotelRoom::model()->findByPk(1)->current_status==='vacant','Housekeeping completion releases room');
    $report = ReportService::getPeriodReport($d,$d2);
    expect($report['total_revenue']==='620.00','Revenue includes checkout discount adjustment');
    $manager = HotelUser::model()->findByPk(5); $house = HotelUser::model()->findByPk(4);
    expect(HotelAuth::can('night_audit.run',$manager) && !HotelAuth::can('payment.write',$manager),'Manager cannot receive money');
    expect(HotelAuth::can('service.handle',$house) && !HotelAuth::can('billing.write',$house),'Housekeeping cannot alter ledger');
    // 换房、变价续住、当日离店、退款和团队统一结账。
    $start = HotelDate::getOpenBusinessDate();
    $end = HotelDate::addDays($start,1); $extended = HotelDate::addDays($start,2);
    $move = ReservationService::createReservation(booking('v2-move',$start,$end),'staff',2);
    $ms = $move['segments'][0]['segment_id'];
    RoomAssignmentService::assign($move['id'],array($ms=>1),2);
    StayService::checkIn($move['id'],guests($ms,'move'),null,2);
    StayService::extendStay($move['id'],$extended,array($ms=>'350.00'),'变价续住',2);
    expect(HotelOrderRoom::model()->count("order_id=:o AND segment_reason='extension' AND status='reserved'",array(':o'=>$move['id']))==1,'Changed-price extension preserves original rate segment');
    $moved = StayService::changeRoom($move['id'],$ms,4,$start,'升房重算剩余房费',2);
    $newSeg = HotelOrderRoom::model()->findByPk($moved['new_segment_id']);
    expect($newSeg->planned_end_date===$extended,'Move includes future extension interval');
    expect(HotelOrderRoom::model()->count("order_id=:o AND room_id=1 AND status IN ('reserved','active')",array(':o'=>$move['id']))==0,'Move releases old room future extensions');
    expect(HotelGuest::model()->count('order_room_id=:s AND checkout_at IS NULL',array(':s'=>$newSeg->id))==1,'Guests move to new segment');
    $early = CheckoutService::previewCheckout($move['id']);
    expect($early['room_nights']===1,'Early departure counts only the new room night, not the cancelled extension');
    expect($early['expense_summary']['receivable_total']==='400.00','Same-day checkout after move charges one new-room night');
    PaymentService::recordPayment(array('request_key'=>'v2-move-pay','order_id'=>$move['id'],'direction'=>'receipt','purpose'=>'settlement','amount'=>'400','method'=>'cash'),2);
    CheckoutService::settleCheckout($move['id'],'v2-move-settle',2);
    expect(HotelOrder::model()->findByPk($move['id'])->status==='checked_out','Old-room cleaning does not block checkout');
    $tasks = HotelServiceRecord::model()->findAll("status='pending' AND service_type='cleaning'");
    foreach ($tasks as $task) { RoomStatusService::completeService($task->id,'已清洁',4); }
    $teamPayload = booking('v2-team-checkout',$start,$end,1,2);
    $teamPayload['order_type']='group'; $teamPayload['group_name']='山海读书会';
    $team = ReservationService::createReservation($teamPayload,'staff',2);
    $s1=$team['segments'][0]['segment_id']; $s2=$team['segments'][1]['segment_id'];
    rejects(function() use ($team,$s1,$s2) { RoomAssignmentService::assign($team['id'],array($s1=>1,$s2=>1),2); },409,'Group slots cannot share one room');
    expect(HotelOrderRoom::model()->findByPk($s1)->room_id===null,'Failed group assignment rolls back first assignment');
    RoomAssignmentService::assign($team['id'],array($s1=>1,$s2=>2),2);
    StayService::checkIn($team['id'],guests($s1,'team1')+guests($s2,'team2'),null,2);
    $teamPreview = CheckoutService::previewCheckout($team['id']);
    expect($teamPreview['expense_summary']['receivable_total']==='600.00','Group checkout sums two room slots');
    expect($teamPreview['room_nights']===2,'Two rooms for one night count as two billable room nights');
    GuestIdentityService::bindOrderMember($team['id'],1,2);
    expect(CheckoutService::previewCheckout($team['id'])['expense_summary']['receivable_total']==='540.00','Membership can be verified at checkout');
    PaymentService::recordPayment(array('request_key'=>'v2-team-pay','order_id'=>$team['id'],'direction'=>'receipt','purpose'=>'settlement','amount'=>'540','method'=>'cash'),2);
    CheckoutService::settleCheckout($team['id'],'v2-team-settle',2);
    expect(HotelBill::model()->count('order_id=:o',array(':o'=>$team['id']))==1,'Group has one final bill');
    expect(DepartureService::summary($account)['points']===1160,'Verified member earns offline group points once');
    $cancel = ReservationService::createReservation(booking('v2-prepay',$end,$extended),'customer',2);
    $payment = PaymentService::recordPayment(array('request_key'=>'v2-prepay-in','order_id'=>$cancel['id'],'direction'=>'receipt','purpose'=>'prepayment','amount'=>'100','method'=>'cash'),2);
    rejects(function() use ($cancel) { ReservationService::cancelReservation($cancel['id'],'行程取消','customer',2); },409,'Prepaid order must refund before cancellation');
    $refund = array('request_key'=>'v2-prepay-refund','order_id'=>$cancel['id'],'direction'=>'refund','purpose'=>'cancellation_refund','amount'=>'101','method'=>'cash','original_payment_id'=>$payment['id'],'remark'=>'行程取消');
    rejects(function() use ($refund) { PaymentService::recordPayment($refund,2); },422,'Refund cannot exceed original receipt');
    $refund['amount']='100'; PaymentService::recordPayment($refund,2);
    ReservationService::cancelReservation($cancel['id'],'行程取消','customer',2);
    expect(PaymentService::summarizeOrderPayments($cancel['id'])['net_received_total']==='0.00','Cancellation refund balances original prepayment');
    NightAuditService::run(5,$start);
    expect(HotelExpenseItem::model()->count("order_id=:o AND category='room'",array(':o'=>$team['id']))==2,'Audit does not duplicate same-day checkout charges');
    $cleaning = HotelServiceRecord::model()->findAll("status='pending' AND service_type='cleaning'");
    foreach ($cleaning as $task) { RoomStatusService::completeService($task->id,'已清洁',4); }
    $rd=HotelDate::getOpenBusinessDate(); $rd1=HotelDate::addDays($rd,1); $rd2=HotelDate::addDays($rd,2);
    $renew = ReservationService::createReservation(booking('v2-renew',$rd,$rd1),'staff',2);
    $rs = $renew['segments'][0]['segment_id'];
    $birthdayDate = '1995'.substr($rd,4);
    $db->createCommand()->update('guest_profiles', ['room_pref'=>'近电梯、浴室有扶手','birthday'=>$birthdayDate],
        'document_no_hash=:h', [':h'=>HotelCrypto::hashDocument('other','TEST-V2-01')]);
    $db->createCommand()->update('rooms', ['remark'=>'近电梯，有扶手'], 'id=1');
    $welcome = GuestCareService::welcome(['segment_id'=>$rs,'document_type'=>'other','document_no'=>'TEST-V2-01','name'=>'程知遥','birth_date'=>$birthdayDate]);
    expect($welcome['visits']===1 && $welcome['last_room']==='301' && $welcome['rooms'][0]['number']==='301'
        && count($welcome['rooms'][0]['reasons'])===3, 'Known guest history and matching room preferences');
    expect(GuestCareService::birthdayDuring('2000-01-01','2026-12-31','2027-01-02')==='2027-01-01'
        && GuestCareService::birthdayDuring('2000-01-01','2026-12-31','2027-01-01')===null, 'Birthday spans new year and excludes checkout day');
    RoomAssignmentService::assign($renew['id'],array($rs=>1),2);
    $profileBefore = HotelGuestProfile::model()->count();
    StayService::checkIn($renew['id'],guests($rs,'01'),null,2);
    expect(HotelGuestProfile::model()->count()==$profileBefore,'Returning verified guest reuses long-term profile');
    $birthday = GuestCareService::tasks($rd)['birthdays'][0];
    $card = GuestCareService::celebrate($birthday['key'],2);
    expect(GuestCareService::celebrate($birthday['key'],2)['id']==$card['id'], 'Same birthday creates only one task');
    RoomStatusService::completeService($card['id'],'已送达',4);
    expect(!GuestCareService::tasks($rd)['birthdays'], 'Completed birthday leaves reception queue');
    StayService::extendStay($renew['id'],$rd2,array($rs=>'350'),'变价续住',2);
    NightAuditService::run(5,$rd);
    $active = HotelOrderRoom::model()->find("order_id=:o AND status='active'",array(':o'=>$renew['id']));
    expect($active->segment_reason==='extension' && $active->nightly_rate==='350.00','Audit advances due changed-price extension');
    expect(HotelGuest::model()->count('order_room_id=:s AND checkout_at IS NULL',array(':s'=>$active->id))==1,'Extension migrates guest record');
    NightAuditService::run(5,$rd1);
    $renewPreview = CheckoutService::previewCheckout($renew['id']);
    expect($renewPreview['expense_summary']['receivable_total']==='650.00','Two-night changed-price stay totals 300 plus 350');
    PaymentService::recordPayment(array('request_key'=>'v2-renew-pay','order_id'=>$renew['id'],'direction'=>'receipt','purpose'=>'settlement','amount'=>'650','method'=>'cash'),2);
    CheckoutService::settleCheckout($renew['id'],'v2-renew-settle',2);
    expect(HotelExpenseItem::model()->count("order_id=:o AND category='room'",array(':o'=>$renew['id']))==2,'Extension creates exactly two room-night charges');
} catch (Throwable $e) {
    $failed++; echo 'ERROR '.get_class($e).': '.$e->getMessage()."\n".$e->getTraceAsString()."\n";
}
echo "RESULT passed={$passed} failed={$failed}\n";
exit($failed ? 1 : 0);
