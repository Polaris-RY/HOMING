<?php
// 所有入口共用配置加载；环境变量优先，允许独立测试实例而不改本地密码。
$path = __DIR__ . '/hotel_config.php';
$config = require(is_file($path) ? $path : __DIR__ . '/hotel_config.example.php');
foreach (array('host'=>'HOST', 'port'=>'PORT', 'name'=>'NAME', 'test_name'=>'TEST_NAME',
    'username'=>'USER', 'password'=>'PASS') as $field => $suffix) {
    $value = getenv('HOTEL_DB_' . $suffix);
    if ($value !== false) {
        $config['db'][$field] = $value;
    }
}
if (getenv('HOTEL_ENV') !== false) {
    $config['env'] = getenv('HOTEL_ENV');
}
// 已完成合库的本机：两个 Web 入口共用主库。CLI 仍须显式指定迁移目标。
if (PHP_SAPI!=='cli' && $config['env']==='dev' && is_file(dirname(__DIR__).'/runtime/hotel/unified.lock')) {
    $config['env']='demo';
}
if ($config['env'] === 'demo') {
    $config['db']['name'] = 'hotel_management_demo';
    $config['business']['test_clock_override'] = null;
}
foreach (['crypto_key'=>'HOTEL_CRYPTO_KEY', 'hmac_key'=>'HOTEL_HMAC_KEY'] as $field=>$variable) {
    $value = getenv($variable);
    if ($value !== false && $value !== '') { $config['security'][$field] = $value; }
    $key = $config['security'][$field] ?? '';
    if ($key === '' || str_starts_with($key, 'REPLACE_LOCAL_')) {
        throw new RuntimeException('Run php hsytt/database/configure.php first or provide HOTEL_CRYPTO_KEY and HOTEL_HMAC_KEY.');
    }
}
return $config;
