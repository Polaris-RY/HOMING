<?php
/**
 * 总览看板、统计报表、历史查询与 CSV 导出服务
 */
class ReportService
{
    /**
     * 首页看板聚合数据（全部来自真实数据库，按角色裁剪敏感金额）
     */
    public static function getDashboardData(HotelUser $staff)
    {
        $openDate = HotelDate::getOpenBusinessDate();
        $enabledRooms = (int)Yii::app()->db->createCommand('SELECT COUNT(*) FROM rooms WHERE is_enabled=1')->queryScalar();
        $occupiedRooms = (int)Yii::app()->db->createCommand(
            "SELECT COUNT(DISTINCT room_id) FROM order_rooms WHERE status='active'"
        )->queryScalar();
        $occupancyRate = $enabledRooms > 0 ? round(($occupiedRooms / $enabledRooms) * 100, 1) : 0.0;

        list($arrivalsToday, $arrivingCount, $departingCount, $pendingArrivalCount, $timelineServices, $pendingServiceCount, $celebrationCount) = self::operationalDashboard($openDate);

        $floorStats = Yii::app()->db->createCommand(
            "SELECT COALESCE(floor, '其他') AS floor,
                    COUNT(*) AS total_rooms,
                    SUM(CASE WHEN current_status='occupied' THEN 1 ELSE 0 END) AS occupied_rooms
             FROM rooms WHERE is_enabled=1
             GROUP BY floor ORDER BY CAST(floor AS UNSIGNED) DESC, floor DESC"
        )->queryAll();

        $canSeeMoney = in_array($staff->role, array(HotelUser::ROLE_MANAGER, HotelUser::ROLE_RECEPTION, HotelUser::ROLE_ADMIN), true);
        $todayRevenue = $canSeeMoney ? self::getRevenueBetween($openDate, $openDate) : null;
        $adr = ($canSeeMoney && $occupiedRooms > 0) ? self::getAverageDailyRate($openDate) : '0.00';

        return array(
            'open_business_date' => $openDate,
            'enabled_rooms' => $enabledRooms,
            'occupied_rooms' => $occupiedRooms,
            'occupancy_rate' => $occupancyRate,
            'arriving_count' => $arrivingCount,
            'departing_count' => $departingCount,
            'pending_arrival_count' => $pendingArrivalCount,
            'pending_service_count' => $pendingServiceCount,
            'celebration_count' => $celebrationCount,
            'today_revenue' => $todayRevenue,
            'adr' => $adr,
            'arrivals' => $arrivalsToday,
            'services' => $timelineServices,
            'floor_stats' => $floorStats,
        );
    }

    /**
     * 经营报表区间汇总（入住率按当前启用客房总数作分母，明确返回口径）
     */
    public static function getPeriodReport($startDate, $endDate)
    {
        if (!HotelDate::isValidDate($startDate) || !HotelDate::isValidDate($endDate) || $startDate > $endDate) {
            throw new HotelException('报表日期范围非法', 422);
        }
        $enabledRooms = (int)Yii::app()->db->createCommand('SELECT COUNT(*) FROM rooms WHERE is_enabled=1')->queryScalar();

        $dailyRows = array();
        $cur = $startDate;
        while ($cur <= $endDate) {
            $occupied = (int)Yii::app()->db->createCommand(
                "SELECT COUNT(DISTINCT room_id) FROM order_rooms
                 WHERE status IN ('active', 'ended')
                   AND planned_start_date <= :d AND planned_end_date > :d"
            )->queryScalar(array(':d' => $cur));
            $rate = $enabledRooms > 0 ? round(($occupied / $enabledRooms) * 100, 1) : 0.0;
            $rev = self::getRevenueByCategory($cur, $cur);
            $dailyRows[] = array(
                'business_date' => $cur,
                'occupied_rooms' => $occupied,
                'enabled_rooms' => $enabledRooms,
                'occupancy_rate' => $rate,
                'room_revenue' => $rev['room'],
                'food_revenue' => $rev['food'],
                'misc_revenue' => $rev['misc'],
                'settlement_adjustment' => $rev['adjustment'],
                'total_revenue' => $rev['total'],
            );
            $cur = HotelDate::addDays($cur, 1);
        }

        list($receipt, $refund, $settledTotal) = self::periodCashFlow($startDate, $endDate);

        return array(
            'start_date' => $startDate,
            'end_date' => $endDate,
            'denominator_note' => "当前启用客房总数（{$enabledRooms} 间）",
            'daily' => $dailyRows,
            'total_revenue' => self::getRevenueBetween($startDate, $endDate),
            'receipt_total' => $receipt,
            'refund_total' => $refund,
            'net_cash_flow' => HotelMoney::sub($receipt, $refund),
            'settled_bill_total' => HotelMoney::normalize($settledTotal),
        );
    }

