<?php
/**
 * 酒店总览看板控制器
 */
class HotelDashboardController extends HotelBaseController
{
    public function actionIndex()
    {
        $home = ['admin'=>'hotelAdmin','marketing'=>'hotelProfile','housekeeping'=>'hotelService'];
        if (isset($home[$this->currentStaff->role])) { $this->redirect([$home[$this->currentStaff->role].'/index']); }
        $staff = $this->requirePerm('dashboard.view');
        $this->pageTitle = '总览';
        $data = ReportService::getDashboardData($staff);
        $this->render('index', array(
            'staff' => $staff,
            'dashboard' => $data,
            'cleaning' => $data['today_revenue'] === null ? HotelRoom::model()->count("is_enabled=1 AND current_status='cleaning'") : 0,
            'maintenance' => $data['today_revenue'] === null ? HotelRoom::model()->count("is_enabled=1 AND current_status='maintenance'") : 0,
            'tasks' => HotelAuth::can('stay.write', $staff) ? GuestCareService::tasks($data['open_business_date']) : null,
        ));
    }

    public function actionLostItem()
    {
        $this->runStaffAction('stay.write', static function ($p,$id) {
            LostItemService::advance((int)($p['id'] ?? 0), $p['action'] ?? '', $id);
        }, '遗留物品记录已更新');
    }

    public function actionCelebrate()
    {
        $this->runStaffAction('profile.write', static fn($p,$id) =>
            GuestCareService::celebrate($p['key'] ?? '', $id), '礼遇工单已安排');
    }
}
