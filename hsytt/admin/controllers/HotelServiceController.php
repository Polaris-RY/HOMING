<?php
/**
 * 客房服务工单控制器
 */
class HotelServiceController extends HotelBaseController
{
    public function actionIndex($status = '', $room_id = 0, $q = '', $page = 1)
    {
        $staff = $this->requirePerm('service.view');
        $this->pageTitle = '服务工单';

        $cond = '1=1';
        $params = array();
        if (trim((string)$status) !== '') {
            $cond = 't.status = :st';
            $params[':st'] = trim((string)$status);
        }
        $selectedRoom = (int)$room_id ? HotelRoom::model()->findByPk((int)$room_id) : null;
        if ($selectedRoom) {
            $cond .= ' AND t.room_id=:room';
            $params[':room'] = $selectedRoom->id;
        }
        $q = HotelSearch::keyword($q);
        $paging = HotelSearch::page($page);
        if ($q !== '') {
            $matches = HotelSearch::matches(['t.service_no','room.room_no','t.description','t.problem_location',
                't.result_note','handler.real_name','assignee.real_name','t.created_at']);
            $cond .= " AND ($matches OR t.service_type=:type)";
            $params[':kw'] = HotelSearch::like($q);
            $params[':type'] = '';
            foreach (HotelServiceRecord::typeLabels() as $type=>$label) {
                if (str_contains($label,$q)) { $params[':type']=$type; break; }
            }
        }
        $model = HotelServiceRecord::model()->with('room', 'assignee', 'requester', 'handler','orderRoom.order');
        $records = HotelSearch::modelPage($model, [
            'condition' => $cond,
            'params' => $params,
            'order' => "CASE t.status WHEN 'processing' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END, t.priority DESC, t.id DESC",
        ], $paging);
        $rooms = HotelRoom::model()->findAll('is_enabled=1 ORDER BY room_no ASC');
        $activeSegments = HotelOrderRoom::model()->with('order')->findAll(array(
            'condition'=>"t.status='active'", 'order'=>'t.room_no_snapshot ASC',
        ));

        $this->render('index', array(
            'staff' => $staff,
            'records' => $records,
            'q'=>$q, 'paging'=>$paging,
            'rooms' => $rooms,
            'activeSegments' => $activeSegments,
            'preferences' => $this->activePreferences(),
            'statusFilter' => $status,
            'selectedRoom' => $selectedRoom,
        ));
    }

    public function actionLostItem()
    {
        $this->runStaffAction('service.lost', static fn($p,$id) => ['id'=>LostItemService::register($p,$id)], '已交前台跟进');
    }

    public function actionCreate()
    {
        $this->runStaffAction('service.create', static function ($p,$id) {
            unset($p['assigned_to']);
            $p['service_scene'] = empty($p['order_room_id']) ? 'vacant_room' : 'in_stay';
            return RoomStatusService::createService($p,$id);
        }, '服务工单已创建', 201);
    }

    public function actionStart()
    {
        $this->runStaffAction('service.handle', static fn($p,$id) =>
            RoomStatusService::startService((int)($p['service_id'] ?? 0),$id), '工单已接单处理');
    }

    public function actionComplete()
    {
        $this->runStaffAction('service.handle', static fn($p,$id) => RoomStatusService::completeService(
            (int)($p['service_id'] ?? 0), $p['result_note'] ?? '已完成', $id,
            !empty($p['needs_cleaning']), strval($p['amount'] ?? '0')
        ), '工单已完成并同步房态');
    }

    public function actionCancel()
    {
        $this->runStaffAction('service.cancel', static fn($p,$id) => RoomStatusService::cancelService(
            (int)($p['service_id'] ?? 0), $p['result_note'] ?? '', $id
        ), '工单已取消');
    }
    public function actionPreferences()
    {
        $this->requirePerm('service.lost');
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
