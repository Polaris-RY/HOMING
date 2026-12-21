<?php
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
putenv('HOTEL_ENV=test');
define('ROOT_PATH', dirname(dirname(__DIR__)));
require ROOT_PATH . '/framework/yii.php';
Yii::createWebApplication(require ROOT_PATH . '/admin/config/hotel.php');
if (Yii::app()->db->createCommand('SELECT DATABASE()')->queryScalar() !== 'hotel_management_test') {
    exit("Refused: test database required.\n");
}
