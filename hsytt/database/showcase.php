<?php
// 仅在专用演示库运行。按营业日实际调用预订、入住、房务、结账与夜审服务。
if (PHP_SAPI !== 'cli' || getenv('HOTEL_ENV') !== 'demo') { exit(1); }
define('HOTEL_SHOWCASE', true);
require __DIR__.'/opening.php';

function showcaseRoster($data)
{
    // 演示房态图固定为两栋、五层、每层十二间；额外房型按下方布局分配。
    $data['rooms'] = array_intersect_key($data['rooms'],array_flip(['SOLO','STD','DLX','FAMILY','SUITE']));
    $floors = [2=>['SOLO','ECON','KING'],3=>['STD','BIZTWIN','KING'],4=>['DLX','BIZKING','BIZTWIN'],
        5=>['FAMILY','SUPERKING','BIZKING'],6=>['SUITE','EXEC','SUPERKING']];
    foreach ($floors as $floor=>$codes) {
        for ($i=1;$i<=12;$i++) {
            $number = $floor*100+$i;
            if ($number===301 || $number===401 || array_filter($data['rooms'],fn($rooms)=>isset($rooms[$number]))) { continue; }
            $data['rooms'][$codes[$i%3]][$number] = ['近电梯','临窗，安静','走廊尽头，远离电梯','相邻房，适合同游'][$i%4];
        }
    }
    foreach (['沈','夏','许','方','梁','段','温','顾','周','徐'] as $i=>$surname) {
        foreach (['清越','松言','嘉宁','云舒','子墨','望川'] as $j=>$given) {
            $n = $i*6+$j+1;
            $data['guests'][] = ['guest'.$n,$surname.$given,sprintf('1000002%04d',$n),$n%3 ? 'GT'.(1000+$n) : null,
                ['normal','silver','gold','normal'][$n%4],'DEMO-'.$n,$n%2 ? '低枕':'乳胶枕', $n%2 ? '温水':'绿茶',
                $n%5 ? '清淡':'素食',['临窗','高楼层','远离电梯','近电梯'][$n%4],
                sprintf('%04d-%02d-%02d',1975+$n%26,1+$n%12,1+($n*7)%27)];
        }
    }
    return $data;
}

function demoClock($date,$time,$staff=null,$customer=null)
{
    // SET timestamp 只影响生成器独占的 MySQL 会话，不修改服务器或电脑时钟。
    Yii::app()->db->createCommand('SET SESSION timestamp='.strtotime("$date $time"))->execute();
    $_SESSION = [HotelAuth::SESSION_STAFF_ID=>$staff, HotelAuth::SESSION_CUSTOMER_ID=>$customer];
}

function demoCheckIn($day,$index,$room,$nights,$front,$guest,$person,$note='')
{
    demoClock($day,'14:10',null,$guest->id);
    $summary = ReservationService::createReservation(['request_key'=>"book-$day-$index",'planned_checkin_date'=>$day,
        'planned_checkout_date'=>HotelDate::addDays($day,$nights),'contact_name'=>$guest->display_name,'contact_phone'=>$guest->phone,
        'room_requests'=>[['room_type_id'=>$room->room_type_id,'quantity'=>1]]],'customer',$guest->id);
    $sid = $summary['segments'][0]['id'];
    demoClock($day,'14:25',$front);
    StayService::checkIn($summary['id'],[$sid=>[['name'=>$guest->display_name,'document_type'=>'other','document_no'=>$person[5],
        'phone'=>$guest->phone,'birth_date'=>$person[10],'is_primary'=>1,'note'=>$note]]],['request_key'=>'deposit-'.$sid,'amount'=>$room->roomType->default_deposit,
        'method'=>['cash','transfer','bank_card'][$index%3]],$front,false,[$sid=>$room->id],$index%9===2 ? '知远会务团' : null);
    return $sid;
}

