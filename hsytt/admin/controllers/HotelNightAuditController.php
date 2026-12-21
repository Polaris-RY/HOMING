<?php
/**
 * 每日夜审控制器（仅值班经理可操作）
 */
class HotelNightAuditController extends HotelBaseController
{
    public function actionIndex()
    {
        $staff = $this->requirePerm('night_audit.view');
        $this->pageTitle = '每日夜审';
        $inspection = NightAuditService::inspect();
        $history = HotelNightAudit::model()->with('operator')->findAll(array(
            'order' => 'business_date DESC',
            'limit' => 30,
        ));
        $this->render('index', array(
            'staff' => $staff,
            'inspection' => $inspection,
            'history' => $history,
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
