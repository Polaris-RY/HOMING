<?php
// 可由 Windows 任务计划每天 00:05 调用；只处理已经结束的自然日。
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/framework/yii.php';
Yii::createWebApplication(require ROOT_PATH . '/admin/config/hotel.php');
$options = getopt('', array('operator:'));
$manager = HotelUser::model()->findByPk((int)($options['operator'] ?? 0));
if (!$manager || $manager->role !== 'manager' || $manager->status !== 'active') {
    exit("An active manager --operator=<id> is required.\n");
}
$_SESSION[HotelAuth::SESSION_STAFF_ID] = (int)$manager->id;
try {
    for ($i=0; $i<31 && HotelDate::getOpenBusinessDate()<date('Y-m-d'); $i++) {
        $audit = NightAuditService::run($manager->id);
        echo $audit['business_date'] . " completed\n";
    }
} catch (Exception $e) { fwrite(STDERR, $e->getMessage()."\n"); exit(1); }
