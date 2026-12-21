<?php
/**
 * 基础资料与权限配置控制器（员工、房型房价、客房档案、会员折扣）
 */
class HotelAdminController extends HotelBaseController
{
    public function actionIndex()
    {
        $staff = HotelAuth::currentStaff();
        if (!HotelAuth::can('admin.manage', $staff) && !HotelAuth::can('member.view', $staff)) {
            $this->requirePerm('admin.manage');
        }
        $this->pageTitle = '基础配置';
        $users = HotelAuth::can('admin.manage', $staff) ? HotelUser::model()->findAll(array('order' => 'id ASC')) : array();
        $roomTypes = HotelRoomType::model()->findAll(array('order' => 'id ASC'));
        $rooms = HotelRoom::model()->with('roomType')->findAll(array('order' => 't.floor ASC, t.room_no ASC'));
        $members = HotelMember::model()->findAll(array('order' => 'id ASC'));

        $this->render('index', array(
            'staff' => $staff,
            'users' => $users,
            'roomTypes' => $roomTypes,
            'rooms' => $rooms,
            'members' => $members,
        ));
    }

    public function actionSaveUser()
    {
        $admin = $this->requirePerm('admin.manage');
        $p = $this->getRequestPayload();
        $tx = HotelTransaction::begin();
        try {
            $id = !empty($p['id']) ? (int)$p['id'] : 0;
            $user = $id > 0 ? HotelUser::model()->findByPk($id) : new HotelUser();
            if (!$user) {
                throw new HotelException('员工记录不存在', 404);
            }
            $before = $id > 0 ? array('role' => $user->role, 'status' => $user->status) : null;
            $newStatus = trim((string)($p['status'] ?? HotelUser::STATUS_ACTIVE));
            $newRole = trim((string)($p['role'] ?? ''));

            if ($id > 0 && $user->role === HotelUser::ROLE_ADMIN && ($newStatus !== HotelUser::STATUS_ACTIVE || $newRole !== HotelUser::ROLE_ADMIN)) {
                $activeAdmins = (int)HotelUser::model()->count("role='admin' AND status='active' AND id<>:id", array(':id' => $id));
                if ($activeAdmins <= 0) {
                    throw new HotelException('系统必须至少保留一名启用中的管理员', 409);
                }
            }
            $user->username = strtolower(trim((string)($p['username'] ?? $user->username)));
            $user->real_name = trim((string)($p['real_name'] ?? ''));
            $user->role = $newRole;
            $user->phone = trim((string)($p['phone'] ?? '')) ?: null;
            $user->status = $newStatus;
            if ($id === 0) {
                $pwd = (string)($p['password'] ?? '');
                if (strlen($pwd) < 6) {
                    throw new HotelException('新建员工密码至少 6 位', 422, array('password' => '密码至少 6 位'));
                }
                $user->password_hash = password_hash($pwd, PASSWORD_BCRYPT);
                $user->created_by = $admin->id;
            } elseif (!empty($p['password'])) {
                $user->password_hash = password_hash((string)$p['password'], PASSWORD_BCRYPT);
            }
            if (!$user->save()) {
                throw new HotelException($user->getFirstErrorMessage(), 422, $user->getFlatErrors());
            }
            OperationLogService::recordSuccess('basic', $id > 0 ? 'update_user' : 'create_user', 'users', $user->id, $before, array('username' => $user->username, 'role' => $user->role, 'status' => $user->status));
            $tx->commit();
            $this->renderJsonSuccess($user->attributes, '员工信息已保存');
        } catch (Exception $e) {
            $tx->rollback();
            OperationLogService::recordFailure('basic', 'save_user', 'users', null, $e->getMessage());
            $this->respondException($e);
        }
    }

