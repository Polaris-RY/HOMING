<?php
// 可重复执行的非破坏升级；初始化与 CLI 共用。
function migrateHotelV2(PDO $pdo, $initialDate)
{
    $pdo->exec(file_get_contents(__DIR__ . '/schema/003_two_portals.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/schema/004_departure_feedback.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/schema/005_lost_items.sql'));
    $pdo->exec('ALTER TABLE order_rooms MODIFY room_id BIGINT UNSIGNED NULL,
        MODIFY room_no_snapshot VARCHAR(20) NULL');
    $columns = $pdo->query('SHOW COLUMNS FROM orders')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('request_fingerprint', $columns, true)) {
        $pdo->exec('ALTER TABLE orders ADD request_fingerprint CHAR(64) NULL');
    }
    $stmt = $pdo->prepare('INSERT IGNORE INTO hotel_business_state(id,open_business_date)
        SELECT 1, COALESCE(DATE_ADD(MAX(business_date), INTERVAL 1 DAY), ?)
        FROM night_audits WHERE status="completed"');
    $stmt->execute(array($initialDate));
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (PHP_SAPI !== 'cli') { exit('CLI only'); }
    $cfg = require dirname(__DIR__) . '/include/hotel_runtime_config.php';
    $db = $cfg['db'];
    $name = $cfg['env'] === 'test' ? $db['test_name'] : $db['name'];
    if (!in_array($name, array('hotel_management','hotel_management_test'), true)) {
        exit("Refused: unexpected database name.\n");
    }
    $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$name};charset=utf8mb4",
        $db['username'], $db['password'], array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION));
    migrateHotelV2($pdo, $cfg['business']['initial_business_date']);
    echo "Hotel v2 migration complete (existing rows preserved).\n";
}
