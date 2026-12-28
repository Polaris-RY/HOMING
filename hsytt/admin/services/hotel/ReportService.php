<?php
/**
 * 总览看板、统计报表、历史查询与 CSV 导出服务
 */
class ReportService
{
    private const INITIAL_BOOKING = "o.status<>'cancelled' AND s.status<>'cancelled' AND s.segment_reason='initial'";

    private static function enabledRoomCount()
    {
        return (int)Yii::app()->db->createCommand('SELECT COUNT(*) FROM rooms WHERE is_enabled=1')->queryScalar();
    }

    private static function occupancyRate($occupied, $capacity)
    {
        return $capacity > 0 ? round(100 * $occupied / $capacity, 1) : 0.0;
    }

    /**
     * 首页看板聚合数据（全部来自真实数据库，按角色裁剪敏感金额）
     */
    public static function getDashboardData(HotelUser $staff)
    {
        $openDate = HotelDate::getOpenBusinessDate();
        $enabledRooms = self::enabledRoomCount();
        $occupiedRooms = (int)Yii::app()->db->createCommand(
            "SELECT COUNT(DISTINCT room_id) FROM order_rooms WHERE status='active'"
        )->queryScalar();
        list($arrivalsToday, $arrivingCount, $departingCount, $pendingArrivalCount, $timelineServices, $pendingServiceCount, $celebrationCount) = self::operationalDashboard($openDate);

        $floorStats = Yii::app()->db->createCommand(
            "SELECT COALESCE(floor, '其他') AS floor,
                    COUNT(*) AS total_rooms,
                    SUM(CASE WHEN current_status='occupied' THEN 1 ELSE 0 END) AS occupied_rooms
             FROM rooms WHERE is_enabled=1
             GROUP BY floor ORDER BY CAST(floor AS UNSIGNED) DESC, floor DESC"
        )->queryAll();

        $canSeeMoney = HotelAuth::can('billing.view',$staff);
        $todayRevenue = $canSeeMoney ? self::getRevenueBetween($openDate, $openDate) : null;
        $adr = ($canSeeMoney && $occupiedRooms > 0) ? self::getAverageDailyRate($openDate) : '0.00';

        return array(
            'open_business_date' => $openDate,
            'enabled_rooms' => $enabledRooms,
            'occupied_rooms' => $occupiedRooms,
            'occupancy_rate' => self::occupancyRate($occupiedRooms, $enabledRooms),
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

    public static function validPeriod($start, $end)
    {
        return HotelDate::isValidDate($start) && HotelDate::isValidDate($end) && $start <= $end
            && HotelDate::nightsBetween($start,$end) <= 365;
    }

    /** 用同一份每日数据生成明细与区间合计，包含没有消费的营业日。 */
    public static function getPeriodReport($startDate, $endDate)
    {
        if (!self::validPeriod($startDate,$endDate)) { throw new HotelException('报表日期范围非法', 422); }
        $enabledRooms = self::enabledRoomCount();
        $dailyRows = self::dailyReport($startDate, $endDate, $enabledRooms);
        $total = '0.00';
        foreach ($dailyRows as $day) {
            $total = HotelMoney::add($total, $day['total_revenue']);
        }

        list($receipt, $refund, $settledTotal) = self::periodCashFlow($startDate, $endDate);

        return array(
            'start_date' => $startDate,
            'end_date' => $endDate,
            'denominator_note' => "当前启用客房总数（{$enabledRooms} 间）",
            'daily' => $dailyRows,
            'occupancy_rate'=>self::occupancyRate(array_sum(array_column($dailyRows,'occupied_rooms')), $enabledRooms*count($dailyRows)),
            'total_revenue' => $total,
            'receipt_total' => $receipt,
            'refund_total' => $refund,
            'net_cash_flow' => HotelMoney::sub($receipt, $refund),
            'settled_bill_total' => HotelMoney::normalize($settledTotal),
        );
    }

    /**
     * 历史住客查询（支持姓名/手机号/订单号/日期，默认证件脱敏，不因换房重复计次）
     */
    public static function searchGuestHistory($keyword = '', $startDate = '', $endDate = '', $filters = [], &$paging = null)
    {
        $paging ??= HotelSearch::page(1);
        $params = array();
        $where = array('1=1');
        if ($keyword !== '') {
            $where[] = HotelSearch::orderCondition();
            $params[':kw'] = HotelSearch::like($keyword);
        }
        $dateColumn = ['created'=>'o.created_at','arrival'=>'o.planned_checkin_date','checked_in'=>'o.actual_checkin_at',
            'settled'=>'b.settled_at'][$filters['basis'] ?? 'arrival'] ?? 'o.planned_checkin_date';
        if ($startDate !== '') {
            $where[] = "$dateColumn >= :sd";
            $params[':sd'] = $startDate;
        }
        if ($endDate !== '') {
            $where[] = "$dateColumn < :ed";
            $params[':ed'] = HotelDate::addDays($endDate,1);
        }
        if (!empty($filters['type_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM order_rooms s WHERE s.order_id=o.id AND s.room_type_id=:type AND '
                . self::INITIAL_BOOKING . ')';
            $params[':type'] = $filters['type_id'];
        }
        if (($filters['status'] ?? '') === 'settled') {
            $where[] = "b.status='settled'";
        } elseif (!empty($filters['status'])) {
            $where[] = 'o.status=:status';
            $params[':status'] = $filters['status'];
        }
        $sql = "SELECT o.id AS order_id, o.order_no, o.order_type, o.group_name, o.contact_name, o.contact_phone,
                       o.planned_checkin_date,o.planned_checkout_date,o.status AS order_status,o.created_at,o.actual_checkin_at,o.actual_checkout_at,
                       o.cancelled_at,b.bill_no,b.settled_at,b.net_received_total,
                       COALESCE(b.receivable_total, (SELECT COALESCE(SUM(e.receivable_amount), 0) FROM expense_items e WHERE e.order_id = o.id)) AS total_receivable
                FROM orders o
                LEFT JOIN bills b ON b.order_id = o.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY o.id DESC";
        $rows = HotelSearch::queryPage($sql, $params, $paging);
        $segments = ReservationService::segmentsByOrder(array_column($rows,'order_id'), true);
        foreach ($rows as &$row) {
            $rooms = $guests = [];
            foreach ($segments[$row['order_id']] ?? [] as $s) {
                $reason = ['room_change'=>'换至 ', 'extension'=>'续住 '][$s['segment_reason']] ?? '';
                $rooms[$s['id']] = $reason . ($s['room_no_snapshot'] ?: '待分房') . ' · ' . $s['room_type_name_snapshot'];
                if ($s['name']) { $guests[] = $s['name'].' '.$s['document_no_masked']; }
            }
            $row['rooms_trace'] = implode('、',$rooms);
            $row['guests_masked'] = implode('、',array_unique($guests));
        }
        return $rows;
    }

    public static function revenueLines($date)
    {
        return Yii::app()->db->createCommand("SELECT e.expense_no,e.item_name,e.receivable_amount,e.source,
            o.order_no,o.id order_id,s.room_no_snapshot,a.audit_no,w.service_no,u.real_name
            FROM expense_items e JOIN orders o ON o.id=e.order_id
            LEFT JOIN order_rooms s ON s.id=e.order_room_id LEFT JOIN night_audits a ON a.id=e.night_audit_id
            LEFT JOIN service_records w ON w.id=e.service_record_id JOIN users u ON u.id=e.created_by
            WHERE e.business_date=:day ORDER BY e.id")->queryAll(true,[':day'=>$date]);
    }

    public static function turnover($start,$end)
    {
        return Yii::app()->db->createCommand("SELECT w.service_type,COUNT(*) tasks,
            ROUND(AVG(TIMESTAMPDIFF(SECOND,w.created_at,w.started_at))/60,1) waiting,
            ROUND(AVG(TIMESTAMPDIFF(SECOND,w.started_at,w.completed_at))/60,1) handling,
            ROUND(AVG(TIMESTAMPDIFF(SECOND,COALESCE(s.actual_checkout_at,w.created_at),w.completed_at))/60,1) turnaround
            FROM service_records w LEFT JOIN order_rooms s ON s.id=w.order_room_id AND w.service_type='cleaning'
            WHERE w.status='completed' AND w.completed_at>=:start AND w.completed_at<:end
            AND (w.service_type='maintenance' OR (w.service_type='cleaning' AND w.service_scene='checkout_cleaning' AND s.actual_checkout_at IS NOT NULL))
            GROUP BY w.service_type")->queryAll(true,[':start'=>$start,':end'=>HotelDate::addDays($end,1)]);
    }

    /** 一笔订单的同一房型只计一单。只看初始预订，换房和续住不增加预订数。 */
    public static function roomTypeSales($start, $end, $basis = 'arrival')
    {
        $column = $basis === 'created' ? 'o.created_at' : 'o.planned_checkin_date';
        $rows = Yii::app()->db->createCommand("SELECT s.room_type_id, rt.type_name,
                COUNT(DISTINCT o.id) AS orders, COUNT(*) AS rooms,
                COUNT(DISTINCT IF(o.source='online',o.id,NULL)) AS online_orders
            FROM orders o JOIN order_rooms s ON s.order_id=o.id
            JOIN room_types rt ON rt.id=s.room_type_id
            WHERE " . self::INITIAL_BOOKING . "
                AND $column>=:start AND $column<:until
            GROUP BY s.room_type_id,rt.type_name ORDER BY orders DESC,rooms DESC,s.room_type_id")
            ->queryAll(true, [':start'=>$start, ':until'=>HotelDate::addDays($end,1)]);
        $rank = 0;
        foreach ($rows as $i=>&$row) {
            if (!$i || $row['orders'] !== $rows[$i-1]['orders']) { $rank = $i+1; }
            $row['rank'] = $rank;
        }
        return $rows;
    }

    /** 实际入账与预订分开统计，冲销同时扣回间夜与金额。 */
    public static function postedRoomSales($start, $end)
    {
        return Yii::app()->db->createCommand("SELECT rt.type_name, SUM(IF(e.entry_type='reversal',-1,1)) room_nights,
                SUM(e.receivable_amount) revenue,
                ROUND(SUM(e.receivable_amount)/NULLIF(SUM(IF(e.entry_type='reversal',-1,1)),0),2) adr
            FROM expense_items e JOIN order_rooms s ON s.id=e.order_room_id JOIN room_types rt ON rt.id=s.room_type_id
            WHERE e.category='room' AND e.business_date BETWEEN :start AND :end
            GROUP BY rt.id,rt.type_name ORDER BY revenue DESC,rt.id")->queryAll(true, [':start'=>$start, ':end'=>$end]);
    }

    private static function getRevenueBetween($startDate, $endDate)
    {
        $val = Yii::app()->db->createCommand(
            "SELECT COALESCE(SUM(receivable_amount), 0) FROM expense_items WHERE business_date BETWEEN :s AND :e"
        )->queryScalar(array(':s' => $startDate, ':e' => $endDate));
        return HotelMoney::normalize($val);
    }

    private static function dailyReport($start, $end, $enabledRooms)
    {
        $params = [':start'=>$start, ':end'=>$end];
        // 住宿分段与费用分别汇总，避免同一房间有多笔费用时重复计数。
        $days = Yii::app()->db->createCommand("WITH RECURSIVE dates AS (
                SELECT CAST(:start AS DATE) AS d
                UNION ALL SELECT DATE_ADD(d, INTERVAL 1 DAY) FROM dates WHERE d < :end
            ) SELECT d, COUNT(DISTINCT s.room_id) AS occupied FROM dates
            LEFT JOIN order_rooms s ON s.status IN ('active','ended') AND s.planned_start_date<=d AND s.planned_end_date>d
            GROUP BY d ORDER BY d")->queryAll(true, $params);
        $charges = Yii::app()->db->createCommand("SELECT business_date, category, SUM(receivable_amount) amount
            FROM expense_items WHERE business_date BETWEEN :start AND :end GROUP BY business_date, category")
            ->queryAll(true, $params);
        $daily = [];
        foreach ($days as $day) {
            $occupied = (int)$day['occupied'];
            $daily[$day['d']] = [
                'business_date'=>$day['d'], 'occupied_rooms'=>$occupied, 'enabled_rooms'=>$enabledRooms,
                'occupancy_rate'=>self::occupancyRate($occupied,$enabledRooms),
                'room_revenue'=>'0.00', 'food_revenue'=>'0.00', 'misc_revenue'=>'0.00',
                'settlement_adjustment'=>'0.00', 'total_revenue'=>'0.00',
            ];
        }
        $columns = ['room'=>'room_revenue','food'=>'food_revenue','misc'=>'misc_revenue','adjustment'=>'settlement_adjustment'];
        foreach ($charges as $charge) {
            $date = $charge['business_date'];
            $column = $columns[$charge['category']] ?? null;
            if ($column) { $daily[$date][$column] = HotelMoney::normalize($charge['amount']); }
            $daily[$date]['total_revenue'] = HotelMoney::add($daily[$date]['total_revenue'], $charge['amount']);
        }
        return array_values($daily);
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

        $counts = Yii::app()->db->createCommand("SELECT
            SUM(planned_checkin_date=:d AND status IN ('reserved','checked_in')) arrivals,
            SUM(planned_checkout_date=:d AND status IN ('checked_in','checked_out')) departures,
            SUM(planned_checkin_date=:d AND status='reserved') pending
            FROM orders WHERE planned_checkin_date=:d OR planned_checkout_date=:d")->queryRow(true,[':d'=>$openDate]);

        $timelineServices = Yii::app()->db->createCommand(
            "SELECT sr.*, r.room_no, u.real_name AS assignee_name
             FROM service_records sr
             INNER JOIN rooms r ON r.id = sr.room_id
             LEFT JOIN users u ON u.id = sr.assigned_to
             WHERE sr.status IN ('pending', 'processing')
             ORDER BY COALESCE(sr.scheduled_time, '99:99') ASC, sr.id ASC LIMIT 8"
        )->queryAll();

        $work = Yii::app()->db->createCommand("SELECT COUNT(*) total, SUM(service_type='celebration') celebrations
            FROM service_records WHERE status IN ('pending','processing')")->queryRow();

        return [$arrivalsToday, (int)$counts['arrivals'], (int)$counts['departures'], (int)$counts['pending'],
            $timelineServices, (int)$work['total'], (int)$work['celebrations']];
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
