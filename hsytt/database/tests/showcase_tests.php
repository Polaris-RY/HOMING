<?php
// 在首次安装的独立演示库上只读核对跨模块数据与演示入口。
if (PHP_SAPI !== 'cli') { exit(1); }
putenv('HOTEL_ENV=demo');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
define('YII_ENABLE_EXCEPTION_HANDLER',false);
define('YII_ENABLE_ERROR_HANDLER',false);
define('ROOT_PATH',dirname(__DIR__,2));
$_SERVER['SCRIPT_NAME']='/hotel.php';
$_SERVER['REQUEST_URI']='/hotel.php';
$_SERVER['REQUEST_METHOD']='GET';
require ROOT_PATH.'/framework/yii.php';
Yii::createWebApplication(require ROOT_PATH.'/admin/config/hotel.php');
$db=Yii::app()->db;
function verifyShowcase($ok,$label) {
    if (!$ok) { fwrite(STDERR,"FAIL $label\n"); exit(1); }
    echo "PASS $label\n";
}
verifyShowcase($db->createCommand('SELECT DATABASE()')->queryScalar()==='hotel_management_demo','isolated demo');
$day=HotelDate::getOpenBusinessDate();
$first=HotelDate::addDays($day,-35);
$report=ReportService::getPeriodReport($first,$day);
$sum='0.00';
foreach ($report['daily'] as $row) {
    $daily='0.00';
    foreach (ReportService::revenueLines($row['business_date']) as $line) {
        $daily=HotelMoney::add($daily,$line['receivable_amount']);
    }
    if ($daily!==$row['total_revenue']) { throw new RuntimeException('Detail mismatch '.$row['business_date']); }
    $sum=HotelMoney::add($sum,$daily);
}
verifyShowcase($sum===$report['total_revenue'] && $sum>0,'daily details reconcile to period revenue');
verifyShowcase(!$db->createCommand("SELECT COUNT(*) FROM bills b WHERE status='settled' AND (b.receivable_total<>b.net_received_total
 OR b.receivable_total<>(SELECT SUM(receivable_amount) FROM expense_items e WHERE e.order_id=b.order_id)
 OR b.net_received_total<>(SELECT SUM(IF(direction='receipt',amount,-amount)) FROM payments p WHERE p.order_id=b.order_id))")->queryScalar(),'every settled bill balances');
verifyShowcase(!$db->createCommand("SELECT COUNT(*) FROM rooms r WHERE (r.current_status='occupied')<>EXISTS(SELECT 1 FROM order_rooms s WHERE s.room_id=r.id AND s.status='active') OR (r.current_status='vacant' AND EXISTS(SELECT 1 FROM service_records w WHERE w.room_id=r.id AND w.status IN ('pending','processing') AND w.service_type IN ('cleaning','maintenance')))")->queryScalar(),'room states agree with stays and tasks');
verifyShowcase(count(ReportService::turnover($first,$day))===2,'cleaning and repair turnaround');
$order=HotelOrder::model()->with('segments')->find('t.request_key=:k',[':k'=>'later-0']);
$welcome=GuestCareService::welcome(['segment_id'=>$order->segments[0]->id,'name'=>'林舟','document_type'=>'other','document_no'=>'ZD-LZ','birth_date'=>'2000'.substr($day,4)]);
verifyShowcase($welcome['visits']>0 && $welcome['rooms'] && PaymentService::summarizeOrderPayments($order->id)['net_received_total']==='500.00','return guest, recommendations and prepaid amount');
$routes=[
    ['front','hotelStay/checkIn',['order_id'=>$order->id],'¥500.00'],
    ['front','hotelRoomStatus/index',[],'西楼'],
    ['front','hotelShift/index',[],'林舟'],
    ['market','hotelProfile/index',['id'=>1],'前台备注'],
    ['manager','hotelNightAudit/index',[],'应到未到'],
    ['manager','hotelReport/index',['detail'=>$day],'营收来源'],
    ['manager','hotelBilling/index',['order_id'=>1],'最终账单'],
    ['house','hotelService/index',[],'洗手台'],
];
foreach ($routes as [$account,$route,$params,$text]) {
    $_SESSION=[HotelAuth::SESSION_STAFF_ID=>HotelUser::model()->find('username=:u',[':u'=>$account])->id];
    $_GET=$params;
    ob_start();
    Yii::app()->runController($route);
    $html=ob_get_clean();
    verifyShowcase(str_contains($html,$text) && !str_contains($html,'Warning:'),"$account $route");
}
