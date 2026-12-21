<?php
/**
 * 客房服务工单与管家服务时序控制器
 */
class HotelServiceController extends HotelBaseController
{
    public function actionIndex($status = '')
    {
        $staff = $this->requirePerm('service.view');
        $this->pageTitle = '服务工单';

        $cond = '1=1';
        $params = array();
        if (trim((string)$status) !== '') {
            $cond = 't.status = :st';
            $params[':st'] = trim((string)$status);
        }
        $records = HotelServiceRecord::model()->with('room', 'assignee', 'requester', 'handler','orderRoom.order')->findAll(array(
            'condition' => $cond,
            'params' => $params,
            'order' => "CASE t.status WHEN 'processing' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END, t.priority DESC, t.id DESC",
            'limit' => 100,
        ));
        $rooms = HotelRoom::model()->findAll('is_enabled=1 ORDER BY room_no ASC');
        $activeSegments = HotelOrderRoom::model()->with('order')->findAll(array(
            'condition'=>"t.status='active'", 'order'=>'t.room_no_snapshot ASC',
        ));
        $housekeepers = HotelUser::model()->findAll("status='active' AND role='housekeeping' ORDER BY id ASC");

        $this->render('index', array(
            'staff' => $staff,
            'records' => $records,
            'rooms' => $rooms,
            'activeSegments' => $activeSegments,
            'housekeepers' => $housekeepers,
            'preferences' => $this->activePreferences(),
            'statusFilter' => $status,
        ));
    }

    public function actionLostItem()
    {
        $staff = $this->requirePerm('service.handle');
        try {
            $id = LostItemService::register($this->getRequestPayload(), $staff->id);
            $this->renderJsonSuccess(['id'=>$id], '已交前台跟进');
        } catch (Exception $e) { $this->respondException($e); }
    }

    public function actionCreate()
    {
        $staff = $this->requirePerm('service.create');
        $p = $this->getRequestPayload();
        try {
            $res = RoomStatusService::createService($p, $staff->id);
            $this->renderJsonSuccess($res, '服务工单已创建', 201);
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionStart()
    {
        $staff = $this->requirePerm('service.handle');
        $p = $this->getRequestPayload();
        try {
            $res = RoomStatusService::startService((int)($p['service_id'] ?? 0), $staff->id);
            $this->renderJsonSuccess($res, '工单已接单处理');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionComplete()
    {
        $staff = $this->requirePerm('service.handle');
        $p = $this->getRequestPayload();
        try {
            $res = RoomStatusService::completeService(
                (int)($p['service_id'] ?? 0),
                $p['result_note'] ?? '已完成',
                $staff->id,
                !empty($p['needs_cleaning'])
            );
            $this->renderJsonSuccess($res, '工单已完成并同步房态');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }

    public function actionCancel()
    {
        $staff = $this->requirePerm('service.cancel');
        $p = $this->getRequestPayload();
        try {
            $res = RoomStatusService::cancelService(
                (int)($p['service_id'] ?? 0),
                $p['result_note'] ?? '',
                $staff->id
            );
            $this->renderJsonSuccess($res, '工单已取消');
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }
    public function actionPreferences()
    {
        $this->requirePerm('service.view');
        $this->renderJsonSuccess($this->activePreferences());
    }

    private function activePreferences()
    {
        return Yii::app()->db->createCommand("SELECT r.room_no,p.salutation,p.pillow_pref,
            p.bath_pref,p.beverage_pref,p.diet_pref,p.room_pref FROM guests g
            JOIN order_rooms s ON s.id=g.order_room_id JOIN rooms r ON r.id=s.room_id
            JOIN guest_profiles p ON p.id=g.guest_profile_id
            WHERE s.status='active' AND g.checkout_at IS NULL ORDER BY r.room_no")->queryAll();
    }
}
