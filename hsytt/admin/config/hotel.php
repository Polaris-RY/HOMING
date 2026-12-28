<?php
/**
 * 酒店管理系统独立 Yii 配置（不覆盖老师原有 hsyii 配置）
 */
$hotelCfg = require ROOT_PATH . '/include/hotel_runtime_config.php';
$brand = ['name'=>'归庭', 'english'=>'HOMING', 'motto'=>'推门是客，再来是归人'];

$env = isset($hotelCfg['env']) ? $hotelCfg['env'] : 'dev';
$dbCfg = $hotelCfg['db'];
$dbName = ($env === 'test' && !empty($dbCfg['test_name'])) ? $dbCfg['test_name'] : $dbCfg['name'];

date_default_timezone_set($hotelCfg['business']['timezone'] ?: 'Asia/Shanghai');

$hotelRuntimeDir = ROOT_PATH . '/runtime/hotel';
if (!is_dir($hotelRuntimeDir)) {
    @mkdir($hotelRuntimeDir, 0775, true);
}

Yii::setPathOfAlias('rootpath', ROOT_PATH);

return array(
    'basePath' => ROOT_PATH . '/admin',
    'runtimePath' => ROOT_PATH . '/runtime/hotel',
    'name' => $brand['name'] . ' · 酒店管理系统',
    'defaultController' => 'hotelDashboard',
    'language' => 'zh_cn',
    'preload' => array('log'),
    'import' => array(
        'rootpath.models.hotel.*',
        'application.components.*',
        'application.services.hotel.*',
    ),
    'components' => array(
        'db' => array(
            'class' => 'system.db.CDbConnection',
            'connectionString' => 'mysql:host=' . $dbCfg['host'] . ';port=' . $dbCfg['port'] . ';dbname=' . $dbName,
            'emulatePrepare' => true,
            'username' => $dbCfg['username'],
            'password' => $dbCfg['password'],
            'charset' => 'utf8mb4',
            'tablePrefix' => '',
        ),
        'request' => array(
            'enableCsrfValidation' => false, // 由 HotelBaseController 统一校验并支持 JSON/表单请求
        ),
        'log' => array(
            'class' => 'CLogRouter',
            'routes' => array(
                array(
                    'class' => 'CFileLogRoute',
                    'levels' => 'error, warning, info',
                ),
            ),
        ),
        'urlManager' => array(
            'urlFormat' => 'get',
            'showScriptName' => true,
        ),
    ),
    'params' => array(
        'hotel' => $hotelCfg,
        'brand' => $brand,
        'growth' => [0=>'初见', 2000=>'常来', 5000=>'知己', 10000=>'归人'],
        'memberLevels' => array(
            'normal' => array('label' => '普通会员', 'discount_rate' => '1.0000'),
            'silver' => array('label' => '银卡会员', 'discount_rate' => '0.9500'),
            'gold' => array('label' => '金卡会员', 'discount_rate' => '0.9000'),
        ),
        'roles' => array(
            'admin' => '系统管理员',
            'reception' => '前台接待',
            'housekeeping' => '客房部',
            'marketing' => '营销部',
            'manager' => '值班经理',
        ),
    ),
);
