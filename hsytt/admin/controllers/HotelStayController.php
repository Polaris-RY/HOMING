<?php
/**
 * 入住、换房、续住与历史住客控制器
 */
class HotelStayController extends HotelBaseController
{
    public function actionIndex($q = '', $start_date = '', $end_date = '')
    {
        $staff = $this->requirePerm('stay.view');
        $this->pageTitle = '入住、换房与历史';
        $openDate = HotelDate::getOpenBusinessDate();

        $activeOrders = HotelOrder::model()->with('segments', 'segments.guests', 'member')->findAll(array(
            'condition' => "t.status IN ('reserved', 'checked_in')",
            'order' => 't.id DESC',
        ));
        $history = ReportService::searchGuestHistory(trim((string)$q), trim((string)$start_date), trim((string)$end_date));

        $this->render('index', array(
            'staff' => $staff,
            'openDate' => $openDate,
            'activeOrders' => $activeOrders,
            'history' => $history,
            'q' => $q,
            'startDate' => $start_date,
            'endDate' => $end_date,
        ));
    }

    public function actionCheckIn($order_id = 0)
    {
        $staff = $this->requirePerm('stay.write');
        if (Yii::app()->request->getIsPostRequest()) {
            $p = $this->getRequestPayload();
            try {
                $oid = (int)($p['order_id'] ?? $order_id);
                $guestsBySeg = isset($p['guests_by_segment']) && is_array($p['guests_by_segment']) ? $p['guests_by_segment'] : array();
                $deposit = isset($p['deposit']) && is_array($p['deposit']) ? $p['deposit'] : null;
                $simFault = !empty($p['simulate_fault']);
                $res = StayService::checkIn($oid, $guestsBySeg, $deposit, $staff->id, $simFault);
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
        $this->render('checkin', array('order' => $order, 'staff' => $staff));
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
        $staff = $this->requirePerm('stay.write');
        $p = $this->getRequestPayload();
        try {
            $eff = trim((string)($p['effective_date'] ?? '')) ?: HotelDate::getOpenBusinessDate();
            $res = StayService::changeRoom(
                (int)($p['order_id'] ?? 0),
                (int)($p['from_segment_id'] ?? 0),
                (int)($p['to_room_id'] ?? 0),
                $eff,
                $p['change_reason'] ?? '',
                $staff->id
            );
            $this->renderJsonSuccess($res, '换房办理成功');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionExtend()
    {
        $staff = $this->requirePerm('stay.write');
        $p = $this->getRequestPayload();
        try {
            $rates = isset($p['confirmed_rates']) && is_array($p['confirmed_rates']) ? $p['confirmed_rates'] : array();
            $res = StayService::extendStay(
                (int)($p['order_id'] ?? 0),
                trim((string)($p['new_checkout_date'] ?? '')),
                $rates,
                $p['reason'] ?? '客人续住',
                $staff->id
            );
            $this->renderJsonSuccess($res, '续住办理成功');
        } catch (Exception $e) {
            $this->respondException($e);
        }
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
        $this->requirePerm('stay.write');
        try { $this->renderJsonSuccess(GuestCareService::welcome($this->getRequestPayload())); }
        catch (Exception $e) { $this->respondException($e); }
    }

    public function actionAssignRooms()
    {
        $staff = $this->requirePerm('stay.write');
        $p = $this->getRequestPayload();
        try {
            $this->renderJsonSuccess(RoomAssignmentService::assign((int)($p['order_id'] ?? 0),
                (array)($p['assignments'] ?? array()), $staff->id));
        } catch (Exception $e) { $this->respondException($e); }
    }
    public function actionBindMember()
    {
        $staff = $this->requirePerm('stay.write');
        $p = $this->getRequestPayload();
        try {
            $this->renderJsonSuccess(GuestIdentityService::bindOrderMember((int)($p['order_id'] ?? 0),
                (int)($p['member_id'] ?? 0), $staff->id));
        } catch (Exception $e) { $this->respondException($e); }
    }
}