    /**
     * 历史住客查询（支持姓名/手机号/订单号/日期，默认证件脱敏，不因换房重复计次）
     */
    public static function searchGuestHistory($keyword = '', $startDate = '', $endDate = '')
    {
        $params = array();
        $where = array('1=1');
        if ($keyword !== '') {
            $where[] = "(o.order_no LIKE :kw OR o.contact_name LIKE :kw OR o.contact_phone LIKE :kw OR g.name LIKE :kw OR g.phone LIKE :kw)";
            $params[':kw'] = '%' . $keyword . '%';
        }
        if ($startDate !== '' && HotelDate::isValidDate($startDate)) {
            $where[] = "o.planned_checkin_date >= :sd";
            $params[':sd'] = $startDate;
        }
        if ($endDate !== '' && HotelDate::isValidDate($endDate)) {
            $where[] = "o.planned_checkin_date <= :ed";
            $params[':ed'] = $endDate;
        }
        $sql = "SELECT o.id AS order_id, o.order_no, o.order_type, o.group_name, o.contact_name, o.contact_phone,
                       o.planned_checkin_date, o.planned_checkout_date, o.status AS order_status,
                       GROUP_CONCAT(DISTINCT CONCAT(seg.room_no_snapshot, '(', seg.room_type_name_snapshot, ')') ORDER BY seg.id SEPARATOR ' -> ') AS rooms_trace,
                       GROUP_CONCAT(DISTINCT CONCAT(g.name, ' ', g.document_no_masked) SEPARATOR '、') AS guests_masked,
                       COALESCE(b.receivable_total, (SELECT COALESCE(SUM(e.receivable_amount), 0) FROM expense_items e WHERE e.order_id = o.id)) AS total_receivable
                FROM orders o
                LEFT JOIN order_rooms seg ON seg.order_id = o.id
                LEFT JOIN guests g ON g.order_room_id = seg.id
                LEFT JOIN bills b ON b.order_id = o.id
                WHERE " . implode(' AND ', $where) . "
                GROUP BY o.id
                ORDER BY o.id DESC LIMIT 100";
        return Yii::app()->db->createCommand($sql)->queryAll(true, $params);
    }

    private static function getRevenueBetween($startDate, $endDate)
    {
        $val = Yii::app()->db->createCommand(
            "SELECT COALESCE(SUM(receivable_amount), 0) FROM expense_items WHERE business_date BETWEEN :s AND :e"
        )->queryScalar(array(':s' => $startDate, ':e' => $endDate));
        return HotelMoney::normalize($val);
    }

    private static function getRevenueByCategory($startDate, $endDate)
    {
        $rows = Yii::app()->db->createCommand(
            "SELECT category, COALESCE(SUM(receivable_amount), 0) AS amt
             FROM expense_items WHERE business_date BETWEEN :s AND :e GROUP BY category"
        )->queryAll(true, array(':s' => $startDate, ':e' => $endDate));
        $out = array('room' => '0.00', 'food' => '0.00', 'misc' => '0.00', 'adjustment'=>'0.00', 'total' => '0.00');
        foreach ($rows as $r) {
            $amt = HotelMoney::normalize($r['amt']);
            if (isset($out[$r['category']])) {
                $out[$r['category']] = $amt;
            }
            $out['total'] = HotelMoney::add($out['total'], $amt);
        }
        return $out;
    }

