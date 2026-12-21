<?php
/**
 * 消费记账、冲销与押金/收退款流水控制器
 */
class HotelBillingController extends HotelBaseController
{
    public function actionIndex($order_id = 0)
    {
        $staff = $this->requirePerm('billing.view');
        $this->pageTitle = '费用与收退款';
        $openDate = HotelDate::getOpenBusinessDate();

        $orders = HotelOrder::model()->findAll(array(
            'condition' => "status IN ('reserved', 'checked_in')",
            'order' => 'id DESC',
        ));
        $selectedOrder = null;
        if ((int)$order_id > 0) {
            $selectedOrder = HotelOrder::model()->with('segments', 'expenses', 'payments', 'bill')->findByPk((int)$order_id);
        } elseif (!empty($orders)) {
            $selectedOrder = HotelOrder::model()->with('segments', 'expenses', 'payments', 'bill')->findByPk((int)$orders[0]->id);
        }

        $expSum = $selectedOrder ? BillingService::summarizeOrderExpenses($selectedOrder->id) : null;
        $paySum = $selectedOrder ? PaymentService::summarizeOrderPayments($selectedOrder->id) : null;

        $this->render('index', array(
            'staff' => $staff,
            'openDate' => $openDate,
            'orders' => $orders,
            'selectedOrder' => $selectedOrder,
            'expSum' => $expSum,
            'paySum' => $paySum,
        ));
    }

    public function actionAddExpense()
    {
        $staff = $this->requirePerm('billing.write');
        $p = $this->getRequestPayload();
        try {
            $res = BillingService::addManualExpense($p, $staff->id);
            $this->renderJsonSuccess($res, '消费记账成功', 201);
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionReverseExpense()
    {
        $staff = $this->requirePerm('billing.write');
        $p = $this->getRequestPayload();
        try {
            $res = BillingService::reverseExpense(
                (int)($p['expense_id'] ?? 0),
                $p['remark'] ?? '',
                $p['request_key'] ?? '',
                $staff->id
            );
            $this->renderJsonSuccess($res, '费用已全额冲销');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionRecordPayment()
    {
        $staff = $this->requirePerm('payment.write');
        $p = $this->getRequestPayload();
        try {
            $res = PaymentService::recordPayment($p, $staff->id);
            $this->renderJsonSuccess($res, '资金流水登记成功', 201);
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }
}
