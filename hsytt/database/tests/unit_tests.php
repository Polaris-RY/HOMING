<?php
/**
 * 纯计算逻辑单元测试（无需数据库连接）
 * 运行: php hsytt/database/tests/unit_tests.php
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
date_default_timezone_set('Asia/Shanghai');

$rootPath = dirname(dirname(__DIR__));
defined('ROOT_PATH') or define('ROOT_PATH', $rootPath);
require_once($rootPath . '/framework/yii.php');
require_once($rootPath . '/admin/services/hotel/HotelException.php');
require_once($rootPath . '/admin/services/hotel/HotelMoney.php');
require_once($rootPath . '/admin/services/hotel/HotelDate.php');
require_once($rootPath . '/admin/services/hotel/HotelCrypto.php');
require_once($rootPath . '/admin/services/hotel/BillingService.php');

$cfg = require($rootPath . '/admin/config/hotel.php');
Yii::createWebApplication($cfg);

$passed = 0;
$failed = 0;
function assertEq($expected, $actual, $label) {
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}: expected=" . var_export($expected, true) . ", actual=" . var_export($actual, true) . "\n");
    }
}

// 1. HotelMoney (TC-BILL-01 / TC-BILL-02)
assertEq('0.30', HotelMoney::mulRound('3', '0.10', 2), '3 * 0.10 = 0.30');
assertEq('270.00', HotelMoney::mulRound('300.00', '0.9000', 2), '300 * 0.9 = 270.00');
assertEq('0.01', HotelMoney::roundHalfUp('0.005', 2), 'roundHalfUp 0.005');
assertEq('1.24', HotelMoney::roundHalfUp('1.235', 2), 'roundHalfUp 1.235');
assertEq('-80.00', HotelMoney::negate('80.00'), 'negate 80.00');
assertEq('620.00', HotelMoney::add('540.00', '80.00'), 'add 540 + 80');

// 2. BillingService::calculateLine
$roomLine = BillingService::calculateLine('1.00', '300.00', '0.9000');
assertEq('300.00', $roomLine['original_amount'], 'room original');
assertEq('30.00', $roomLine['discount_amount'], 'room discount');
assertEq('270.00', $roomLine['receivable_amount'], 'room receivable');

$miscLine = BillingService::calculateLine('3.00', '0.10', '1.0000');
assertEq('0.30', $miscLine['receivable_amount'], 'misc 3 * 0.10');

// 3. HotelDate (TC-RES-02 / TC-RES-03 / TC-RES-04)
assertEq(true, HotelDate::isValidDate('2027-01-10'), 'valid date');
assertEq(false, HotelDate::isValidDate('2027-02-30'), 'invalid feb 30');
assertEq(2, HotelDate::nightsBetween('2027-01-10', '2027-01-12'), 'nightsBetween');
assertEq(array('2027-01-10', '2027-01-11'), HotelDate::eachNight('2027-01-10', '2027-01-12'), 'eachNight');
assertEq(false, HotelDate::rangesOverlap('2027-01-10', '2027-01-12', '2027-01-12', '2027-01-13'), 'adjacent non-overlap');
assertEq(true, HotelDate::rangesOverlap('2027-01-10', '2027-01-12', '2027-01-11', '2027-01-13'), 'overlap');

// 4. HotelCrypto
$document = 'DEMO-HOMING-1234';
$enc = HotelCrypto::encryptDocument($document);
assertEq($document, HotelCrypto::decryptDocument($enc), 'encrypt/decrypt roundtrip');
assertEq(
    HotelCrypto::hashDocument('other', ' DEMO- homing-1234 '),
    HotelCrypto::hashDocument('other', $document),
    'doc hash normalized'
);
assertEq('DEMO********1234', HotelCrypto::maskDocument($document), 'mask doc');
assertEq('100****0001', HotelCrypto::maskPhone('10000000001'), 'mask phone');

echo "Unit tests finished: passed={$passed}, failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
