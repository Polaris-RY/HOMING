<?php
/**
 * 长期宾客档案与偏好 / 生日礼遇控制器 (D03)
 */
class HotelProfileController extends HotelBaseController
{
    public function actionIndex($id = 0, $q = '')
    {
        $staff = $this->requirePerm('profile.view');
        $this->pageTitle = '宾客档案与偏好';
        $openDate = HotelDate::getOpenBusinessDate();

        $cond = '1=1';
        $params = array();
        if (trim((string)$q) !== '') {
            $cond = '(name LIKE :q OR phone LIKE :q OR profile_no LIKE :q)';
            $params[':q'] = '%' . trim((string)$q) . '%';
        }
        $profiles = HotelGuestProfile::model()->findAll(array(
            'condition' => $cond,
            'params' => $params,
            'order' => 'id DESC',
            'limit' => 50,
        ));
        $selected = null;
        if ((int)$id > 0) {
            $selected = HotelGuestProfile::model()->findByPk((int)$id);
        } elseif (!empty($profiles)) {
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

        $this->render('index', array(
            'staff' => $staff,
            'profiles' => $profiles,
            'selected' => $selected,
            'stayHistory' => $stayHistory,
            'totalSpent' => $totalSpent,
            'isBirthdayToday' => $isBirthdayToday,
            'q' => $q,
        ));
    }

    public function actionSave()
    {
        $staff = $this->requirePerm('profile.write');
        $p = $this->getRequestPayload();
        $tx = HotelTransaction::begin();
        try {
            $id = !empty($p['id']) ? (int)$p['id'] : 0;
            $gp = $id > 0 ? HotelGuestProfile::model()->findByPk($id) : new HotelGuestProfile();
            if (!$gp) {
                throw new HotelException('宾客档案不存在', 404);
            }
            if ($id === 0) {
                $gp->profile_no = HotelCodeGenerator::nextCode('GP');
                $gp->created_by = $staff->id;
            }
            $gp->name = trim((string)($p['name'] ?? $gp->name));
            $gp->salutation = trim((string)($p['salutation'] ?? '')) ?: null;
            $gp->phone = trim((string)($p['phone'] ?? '')) ?: null;
            $gp->birthday = !empty($p['birthday']) && HotelDate::isValidDate($p['birthday']) ? $p['birthday'] : null;
            $gp->vip_level = trim((string)($p['vip_level'] ?? 'normal'));
            $gp->pillow_pref = trim((string)($p['pillow_pref'] ?? '')) ?: null;
            $gp->bath_pref = trim((string)($p['bath_pref'] ?? '')) ?: null;
            $gp->beverage_pref = trim((string)($p['beverage_pref'] ?? '')) ?: null;
            $gp->diet_pref = trim((string)($p['diet_pref'] ?? '')) ?: null;
            $gp->room_pref = trim((string)($p['room_pref'] ?? '')) ?: null;
            $gp->history_note = trim((string)($p['history_note'] ?? '')) ?: null;
            if (isset($p['birthday_amenities_json'])) {
                $gp->birthday_amenities_json = is_string($p['birthday_amenities_json'])
                    ? $p['birthday_amenities_json']
                    : json_encode($p['birthday_amenities_json'], JSON_UNESCAPED_UNICODE);
            }
            $gp->updated_by = $staff->id;
            if (!$gp->save()) {
                throw new HotelException($gp->getFirstErrorMessage(), 422, $gp->getFlatErrors());
            }
            OperationLogService::recordSuccess('profile', $id > 0 ? 'update_profile' : 'create_profile', 'guest_profiles', $gp->id, null, array('profile_no' => $gp->profile_no, 'vip_level' => $gp->vip_level));
            $tx->commit();
            $this->renderJsonSuccess($gp->attributes, '宾客档案与偏好已保存');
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
