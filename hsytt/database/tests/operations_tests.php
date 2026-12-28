<?php
// 从独立 F01 初态开始。验证不同岗位先后操作同一房间、同一账单的结果。
require __DIR__.'/bootstrap.php';
function expectOperation($ok,$label) {
    if (!$ok) { fwrite(STDERR,"FAIL $label\n"); exit(1); }
    echo "PASS $label\n";
}
try {
    $db=Yii::app()->db;
    $day=HotelDate::getOpenBusinessDate();
    $code = static fn($id)=>HotelRoom::pmsCode(HotelRoom::model()->findByPk($id));
    expectOperation($code(1)==='VC' && $code(3)==='VD' && $code(5)==='OO' && $code(6)==='OS','room codes cover vacant, dirty, repair and disabled');
    $_SESSION[HotelAuth::SESSION_STAFF_ID]=4;
    RoomStatusService::inspectRoom(1,4);
    expectOperation($code(1)==='VC' && str_contains(HotelRoom::model()->findByPk(1)->pmsLabel,'OK'),'inspection marks a clean room without blocking occupancy');
    $blocked=false;
    try { RoomStatusService::inspectRoom(3,4); } catch (HotelException $e) { $blocked=$e->httpStatus===409; }
    expectOperation($blocked && $code(3)==='VD','inspection cannot bypass cleaning');
    $_SESSION[HotelAuth::SESSION_STAFF_ID]=2;
    $o=ReservationService::createReservation(['planned_checkin_date'=>$day,'planned_checkout_date'=>HotelDate::addDays($day,2),
        'request_key'=>'ops-book','contact_name'=>'林溪','contact_phone'=>'10000011111','room_requests'=>[['room_type_id'=>1,'quantity'=>1]]],'customer',1);
    $sid=$o['segments'][0]['id'];
    $oid=$o['id'];
    expectOperation(!RoomStatusService::customerRooms(1,$oid),'a reservation is not an active stay');
    try { StayService::checkIn($oid,[],null,2,false,[$sid=>1]); }
    catch (HotelException $e) { expectOperation($e->httpStatus===422,'invalid guest rejected'); }
    expectOperation(HotelOrderRoom::model()->findByPk($sid)->room_id===null,'check-in failure releases assignment');
    StayService::checkIn($oid,[$sid=>[['name'=>'林溪','document_no'=>'DEMO-OPS','document_type'=>'other','birth_date'=>'1991-06-14','is_primary'=>1,'note'=>'希望安静']]],
        ['request_key'=>'ops-deposit','amount'=>'500','method'=>'cash'],2,false,[$sid=>1]);
    expectOperation($db->createCommand('SELECT COUNT(*) FROM guest_notes')->queryScalar()==1,'note belongs to verified guest');
    $request=['request_key'=>'ops-complaint','order_id'=>$oid,'room_id'=>1,'order_room_id'=>$sid,
        'service_type'=>HotelServiceRecord::TYPE_COMPLAINT,'service_scene'=>'in_stay','complaint_type'=>'other',
        'requested_customer_id'=>1,'customer_visible'=>1,'description'=>'夜间房间噪声较大'];
    foreach ([['order_room_id'=>null],['requested_customer_id'=>2]] as $invalid) {
        $blocked=false;
        try { RoomStatusService::createService($invalid+$request,null); }
        catch (HotelException $e) { $blocked=in_array($e->httpStatus,[409,422],true); }
        expectOperation($blocked,'customer must own the active room even for a general complaint');
    }
    $complaint=RoomStatusService::createService($request,null);
    expectOperation($complaint['requested_customer_id']==1 && $complaint['order_room_id']==$sid && $complaint['room_id']==1,'complaint linked to current stay');
    expectOperation(!CheckoutService::previewCheckout($oid)['unresolved_services'],'pending feedback can be followed up after departure');
    $_SESSION[HotelAuth::SESSION_STAFF_ID]=4;
    expectOperation($code(1)==='OC' && HotelRoom::model()->findByPk(1)->care_status==='clean','check-in consumes inspection');
    $inStay=['room_id'=>1,'order_room_id'=>$sid,'service_scene'=>'in_stay','description'=>'住中清扫'];
    $work=RoomStatusService::createService($inStay+['service_type'=>'cleaning','request_key'=>'stay-clean'],4);
    expectOperation(count(CheckoutService::previewCheckout($oid)['unresolved_services'])===1,'unfinished cleaning still requires handling');
    RoomStatusService::startService($work['id'],4);
    expectOperation($code(1)==='OD' && !NightAuditService::inspect()['anomalies'],'OD is still occupied while cleaning');
    RoomStatusService::cancelService($work['id'],'暂缓清扫',4);
    expectOperation($code(1)==='OD','cancelling cleaning does not mark room clean');
    $first=RoomStatusService::createService($inStay+['service_type'=>'cleaning','request_key'=>'stay-first'],4);
    $second=RoomStatusService::createService($inStay+['service_type'=>'cleaning','request_key'=>'stay-second'],4);
    RoomStatusService::completeService($first['id'],'已清扫',4);
    expectOperation($code(1)==='OD','second open cleaning job keeps OD');
    RoomStatusService::completeService($second['id'],'已清扫',4);
    expectOperation($code(1)==='OC','final cleaning restores OC');
    $repair=RoomStatusService::createService($inStay+['service_type'=>'maintenance','request_key'=>'stay-repair'],4);
    expectOperation($code(1)==='OC','in-stay maintenance does not take the room out of service');
    RoomStatusService::completeService($repair['id'],'已维修，需要清理',4,true);
    $follow=HotelServiceRecord::model()->find("room_id=1 AND service_type='cleaning' AND status='pending'");
    expectOperation($code(1)==='OD' && $follow && $follow->order_room_id==$sid,'repair follow-up keeps current stay');
    RoomStatusService::completeService($follow->id,'已清扫',4);
    expectOperation($code(1)==='OC','repair follow-up completed');
    $meal=RoomStatusService::createService(['request_key'=>'ops-meal','room_id'=>1,'order_room_id'=>$sid,'service_type'=>'meal','description'=>'晚餐'],4);
    RoomStatusService::completeService($meal['id'],'已送达',4,false,'68');
    RoomStatusService::completeService($meal['id'],'已送达',4,false,'68');
    expectOperation(PaymentService::stageDue($oid)==='68.00','meal posted once; deposit retained');
    $_SESSION[HotelAuth::SESSION_STAFF_ID]=2;
    $payment=['order_id'=>$oid,'request_key'=>'stage-1','purpose'=>'settlement','stage'=>1,'direction'=>'receipt','amount'=>'68','method'=>'cash'];
    PaymentService::recordPayment($payment,2);
    PaymentService::recordPayment($payment,2);
    expectOperation(PaymentService::stageDue($oid)==='0.00' && HotelRoom::model()->findByPk(1)->current_status==='occupied','stage settlement keeps stay');
    $shift=ShiftService::preview(2);
    expectOperation($shift['arrivals']==1 && $shift['receipts']==568,'cashier totals reconcile '.json_encode($shift));
    expectOperation($shift['cash_receipts']==568 && $shift['expected_cash']==568,'cash totals include all receipts since the last handover');
    ShiftService::close(2,'晚班核对待维修事项',$shift['started_at'],'200','767.50');
    $closed=$db->createCommand('SELECT * FROM shift_reports WHERE operator_id=2 ORDER BY id DESC LIMIT 1')->queryRow();
    expectOperation($closed['cash_receipts']==568 && $closed['expected_cash']==768 && $closed['cash_variance']==-0.50,'handover persists register totals and difference');
    expectOperation(ShiftService::preview(2)['receipts']==0,'handover does not double count');
    $_SESSION[HotelAuth::SESSION_STAFF_ID]=4;
    $clean=RoomStatusService::createService(['request_key'=>'ops-clean','room_id'=>5,'service_type'=>'cleaning','service_scene'=>'vacant_room','description'=>'维修后清扫'],4);
    expectOperation($code(5)==='OO','maintenance takes priority over dirty');
    RoomStatusService::completeService(2,'已维修',4);
    expectOperation($code(5)==='VD','repair leaves pending cleaning intact');
    $_SESSION[HotelAuth::SESSION_STAFF_ID]=4;
    RoomStatusService::completeService($clean['id'],'已清扫',4);
    expectOperation($code(5)==='VC','only last completion releases room');
    $job=RoomStatusService::createService(['request_key'=>'vacant-dirty','room_id'=>5,'service_type'=>'cleaning','service_scene'=>'vacant_room','description'=>'地毯待清扫'],4);
    RoomStatusService::cancelService($job['id'],'改期',4);
    expectOperation($code(5)==='VD' && !in_array(5,array_column(RoomAvailabilityService::findAvailableRooms($day,HotelDate::addDays($day,1)),'id')),'cancelled vacant cleaning does not release the room');

    // 客户端按当前有效住宿和净实付金额开放提单，退押金不删除原工单。
    $_SESSION[HotelAuth::SESSION_STAFF_ID]=2;
    $depositId=HotelPayment::model()->find('request_key=:key',[':key'=>'ops-deposit'])->id;
    $refund=['order_id'=>$oid,'direction'=>'refund','purpose'=>'deposit_return','method'=>'cash','remark'=>'测试退押金'];
    PaymentService::recordPayment($refund+['amount'=>'500','original_payment_id'=>$depositId,'request_key'=>'ops-return-deposit'],2);
    expectOperation(isset(RoomStatusService::customerRooms(1,$oid)[$oid][$sid]),'a partial refund with positive balance retains service access');
    $stageId=HotelPayment::model()->find('request_key=:key',[':key'=>'stage-1'])->id;
    PaymentService::recordPayment($refund+['amount'=>'68','original_payment_id'=>$stageId,'request_key'=>'ops-return-stage'],2);
    expectOperation(!RoomStatusService::customerRooms(1,$oid),'full refund closes service access even before checkout');
    $blocked=false;
    try { RoomStatusService::createService(['request_key'=>'ops-after-refund']+$request,null); }
    catch (HotelException $e) { $blocked=$e->httpStatus===409; }
    expectOperation($blocked && HotelServiceRecord::model()->exists('id=:id AND customer_visible=1',[':id'=>$complaint['id']]),'stale form rejected, existing feedback preserved');
} catch(Throwable $e) { fwrite(STDERR,$e->getMessage().' @ '.$e->getLine().PHP_EOL); exit(1); }
