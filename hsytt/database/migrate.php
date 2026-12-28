<?php
// 可重复执行的非破坏升级；初始化与 CLI 共用。
function migrateHotelV2(PDO $pdo, $initialDate)
{
    $pdo->exec(file_get_contents(__DIR__ . '/schema/003_two_portals.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/schema/004_departure_feedback.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/schema/005_lost_items.sql'));
    migrateHotelOperations($pdo);
    $pdo->exec(file_get_contents(__DIR__ . '/schema/007_guest_complaints.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/schema/008_rate_rules.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/schema/009_rate_policy.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/schema/010_profile_reviews.sql'));
    $pdo->exec("INSERT IGNORE INTO stay_rate_policies(id,checkin_time,checkout_time,late_grace_time,late_charge_mode,service_fee_rate) VALUES(1,'14:00:00','12:00:00','18:00:00','next_night',0.0000)");
    $pdo->exec("UPDATE users SET role='housekeeping' WHERE role='maintenance'");
    migrateRoomCare($pdo);
    $rateCount=(int)$pdo->query('SELECT COUNT(*) FROM room_rate_rules')->fetchColumn();
    if($rateCount===0 && $pdo->query('SELECT DATABASE()')->fetchColumn() !== 'hotel_management_test'){
        $admin=$pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1")->fetchColumn();
        $from=$pdo->query("SELECT open_business_date FROM hotel_business_state WHERE id=1")->fetchColumn() ?: $initialDate;
        $types=$pdo->query("SELECT id,base_price FROM room_types WHERE status='active'")->fetchAll(PDO::FETCH_ASSOC);
        $insert=$pdo->prepare('INSERT INTO room_rate_rules(room_type_id,day_of_week,season_code,rate,effective_from,updated_by) VALUES(?,?,?,?,?,?)');
        foreach($types as $type)for($day=1;$day<=7;$day++){
            $rate=number_format((float)$type['base_price']*($day>=6?1.15:1),2,'.','');
            $insert->execute([$type['id'],$day,'normal',$rate,$from,$admin]);
        }
    }
    $pdo->exec('ALTER TABLE order_rooms MODIFY room_id BIGINT UNSIGNED NULL,
        MODIFY room_no_snapshot VARCHAR(20) NULL');
    $columns = $pdo->query('SHOW COLUMNS FROM orders')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('request_fingerprint', $columns, true)) {
        $pdo->exec('ALTER TABLE orders ADD request_fingerprint CHAR(64) NULL');
    }
    $fkExists = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'
        AND CONSTRAINT_NAME = 'fk_orders_butler' AND CONSTRAINT_TYPE = 'FOREIGN KEY'")->fetchColumn();
    if ($fkExists > 0) {
        $pdo->exec('ALTER TABLE orders DROP FOREIGN KEY fk_orders_butler');
    }
    $idxExists = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'
        AND INDEX_NAME = 'idx_orders_butler'")->fetchColumn();
    if ($idxExists > 0) {
        $pdo->exec('ALTER TABLE orders DROP INDEX idx_orders_butler');
    }
    if (in_array('butler_id', $columns, true)) {
        $pdo->exec('ALTER TABLE orders DROP COLUMN butler_id');
    }
    $pdo->exec("ALTER TABLE service_records MODIFY service_type VARCHAR(20) NOT NULL COMMENT 'cleaning, maintenance, meal, celebration'");
    $stmt = $pdo->prepare('INSERT IGNORE INTO hotel_business_state(id,open_business_date)
        SELECT 1, COALESCE(DATE_ADD(MAX(business_date), INTERVAL 1 DAY), ?)
        FROM night_audits WHERE status="completed"');
    $stmt->execute(array($initialDate));
}

function migrateRoomCare(PDO $pdo)
{
    if (!$pdo->query("SHOW COLUMNS FROM rooms LIKE 'care_status'")->fetchColumn()) {
        $pdo->exec("ALTER TABLE rooms ADD care_status ENUM('clean','dirty','inspected') NOT NULL DEFAULT 'clean'");
    }
    // 旧库只在空房主状态、未完清扫单中记录待清洁；重复升级不可清掉人工确认的状态。
    $pdo->exec("UPDATE rooms r SET care_status='dirty' WHERE r.care_status<>'dirty' AND
        (r.current_status='cleaning' OR EXISTS (SELECT 1 FROM service_records w WHERE w.room_id=r.id
            AND w.service_type='cleaning' AND w.status IN ('pending','processing')))");
}

function migrateHotelOperations(PDO $pdo)
{
    $pdo->exec(file_get_contents(__DIR__ . '/schema/006_operations.sql'));
    $cols=$pdo->query("SHOW COLUMNS FROM shift_reports")->fetchAll(PDO::FETCH_COLUMN);
    foreach(['opening_float DECIMAL(14,2) NOT NULL DEFAULT 0','cash_receipts DECIMAL(14,2) NOT NULL DEFAULT 0','cash_refunds DECIMAL(14,2) NOT NULL DEFAULT 0','expected_cash DECIMAL(14,2) NOT NULL DEFAULT 0','counted_cash DECIMAL(14,2) NULL','cash_variance DECIMAL(14,2) NULL'] as $definition){
        $name=explode(' ',$definition)[0];
        if(!in_array($name,$cols,true))$pdo->exec('ALTER TABLE shift_reports ADD '.$definition);
    }
    if (!$pdo->query("SHOW COLUMNS FROM rooms LIKE 'building'")->fetchColumn()) {
        $pdo->exec("ALTER TABLE rooms ADD building VARCHAR(24) NOT NULL DEFAULT '主楼'");
    }
}

function syncExtendedRoomCatalog(PDO $pdo)
{
    $admin = $pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1")->fetchColumn();
    if (!$admin) { return; }
    $types = [
        ['ECON','栖风特惠房','一张 1.5 米双人床',2,'168.00','200.00','内院小窗，适合轻装短住。'],
        ['KING','清和标准大床房','一张 1.8 米大床',2,'288.00','400.00','浅木床头与阅读灯，窗外是庭院。'],
        ['BIZKING','松庭商务大床房','一张 1.8 米大床',2,'368.00','500.00','独立办公桌、可调台灯与临窗休息区。'],
        ['BIZTWIN','知远商务双床房','两张 1.35 米单人床',2,'388.00','500.00','宽敞双床与会客区，适合同事出差。'],
        ['SUPERKING','揽月超大床房','一张 2.2 米超大床',2,'468.00','800.00','落地窗与双人休闲沙发。'],
        ['EXEC','听澜行政套房','一张 2 米大床',2,'688.00','1000.00','卧室与起居厅分隔，带独立茶席。'],
    ];
    foreach ($types as $row) {
        $exists = $pdo->prepare('SELECT id FROM room_types WHERE type_code=?'); $exists->execute([$row[0]]); $typeId=$exists->fetchColumn();
        if (!$typeId) {
            $stmt=$pdo->prepare('INSERT INTO room_types(type_code,type_name,bed_description,max_guests,base_price,default_deposit,description,status,updated_by) VALUES(?,?,?,?,?,?,?,"active",?)');
            $stmt->execute([$row[0],$row[1],$row[2],$row[3],$row[4],$row[5],$row[6],$admin]); $typeId=$pdo->lastInsertId();
        }
        $roomRanges=['ECON'=>[701,703],'KING'=>[704,706],'BIZKING'=>[411,413],'BIZTWIN'=>[414,416],'SUPERKING'=>[511,513],'EXEC'=>[611,613]];
        for ($number=$roomRanges[$row[0]][0];$number<=$roomRanges[$row[0]][1];$number++) {
            $check=$pdo->prepare('SELECT id FROM rooms WHERE room_no=?');$check->execute([(string)$number]);
            if (!$check->fetchColumn()) {
                $pdo->prepare('INSERT INTO rooms(room_no,room_type_id,floor,current_status,is_enabled,remark,updated_by,building) VALUES(?,?,?,"vacant",1,?,?,?)')
                    ->execute([(string)$number,$typeId,(string)substr((string)$number,0,-2),'房型扩充 · 近窗或安静房可由前台安排',$admin,((int)$number%2?'东楼':'西楼')]);
            }
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (PHP_SAPI !== 'cli') { exit('CLI only'); }
    $cfg = require dirname(__DIR__) . '/include/hotel_runtime_config.php';
    $db = $cfg['db'];
    $name = $cfg['env'] === 'test' ? $db['test_name'] : $db['name'];
    if (!in_array($name, array('hotel_management','hotel_management_test','hotel_management_demo'), true)) {
        exit("Refused: unexpected database name.\n");
    }
    $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$name};charset=utf8mb4",
        $db['username'], $db['password'], array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION));
    if (in_array('--profile-reviews-only',$argv,true)) {
        $pdo->exec(file_get_contents(__DIR__ . '/schema/010_profile_reviews.sql'));
        echo "Profile reviews ready: $name\n";
        exit;
    }
    if (in_array('--room-care-only',$argv,true)) {
        migrateRoomCare($pdo);
        echo "Room care ready: $name\n";
        exit;
    }
    if (in_array('--operations-only',$argv,true)) {
        migrateHotelOperations($pdo);
        echo "Operations schema ready: $name\n";
        exit;
    }
    migrateHotelV2($pdo, $cfg['business']['initial_business_date']);
    if ($cfg['env']==='dev' && $name==='hotel_management' && in_array('--extend-catalog',$argv,true)) {
        syncExtendedRoomCatalog($pdo);
    }
    echo "Hotel v2 migration complete (existing rows preserved).\n";
}