function demoDepart($day,$order,$staff,$keepDirty)
{
    $front = $staff['front'];
    demoClock($day,'10:20',$front);
    $balance = CheckoutService::previewCheckout($order->id)['balance_due'];
    if (HotelMoney::cmp($balance,'0')!==0) {
        $refund = HotelMoney::cmp($balance,'0')<0;
        PaymentService::recordPayment(['request_key'=>'balance-'.$order->id,'order_id'=>$order->id,
            'direction'=>$refund ? 'refund':'receipt','purpose'=>$refund ? 'deposit_return':'settlement',
            'amount'=>ltrim($balance,'-'),'method'=>'transfer','remark'=>'离店差额',
            'original_payment_id'=>$refund ? $order->payments[0]->id : null],$front);
    }
    CheckoutService::settleCheckout($order->id,'settle-'.$order->id,$front);
    $task = HotelServiceRecord::model()->find('order_room_id=:s AND service_scene="checkout_cleaning"',[':s'=>$order->segments[0]->id]);
    if ($order->member_id && $order->id%3===1) {
        demoClock($day,'10:25',null,$order->customer_account_id);
        $reviews = [[5,'第二次入住，还是安排了喜欢的安静房间。'],[4,'房间干净，早餐很准时。'],[3,'走廊有些吵，希望加强隔音。'],[5,'孩子很喜欢房间里的绘本。']];
        [$rating,$text]=$reviews[$order->id%4];
        DepartureService::review(HotelCustomerAccount::model()->findByPk($order->customer_account_id),$order->id,$rating,$text);
    }
    if ($keepDirty===1) { return; }
    $house = $order->id%2 ? $staff['house'] : $staff['house_pm'];
    demoClock($day,'10:'.(24+$order->id%15),$house);
    RoomStatusService::startService($task->id,$house);
    if ($keepDirty===2) { return; }
    demoClock($day,'11:'.(10+$order->id%17),$house);
    RoomStatusService::completeService($task->id,'已清洁并查房',$house);
}

function demoTask($day,$room,$sid,$type,$desc,$staff,$state='completed')
{
    $handler = $staff['house'];
    demoClock($day,'15:05',$staff['house']);
    $task = RoomStatusService::createService(['request_key'=>"task-$day-$room->id-$type",'service_type'=>$type,
        'room_id'=>$room->id,'order_room_id'=>$sid,'service_scene'=>$sid?'in_stay':'vacant_room','description'=>$desc],$staff['house']);
    if ($state==='pending') { return; }
    demoClock($day,'15:12',$handler);
    RoomStatusService::startService($task['id'],$handler);
    if ($state==='processing') { return; }
    demoClock($day,'15:'.(28+$room->id%18),$handler);
    RoomStatusService::completeService($task['id'],'已完成并与住客核实',$handler,false,$type==='meal'?'68.00':'0');
}

