<?php
/**
 * 经营统计报表、CSV 导出与操作日志查询控制器
 */
class HotelReportController extends HotelBaseController
{
    private function period($start, $end)
    {
        if ($end === '') { $end = HotelDate::getOpenBusinessDate(); }
        if ($start === '' && HotelDate::isValidDate($end)) { $start = substr($end,0,7) . '-01'; }
        if (!ReportService::validPeriod($start,$end)) {
            throw new CHttpException(422, '请选择有效的起止日期，结束日期不能早于开始日期，最多查询 366 天。');
        }
        return [$start, $end];
    }

    public function actionIndex($start_date = '', $end_date = '', $detail = '', $basis = 'arrival', $log_q = '', $log_page = 1, $review_q = '', $review_page = 1)
    {
        $staff = $this->requirePerm('report.view');
        $this->pageTitle = '经营报表';
        $openDate = HotelDate::getOpenBusinessDate();
        [$sDate,$eDate] = $this->period($start_date,$end_date === '' ? $openDate : $end_date);
        $basis = $basis === 'created' ? 'created' : 'arrival';
        $report = ReportService::getPeriodReport($sDate, $eDate);
        $logPage = HotelSearch::page($log_page);
        $logQuery = HotelSearch::keyword($log_q);
        $logs = HotelAuth::can('log.view',$staff) ? HotelSearch::logs(false,$logQuery,$logPage) : [];
        $reviewPage = HotelSearch::page($review_page);
        $reviewQuery = HotelSearch::keyword($review_q);

        $detail = HotelDate::isValidDate($detail) && $detail>=$sDate && $detail<=$eDate ? $detail : '';
        $canFullReport = HotelAuth::can('report.full', $staff);
        $this->render('index', array(
            'openDate'=>$openDate, 'detail'=>$detail, 'lines'=>$detail ? ReportService::revenueLines($detail) : [],
            'efficiency'=>$canFullReport ? ReportService::turnover($sDate,$eDate) : [],
            'basis'=>$basis, 'typeSales'=>ReportService::roomTypeSales($sDate,$eDate,$basis),
            'postedSales'=>ReportService::postedRoomSales($sDate,$eDate),
            'staff' => $staff,
            'report' => $report,
            'reviews' => $canFullReport ? DepartureService::managerReviews($sDate,$eDate,$reviewQuery,$reviewPage) : [],
            'reviewPage'=>$reviewPage,'reviewQuery'=>$reviewQuery,
            'logs'=>$logs,'logPage'=>$logPage,'logQuery'=>$logQuery,
            'canFullReport' => $canFullReport,
        ));
    }

    public function actionExportCsv($start_date = '', $end_date = '', $basis = 'arrival')
    {
        $this->requirePerm('report.export');
        [$sDate,$eDate] = $this->period($start_date,$end_date);
        $report = ReportService::getPeriodReport($sDate, $eDate);

        OperationLogService::recordSuccess('report','export_csv','expense_items',null,null,['from'=>$sDate,'to'=>$eDate]);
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
        fputcsv($out,['区间入住率(%)',$report['occupancy_rate'],'收款',$report['receipt_total'],'退款',$report['refund_total']]);
        fputcsv($out,['房型预订排行', $basis === 'created' ? '按下单日期' : '按计划入住日期', $sDate, $eDate, '不含取消、换房及续住']);
        fputcsv($out,['排名','房型','有效订单数','预订间数','线上订单数','线下订单数']);
        foreach (ReportService::roomTypeSales($sDate,$eDate,$basis) as $sale) {
            $name = $sale['type_name'];
            if (preg_match('/^\s*[=+@-]/u', $name)) { $name = "'" . $name; }
            fputcsv($out,[$sale['rank'],$name,$sale['orders'],$sale['rooms'],$sale['online_orders'],$sale['orders']-$sale['online_orders']]);
        }
        fclose($out);
    }
}
