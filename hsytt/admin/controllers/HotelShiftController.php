<?php
class HotelShiftController extends HotelBaseController
{
    public function actionIndex($q='', $page=1)
    {
        $staff = $this->requirePerm('shift.view');
        $this->pageTitle = '前台交接班';
        $q = HotelSearch::keyword($q);
        $paging = HotelSearch::page($page);
        $sql = 'SELECT s.*,u.real_name FROM shift_reports s JOIN users u ON u.id=s.operator_id';
        $filter = $q==='' ? '' : ' WHERE ' . HotelSearch::matches(['u.real_name','s.handover','s.business_date','s.closed_at']);
        $history = HotelSearch::queryPage($sql.$filter.' ORDER BY s.id DESC', $q==='' ? [] : [':kw'=>HotelSearch::like($q)], $paging);
        $this->render('index',[
            'shift'=>HotelAuth::can('shift.write',$staff) ? ShiftService::preview($staff->id) : null,
            'last'=>Yii::app()->db->createCommand($sql.' ORDER BY s.id DESC LIMIT 1')->queryRow(),
            'history'=>$history,'q'=>$q,'paging'=>$paging,
            'due'=>GuestCareService::dueOrders(HotelDate::getOpenBusinessDate()),
            'repairs'=>Yii::app()->db->createCommand("SELECT DISTINCT r.room_no FROM service_records s JOIN rooms r ON r.id=s.room_id WHERE s.service_type='maintenance' AND s.status IN ('pending','processing')")->queryColumn(),
        ]);
    }

    public function actionClose()
    {
        $staff = $this->requirePerm('shift.write');
        $p = $this->getRequestPayload();
        try {
            $counted=trim($p['counted_cash'] ?? '')===''?null:$p['counted_cash'];
            ShiftService::close($staff->id,$p['handover'] ?? '',$p['started_at'] ?? '',$p['opening_float'] ?? '0',$counted);
            $this->renderJsonSuccess(null,'已交班');
        } catch (Exception $e) { $this->respondException($e); }
    }
}