    public function actionSaveRoomType()
    {
        $admin = $this->requirePerm('admin.manage');
        $p = $this->getRequestPayload();
        $tx = HotelTransaction::begin();
        try {
            $id = !empty($p['id']) ? (int)$p['id'] : 0;
            $rt = $id > 0 ? HotelRoomType::model()->findByPk($id) : new HotelRoomType();
            if (!$rt) {
                throw new HotelException('房型不存在', 404);
            }
            $before = $id > 0 ? array('base_price' => $rt->base_price, 'status' => $rt->status) : null;
            $newStatus = trim((string)($p['status'] ?? HotelRoomType::STATUS_ACTIVE));
            if ($id > 0 && $newStatus === HotelRoomType::STATUS_DISABLED) {
                $hasOpen = Yii::app()->db->createCommand(
                    "SELECT COUNT(*) FROM order_rooms WHERE room_type_id=:rt AND status IN ('reserved','active')"
                )->queryScalar(array(':rt' => $id));
                if ((int)$hasOpen > 0) {
                    throw new HotelException('该房型下仍有未结束或已预订订单，禁止停用', 409);
                }
            }
            $rt->type_code = strtoupper(trim((string)($p['type_code'] ?? $rt->type_code)));
            $rt->type_name = trim((string)($p['type_name'] ?? ''));
            $rt->bed_description = trim((string)($p['bed_description'] ?? '')) ?: null;
            $rt->max_guests = (int)($p['max_guests'] ?? 0);
            $rt->base_price = $p['base_price'] ?? '';
            $rt->default_deposit = $p['default_deposit'] ?? '0.00';
            $rt->description = trim((string)($p['description'] ?? '')) ?: null;
            $rt->status = $newStatus;
            $rt->updated_by = $admin->id;
            if (!$rt->save()) {
                throw new HotelException($rt->getFirstErrorMessage(), 422, $rt->getFlatErrors());
            }
            OperationLogService::recordSuccess('basic', $id > 0 ? 'update_room_type' : 'create_room_type', 'room_types', $rt->id, $before, array('type_code' => $rt->type_code, 'base_price' => $rt->base_price, 'status' => $rt->status));
            $tx->commit();
            $this->renderJsonSuccess($rt->attributes, '房型已保存（已有订单保持原快照价格不变）');
        } catch (Exception $e) {
            $tx->rollback();
            $this->respondException($e);
        }
    }

    public function actionSaveRoom()
    {
        $admin = $this->requirePerm('admin.manage');
        $p = $this->getRequestPayload();
        $tx = HotelTransaction::begin();
        try {
            $id = !empty($p['id']) ? (int)$p['id'] : 0;
            $room = $id > 0 ? HotelRoom::model()->findByPk($id) : new HotelRoom();
            if (!$room) {
                throw new HotelException('客房不存在', 404);
            }
            $before = $id > 0 ? array('room_type_id' => $room->room_type_id, 'is_enabled' => $room->is_enabled) : null;
            $newTypeId = (int)($p['room_type_id'] ?? $room->room_type_id);
            $newEnabled = isset($p['is_enabled']) ? (int)$p['is_enabled'] : 1;

            if ($id > 0) {
                $openSegs = (int)HotelOrderRoom::model()->count("room_id=:rid AND status IN ('reserved','active')", array(':rid' => $id));
                if ($openSegs > 0 && ($newEnabled === 0 || $newTypeId !== (int)$room->room_type_id)) {
                    throw new HotelException('该房间存在在住或未来有效预订，禁止停用或更换房型', 409);
                }
            }
            $rt = HotelRoomType::model()->findByPk($newTypeId);
            if (!$rt || ($id === 0 && $rt->status !== HotelRoomType::STATUS_ACTIVE)) {
                throw new HotelException('所属房型无效或已停用', 422, array('room_type_id' => '房型无效'));
            }
            $room->room_no = trim((string)($p['room_no'] ?? $room->room_no));
            $room->room_type_id = $newTypeId;
            $room->floor = trim((string)($p['floor'] ?? '')) ?: null;
            $room->is_enabled = $newEnabled ? 1 : 0;
            $room->remark = trim((string)($p['remark'] ?? '')) ?: null;
            if ($id === 0) {
                $room->current_status = HotelRoom::STATUS_VACANT;
            }
            $room->updated_by = $admin->id;
            if (!$room->save()) {
                throw new HotelException($room->getFirstErrorMessage(), 422, $room->getFlatErrors());
            }
            if ($before) { RoomTypeInventoryService::assertHealthy($before['room_type_id']); }
            OperationLogService::recordSuccess('basic', $id > 0 ? 'update_room' : 'create_room', 'rooms', $room->id, $before, array('room_no' => $room->room_no, 'is_enabled' => $room->is_enabled));
            $tx->commit();
            $this->renderJsonSuccess($room->attributes, '客房档案已保存');
        } catch (Exception $e) {
            $tx->rollback();
            $this->respondException($e);
        }
    }

