<?php
/**
 * 经营统计报表、CSV 导出与操作日志查询控制器
 */
class HotelReportController extends HotelBaseController
{
    public function actionIndex($start_date = '', $end_date = '')
    {
        $staff = $this->requirePerm('report.view');
        $this->pageTitle = '经营报表';
        $openDate = HotelDate::getOpenBusinessDate();
        $sDate = HotelDate::isValidDate($start_date) ? $start_date : HotelDate::addDays($openDate, -6);
        $eDate = HotelDate::isValidDate($end_date) ? $end_date : $openDate;
        if ($sDate > $eDate) {
            $sDate = $eDate;
        }
        $report = ReportService::getPeriodReport($sDate, $eDate);
        $logs = HotelAuth::can('log.view', $staff)
            ? HotelOperationLog::model()->findAll(array('order' => 'id DESC', 'limit' => 50))
            : array();

        $this->render('index', array(
            'staff' => $staff,
            'report' => $report,
            'reviews' => HotelAuth::can('report.full', $staff) ? DepartureService::managerReviews($sDate, $eDate) : array(),
            'logs' => $logs,
            'canFullReport' => HotelAuth::can('report.full', $staff),
        ));
    }

    public function actionExportCsv($start_date = '', $end_date = '')
    {
        $this->requirePerm('report.full');
        $openDate = HotelDate::getOpenBusinessDate();
        $sDate = HotelDate::isValidDate($start_date) ? $start_date : HotelDate::addDays($openDate, -6);
        $eDate = HotelDate::isValidDate($end_date) ? $end_date : $openDate;
        $report = ReportService::getPeriodReport($sDate, $eDate);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="hotel_report_' . $sDate . '_' . $eDate . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array('营业日', '入住间数', '当前启用房总数(分母)', '入住率(%)', '房费营收', '餐饮营收', '杂费营收', '结账优惠调整', '当日总营收'));
        foreach ($report['daily'] as $row) {
            fputcsv($out, array(
                $row['business_date'],
                $row['occupied_rooms'],
                $row['enabled_rooms'],
                $row['occupancy_rate'],
                $row['room_revenue'],
                $row['food_revenue'],
                $row['misc_revenue'],
                $row['settlement_adjustment'],
                $row['total_revenue'],
            ));
        }
        fputcsv($out, array('口径说明', $report['denominator_note'], '总营收', $report['total_revenue'], '资金净流入', $report['net_cash_flow'], '已结账账单', $report['settled_bill_total']));
        fclose($out);
    }
}
