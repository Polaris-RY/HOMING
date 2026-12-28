<?php
/**
 * 每日夜审控制器（仅值班经理可操作）
 */
class HotelNightAuditController extends HotelBaseController
{
    public function actionIndex($q='', $page=1)
    {
        $staff = $this->requirePerm('night_audit.view');
        $this->pageTitle = '每日夜审';
        $inspection = NightAuditService::inspect();
        $q = HotelSearch::keyword($q);
        $paging = HotelSearch::page($page);
        $history = HotelSearch::modelPage(HotelNightAudit::model()->with('operator'), [
            'condition'=>$q==='' ? '' : HotelSearch::matches(['t.audit_no','t.business_date','`operator`.real_name','t.error_message']),
            'params'=>$q==='' ? [] : [':kw'=>HotelSearch::like($q)],
            'order'=>'t.business_date DESC,t.id DESC',
        ], $paging);
        $this->render('index', array(
            'staff' => $staff,
            'inspection' => $inspection,
            'totals'=>ReportService::getPeriodReport($inspection['open_business_date'],$inspection['open_business_date']),
            'history' => $history,
            'q'=>$q, 'paging'=>$paging,
        ));
    }

    public function actionRun()
    {
        $staff = $this->requirePerm('night_audit.run');
        $p = $this->getRequestPayload();
        try {
            $bDate = !empty($p['business_date']) ? trim((string)$p['business_date']) : null;
            $simFault = !empty($p['simulate_fault']);
            $res = NightAuditService::run($staff->id, $bDate, $simFault);
            $this->renderJsonSuccess($res, "营业日 {$res['business_date']} 夜审完成（新增房费 {$res['generated_count']} 笔）");
        } catch (Exception $e) {
            $this->respondException($e);
        }
    }
}