    public function actionSaveMember()
    {
        $staff = $this->requirePerm('member.create_edit');
        $p = $this->getRequestPayload();
        $tx = HotelTransaction::begin();
        try {
            $id = !empty($p['id']) ? (int)$p['id'] : 0;
            $member = $id > 0 ? HotelMember::model()->findByPk($id) : new HotelMember();
            if (!$member) {
                throw new HotelException('会员不存在', 404);
            }
            $before = $id > 0 ? array('level_code' => $member->level_code, 'discount_rate' => $member->discount_rate, 'status' => $member->status) : null;
            $isAdmin = HotelAuth::can('member.discount', $staff);

            $member->name = trim((string)($p['name'] ?? $member->name));
            $member->phone = trim((string)($p['phone'] ?? $member->phone));
            $member->remark = trim((string)($p['remark'] ?? '')) ?: null;

            if ($id === 0) {
                $member->member_no = !empty($p['member_no']) ? strtoupper(trim((string)$p['member_no'])) : HotelCodeGenerator::nextCode('MEM');
                $member->level_code = $isAdmin ? trim((string)($p['level_code'] ?? 'normal')) : 'normal';
                $member->discount_rate = $isAdmin ? trim((string)($p['discount_rate'] ?? '1.0000')) : '1.0000';
                $member->status = $isAdmin ? trim((string)($p['status'] ?? HotelMember::STATUS_ACTIVE)) : HotelMember::STATUS_ACTIVE;
                $member->created_by = $staff->id;
            } elseif ($isAdmin) {
                if (isset($p['level_code'])) {
                    $member->level_code = trim((string)$p['level_code']);
                }
                if (isset($p['discount_rate'])) {
                    $member->discount_rate = trim((string)$p['discount_rate']);
                }
                if (isset($p['status'])) {
                    $member->status = trim((string)$p['status']);
                }
            } else {
                // 非管理员不可修改等级、折扣率与状态
                if (isset($p['discount_rate']) && HotelMoney::cmp($p['discount_rate'], $member->discount_rate) !== 0) {
                    throw new HotelException('仅管理员可调整会员折扣率', 403);
                }
            }
            $member->updated_by = $staff->id;
            if (!$member->save()) {
                throw new HotelException($member->getFirstErrorMessage(), 422, $member->getFlatErrors());
            }
            OperationLogService::recordSuccess('basic', $id > 0 ? 'update_member' : 'create_member', 'members', $member->id, $before, array('member_no' => $member->member_no, 'discount_rate' => $member->discount_rate, 'status' => $member->status));
            $tx->commit();
            $this->renderJsonSuccess($member->attributes, '会员档案已保存');
        } catch (Exception $e) {
            $tx->rollback();
            $this->respondException($e);
        }
    }
    public function actionLogs($before_id = 0)
    {
        $this->requirePerm('log.view');
        $limit = (int)$before_id;
        $rows = Yii::app()->db->createCommand('SELECT id,operator_name,module,action,target_type,
            target_id,result,description,created_at FROM operation_logs
            WHERE (:b=0 OR id<:b) ORDER BY id DESC LIMIT 100')->queryAll(true, array(':b'=>$limit));
        $this->renderJsonSuccess($rows);
    }
}
