<?php
class DailyStatementService
{
    public static function freezeForAudit($auditId, $date)
    {
        $orders = Yii::app()->db->createCommand("SELECT DISTINCT o.id,o.customer_account_id
            FROM orders o WHERE EXISTS (SELECT 1 FROM expense_items e
              WHERE e.order_id=o.id AND e.business_date=:d)
            OR EXISTS (SELECT 1 FROM order_rooms s WHERE s.order_id=o.id
              AND s.status IN ('active','ended') AND s.planned_start_date<=:d AND s.planned_end_date>:d)")
            ->queryAll(true, array(':d'=>$date));
        foreach ($orders as $order) { self::freezeOrder($order, $auditId, $date); }
    }

    private static function freezeOrder(array $order, $auditId, $date)
    {
        $db = Yii::app()->db;
        $exists = $db->createCommand('SELECT id FROM daily_statements WHERE order_id=:o AND business_date=:d')
            ->queryScalar(array(':o'=>$order['id'],':d'=>$date));
        if ($exists) { return; }
        $rows = $db->createCommand('SELECT e.*,s.room_no_snapshot FROM expense_items e
            LEFT JOIN order_rooms s ON s.id=e.order_room_id
            WHERE e.order_id=:o AND e.business_date=:d ORDER BY e.id')
            ->queryAll(true, array(':o'=>$order['id'],':d'=>$date));
        $totals = array('original_total'=>'0.00','discount_total'=>'0.00','receivable_total'=>'0.00');
        foreach ($rows as $row) {
            foreach (array('original','discount','receivable') as $key) {
                $totals[$key.'_total'] = HotelMoney::add($totals[$key.'_total'], $row[$key.'_amount']);
            }
        }
        $db->createCommand()->insert('daily_statements', array_merge($totals,
            array('order_id'=>$order['id'],'night_audit_id'=>$auditId,'business_date'=>$date)));
        $id = $db->getLastInsertID();
        foreach ($rows as $row) { self::freezeItem($id, $row); }
        if ($order['customer_account_id']) {
            $db->createCommand()->insert('customer_notifications', array(
                'customer_account_id'=>$order['customer_account_id'], 'statement_id'=>$id,
                'message'=>$date . ' 每日账单已生成，最终优惠及应收以退房账单为准。'));
        }
    }

    private static function freezeItem($id, array $row)
    {
        $item = array('statement_id'=>$id,'expense_item_id'=>$row['id']);
        foreach (array('room_no_snapshot','item_name','category','service_date',
            'original_amount','discount_amount','receivable_amount') as $key) {
            $item[$key] = $row[$key];
        }
        Yii::app()->db->createCommand()->insert('daily_statement_items', $item);
    }

    public static function forCustomer($orderId, $customerId)
    {
        $order = HotelOrder::model()->findByPk((int)$orderId);
        ReservationService::assertOwnership($order, 'customer', $customerId);
        $rows = Yii::app()->db->createCommand('SELECT * FROM daily_statements WHERE order_id=:o ORDER BY business_date')
            ->queryAll(true, array(':o'=>$orderId));
        foreach ($rows as &$row) {
            $row['items'] = Yii::app()->db->createCommand('SELECT * FROM daily_statement_items WHERE statement_id=:s ORDER BY id')
                ->queryAll(true, array(':s'=>$row['id']));
        }
        return $rows;
    }
}