    private static function getAverageDailyRate($date)
    {
        $avg = Yii::app()->db->createCommand(
            "SELECT COALESCE(AVG(nightly_rate * discount_rate), 0) FROM order_rooms WHERE status='active' AND planned_start_date <= :d AND planned_end_date > :d"
        )->queryScalar(array(':d' => $date));
        return HotelMoney::normalize($avg);
    }
    private static function operationalDashboard($openDate)
    {
        $arrivalsToday = Yii::app()->db->createCommand(
            "SELECT o.*, GROUP_CONCAT(CONCAT(s.room_type_name_snapshot, ' · ', COALESCE(s.room_no_snapshot, '待分房')) SEPARATOR '、') AS room_summary
             FROM orders o
             INNER JOIN order_rooms s ON s.order_id = o.id AND s.status <> 'cancelled'
             WHERE o.planned_checkin_date = :d AND o.status IN ('reserved', 'checked_in')
             GROUP BY o.id ORDER BY o.expected_arrival_time ASC, o.id ASC LIMIT 10"
        )->queryAll(true, array(':d' => $openDate));

        $arrivingCount = (int)Yii::app()->db->createCommand(
            "SELECT COUNT(*) FROM orders WHERE planned_checkin_date = :d AND status IN ('reserved', 'checked_in')"
        )->queryScalar(array(':d' => $openDate));
        $departingCount = (int)Yii::app()->db->createCommand(
            "SELECT COUNT(*) FROM orders WHERE planned_checkout_date = :d AND status IN ('checked_in', 'checked_out')"
        )->queryScalar(array(':d' => $openDate));
        $pendingArrivalCount = (int)Yii::app()->db->createCommand(
            "SELECT COUNT(*) FROM orders WHERE planned_checkin_date = :d AND status = 'reserved'"
        )->queryScalar(array(':d' => $openDate));

        $timelineServices = Yii::app()->db->createCommand(
            "SELECT sr.*, r.room_no, u.real_name AS assignee_name
             FROM service_records sr
             INNER JOIN rooms r ON r.id = sr.room_id
             LEFT JOIN users u ON u.id = sr.assigned_to
             WHERE sr.status IN ('pending', 'processing')
             ORDER BY COALESCE(sr.scheduled_time, '99:99') ASC, sr.id ASC LIMIT 8"
        )->queryAll();

        $pendingServiceCount = (int)Yii::app()->db->createCommand(
            "SELECT COUNT(*) FROM service_records WHERE status IN ('pending', 'processing')"
        )->queryScalar();
        $celebrationCount = (int)Yii::app()->db->createCommand(
            "SELECT COUNT(*) FROM service_records WHERE service_type='celebration' AND status IN ('pending', 'processing')"
        )->queryScalar();

        return array($arrivalsToday, $arrivingCount, $departingCount, $pendingArrivalCount, $timelineServices, $pendingServiceCount, $celebrationCount);
    }
    private static function periodCashFlow($startDate, $endDate)
    {
        $payRows = Yii::app()->db->createCommand(
            "SELECT direction, COALESCE(SUM(amount), 0) AS total
             FROM payments WHERE DATE(paid_at) BETWEEN :s AND :e GROUP BY direction"
        )->queryAll(true, array(':s' => $startDate, ':e' => $endDate));
        $receipt = '0.00';
        $refund = '0.00';
        foreach ($payRows as $pr) {
            if ($pr['direction'] === HotelPayment::DIR_RECEIPT) {
                $receipt = HotelMoney::normalize($pr['total']);
            } else {
                $refund = HotelMoney::normalize($pr['total']);
            }
        }
        $settledTotal = Yii::app()->db->createCommand(
            "SELECT COALESCE(SUM(receivable_total), 0) FROM bills WHERE status='settled' AND DATE(settled_at) BETWEEN :s AND :e"
        )->queryScalar(array(':s' => $startDate, ':e' => $endDate));

        return array($receipt, $refund, $settledTotal);
    }
}
