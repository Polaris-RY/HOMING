<?php
/**
 * 客户在线端门户控制器 (D01)
 * 支持客户独立注册/登录、查询可用房型与客房、提交在线预订（仅记录不在线支付）、查看与取消本人订单。
 */
class HotelPortalController extends HotelPortalBaseController
{
    public function actionIndex($checkin = '', $checkout = '')
    {
        $this->pageTitle = '在线查房与预订';
        $openDate = HotelDate::getOpenBusinessDate();
        $inDate = $checkin === '' ? $openDate : $checkin;
        $outDate = $checkout === '' && HotelDate::isValidDate($inDate) ? HotelDate::addDays($inDate, 1) : $checkout;
        $error = '';
        $rooms = [];
        try {
            RoomTypeInventoryService::validateDates($inDate, $outDate);
            if ($inDate < $openDate) { throw new HotelException('请选择开放营业日或之后的日期入住。', 422); }
            $rooms = RoomTypeInventoryService::available($inDate, $outDate);
            usort($rooms, static function ($a, $b) { return HotelMoney::cmp($a['base_price'], $b['base_price']); });
        } catch (HotelException $e) { $error = $e->getMessage(); }
        $this->render('index', array(
            'customer' => $this->currentCustomer,
            'checkin' => $inDate,
            'checkout' => $outDate,
            'rooms' => $rooms,
            'openDate' => $openDate,
            'dateError' => $error,
            'nights' => $error ? 0 : HotelDate::nightsBetween($inDate, $outDate),
        ));
    }

    public function actionAvailable($checkin = '', $checkout = '')
    {
        try {
            $rooms = RoomTypeInventoryService::available(trim((string)$checkin), trim((string)$checkout));
            $this->renderJsonSuccess(array('room_types' => $rooms), '查询成功');
        } catch (Exception $e) {
            $this->renderJsonError($e->getMessage(), 422);
        }
    }

    public function actionLogin()
    {
        if ($this->currentCustomer && !Yii::app()->request->getIsPostRequest()) {
            $this->redirect(array('hotelPortal/index'));
            return;
        }
        $error = '';
        if (Yii::app()->request->getIsPostRequest()) {
            $p = $this->getRequestPayload();
            try {
                $acc = HotelAuth::loginCustomer($p['username'] ?? '', $p['password'] ?? '');
                OperationLogService::recordSuccess('portal', 'customer_login', 'customer_accounts', $acc->id, null, array('username' => $acc->username));
                if ($this->isJsonOrAjax()) {
                    $this->renderJsonSuccess(array('redirect' => $this->createUrl('hotelPortal/index')), '登录成功');
                    return;
                }
                $this->redirect(array('hotelPortal/index'));
                return;
            } catch (Exception $e) {
                if ($this->isJsonOrAjax()) {
                    $this->renderJsonError($e->getMessage(), $e instanceof HotelException ? $e->httpStatus : 401);
                    return;
                }
                $error = $e->getMessage();
            }
        }
        $this->render('login', array('error' => $error, 'csrf' => HotelAuth::csrfToken()));
    }

    public function actionRegister()
    {
        $error = '';
        if (Yii::app()->request->getIsPostRequest()) {
            $p = $this->getRequestPayload();
            $tx = HotelTransaction::begin();
            try {
                $pwd = (string)($p['password'] ?? '');
                if (strlen($pwd) < 6) {
                    throw new HotelException('密码至少需要 6 位', 422, array('password' => '密码至少 6 位'));
                }
                $phone = trim((string)($p['phone'] ?? ''));
                $acc = new HotelCustomerAccount();
                $acc->username = strtolower(trim((string)($p['username'] ?? '')));
                $acc->password_hash = password_hash($pwd, PASSWORD_BCRYPT);
                $acc->display_name = trim((string)($p['display_name'] ?? ''));
                $acc->phone = $phone;
                $acc->status = HotelCustomerAccount::STATUS_ACTIVE;
                // 会员须经前台核验绑定，不能凭自填手机号取得他人身份。
                if (!$acc->save()) {
                    throw new HotelException($acc->getFirstErrorMessage(), 422, $acc->getFlatErrors());
                }
                $tx->commit();
                HotelAuth::loginCustomer($acc->username, $pwd);
                OperationLogService::recordSuccess('portal', 'customer_register', 'customer_accounts', $acc->id, null, array('username' => $acc->username));
                if ($this->isJsonOrAjax()) {
                    $this->renderJsonSuccess(array('redirect' => $this->createUrl('hotelPortal/index')), '注册成功');
                    return;
                }
                $this->redirect(array('hotelPortal/index'));
                return;
            } catch (Exception $e) {
                if ($tx->active) { $tx->rollback(); }
                if ($this->isJsonOrAjax()) {
                    $this->renderJsonError($e->getMessage(), $e instanceof HotelException ? $e->httpStatus : 422, $e instanceof HotelException ? $e->fieldErrors : array());
                    return;
                }
                $error = $e->getMessage();
            }
        }
        $this->render('register', array('error' => $error, 'csrf' => HotelAuth::csrfToken()));
    }

