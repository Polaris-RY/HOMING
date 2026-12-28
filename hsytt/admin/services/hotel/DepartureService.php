<?php
/** 一张已结账单就是一张离店回执。退房事务不调用本服务，也不需要重复写入积分余额。 */
class DepartureService
{
    private const SETTLED = " FROM orders o JOIN bills b ON b.order_id=o.id AND b.status='settled' ";
    private const POINTS = 'GREATEST(0,FLOOR(b.net_received_total))';

    public static function summary($customer)
    {
        $db = Yii::app()->db;
        $unread = $db->createCommand('SELECT COUNT(*)' . self::SETTLED . "
            LEFT JOIN departure_feedback f ON f.order_id=o.id
            WHERE o.status='checked_out' AND o.customer_account_id=:c AND f.order_id IS NULL")
            ->queryScalar([':c'=>$customer->id]);
        $daily = $db->createCommand('SELECT COUNT(*) FROM customer_notifications
            WHERE customer_account_id=:c AND read_at IS NULL')->queryScalar([':c'=>$customer->id]);
        $points = null;
        if ($customer->member_id) {
            // 一单一次取整；前台线下订单也按实际核验的会员累计。
            $points = (int)$db->createCommand('SELECT SUM(' . self::POINTS . ')' . self::SETTLED . "
                WHERE o.status='checked_out' AND o.member_id=:m AND o.member_level_snapshot IS NOT NULL")
                ->queryScalar([':m'=>$customer->member_id]);
        }
        return ['unread'=>(int)$unread + (int)$daily + LostItemService::unread($customer->id), 'points'=>$points];
    }

    public static function growth($points)
    {
        $levels = Yii::app()->params['growth'];
        $current = 0;
        foreach ($levels as $threshold=>$name) {
            if ($points < $threshold) {
                return ['title'=>$levels[$current], 'next'=>$name, 'remaining'=>$threshold-$points,
                    'progress'=>100 * ($points-$current) / ($threshold-$current)];
            }
            $current = $threshold;
        }
        return ['title'=>$levels[$current], 'next'=>null, 'remaining'=>0, 'progress'=>100];
    }

    public static function notifications($customer)
    {
        $db = Yii::app()->db;
        $daily = $db->createCommand("SELECT n.*,s.order_id,'daily' AS kind FROM customer_notifications n
            JOIN daily_statements s ON s.id=n.statement_id WHERE n.customer_account_id=:c")
            ->queryAll(true, [':c'=>$customer->id]);
        $receipts = $db->createCommand("SELECT o.id AS order_id,o.order_no,b.net_received_total,
            o.planned_checkin_date,
            (SELECT COUNT(DISTINCT e.service_date) FROM expense_items e WHERE e.order_id=o.id AND e.category='room'
                AND e.entry_type='charge' AND NOT EXISTS (SELECT 1 FROM expense_items rev WHERE rev.reversal_of_id=e.id)) AS nights,
            (SELECT GROUP_CONCAT(DISTINCT CONCAT(s.room_no_snapshot,' · ',s.room_type_name_snapshot)
                ORDER BY s.room_no_snapshot SEPARATOR ' / ') FROM order_rooms s
                WHERE s.order_id=o.id AND s.status='ended' AND s.actual_checkin_at IS NOT NULL) AS rooms,
            b.settled_at AS created_at,f.read_at,f.rating,f.review_text,
            CASE WHEN o.member_id=:m AND o.member_level_snapshot IS NOT NULL THEN " . self::POINTS .
            ' END AS points' . self::SETTLED . " LEFT JOIN departure_feedback f ON f.order_id=o.id
            WHERE o.status='checked_out' AND o.customer_account_id=:c")
            ->queryAll(true, [':c'=>$customer->id, ':m'=>$customer->member_id]);
        foreach ($receipts as &$row) {
            $row['id'] = 'departure:' . $row['order_id'];
            $row['kind'] = 'departure';
            $row['message'] = '您已顺利离店，本次实付 ¥' . $row['net_received_total'] . '。感谢入住' . Yii::app()->params['brand']['name'] . '，祝您一路顺风！';
            if ($row['points'] !== null) {
                $row['points'] = (int)$row['points'];
                $row['message'] .= ' 本次获得 ' . $row['points'] . ' 积分。';
                if (!$row['rating']) { $row['message'] .= ' 欢迎写下您的入住感受。'; }
            }
        }
        unset($row);
        $rows = array_merge(LostItemService::notices($customer->id), $receipts, $daily);
        usort($rows, static function ($a, $b) { return strcmp($b['created_at'], $a['created_at']); });
        return $rows;
    }

    public static function markRead($customer, $id)
    {
        if (is_string($id) && preg_match('/^lost:([1-9][0-9]*)$/D', $id, $match)) {
            LostItemService::markRead($match[1], $customer->id);
            return;
        }
        if (is_string($id) && preg_match('/^departure:([1-9][0-9]*)$/D', $id, $match)) {
            self::receipt($customer, $match[1]);
            self::recordRead($match[1]);
            return;
        }
        Yii::app()->db->createCommand()->update('customer_notifications', ['read_at'=>HotelDate::now()],
            'id=:id AND customer_account_id=:c AND read_at IS NULL', [':id'=>(int)$id, ':c'=>$customer->id]);
    }

    private static function receipt($customer, $orderId)
    {
        $order = Yii::app()->db->createCommand('SELECT o.member_id,o.member_level_snapshot' . self::SETTLED . "
            WHERE o.id=:o AND o.customer_account_id=:c AND o.status='checked_out'")
            ->queryRow(true, [':o'=>$orderId, ':c'=>$customer->id]);
        if (!$order) { throw new HotelException('离店回执不存在', 404); }
        return $order;
    }

    private static function recordRead($orderId)
    {
        Yii::app()->db->createCommand('INSERT INTO departure_feedback (order_id,read_at) VALUES (:o,:t)
            ON DUPLICATE KEY UPDATE read_at=read_at')->execute([':o'=>$orderId, ':t'=>HotelDate::now()]);
    }

    public static function review($customer, $orderId, $stars, $text)
    {
        $order = self::receipt($customer, $orderId);
        if (!$customer->member_id || $order['member_id'] != $customer->member_id || !$order['member_level_snapshot']) {
            throw new HotelException('仅本单结账会员可评价本人订单', 403);
        }
        if ((!is_int($stars) && !is_string($stars)) || !preg_match('/^[1-5]$/D', (string)$stars)) {
            throw new HotelException('请选择 1 至 5 星', 422);
        }
        if (!is_string($text) || mb_strlen(trim($text), 'UTF-8') > 500) {
            throw new HotelException('评价请控制在 500 字以内', 422);
        }
        $db = Yii::app()->db;
        $tx = $db->beginTransaction();
        try {
            self::recordRead($orderId);
            $saved = $db->createCommand()->update('departure_feedback', [
                'rating'=>(int)$stars, 'review_text'=>trim($text), 'reviewed_at'=>HotelDate::now(),
            ], 'order_id=:o AND rating IS NULL', [':o'=>$orderId]);
            if (!$saved) { throw new HotelException('这笔订单已经评价过了', 409); }
            $tx->commit();
        } catch (Throwable $e) {
            $tx->rollback();
            throw $e;
        }
    }

    public static function managerReviews($start, $end, $keyword = '', &$paging = null)
    {
        $paging ??= HotelSearch::page(1);
        $params = [':s'=>$start, ':e'=>HotelDate::addDays($end,1)];
        $filter = '';
        if ($keyword !== '') {
            $filter = ' AND ' . HotelSearch::matches(['review_text','rating','reviewed_at']);
            $params[':kw'] = HotelSearch::like($keyword);
        }
        return HotelSearch::queryPage("SELECT rating,review_text,reviewed_at FROM departure_feedback
            WHERE reviewed_at>=:s AND reviewed_at<:e $filter ORDER BY reviewed_at DESC,order_id DESC", $params, $paging);
    }
}
