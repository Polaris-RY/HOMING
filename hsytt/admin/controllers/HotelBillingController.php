<?php
/**
 * 消费记账、冲销与押金/收退款流水控制器
 */
class HotelBillingController extends HotelBaseController
{
    public function actionIndex($order_id = 0)
    {
        $staff = $this->requirePerm('billing.view');
        $this->pageTitle = '住中结算与账单';
        $openDate = HotelDate::getOpenBusinessDate();

        $orders = HotelOrder::model()->findAll(array(
            'condition' => "status IN ('reserved', 'checked_in')",
            'order' => "status='checked_in' DESC,id DESC",
        ));
        $orderId = (int)$order_id > 0 ? (int)$order_id : ($orders[0]->id ?? null);
        $selectedOrder = $orderId ? HotelOrder::model()->with('segments','expenses','payments','bill')->findByPk($orderId) : null;

        $expSum = $selectedOrder ? BillingService::expenseTotals($selectedOrder->expenses) : null;
        $paySum = $selectedOrder ? PaymentService::paymentTotals($selectedOrder->payments) : null;

        $events = $selectedOrder ? Yii::app()->db->createCommand("SELECT l.action,l.operator_name,l.created_at
            FROM operation_logs l WHERE l.result='success' AND (
                (l.target_type='orders' AND l.target_id=:id AND l.action IN ('create_reservation','assign_rooms','check_in','change_room','extend_stay','cancel_reservation','verify_member'))
                OR (l.target_type='bills' AND l.action='checkout_settle' AND l.target_id IN (SELECT id FROM bills WHERE order_id=:id)))
            ORDER BY l.id")->queryAll(true,[':id'=>$selectedOrder->id]) : [];

        $this->render('index', array(
            'stageDue'=>$selectedOrder && $selectedOrder->status==='checked_in' ? PaymentService::stageDue($selectedOrder->id) : '0.00',
            'sources'=>$selectedOrder ? array_column(Yii::app()->db->createCommand("SELECT e.id,s.room_no_snapshot,w.service_no,a.audit_no,u.real_name FROM expense_items e
                LEFT JOIN order_rooms s ON s.id=e.order_room_id LEFT JOIN service_records w ON w.id=e.service_record_id
                LEFT JOIN night_audits a ON a.id=e.night_audit_id JOIN users u ON u.id=e.created_by WHERE e.order_id=:id")->queryAll(true,[':id'=>$selectedOrder->id]),null,'id') : [],
            'staff' => $staff,
            'openDate' => $openDate,
            'orders' => $orders,
            'selectedOrder' => $selectedOrder,
            'events'=>$events,
            'expSum' => $expSum,
            'paySum' => $paySum,
        ));
    }

    public function actionAddExpense()
    {
        $this->runStaffAction('billing.write', [BillingService::class, 'addManualExpense'], '消费记账成功', 201);
    }

    public function actionReverseExpense()
    {
        $this->runStaffAction('billing.write', static fn($p,$id) => BillingService::reverseExpense(
            (int)($p['expense_id'] ?? 0), $p['remark'] ?? '', $p['request_key'] ?? '', $id
        ), '费用已全额冲销');
    }

    public function actionRecordPayment()
    {
        $this->runStaffAction('payment.write', [PaymentService::class, 'recordPayment'], '资金流水登记成功', 201);
    }
}
