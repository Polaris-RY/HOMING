<?php
/**
 * 长期宾客档案与偏好 / 生日礼遇控制器 (D03)
 */
class HotelProfileController extends HotelBaseController
{
    public function actionIndex($id = 0, $q = '', $new = 0)
    {
        $staff = $this->requirePerm('profile.view');
        $this->pageTitle = '宾客档案与偏好';
        $openDate = HotelDate::getOpenBusinessDate();

        $cond = '1=1';
        $params = array();
        $q = HotelSearch::keyword($q);
        if ($q !== '') {
            $cond = "(t.name LIKE :q ESCAPE '!' OR t.phone LIKE :q ESCAPE '!' OR t.profile_no LIKE :q ESCAPE '!'
                OR EXISTS (SELECT 1 FROM customer_accounts c JOIN members m ON m.id=c.member_id
                    WHERE c.guest_profile_id=t.id AND m.member_no LIKE :q ESCAPE '!'))";
            $params[':q'] = HotelSearch::like($q);
        }
        $profiles = HotelGuestProfile::model()->findAll(array(
            'condition' => $cond,
            'params' => $params,
            'order' => 'id DESC',
        ));
        $selected = null;
        $creating = (int)$new === 1 && HotelAuth::can('profile.write',$staff);
        if (!$creating && (int)$id > 0) {
            $selected = HotelGuestProfile::model()->findByPk((int)$id);
            if (!$selected) { throw new CHttpException(404,'档案不存在'); }
        } elseif (!$creating && !empty($profiles)) {
            $selected = $profiles[0];
        }

        $stayHistory = array();
        $totalSpent = '0.00';
        $isBirthdayToday = false;
        if ($selected) {
            $stayHistory = $this->loadProfileStays($selected->id);
            foreach ($stayHistory as $st) {
                $totalSpent = HotelMoney::add($totalSpent, $st['receivable_total']);
            }
            if (!empty($selected->birthday)) {
                $isBirthdayToday = (substr($selected->birthday, 5) === substr($openDate, 5));
            }
        }

