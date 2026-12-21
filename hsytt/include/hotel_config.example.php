<?php
/**
 * 酒店管理系统环境配置示例（不要在此提交真实生产密码）
 * 首次运行 php hsytt/database/configure.php 生成本地配置，或通过环境变量覆盖。
 */
return array(
    'env' => getenv('HOTEL_ENV') ?: 'dev', // dev | test | prod
    'db' => array(
        'host' => getenv('HOTEL_DB_HOST') ?: '127.0.0.1',
        'port' => getenv('HOTEL_DB_PORT') ?: '3306',
        'name' => getenv('HOTEL_DB_NAME') ?: 'hotel_management',
        'test_name' => getenv('HOTEL_DB_TEST_NAME') ?: 'hotel_management_test',
        'username' => getenv('HOTEL_DB_USER') ?: 'root',
        'password' => getenv('HOTEL_DB_PASS') ?: '',
    ),
    'security' => array(
        // 由 configure.php 生成。已有数据必须沿用原密钥，否则无法复用历史住客档案。
        'crypto_key' => getenv('HOTEL_CRYPTO_KEY') ?: 'REPLACE_LOCAL_CRYPTO_KEY',
        'hmac_key' => getenv('HOTEL_HMAC_KEY') ?: 'REPLACE_LOCAL_HMAC_KEY',
    ),
    'business' => array(
        'timezone' => 'Asia/Shanghai',
        'initial_business_date' => '2027-01-10',
        // 仅在 test/dev 环境可由测试工具临时覆写逻辑时钟，生产环境必须为 null
        'test_clock_override' => null,
        'enable_test_fault_injection' => false,
    ),
);
