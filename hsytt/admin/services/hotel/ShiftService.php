<?php
/** 交班按经办人结算，流水游标避免同一秒交接、跨午夜时重记或漏记。 */
class ShiftService
{
    public static function preview($id)
    {
        $db = Yii::app()->db;
        $day = HotelDate::getOpenBusinessDate();
        $prev = $db->createCommand('SELECT * FROM shift_reports WHERE operator_id=:u ORDER BY id DESC LIMIT 1')->queryRow(true,[':u'=>$id]);
        $since = $prev['closed_at'] ?? min($day,date('Y-m-d',strtotime(HotelDate::now()))).' 00:00:00';
        $logs = $db->createCommand("SELECT COALESCE(SUM(action='check_in'),0) arrivals, COALESCE(SUM(action='checkout_settle'),0) departures,
            COALESCE(MAX(id),0) last_log_id FROM operation_logs WHERE operator_id=:u AND result='success' AND id>:i AND created_at>=:s")
            ->queryRow(true,[':u'=>$id,':i'=>$prev['last_log_id'] ?? 0,':s'=>$since]);
        $cash = $db->createCommand("SELECT COALESCE(SUM(IF(direction='receipt',amount,0)),0) receipts,
            COALESCE(SUM(IF(method='cash' AND direction='receipt',amount,0)),0) cash_receipts,
            COALESCE(SUM(IF(method='cash' AND direction='refund',amount,0)),0) cash_refunds,
            COALESCE(SUM(IF(direction='refund',amount,0)),0) refunds, COALESCE(MAX(id),0) last_payment_id
            FROM payments WHERE operator_id=:u AND id>:i AND paid_at>=:s")
            ->queryRow(true,[':u'=>$id,':i'=>$prev['last_payment_id'] ?? 0,':s'=>$since]);
        $opening = $prev['counted_cash'] ?? $prev['expected_cash'] ?? '0.00';
        return ['business_date'=>$day,'operator_id'=>$id,'started_at'=>$since,'opening_float'=>$opening,
            'expected_cash'=>self::expectedCash($opening, $cash),
            'last_log_id'=>max($logs['last_log_id'],$prev['last_log_id'] ?? 0),
            'last_payment_id'=>max($cash['last_payment_id'],$prev['last_payment_id'] ?? 0)] + $cash + $logs;
    }

    private static function expectedCash($opening, array $totals)
    {
        return HotelMoney::add(HotelMoney::sub($opening,$totals['cash_refunds']),$totals['cash_receipts']);
    }

    public static function close($id,$note,$startedAt,$openingFloat='0',$countedCash=null)
    {
        $tx = HotelTransaction::begin();
        try {
            $data = self::preview($id);
            $note = trim($note);
            if ($note==='' || mb_strlen($note)>1000) { throw new HotelException('请填写交接事项，最多1000字',422); }
            if ($startedAt!==$data['started_at'] || $startedAt>=HotelDate::now()) { throw new HotelException('班次已变化，请刷新后核对',409); }
            $opening=HotelMoney::normalize($openingFloat);
            $expected=self::expectedCash($opening,$data);
            $counted=$countedCash===null?null:HotelMoney::normalize($countedCash);
            if (HotelMoney::cmp($opening,'0')<0 || ($counted!==null && HotelMoney::cmp($counted,'0')<0)) {
                throw new HotelException('备用金和实点现金不能为负数',422);
            }
            $row=['closed_at'=>HotelDate::now(),'handover'=>$note,'opening_float'=>$opening,'expected_cash'=>$expected,
                'counted_cash'=>$counted,'cash_variance'=>$counted===null?null:HotelMoney::sub($counted,$expected)] + $data;
            Yii::app()->db->createCommand()->insert('shift_reports',$row);
            OperationLogService::recordSuccess('settlement','handover','shift_reports',Yii::app()->db->getLastInsertID(),null,array_diff_key($row,['handover'=>true]));
            $tx->commit();
        } catch (Throwable $e) { $tx->rollback(); throw $e; }
    }
}
