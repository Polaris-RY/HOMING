<?php
/** 前台完成证件核验后，按实际住客提供接待建议。只读查询不锁房。 */
class GuestCareService
{
    public static function birthdayDuring($birthday, $from, $until)
    {
        if (!$birthday) { return null; }
        for ($year = (int)$from; $year <= (int)$until; $year++) {
            $date = $year . substr($birthday, 4);
            if ($date >= $from && $date < $until && HotelDate::isValidDate($date)) { return $date; }
        }
        return null;
    }

    public static function welcome(array $p)
    {
        $type = $p['document_type'] ?? null;
        $number = GuestInput::stayDocument($p, HotelDate::getOpenBusinessDate());
        $name = GuestInput::text($p['name'] ?? '', 'name', '住客姓名', 50, true);
        $sid = GuestInput::positiveId($p['segment_id'] ?? null, 'segment_id', '入住分段');
        $seg = HotelOrderRoom::model()->with('order')->findByPk($sid);
        if (!$seg || $seg->status !== 'reserved' || $seg->order->status !== 'reserved') {
            throw new HotelException('请选择待入住订单的房间', 409);
        }
        $profile = GuestIdentityService::findMatchingProfile(HotelCrypto::hashDocument($type, $number), $name);
        $history = $profile ? Yii::app()->db->createCommand("SELECT o.id,s.room_no_snapshot FROM guests g
            JOIN order_rooms s ON s.id=g.order_room_id JOIN orders o ON o.id=s.order_id
            WHERE g.guest_profile_id=:p AND o.status='checked_out'
            ORDER BY o.actual_checkout_at DESC,o.id DESC,g.id DESC")->queryAll(true, [':p'=>$profile->id]) : [];
        $last = $history[0]['room_no_snapshot'] ?? null;
        $rooms = RoomAvailabilityService::findAvailableRooms($seg->planned_start_date, $seg->planned_end_date, $seg->room_type_id);
        $prefs = $profile->room_pref ?? '';
        $excluded = [];
        if (!is_array($p['selected_rooms'] ?? [])) { throw new HotelException('已选房号格式不正确', 422); }
        foreach ($p['selected_rooms'] ?? [] as $roomId) {
            $excluded[] = GuestInput::positiveId($roomId, 'selected_rooms', '已选房号');
        }
        $suggestions = self::rankRooms($rooms, $prefs . ' ' . $seg->order->remark, $last, $excluded);
        return ['visits'=>count(array_unique(array_column($history,'id'))), 'last_room'=>$last,
            'preference'=>$prefs, 'birthday'=>self::birthdayDuring($profile->birthday ?? null,
                $seg->planned_start_date, $seg->planned_end_date), 'rooms'=>$suggestions];
    }

    private static function rankRooms($rooms, $preferences, $last, $excluded)
    {
        $tags = ['近电梯'=>'近电梯|靠近电梯', '远离电梯'=>'远离电梯|离电梯远', '扶手'=>'扶手',
            '安静'=>'安静|静谧|走廊尽头', '临窗'=>'临窗|靠窗', '海景'=>'海景|观海',
            '儿童'=>'儿童|亲子|童车', '床围'=>'床围', '相邻'=>'相邻|隔壁', '防滑'=>'防滑'];
        $ranked = [];
        foreach ($rooms as $room) {
            if ($room['current_status'] !== 'vacant' || in_array((int)$room['id'], $excluded, true)) { continue; }
            $reasons = [];
            foreach ($tags as $tag=>$pattern) {
                if (preg_match('/(?:不要|不想|避免|不)(?:' . $pattern . ')/u', $preferences)) { continue; }
                if (preg_match('/' . $pattern . '/u', $preferences) && preg_match('/' . $pattern . '/u', (string)$room['remark'])) {
                    $reasons[] = $tag;
                }
            }
            if (str_contains($preferences, '高楼层') && (int)$room['floor'] >= 5) { $reasons[] = '高楼层'; }
            $score = 2 * count($reasons);
            if ($room['room_no'] === $last) { $reasons[] = '上次入住'; $score++; }
            if ($score) { $ranked[] = ['id'=>$room['id'], 'number'=>$room['room_no'], 'reasons'=>$reasons, 'score'=>$score]; }
        }
        usort($ranked, static function ($a,$b) { return $b['score'] <=> $a['score']; });
        return array_slice($ranked, 0, 3);
    }

    public static function tasks($today)
    {
        return ['orders'=>self::dueOrders($today), 'birthdays'=>self::birthdayTasks($today), 'lost'=>LostItemService::pending()];
    }

    public static function dueOrders($today)
    {
        return Yii::app()->db->createCommand("SELECT id,order_no,contact_name,status,expected_arrival_time,
            IF(status='reserved',planned_checkin_date,planned_checkout_date) AS due_date
            FROM orders WHERE (status='reserved' AND planned_checkin_date<=:d)
            OR (status='checked_in' AND planned_checkout_date<=:d)
            ORDER BY due_date,expected_arrival_time,id")->queryAll(true, [':d'=>$today]);
    }

    public static function birthdayTasks($today)
    {
        $db = Yii::app()->db;
        $candidates = [];
        $rows = $db->createCommand("SELECT o.id AS order_id,o.planned_checkout_date,s.id AS segment_id,
            s.room_no_snapshot,s.room_id,g.name,p.id AS profile_id,p.birthday FROM guests g
            JOIN guest_profiles p ON p.id=g.guest_profile_id JOIN order_rooms s ON s.id=g.order_room_id
            JOIN orders o ON o.id=s.order_id WHERE s.status='active' AND g.checkout_at IS NULL
            AND o.status='checked_in' AND p.birthday IS NOT NULL")->queryAll();
        foreach ($rows as $row) {
            $date = self::birthdayDuring($row['birthday'], $today, $row['planned_checkout_date']);
            if (!$date) { continue; }
            $key = 'BD:' . $row['order_id'] . ':' . $row['profile_id'] . ':' . $date;
            $candidates[] = $row + ['date'=>$date, 'key'=>$key];
        }
        if (!$candidates) { return []; }
        $tasks = $db->createCommand()->select('request_key,status')->from('service_records')
            ->where(['in','request_key',array_column($candidates,'key')])->queryAll();
        $statuses = array_column($tasks,'status','request_key');
        $birthdays = [];
        foreach ($candidates as $row) {
            $status = $statuses[$row['key']] ?? false;
            if (!in_array($status,['completed','cancelled'],true)) { $birthdays[] = $row + ['status'=>$status]; }
        }
        return $birthdays;
    }

    public static function celebrate($key, $operatorId)
    {
        foreach (self::birthdayTasks(HotelDate::getOpenBusinessDate()) as $task) {
            if ($task['key'] !== $key) { continue; }
            return RoomStatusService::createService(['request_key'=>$key, 'service_type'=>'celebration',
                'service_scene'=>'in_stay', 'room_id'=>$task['room_id'], 'order_room_id'=>$task['segment_id'],
                'description'=>substr($task['date'], 5) . ' 生日礼遇 · 准备手写贺卡，赠送餐点前请核对饮食偏好'], $operatorId);
        }
        throw new HotelException('礼遇已处理或住客已离店，请刷新待办', 409);
    }
}
