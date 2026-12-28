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

// 5. 证件格式：包括校验字符正确、但日期或顺序码无效的输入。
function assertInputRejected($fn, $field, $label) {
    try { $fn(); assertEq(true, false, $label); }
    catch (HotelException $e) {
        assertEq(true, $e->httpStatus === 422 && isset($e->fieldErrors[$field]), $label);
    }
}
$sample = '110105' . '19491231' . '002X'; // GB 11643 示例
assertEq($sample, GuestInput::document('id_card', ' ' . strtolower($sample) . ' '), 'normalize lowercase check digit');
$leapDay = '110105' . '20000229' . '0013';
assertEq($leapDay, GuestInput::document('id_card', $leapDay), 'leap day and numeric check digit');
$identity = ['document_type'=>'id_card','document_no'=>$leapDay,'birth_date'=>'1970-01-01'];
assertInputRejected(fn()=>GuestInput::stayDocument($identity,'2018-02-28'),'document_no','leap-day birthday has not occurred');
assertEq($leapDay, GuestInput::stayDocument($identity,'2018-03-01'),'leap-day adult on March 1 in a non-leap year');
assertEq('2006-02-28', GuestInput::adultCutoff('2024-02-29'),'valid cutoff on leap day');
$passport = ['document_type'=>'passport','document_no'=>'PA85203'];
assertInputRejected(fn()=>GuestInput::stayDocument($passport,'2027-01-10'),'birth_date','non-ID requires date of birth');
assertEq('PA85203', GuestInput::stayDocument($passport+['birth_date'=>'2009-01-10'],'2027-01-10'),'eighteenth birthday accepted');
assertInputRejected(fn()=>GuestInput::stayDocument($passport+['birth_date'=>'2009-01-11'],'2027-01-10'),'birth_date','one day before birthday');
assertInputRejected(fn()=>GuestInput::document('other',$leapDay),'document_type','ID cannot be relabelled as other');
foreach ([
    'letters'=>'abcdef', 'wrong check digit'=>substr($sample, 0, 17) . '0',
    'invalid date'=>'110105' . '20010229' . '0037', 'future date'=>'110105' . '20990101' . '0039',
    'unknown region'=>'990105' . '20001231' . '0018', 'zero sequence'=>'110105' . '20001231' . '0006',
    'embedded whitespace'=>substr($sample, 0, 6) . ' ' . substr($sample, 6),
    'trailing data'=>$sample . '1', 'non-string'=>[$sample], 'control character'=>$sample . "\0",
] as $label=>$value) {
    assertInputRejected(fn()=>GuestInput::document('id_card', $value), 'document_no', $label);
}
assertInputRejected(fn()=>GuestInput::document('unrecognized', 'ABC123'), 'document_type', 'reject unknown type');
assertInputRejected(fn()=>GuestInput::document('passport', 'P-123?'), 'document_no', 'malformed passport');
assertEq('E12345678', GuestInput::document('passport', 'E12345678'), 'passport');
assertEq('ZD-LZ', GuestInput::document('other', 'ZD-LZ'), 'other document from demo');
assertInputRejected(fn()=>GuestInput::phone('abcdefg'), 'phone', 'contact number requires digits');
assertInputRejected(fn()=>GuestInput::phone('', true), 'phone', 'missing required phone');
assertEq('+86 010-12345678', GuestInput::phone('+86 010-12345678'), 'international landline');

echo "Unit tests finished: passed={$passed}, failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
