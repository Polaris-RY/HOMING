<?php
// 一次性开店，直接运行用于已建表的空开发库；也可由 init_db.php --opening 调用。
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('ROOT_PATH', dirname(__DIR__));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
require ROOT_PATH . '/framework/yii.php';
Yii::createWebApplication(require ROOT_PATH . '/admin/config/hotel.php');

function openingInsert($model, array $fields)
{
    $model->setAttributes($fields, false);
    if (!$model->save()) {
        throw new RuntimeException($model->tableName() . ': ' . $model->getFirstErrorMessage());
    }
    return $model->id;
}

function openingAccount($model, array $fields, &$credentials)
{
    $password = bin2hex(random_bytes(10));
    $fields['password_hash'] = password_hash($password, PASSWORD_BCRYPT);
    $fields['status'] = 'active';
    $credentials[] = implode("\t", [$fields['role'] ?? 'customer', $fields['username'], $password]);
    return openingInsert($model, $fields);
}

function openingRooms($data, $adminId)
{
    $ids = [];
    foreach ($data['types'] as $code => [$name, $beds, $capacity, $price, $deposit, $description]) {
        $ids[$code] = openingInsert(new HotelRoomType(), [
            'type_code'=>$code, 'type_name'=>$name, 'bed_description'=>$beds, 'max_guests'=>$capacity,
            'base_price'=>$price, 'default_deposit'=>$deposit, 'description'=>$description,
            'status'=>'active', 'updated_by'=>$adminId,
        ]);
    }
    foreach ($data['originalRooms'] as [$number, $name, $memo, $code, $feature]) {
        $data['rooms'][$code][$number] = "{$name} · {$feature}（原备注：{$memo}）";
    }
    foreach ($data['rooms'] as $code => $rooms) {
        foreach ($rooms as $number => $remark) {
            openingInsert(new HotelRoom(), [
                'room_no'=>(string)$number, 'room_type_id'=>$ids[$code], 'floor'=>substr($number, 0, -2),
                'remark'=>$remark, 'current_status'=>'vacant', 'is_enabled'=>1, 'updated_by'=>$adminId,
            ]);
        }
    }
}

function openingGuests($guests, $adminId, &$credentials)
{
    $levels = Yii::app()->params['memberLevels'];
    foreach ($guests as [$login, $name, $phone, $number, $level, $document, $pillow, $drink, $diet, $room, $birthday]) {
        $memberId = null;
        if ($number !== null) {
            $memberId = openingInsert(new HotelMember(), [
                'member_no'=>$number, 'name'=>$name, 'phone'=>$phone, 'level_code'=>$level,
                'discount_rate'=>$levels[$level]['discount_rate'], 'status'=>'active',
                'created_by'=>$adminId, 'updated_by'=>$adminId,
            ]);
        }
        $profileId = openingInsert(new HotelGuestProfile(), [
            'profile_no'=>'GP-' . strtoupper($login), 'name'=>$name, 'phone'=>$phone, 'birthday'=>$birthday,
            'document_no_hash'=>HotelCrypto::hashDocument('other', $document), 'vip_level'=>'normal',
            'pillow_pref'=>$pillow, 'beverage_pref'=>$drink, 'diet_pref'=>$diet, 'room_pref'=>$room,
            'created_by'=>$adminId, 'updated_by'=>$adminId,
        ]);
        openingAccount(new HotelCustomerAccount(), [
            'username'=>$login, 'display_name'=>$name, 'phone'=>$phone,
            'member_id'=>$memberId, 'guest_profile_id'=>$profileId,
        ], $credentials);
    }
}

function installOpening($previousDay, $demo = false)
{
    $db = Yii::app()->db;
    if (Yii::app()->params['hotel']['env'] !== ($demo ? 'demo':'dev') || $db->createCommand('SELECT DATABASE()')->queryScalar() !== ($demo ? 'hotel_management_demo':'hotel_management')) {
        throw new RuntimeException('Opening requires dev / hotel_management.');
    }
    $tx = HotelTransaction::begin();
    $createdFile = null;
    try {
        if (HotelOperationLog::model()->exists("module='basic' AND action='opening_import' AND result='success'")) {
            $tx->rollback();
            echo "Already installed. No changes.\n";
            return;
        }
        foreach (['shift_reports','guest_notes','lost_items','users','customer_accounts','members','guest_profiles','room_types','rooms','orders',
                  'order_rooms','guests','service_records','expense_items','payments','bills','night_audits',
                  'daily_statements','daily_statement_items','customer_notifications','departure_feedback','operation_logs'] as $table) {
            if ($db->createCommand("SELECT 1 FROM `$table` LIMIT 1")->queryScalar()) {
                throw new RuntimeException("Opening requires an empty hotel. Found data in $table.");
            }
        }
        $data = require __DIR__ . '/seed/opening.php';
        if ($demo) { $data = showcaseRoster($data); }
        $date = date('Y-m-d', strtotime($previousDay ? 'yesterday' : 'today'));
        if ($demo) { $date = HotelDate::addDays($date, -35); }
        $db->createCommand()->update('hotel_business_state', ['open_business_date'=>$date], 'id=1');
        if (HotelDate::getOpenBusinessDate() !== $date) { throw new RuntimeException('Disable test_clock_override first.'); }
        $credentials = ["role\tusername\tpassword"];
        $adminId = null;
        foreach ($data['staff'] as [$login, $name, $role]) {
            $id = openingAccount(new HotelUser(), [
                'username'=>$login, 'real_name'=>$name, 'role'=>$role, 'created_by'=>$adminId,
            ], $credentials);
            if ($role === 'admin') { $adminId = $id; }
        }
        openingRooms($data, $adminId);
        if ((int)Yii::app()->db->createCommand('SELECT COUNT(*) FROM room_rate_rules')->queryScalar()===0) {
            RatePolicyService::seedForTypes($adminId,$date);
        }
        openingGuests($data['guests'], $adminId, $credentials);
        OperationLogService::recordSuccess('basic','opening_import','hotel_business_state',1,null,
            ['open_business_date'=>$date, 'admin_id'=>$adminId], Yii::app()->params['brand']['name'] . '开业基础资料导入');

        // 密码清单只交付给本地运行者，独占创建，不放在 Web 目录或共享脚本内。
        $dir = getenv('LOCALAPPDATA') ?: getenv('HOME');
        if (!$dir || !is_dir($dir)) { throw new RuntimeException('Local account directory not found.'); }
        $path = $dir . DIRECTORY_SEPARATOR . 'hotel-opening-' . bin2hex(random_bytes(4)) . '.txt';
        $mask = umask(0077);
        $file = fopen($path, 'xb');
        umask($mask);
        if (!$file) { throw new RuntimeException('Cannot create local login list.'); }
        $createdFile = $path;
        $text = implode(PHP_EOL, $credentials) . PHP_EOL;
        $written = fwrite($file, $text);
        if (!fclose($file) || $written !== strlen($text)) { throw new RuntimeException('Incomplete login list.'); }
        $tx->commit();
        echo "Opening date: $date\nLocal logins: $path\n";
    } catch (Throwable $e) {
        if ($tx->active) { $tx->rollback(); }
        if ($createdFile) { unlink($createdFile); }
        throw $e;
    }
}

if (Yii::app()->params['hotel']['env'] === 'demo' && defined('HOTEL_SHOWCASE')) { return; }
try { installOpening(in_array('--previous-day', $argv, true)); }
catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }
