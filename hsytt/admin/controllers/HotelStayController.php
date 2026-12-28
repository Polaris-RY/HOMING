<?php
/**
 * 入住、换房、续住与历史住客控制器
 */
class HotelStayController extends HotelBaseController
{
    public function actionIndex($q = '', $start_date = '', $end_date = '', $stay_id = 0)
    {
        $staff = $this->requirePerm('stay.view');
        if ($start_date!=='' || $end_date!=='') {
            $this->redirect(['hotelStay/history','q'=>$q,'start_date'=>$start_date,'end_date'=>$end_date]);
        }
        $desk=HotelAuth::can('stay.write',$staff);
        $this->pageTitle = $desk ? ($stay_id?'换房与续住':'办理入住') : '住客查询';
        $openDate = HotelDate::getOpenBusinessDate();

        $q = HotelSearch::keyword($q);
        $condition=$desk ? "t.status='reserved'" : "t.status IN ('reserved','checked_in')";
        $params=[];
        if ((int)$stay_id) {
            $condition="t.status='checked_in' AND t.id=:id";
            $params=[':id'=>(int)$stay_id];
        } elseif ($q!=='') {
            $condition.=' AND EXISTS (SELECT 1 FROM orders o WHERE o.id=t.id AND '.HotelSearch::orderCondition().')';
            $params[':kw']=HotelSearch::like($q);
        }
        $activeOrders = HotelOrder::model()->with('segments','segments.guests','member')->findAll([
            'condition'=>$condition,'params'=>$params,'order'=>'t.planned_checkin_date,t.expected_arrival_time,t.id']);
        if ($desk && !(int)$stay_id) {
            $this->render('arrivals',['orders'=>$activeOrders,'day'=>$openDate,'q'=>$q]);
            return;
        }
        $this->render('index', array(
            'staff' => $staff,
            'openDate' => $openDate,
            'activeOrders' => $activeOrders,
            'q' => $q,
        ));
    }

    public function actionHistory($q='', $status='', $start_date='', $end_date='', $basis='arrival', $type_id=0, $page=1)
    {
        $this->requirePerm('stay.view');
        $this->requirePerm('billing.view');
        $this->pageTitle = '订单与账单查询';
        $q = HotelSearch::keyword($q);
        if (($start_date!=='' && !HotelDate::isValidDate($start_date)) || ($end_date!=='' && !HotelDate::isValidDate($end_date))
            || ($start_date!=='' && $end_date!=='' && $end_date<$start_date)) {
            throw new CHttpException(422,'请核对查询起止日期');
        }
        $bases = ['arrival'=>'计划入住日期','created'=>'下单日期','checked_in'=>'实际入住日期','settled'=>'结账日期'];
        $statuses = [''=>'全部状态'] + HotelOrder::statusLabels() + ['settled'=>'已结账'];
        if (!isset($bases[$basis],$statuses[$status])) { throw new CHttpException(422,'查询条件不正确'); }
        $type = $type_id ? HotelRoomType::model()->findByPk((int)$type_id) : null;
        if ($type_id && !$type) { throw new CHttpException(404,'房型不存在'); }
        $filters = compact('q','start_date','end_date','basis','status');
        if ($type) { $filters['type_id'] = $type->id; }
        $paging = HotelSearch::page($page);
        $history = ReportService::searchGuestHistory($q,$start_date,$end_date,$filters,$paging);
        $this->render('history',compact('history','filters','paging','bases','statuses','type'));
    }

    public function actionCheckIn($order_id = 0)
    {
        $staff = $this->requirePerm('stay.write');
        if (Yii::app()->request->getIsPostRequest()) {
            $p = $this->getRequestPayload();
            try {
                $oid = GuestInput::positiveId($p['order_id'] ?? $order_id, 'order_id', '订单');
                if (!is_array($p['guests_by_segment'] ?? null) || !is_array($p['assignments'] ?? [])
                    || (isset($p['deposit']) && !is_array($p['deposit']))) {
                    throw new HotelException('入住资料格式不正确，请核对住客、房号和押金', 422);
                }
                $simFault = !empty($p['simulate_fault']);
                $res = StayService::checkIn($oid, $p['guests_by_segment'], $p['deposit'] ?? null, $staff->id, $simFault, $p['assignments'] ?? [], $p['group_name'] ?? null);
                $this->renderJsonSuccess($res, '入住办理成功');
            } catch (Exception $e) {
                $this->respondException($e);
            }
            return;
        }
        $order = HotelOrder::model()->with('segments', 'segments.room', 'segments.roomType', 'member')->findByPk((int)$order_id);
        if (!$order) {
            throw new CHttpException(404, '订单不存在');
        }
        $this->pageTitle = '办理入住 · ' . $order->order_no;
        $this->render('checkin', ['order'=>$order,'staff'=>$staff,'paid'=>PaymentService::summarizeOrderPayments($order->id)['net_received_total'],
            'estimate'=>ReservationService::formatOrderSummary($order->id)['estimated_receivable_total']]);
    }

    public function actionPreviewChangeRoom($order_id = 0, $from_segment_id = 0, $to_room_id = 0, $effective_date = '')
    {
        $this->requirePerm('stay.view');
        try {
            $eff = trim((string)$effective_date) ?: HotelDate::getOpenBusinessDate();
            $res = StayService::previewRoomChange((int)$order_id, (int)$from_segment_id, (int)$to_room_id, $eff);
            $this->renderJsonSuccess($res, '预览成功');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionChangeRoom()
    {
        $this->runStaffAction('stay.write', static fn($p,$id) => StayService::changeRoom(
            (int)($p['order_id'] ?? 0), (int)($p['from_segment_id'] ?? 0), (int)($p['to_room_id'] ?? 0),
            trim($p['effective_date'] ?? '') ?: HotelDate::getOpenBusinessDate(), $p['change_reason'] ?? '', $id
        ), '换房办理成功');
    }

    public function actionExtend()
    {
        $this->runStaffAction('stay.write', static fn($p,$id) => StayService::extendStay(
            (int)($p['order_id'] ?? 0), trim($p['new_checkout_date'] ?? ''), [], $p['reason'] ?? '客人续住', $id
        ), '续住办理成功');
    }

    public function actionDecryptDocument()
    {
        $staff = $this->requirePerm('guest.decrypt_doc');
        $p = $this->getRequestPayload();
        $guestId = (int)($p['guest_id'] ?? 0);
        $guest = HotelGuest::model()->findByPk($guestId);
        if (!$guest) {
            $this->renderJsonError('住客记录不存在', 404);
            return;
        }
        $plain = HotelCrypto::decryptDocument($guest->document_no_encrypted);
        OperationLogService::recordSuccess('reservation', 'decrypt_guest_doc', 'guests', $guest->id, null, array('guest_name' => $guest->name), '高权限查看住客证件原文');
        $this->renderJsonSuccess(array('guest_id' => $guest->id, 'document_no' => $plain), '已记录证件查看审计日志');
    }
    public function actionWelcome()
    {
        $this->runStaffAction('stay.write', static fn($p) => GuestCareService::welcome($p));
    }

    public function actionAssignRooms()
    {
        $this->runStaffAction('stay.write', static fn($p,$id) => RoomAssignmentService::assign(
            (int)($p['order_id'] ?? 0), (array)($p['assignments'] ?? []), $id
        ));
    }
    public function actionBindMember()
    {
        $this->runStaffAction('stay.write', static fn($p,$id) => GuestIdentityService::bindOrderMember(
            (int)($p['order_id'] ?? 0), (int)($p['member_id'] ?? 0), $id
        ));
    }
}
