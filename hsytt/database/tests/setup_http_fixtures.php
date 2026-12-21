<?php
require __DIR__ . '/bootstrap.php';
// 只设置独立测试库内的测试账号；不是生产密码。
$password = getenv('HOTEL_HTTP_TEST_PASSWORD');
if (!$password) { fwrite(STDERR, "Set HOTEL_HTTP_TEST_PASSWORD for this test session.\n"); exit(1); }
$hash = password_hash($password, PASSWORD_BCRYPT);
Yii::app()->db->createCommand()->update('users', array('password_hash'=>$hash), "username LIKE 'test_%'");
Yii::app()->db->createCommand()->update('customer_accounts', array('password_hash'=>$hash), "username LIKE 'guest_%'");
echo "HTTP test credentials prepared in hotel_management_test.\n";
