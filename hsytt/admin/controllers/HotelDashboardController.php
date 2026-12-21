<?php
/**
 * 酒店总览看板控制器
 */
class HotelDashboardController extends HotelBaseController
{
    public function actionIndex()
    {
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
        $staff = $this->requirePerm('stay.write');
        $p = $this->getRequestPayload();
        try {
            LostItemService::advance((int)($p['id'] ?? 0), $p['action'] ?? '', $staff->id);
            $this->renderJsonSuccess(null, '遗留物品记录已更新');
        } catch (Exception $e) { $this->respondException($e); }
    }

    public function actionCelebrate()
    {
        $staff = $this->requirePerm('stay.write');
        $p = $this->getRequestPayload();
        try { $this->renderJsonSuccess(GuestCareService::celebrate($p['key'] ?? '', $staff->id), '礼遇工单已安排'); }
        catch (Exception $e) { $this->respondException($e); }
    }
}
