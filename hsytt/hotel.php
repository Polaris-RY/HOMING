<?php
/**
 * 归庭酒店管理系统独立入口
 * Web 和本地开发服务器共用本入口，仅允许酒店控制器。
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);

$root_path = str_replace('\\', '/', dirname(__FILE__));
$root_path = $root_path === '/' ? '' : $root_path;
defined('ROOT_PATH') or define('ROOT_PATH', $root_path);

// 确保运行时与独立会话目录存在且可写（避免默认系统 tmp 目录权限不足）
$runtimeDir = ROOT_PATH . '/runtime/hotel';
$sessionDir = $runtimeDir . '/sessions';
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0775, true);
}
if (is_dir($sessionDir) && is_writable($sessionDir)) {
    session_save_path($sessionDir);
}

if (session_status() === PHP_SESSION_NONE) {
    if (getenv('HOTEL_ENV')==='demo' || (getenv('HOTEL_ENV')!=='test' && is_file($runtimeDir.'/unified.lock'))) { session_name('HOMINGDEMO'); }
    session_start();
}

defined('GATEWAY') or define('GATEWAY', 'hotel');
defined('HOTEL_APP') or define('HOTEL_APP', true);

$site_path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$site_path = rtrim($site_path, '/');
defined('SITE_PATH') or define('SITE_PATH', $site_path);

$yii = ROOT_PATH . '/framework/yii.php';
$config = ROOT_PATH . '/admin/config/hotel.php';

if (isset($_GET['debug']) && $_GET['debug'] === '1') {
    defined('YII_DEBUG') or define('YII_DEBUG', true);
} else {
    defined('YII_DEBUG') or define('YII_DEBUG', false);
}

require_once($yii);
require_once ROOT_PATH . '/admin/components/HotelWebApplication.php';
Yii::createApplication('HotelWebApplication', $config)->run();
