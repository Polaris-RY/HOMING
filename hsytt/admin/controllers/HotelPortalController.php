<?php
/**
 * 客户在线端门户控制器 (D01)：查房、购物车、演示支付、投诉报修和本人订单。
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
                $this->finishLogin($acc, 'customer_login', '登录成功');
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
                $pwd = strval($p['password'] ?? '');
                if (strlen($pwd) < 6) {
                    throw new HotelException('密码至少需要 6 位', 422, array('password' => '密码至少 6 位'));
                }
                $phone = GuestInput::phone($p['phone'] ?? '', true);
                $acc = new HotelCustomerAccount();
                $acc->username = strtolower(trim($p['username'] ?? ''));
                $acc->password_hash = password_hash($pwd, PASSWORD_BCRYPT);
                $acc->display_name = GuestInput::text($p['display_name'] ?? '', 'display_name', '姓名或称呼', 50, true);
                $acc->phone = $phone;
                $acc->status = HotelCustomerAccount::STATUS_ACTIVE;
                // 会员须经前台核验绑定，不能凭自填手机号取得他人身份。
                $acc->saveOrFail();
                $tx->commit();
                HotelAuth::loginCustomer($acc->username, $pwd);
                $this->finishLogin($acc, 'customer_register', '注册成功');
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

    private function finishLogin(HotelCustomerAccount $account, $action, $message)
    {
        OperationLogService::recordSuccess('portal', $action, 'customer_accounts', $account->id, null, ['username'=>$account->username]);
        $url = $this->createUrl('hotelPortal/index');
        if ($this->isJsonOrAjax()) {
            $this->renderJsonSuccess(['redirect'=>$url], $message);
        } else {
            $this->redirect($url);
        }
    }

    public function actionLogout()
    {
        HotelAuth::logoutCustomer();
        $this->redirect(array('hotelPortal/index'));
    }

    public function actionBook()
    {
        $this->renderJsonError('请先把房型加入购物车并完成预付，支付成功后才会生成预订',409);
    }

    public function actionMyOrders($statement_order = 0)
    {
        $this->pageTitle = '我的在线预订';
        $orders = HotelOrder::model()->with('segments','payments')->findAll(array(
            'condition' => 't.customer_account_id = :cid',
            'params' => array(':cid' => $this->currentCustomer->id),
            'order' => "(t.status='checked_in') DESC,t.id DESC",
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
        $records = Yii::app()->db->createCommand("SELECT w.id,w.service_no,w.status,w.complaint_type,w.description,w.problem_location,
                w.photo_path,w.result_note,w.created_at,s.room_no_snapshot AS room_no,s.order_id
            FROM service_records w LEFT JOIN order_rooms s ON s.id=w.order_room_id
            LEFT JOIN orders o ON o.id=s.order_id
            WHERE w.requested_customer_id=:c AND w.customer_visible=1 AND (o.customer_account_id=:c OR w.order_room_id IS NULL)
            ORDER BY w.id DESC")->queryAll(true,[':c'=>$this->currentCustomer->id]);
        $complaints = [];
        foreach ($records as $record) { $complaints[(int)$record['order_id']][] = $record; }
        $activeSegments = RoomStatusService::customerRooms($this->currentCustomer->id);
        $this->render('my_orders', array('customer' => $this->currentCustomer, 'orders' => $orders,
            'selected' => $selected, 'statements' => $statements, 'complaints'=>$complaints, 'activeSegments'=>$activeSegments));
    }

    public function actionCart()
    {
        $this->pageTitle = '购物车';
        $this->render('cart', ['customer'=>$this->currentCustomer]);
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
        $p = $this->getRequestPayload();
        try {
            if (($p['simulate_success'] ?? '') !== '1') { throw new HotelException('请先完成演示支付，再确认订单',422); }
            $roomRequests = is_array($p['room_requests'] ?? null) ? $p['room_requests'] : [];
            if (!$roomRequests) { throw new HotelException('购物车为空',422); }
            $p['source'] = HotelOrder::SOURCE_ONLINE;
            $p['customer_account_id'] = $this->currentCustomer->id;
            $p['contact_name'] = $p['contact_name'] ?? $this->currentCustomer->display_name;
            $p['contact_phone'] = $p['contact_phone'] ?? $this->currentCustomer->phone;
            $p['order_type'] = 'individual';
            $p['member_id'] = $this->currentCustomer->member_id;
            $p['planned_checkin_date'] = $p['planned_checkin_date'] ?? ($p['checkin'] ?? '');
            $p['planned_checkout_date'] = $p['planned_checkout_date'] ?? ($p['checkout'] ?? '');
            $payKey = $p['request_key'] ?? '';
            $p['request_key'] = $p['order_request_key'] ?? '';
            $summary = ReservationService::bookWithPrepayment($p, $this->currentCustomer->id, $payKey);
            $this->renderJsonSuccess($summary, '演示支付成功，预订已确认', 201);
        } catch (Exception $e) { $this->renderJsonError($e->getMessage(),$e instanceof HotelException?$e->httpStatus:422,$e instanceof HotelException?$e->fieldErrors:[]); }
    }

    public function actionComplaint()
    {
        $p = $this->getRequestPayload();
        $photoPath = null;
        try {
            $orderId = GuestInput::positiveId($p['order_id'] ?? null,'order_id','订单');
            $order = HotelOrder::model()->findByPk($orderId);
            ReservationService::assertOwnership($order,'customer',$this->currentCustomer->id);
            $segId = isset($p['order_room_id']) ? GuestInput::positiveId($p['order_room_id'],'order_room_id','在住房间') : null;
            $room = RoomStatusService::customerRoom($this->currentCustomer->id,$orderId,$segId);
            $kind = $p['complaint_type'] ?? '';
            if (!in_array($kind,['maintenance','cleaning','other'],true)) { throw new HotelException('问题类型无效',422); }
            $roomIssue = $kind !== 'other';
            $location = GuestInput::text($p['problem_location'] ?? '', 'problem_location','具体问题位置',200,$roomIssue);
            $description = $p['description'] ?? '';
            if (!is_string($description) || !preg_match('/\S/u',$description) || mb_strlen($description,'UTF-8')>1000) {
                throw new HotelException('请填写 1 至 1000 字的问题描述',422);
            }
            $photoPath = $this->saveComplaintPhoto($_FILES['photo'] ?? null, $roomIssue);
            $serviceType = $roomIssue ? $kind : HotelServiceRecord::TYPE_COMPLAINT;
            $service = RoomStatusService::createService(['request_key'=>'CUS-'.$this->currentCustomer->id.'-'.bin2hex(random_bytes(8)),
                'order_id'=>$orderId,'room_id'=>$room['room_id'],'order_room_id'=>$segId,'service_type'=>$serviceType,'service_scene'=>'in_stay',
                'complaint_type'=>$kind,'problem_location'=>$location,'photo_path'=>$photoPath,'requested_customer_id'=>$this->currentCustomer->id,
                'customer_visible'=>1,'description'=>$description,'priority'=>$roomIssue?'urgent':'normal'],null);
            $this->renderJsonSuccess(['id'=>$service['id'],'service_no'=>$service['service_no']],'问题已提交，客房部会跟进处理',201);
        } catch (Exception $e) {
            if ($photoPath !== null && is_file(ROOT_PATH.$photoPath)) { unlink(ROOT_PATH.$photoPath); }
            if ($e instanceof HotelException) { $this->renderJsonError($e->getMessage(),$e->httpStatus,$e->fieldErrors); }
            else { $this->renderJsonError('暂时无法提交，请稍后再试。',500); }
        }
    }

    private function saveComplaintPhoto($file, $required)
    {
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            if ($required) { throw new HotelException('维修和清扫问题必须上传现场图片',422); }
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5*1024*1024) {
            throw new HotelException('图片上传失败或超过5MB',422);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $ext = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
        if (!$ext) { throw new HotelException('仅支持 JPG、PNG 或 WebP 图片',422); }
        $path = '/uploads/complaint-'.date('YmdHis').'-'.bin2hex(random_bytes(5)).'.'.$ext;
        $dir = ROOT_PATH.'/uploads';
        if (!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir)) { throw new HotelException('图片目录创建失败',500); }
        if (!move_uploaded_file($file['tmp_name'],ROOT_PATH.$path)) { throw new HotelException('图片保存失败',500); }
        return $path;
    }
}