    public function actionLogout()
    {
        HotelAuth::logoutCustomer();
        $this->redirect(array('hotelPortal/index'));
    }

    public function actionBook()
    {
        $p = $this->getRequestPayload();
        try {
            $p['source'] = HotelOrder::SOURCE_ONLINE;
            $p['customer_account_id'] = $this->currentCustomer->id;
            $p['contact_name'] = trim((string)($p['contact_name'] ?? '')) ?: $this->currentCustomer->display_name;
            $p['contact_phone'] = trim((string)($p['contact_phone'] ?? '')) ?: $this->currentCustomer->phone;
            $p['member_id'] = $this->currentCustomer->member_id;
            $res = ReservationService::createReservation($p, 'customer', $this->currentCustomer->id);
            $this->renderJsonSuccess($res, '在线预订提交成功（到店前台办理入住与押金）', 201);
        } catch (Exception $e) {
            $this->renderJsonError($e->getMessage(), $e instanceof HotelException ? $e->httpStatus : 422, $e instanceof HotelException ? $e->fieldErrors : array());
        }
    }

    public function actionMyOrders($statement_order = 0)
    {
        $this->pageTitle = '我的在线预订';
        $orders = HotelOrder::model()->with('segments')->findAll(array(
            'condition' => 't.customer_account_id = :cid',
            'params' => array(':cid' => $this->currentCustomer->id),
            'order' => 't.id DESC',
        ));
        $selected = null;
        $statements = array();
        foreach ($orders as $order) {
            if ((int)$order->id === (int)$statement_order) {
                $selected = $order;
                $statements = DailyStatementService::forCustomer($order->id, $this->currentCustomer->id);
                break;
            }
        }
        $this->render('my_orders', array('customer' => $this->currentCustomer, 'orders' => $orders,
            'selected' => $selected, 'statements' => $statements));
    }

    public function actionCancelOrder()
    {
        $p = $this->getRequestPayload();
        try {
            $res = ReservationService::cancelReservation(
                (int)($p['order_id'] ?? 0),
                $p['cancel_reason'] ?? '客户在线自助取消',
                'customer',
                $this->currentCustomer->id
            );
            $this->renderJsonSuccess($res, '预订已取消');
        } catch (Exception $e) {
            $this->renderJsonError($e->getMessage(), $e instanceof HotelException ? $e->httpStatus : 422);
        }
    }
    public function actionOrder($order_id = 0)
    {
        try {
            $order = HotelOrder::model()->findByPk((int)$order_id);
            ReservationService::assertOwnership($order, 'customer', $this->currentCustomer->id);
            $data = ReservationService::formatOrderSummary($order_id);
            $data['bill'] = $order->bill ? $order->bill->attributes : null;
            $data['payments'] = PaymentService::summarizeOrderPayments($order_id);
            $this->renderJsonSuccess($data);
        } catch (Exception $e) { $this->renderJsonError($e->getMessage(), $e instanceof HotelException ? $e->httpStatus : 500); }
    }

    public function actionStatements($order_id = 0)
    {
        try {
            $this->renderJsonSuccess(DailyStatementService::forCustomer($order_id, $this->currentCustomer->id));
        } catch (Exception $e) { $this->renderJsonError($e->getMessage(), $e instanceof HotelException ? $e->httpStatus : 500); }
    }

    public function actionNotifications()
    {
        $this->renderJsonSuccess(array_slice(DepartureService::notifications($this->currentCustomer), 0, 100));
    }

    public function actionInbox()
    {
        $this->pageTitle = '我的消息与积分';
        $summary = DepartureService::summary($this->currentCustomer);
        $this->render('inbox', array(
            'summary'=>$summary,
            'growth'=>$summary['points'] === null ? null : DepartureService::growth($summary['points']),
            'member'=>$this->currentCustomer->member,
            'messages'=>DepartureService::notifications($this->currentCustomer),
        ));
    }

    public function actionNoticeCount()
    {
        $this->renderJsonSuccess(DepartureService::summary($this->currentCustomer));
    }

    public function actionReadNotification()
    {
        $p = $this->getRequestPayload();
        try {
            DepartureService::markRead($this->currentCustomer, $p['id'] ?? 0);
            $this->renderJsonSuccess(null, '已标记为已读');
        } catch (HotelException $e) { $this->renderJsonError($e->getMessage(), $e->httpStatus); }
    }

    public function actionReview()
    {
        $p = $this->getRequestPayload();
        try {
            DepartureService::review($this->currentCustomer, (int)($p['order_id'] ?? 0),
                $p['rating'] ?? null, $p['review_text'] ?? '');
            $this->renderJsonSuccess(null, '感谢您的反馈，期待下次相见！', 201);
        } catch (HotelException $e) { $this->renderJsonError($e->getMessage(), $e->httpStatus); }
    }

    public function actionPay()
    {
        $this->renderJsonError('该功能尚未开发，敬请期待，请到店办理付款', 501);
    }
}