        $pairs = ProfileReviewService::pairs($q);
        $this->render('index', array(
            'creating'=>$creating,
            'linkedMembers'=>$selected ? Yii::app()->db->createCommand('SELECT DISTINCT m.member_no FROM customer_accounts c JOIN members m ON m.id=c.member_id WHERE c.guest_profile_id=:id')->queryColumn([':id'=>$selected->id]) : [],
            'birthdays'=>HotelAuth::can('profile.write',$staff) ? GuestCareService::birthdayTasks($openDate) : [],
            'notes'=>$selected ? Yii::app()->db->createCommand('SELECT n.note,n.created_at,u.real_name FROM guest_notes n JOIN guests g ON g.id=n.guest_id JOIN users u ON u.id=n.author_id WHERE g.guest_profile_id=:id ORDER BY n.id DESC')->queryAll(true,[':id'=>$selected->id]) : [],
            'duplicates'=>$pairs, 'comparison'=>ProfileReviewService::compare($pairs),
            'staff' => $staff,
            'profiles' => $profiles,
            'selected' => $selected,
            'stayHistory' => $stayHistory,
            'totalSpent' => $totalSpent,
            'isBirthdayToday' => $isBirthdayToday,
            'q' => $q,
        ));
    }

    public function actionReviewPair()
    {
        $staff = $this->requirePerm('profile.write');
        $p = $this->getRequestPayload();
        try {
            ProfileReviewService::decide(GuestInput::positiveId($p['id'] ?? null,'id','档案'),
                GuestInput::positiveId($p['other_id'] ?? null,'other_id','另一份档案'),$p['decision'] ?? '',$staff->id);
            $this->renderJsonSuccess(null,'核对结果已保存');
        } catch (Exception $e) { $this->respondException($e); }
    }

    public function actionSave()
    {
        $staff = $this->requirePerm('profile.write');
        $p = $this->getRequestPayload();
        $tx = HotelTransaction::begin();
        try {
            $id = in_array($p['id'] ?? 0,[0,'0'],true) ? 0 : GuestInput::positiveId($p['id'],'id','档案');
            $gp = $id > 0 ? HotelGuestProfile::model()->findByPk($id) : new HotelGuestProfile();
            if (!$gp) {
                throw new HotelException('宾客档案不存在', 404);
            }
            if ($id === 0) {
                $gp->profile_no = HotelCodeGenerator::nextCode('GP');
                $gp->created_by = $staff->id;
            }
            $before = ['profile_no'=>$gp->profile_no,'vip_level'=>$gp->vip_level];
            $original = $gp->attributes;
            $gp->name = GuestInput::text($p['name'] ?? $gp->name ?? '', 'name', '宾客姓名', 50, true);
            $gp->salutation = GuestInput::text($p['salutation'] ?? $gp->salutation ?? '', 'salutation', '尊称', 30) ?: null;
            $gp->phone = GuestInput::phone($p['phone'] ?? $gp->phone ?? '');
            $birthday = $p['birthday'] ?? $gp->birthday ?? '';
            if ($birthday !== '' && (!HotelDate::isValidDate($birthday) || $birthday > date('Y-m-d'))) {
                throw new HotelException('请填写有效的出生日期，不能晚于今天', 422, ['birthday'=>'出生日期无效']);
            }
            $gp->birthday = $birthday ?: null;
            $gp->vip_level = GuestInput::text($p['vip_level'] ?? $gp->vip_level ?? 'normal', 'vip_level', '贵宾等级', 10, true);
            $changed = [];
            foreach (['pillow_pref','bath_pref','beverage_pref','diet_pref','room_pref','history_note'] as $field) {
                if (isset($p[$field])) {
                    $input = $p[$field];
                    if ($field==='history_note' && is_string($input)) { $input = str_replace(["\r\n","\r","\n"], ' ', $input); }
                    $value = GuestInput::text($input, $field, '档案内容', 1000) ?: null;
                    if ($gp->$field !== $value) { $changed[] = $field; }
                    $gp->$field = $value;
                }
            }
            if (isset($p['birthday_amenities_json'])) {
                $gp->birthday_amenities_json = is_string($p['birthday_amenities_json'])
                    ? $p['birthday_amenities_json']
                    : json_encode($p['birthday_amenities_json'], JSON_UNESCAPED_UNICODE);
            }
            $gp->updated_by = $staff->id;
            $gp->saveOrFail();
            $identityChanges = array_values(array_filter(['name','phone','birthday','salutation'], static fn($field)=>$original[$field] !== $gp->$field));
            if ($id && array_intersect($identityChanges,['name','phone','birthday'])) {
                Yii::app()->db->createCommand()->update('profile_reviews',[
                    'decision'=>'pending','reviewed_by'=>$staff->id,'reviewed_at'=>HotelDate::now(),
                ],'profile_id=:id OR other_id=:id',[':id'=>$id]);
            }
            OperationLogService::recordSuccess('profile', $id > 0 ? 'update_profile' : 'create_profile', 'guest_profiles', $gp->id, $id ? $before : null, ['profile_no'=>$gp->profile_no,'vip_level'=>$gp->vip_level,'changed_preferences'=>$changed,'changed_fields'=>$identityChanges]);
            $tx->commit();
            $this->renderJsonSuccess(['id'=>$gp->id,'profile_no'=>$gp->profile_no], '宾客档案与偏好已保存');
        } catch (Exception $e) {
            $tx->rollback();
            $this->respondException($e);
        }
    }

    private function loadProfileStays($profileId)
    {
        $sql = "SELECT o.id AS order_id, o.order_no, o.planned_checkin_date, o.planned_checkout_date, o.status,
                       GROUP_CONCAT(DISTINCT seg.room_type_name_snapshot SEPARATOR '、') AS room_types,
                       COALESCE(b.receivable_total, (SELECT COALESCE(SUM(e.receivable_amount),0) FROM expense_items e WHERE e.order_id=o.id)) AS receivable_total
                FROM guests g
                INNER JOIN order_rooms seg ON seg.id = g.order_room_id
                INNER JOIN orders o ON o.id = seg.order_id
                LEFT JOIN bills b ON b.order_id = o.id
                WHERE g.guest_profile_id = :pid
                GROUP BY o.id
                ORDER BY o.planned_checkin_date DESC";
        return Yii::app()->db->createCommand($sql)->queryAll(true, array(':pid' => (int)$profileId));
    }
}