function populateShowcase()
{
    $db = Yii::app()->db;
    if ($db->createCommand('SELECT DATABASE()')->queryScalar()!=='hotel_management_demo') { throw new RuntimeException('演示库名称错误'); }
    if (HotelOperationLog::model()->exists("action='showcase_ready'")) { echo "演示已安装，保留全部已有记录。\n"; return; }
    if (HotelOrder::model()->count()) { throw new RuntimeException('检测到已有订单，拒绝叠加演示记录。'); }
    $db->createCommand("SET SESSION time_zone='+08:00'")->execute();
    demoClock(HotelDate::addDays(date('Y-m-d'),-36),'08:00');
    installOpening(true,true);
    $db->createCommand("UPDATE rooms SET building=IF(MOD(room_no,100)<=6,'东楼','西楼')")->execute();
    $staff = array_column($db->createCommand('SELECT username,id FROM users')->queryAll(),'id','username');
    $people = array_column(showcaseRoster(require __DIR__.'/seed/opening.php')['guests'],null,0);
    $guests = HotelCustomerAccount::model()->findAll(['order'=>'id']);
    $rooms = HotelRoom::model()->with('roomType')->findAll(['order'=>'t.room_no']);
    $first = HotelDate::getOpenBusinessDate();
    $last = HotelDate::addDays($first,35);
    foreach (['linzhou','suyue'] as $login) {
        $people[$login][10] = '2000'.substr($last,4);
        $db->createCommand()->update('guest_profiles',['birthday'=>$people[$login][10],'vip_level'=>'vip'],
            'profile_no=:no',[':no'=>'GP-'.strtoupper($login)]);
    }
    for ($d=0;$d<=35;$d++) {
        $day = HotelDate::addDays($first,$d);
        $today = $day===$last;
        $departures = HotelOrder::model()->findAll("status='checked_in' AND planned_checkout_date=:d ORDER BY id",[':d'=>$day]);
        foreach ($departures as $k=>$order) { demoDepart($day,$order,$staff,$today && $k<3 ? 1+$k%2 : 0); }
        $count = $today ? 10 : 5+$d%4;
        for ($j=0;$j<$count;$j++) {
            $n = ($d*10+$j)%60;
            $guest = $today && $j<3 ? $guests[$j+1] : $guests[4+$n];
            if ($d===0 && $j===0) { $guest = $guests[0]; }
            $room = $rooms[($n+12)%60];
            $sid = demoCheckIn($day,$j,$room,1+($d+$j)%3,$staff['front'],$guest,$people[$guest->username],
                $j===0 ? '客人希望下次也安排安静的房间，请回访确认。' : '');
            if ($j===0) { demoTask($day,$room,$sid,'meal','双人简餐，送至房间',$staff); }
            if ($j===1) { demoTask($day,$room,$sid,'maintenance','卫生间洗手台下方漏水，请检查接头',$staff,$today?'processing':'completed'); }
            if ($today && $j===2) { demoTask($day,$room,$sid,'meal','客房晚餐 · 需确认实际餐费',$staff,'pending'); }
            if ($today && $j===3) { demoTask($day,$room,$sid,'cleaning','住中清扫 · 请清洁浴室地面',$staff,'pending'); }
        }
        demoClock($day,'16:00',$staff['front']);
        $shift = ShiftService::preview($staff['front']);
        ShiftService::close($staff['front'],$today ? '林舟今晚抵店，请核验偏好后分房；跟进洗手台漏水维修。':'到店客人已完成登记，晚班请复核夜审清单。',$shift['started_at']);
        if (!$today) {
            demoClock($day,'23:55',$staff['manager']);
            NightAuditService::run($staff['manager'],$day);
        }
    }
    foreach ([22,23] as $i) {
        demoTask($last,$rooms[$i],null,'maintenance','房间空调检修，暂停售卖',$staff,$i===22?'pending':'processing');
    }
    demoTask($last,$rooms[22],null,'cleaning','工程作业后需复查清洁',$staff,'pending');
    RoomStatusService::inspectRoom($rooms[13]->id,$staff['house']); // 302 空净，已查房
    $types = array_column($db->createCommand('SELECT id,type_code FROM room_types')->queryAll(),'id','type_code');
    foreach (['STD','KING','BIZTWIN','DLX','EXEC','FAMILY','ECON','SUPERKING'] as $i=>$type) {
        $guest = $guests[$i===0 ? 0 : 20+$i];
        demoClock($last,'16:15',null,$guest->id);
        $start=HotelDate::addDays($last,$i);
        $o=ReservationService::createReservation(['request_key'=>'later-'.$i,'contact_name'=>$guest->display_name,
            'contact_phone'=>$guest->phone,'planned_checkin_date'=>$start,'planned_checkout_date'=>HotelDate::addDays($start,2),
            'expected_arrival_time'=>'18:30','room_requests'=>[['room_type_id'=>$types[$type],'quantity'=>1]]],'customer',$guest->id);
        if ($i===7) { ReservationService::cancelReservation($o['id'],'行程变更','customer',$guest->id); }
        if ($i===0) {
            demoClock($last,'16:20',$staff['front_pm']);
            PaymentService::recordPayment(['order_id'=>$o['id'],'request_key'=>'prepaid','direction'=>'receipt','purpose'=>'deposit','amount'=>'500','method'=>'transfer','remark'=>'预订押金'],$staff['front_pm']);
        }
    }
    demoClock($last,'16:30',$staff['market']);
    openingInsert(new HotelGuestProfile(),['profile_no'=>'GP-REVIEW','name'=>'林舟','phone'=>$guests[0]->phone,'vip_level'=>'normal','created_by'=>$staff['market']]);
    OperationLogService::recordSuccess('basic','showcase_ready','hotel_business_state',1,null,['date'=>$last]);
    echo "演示营业日 $last · ".HotelRoom::model()->count()." 间客房 · ".HotelOrder::model()->count()." 笔订单\n";
}
try { populateShowcase(); }
catch (Throwable $e) { fwrite(STDERR,$e->getMessage().' @ '.$e->getFile().':'.$e->getLine().PHP_EOL); exit(1); }
