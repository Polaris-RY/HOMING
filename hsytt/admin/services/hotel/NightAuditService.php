<?php
/**
 * 每日夜审服务（按连续营业日关闭，生成缺失房费，支持失败回滚与重试去重）
 */
class NightAuditService
{
    /**
     * 检查当日夜审前置状态（住中房态一致性、应推进分段、预计生成笔数）
     */
    public static function inspect($businessDate = null)
    {
        $openDate = HotelDate::getOpenBusinessDate();
        $targetDate = $businessDate ?: $openDate;
        if (!HotelDate::isValidDate($targetDate)) {
            throw new HotelException('营业日格式非法', 422);
        }
        $anomalies = self::detectAnomalies();
        $dueSegs = self::findEligibleSegments($targetDate);
        $missingCount = 0;
        $lines = [];
        $estReceivable = '0.00';
        foreach ($dueSegs as $seg) {
            $ck = BillingService::roomChargeKey($seg->id, $targetDate);
            $exists = Yii::app()->db->createCommand('SELECT id FROM expense_items WHERE charge_key=:ck LIMIT 1')->queryScalar(array(':ck' => $ck));
            $lines[] = ['room'=>$seg->room_no_snapshot,'order'=>$seg->order->order_no,'id'=>$seg->order_id,'rate'=>$seg->nightly_rate,'posted'=>(bool)$exists];
            if (!$exists) {
                $missingCount++;
                $calc = BillingService::calculateLine('1.00', $seg->nightly_rate, '1.0000');
                $estReceivable = HotelMoney::add($estReceivable, $calc['receivable_amount']);
            }
        }
        return array(
            'open_business_date' => $openDate,
            'target_date' => $targetDate,
            'is_sequential' => ($targetDate === $openDate),
            'anomalies' => $anomalies,
            'lines'=>$lines,
            'attention'=>Yii::app()->db->createCommand("SELECT r.room_no,w.status FROM service_records w JOIN rooms r ON r.id=w.room_id
                WHERE w.service_type='maintenance' AND w.status IN ('pending','processing') ORDER BY r.room_no")->queryAll(),
            'eligible_segment_count' => count($dueSegs),
            'pending_charge_count' => $missingCount,
            'estimated_receivable' => $estReceivable,
        );
    }

    /**
     * 执行指定营业日夜审
     */
    public static function run($operatorId, $businessDate = null, $simulateFault = false)
    {
        $tx = HotelTransaction::begin();
        $targetDate = $businessDate ?: HotelDate::getOpenBusinessDate();
        try {
            $existing = HotelNightAudit::model()->find('business_date=:d', array(':d'=>$targetDate));
            if ($existing && $existing->status === 'completed') {
                $tx->commit();
                return $existing->attributes;
            }
            self::validateAuditDate($targetDate);
            $audit = self::prepareAudit($targetDate, $operatorId, $existing);
            StayService::advanceDueExtensions($targetDate, $operatorId);
            $anomalies = self::detectAnomalies();
            if ($anomalies) { throw new HotelException('夜审中止：' . implode('；', $anomalies), 409); }
            self::postNightCharges($audit, $operatorId, $simulateFault);
            DailyStatementService::freezeForAudit($audit->id, $targetDate);
            $audit->status = 'completed';
            $audit->finished_at = HotelDate::now();
            $audit->save(false);
            $next = HotelDate::addDays($targetDate, 1);
            StayService::advanceDueExtensions($next, $operatorId);
            Yii::app()->db->createCommand()->update('hotel_business_state',
                array('open_business_date'=>$next), 'id=1');
            OperationLogService::recordSuccess('settlement','night_audit','night_audits',
                $audit->id, null, array('business_date'=>$targetDate));
            $tx->commit();
            return $audit->attributes;
        } catch (Exception $e) {
            $tx->rollback();
            if (isset($audit)) { self::recordFailedAttempt($targetDate, $operatorId, $e->getMessage()); }
            throw $e;
        }
    }

    private static function validateAuditDate($date)
    {
        if (!HotelDate::isValidDate($date) || $date !== HotelDate::getOpenBusinessDate()) {
            throw new HotelException('必须按开放营业日连续夜审，不能跳日或回写', 409);
        }
        $test = Yii::app()->params['hotel']['env'] === 'test';
        if (!$test && $date >= date('Y-m-d')) {
            throw new HotelException('须到次日零点之后才能关闭营业日', 409);
        }
    }

    private static function prepareAudit($date, $operatorId, $existing)
    {
        $audit = $existing ?: new HotelNightAudit();
        if (!$existing) { $audit->audit_no = HotelCodeGenerator::nextCode('AUD'); }
        $audit->business_date = $date;
        $audit->status = 'running';
        $audit->attempt_count = $existing ? (int)$audit->attempt_count + 1 : 1;
        $audit->started_at = HotelDate::now();
        $audit->finished_at = null;
        $audit->operator_id = $operatorId;
        $audit->error_message = null;
        $audit->save(false);
        return $audit;
    }

    private static function postNightCharges(HotelNightAudit $audit, $operatorId, $simulateFault)
    {
        $audit->generated_count = 0;
        $audit->generated_original_total = '0.00';
        $audit->generated_receivable_total = '0.00';
        foreach (self::findEligibleSegments($audit->business_date) as $seg) {
            $item = BillingService::ensureRoomNightCharge($seg, $audit->business_date,
                $audit->business_date, HotelExpenseItem::SRC_NIGHT_AUDIT, $operatorId, $audit->id);
            if ($item) {
                $audit->generated_count++;
                $audit->generated_original_total = HotelMoney::add($audit->generated_original_total, $item->original_amount);
                $audit->generated_receivable_total = HotelMoney::add($audit->generated_receivable_total, $item->receivable_amount);
            }
            if ($simulateFault && Yii::app()->params['hotel']['env'] === 'test') {
                throw new HotelException('测试故障注入：夜审中断', 500);
            }
        }
    }

    private static function recordFailedAttempt($date, $operatorId, $message)
    {
        $tx = HotelTransaction::begin();
        try {
            $existing = HotelNightAudit::model()->find('business_date=:d', array(':d'=>$date));
            if (!$existing || $existing->status !== 'completed') {
                $audit = self::prepareAudit($date, $operatorId, $existing);
                $audit->status = 'failed';
                $audit->error_message = mb_substr($message, 0, 1000, 'UTF-8');
                $audit->finished_at = HotelDate::now();
                $audit->save(false);
            }
            $tx->commit();
        } catch (Exception $e) { $tx->rollback(); throw $e; }
    }





    private static function detectAnomalies()
    {
        $errors = array();
        $badOccupied = Yii::app()->db->createCommand(
            "SELECT r.room_no FROM rooms r WHERE r.current_status='occupied' AND NOT EXISTS (SELECT 1 FROM order_rooms s WHERE s.room_id=r.id AND s.status='active')"
        )->queryColumn();
        if (!empty($badOccupied)) {
            $errors[] = '以下房间为在住状态但无有效住宿分段：' . implode(',', $badOccupied);
        }
        $badActive = Yii::app()->db->createCommand(
            "SELECT r.room_no FROM order_rooms s INNER JOIN rooms r ON r.id=s.room_id WHERE s.status='active' AND r.current_status<>'occupied'"
        )->queryColumn();
        if (!empty($badActive)) {
            $errors[] = '以下房间存在 active 分段但物理房态非在住：' . implode(',', $badActive);
        }
        $noGuests = Yii::app()->db->createCommand(
            "SELECT s.room_no_snapshot FROM order_rooms s WHERE s.status='active' AND NOT EXISTS (SELECT 1 FROM guests g WHERE g.order_room_id=s.id)"
        )->queryColumn();
        if (!empty($noGuests)) {
            $errors[] = '以下在住房间缺少住客登记：' . implode(',', $noGuests);
        }
        $overdue = Yii::app()->db->createCommand("SELECT room_no_snapshot FROM order_rooms
            WHERE status='active' AND planned_end_date<=:d")->queryColumn(array(':d'=>HotelDate::getOpenBusinessDate()));
        if ($overdue) { $errors[] = '超期未退房，请前台续住或退房：'.implode('、',$overdue); }
        $noShows = Yii::app()->db->createCommand("SELECT order_no FROM orders
            WHERE status='reserved' AND planned_checkin_date<=:d")->queryColumn(array(':d'=>HotelDate::getOpenBusinessDate()));
        if ($noShows) { $errors[] = '应到未到，请前台核实后入住或取消：'.implode('、',$noShows); }
        $unbalanced = Yii::app()->db->createCommand("SELECT b.bill_no FROM bills b WHERE b.status='settled' AND
            (b.receivable_total<>b.net_received_total OR b.receivable_total<>(SELECT COALESCE(SUM(e.receivable_amount),0) FROM expense_items e WHERE e.order_id=b.order_id)
            OR b.net_received_total<>(SELECT COALESCE(SUM(IF(p.direction='receipt',p.amount,-p.amount)),0) FROM payments p WHERE p.order_id=b.order_id)) LIMIT 10")->queryColumn();
        if ($unbalanced) { $errors[]='已结账单与费用或实收不符：'.implode('、',$unbalanced); }
        return $errors;
    }

    private static function findEligibleSegments($targetDate)
    {
        return HotelOrderRoom::model()->with('order')->findAll(
            "t.status IN ('active','ended') AND t.planned_start_date <= :bd AND t.planned_end_date > :bd AND order.status IN ('checked_in','checked_out')",
            array(':bd' => $targetDate)
        );
    }
}
