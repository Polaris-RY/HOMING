<?php
/**
 * 酒店数据库初始化 / F01 测试数据重置 CLI 脚本
 * 用法:
 *   php hsytt/database/init_db.php --env=dev --opening [--previous-day]
 *   php hsytt/database/init_db.php --env=test --reset
 *
 * 独立演示库：--env=demo；必须同时设置 HOTEL_ENV=demo。
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$rootPath = dirname(__DIR__);
$cfg = require $rootPath . '/include/hotel_runtime_config.php';

$env = 'dev';
$doReset = false;
foreach ($argv as $arg) {
    if (strpos($arg, '--env=') === 0) {
        $env = substr($arg, 6);
    } elseif ($arg === '--reset') {
        $doReset = true;
    }
}

$dbCfg = $cfg['db'];
$targetDb = ($env === 'test') ? $dbCfg['test_name'] : $dbCfg['name'];
$opening = in_array('--opening', $argv, true);
$allowed = array('dev'=>'hotel_management', 'test'=>'hotel_management_test', 'demo'=>'hotel_management_demo');
if (($allowed[$env] ?? null) !== $targetDb || ($doReset && $env !== 'test')
    || ($env === 'demo' && $cfg['env'] !== 'demo')
    || ($opening && ($env !== 'dev' || $cfg['env'] !== 'dev'))
    || (!$opening && in_array('--previous-day', $argv, true))) {
    fwrite(STDERR, "Refused: unsafe target database '{$targetDb}'.\n");
    exit(1);
}

$dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $dbCfg['host'], $dbCfg['port']);
try {
    $pdo = new PDO($dsn, $dbCfg['username'], $dbCfg['password'], array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ));
} catch (Exception $e) {
    fwrite(STDERR, "DB connection failed: " . $e->getMessage() . "\n");
    exit(1);
}

$schemaSql = file_get_contents(__DIR__ . '/schema/001_hotel_management.sql');
$schemaSql = str_replace('`hotel_management`', '`' . $targetDb . '`', $schemaSql);
$pdo->exec($schemaSql);
require_once __DIR__ . '/migrate.php';
migrateHotelV2($pdo, $cfg['business']['initial_business_date']);
echo "[OK] Schema applied to `{$targetDb}`.\n";

if ($opening) { require __DIR__ . '/opening.php'; }
if ($env === 'demo') { require __DIR__ . '/showcase.php'; }

if ($doReset) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (array('profile_reviews','shift_reports','guest_notes','lost_items','departure_feedback','customer_notifications','daily_statement_items','daily_statements') as $table) {
        $pdo->exec('TRUNCATE TABLE ' . $table);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $stmt = $pdo->prepare('UPDATE hotel_business_state SET open_business_date=? WHERE id=1');
    $stmt->execute(array($cfg['business']['initial_business_date']));
    $pdo->exec("USE `{$targetDb}`");
    $seedSql = file_get_contents(__DIR__ . '/seed/001_seed_f01.sql');
    $pdo->exec($seedSql);
    echo "[OK] F01 seed data reset in `{$targetDb}`.\n";
}
