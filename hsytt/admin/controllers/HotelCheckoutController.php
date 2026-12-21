<?php
/**
 * 退房结算与打印账单控制器
 */
class HotelCheckoutController extends HotelBaseController
{
    public function actionIndex($order_id = 0)
    {
        $staff = $this->requirePerm('billing.view');
        $this->pageTitle = '退房结账';

        $checkedInOrders = HotelOrder::model()->with('segments')->findAll(array(
            'condition'=>"t.status='checked_in'", 'order'=>'t.id DESC',
        ));
        $settledBills = HotelBill::model()->with('order')->findAll(array(
            'condition'=>"t.status='settled'", 'order'=>'t.settled_at DESC', 'limit'=>30,
        ));

        $preview = null;
        $targetOrderId = (int)$order_id;
        if ($targetOrderId <= 0 && !empty($checkedInOrders)) {
            $targetOrderId = (int)$checkedInOrders[0]->id;
        }
        if ($targetOrderId > 0) {
            try {
                $preview = CheckoutService::previewCheckout($targetOrderId);
                $preview['bill'] = $preview['order']->bill;
            } catch (Exception $e) {
                $preview = null;
            }
        }

        $this->render('index', array(
            'staff' => $staff,
            'checkedInOrders' => $checkedInOrders,
            'settledBills' => $settledBills,
            'members' => $preview && HotelAuth::can('stay.write', $staff)
                ? HotelMember::model()->findAll(array('condition'=>"status='active'", 'order'=>'member_no')) : array(),
            'preview' => $preview,
        ));
    }

    public function actionPreview($order_id = 0)
    {
        $staff = $this->requirePerm('billing.view');
        try {
            $preview = CheckoutService::previewCheckout((int)$order_id);
            $bill = $preview['order']->bill;
            $this->renderJsonSuccess(array(
                'bill_no' => $bill ? $bill->bill_no : null,
                'bill_status' => $bill ? $bill->status : null,
                'pending_room_charges' => $preview['pending_room_charges'],
                'unresolved_services' => $preview['unresolved_services'],
                'expense_summary' => $preview['expense_summary'],
                'payment_summary' => $preview['payment_summary'],
                'balance_due' => $preview['balance_due'],
            ), '退房账单预览');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionSettle()
    {
        $staff = $this->requirePerm('checkout.write');
        $p = $this->getRequestPayload();
        try {
            $rk = trim((string)($p['settle_request_key'] ?? ($p['request_key'] ?? '')));
            $res = CheckoutService::settleCheckout(
                (int)($p['order_id'] ?? 0),
                $rk,
                $staff->id,
                $p['remark'] ?? ''
            );
            $this->renderJsonSuccess($res, '退房结账完成，相关客房已转待清洁');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionPrint($order_id = 0)
    {
        $this->requirePerm('billing.view');
        $order = HotelOrder::model()->with('segments', 'expenses', 'payments', 'bill')->findByPk((int)$order_id);
        if (!$order || !$order->bill) {
            throw new CHttpException(404, '账单不存在');
        }
        $this->pageTitle = '账单打印 · ' . $order->bill->bill_no;
        $this->render('print', array('order' => $order, 'bill' => $order->bill));
    }
}
