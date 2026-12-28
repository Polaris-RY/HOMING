<?php
$from = $report['start_date'];
$to = $report['end_date'];
$period = ['start_date'=>$from, 'end_date'=>$to, 'basis'=>$basis];
$month = substr($openDate,0,7).'-01';
$ranges = [
    '营业日'=>[$openDate,$openDate], '本周至今'=>[HotelDate::addDays($openDate,1-date('N',strtotime($openDate))),$openDate],
    '本月至今'=>[$month,$openDate], '上月'=>[date('Y-m-01',strtotime($month.' -1 month')),HotelDate::addDays($month,-1)],
    '近 30 天'=>[HotelDate::addDays($openDate,-29),$openDate],
];
$leaders = array_filter($typeSales, static fn($s)=>$s['rank'] === 1);
?>
<div class="topbar">
  <div>
    <div class="eyebrow">营业日 · <?= $openDate ?></div>
    <h1><?= $canFullReport?'经理':'前台' ?>经营报表</h1>
  </div>
  <form method="get" class="row">
    <input type="hidden" name="r" value="hotelReport/index" />
    <input type="hidden" name="basis" value="<?= $basis ?>">
    <input type="date" name="start_date" aria-label="开始日期" value="<?= $from ?>" required />
    <span>—</span>
    <input type="date" name="end_date" aria-label="结束日期" value="<?= $to ?>" required />
    <button type="submit" class="btn btn-dark btn-sm">查询</button>
    <?php if (HotelAuth::can('report.export',$staff)): ?>
      <a class="btn btn-primary btn-sm" href="<?= CHtml::encode($this->createUrl('hotelReport/exportCsv', $period)) ?>">导出 CSV</a>
    <?php endif; ?>
    <button type="button" class="btn btn-ghost btn-sm no-print" onclick="window.print()">打印报表</button>
  </form>
</div>

<div class="row no-print">
  <?php foreach ($ranges as $label=>[$start,$end]): ?>
    <a class="btn <?= $start===$from && $end===$to ? 'btn-primary' : 'btn-ghost' ?> btn-sm" href="<?= CHtml::encode($this->createUrl('hotelReport/index',['start_date'=>$start,'end_date'=>$end,'basis'=>$basis])) ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>
<section class="panel" id="ranking">
  <div class="phead">
    <h2>房型预订排行 · <?= $from ?> 至 <?= $to ?></h2>
    <div class="row">
      <?php foreach (['arrival'=>'按计划入住日期','created'=>'按下单日期'] as $key=>$label): ?>
        <a class="btn btn-sm <?= $key===$basis?'btn-primary':'btn-ghost' ?>" <?= $key===$basis?'aria-current="true"':'' ?> href="<?= CHtml::encode($this->createUrl('hotelReport/index',['basis'=>$key]+$period)) ?>#ranking"><?= $label ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php if ($leaders): ?>
    <div class="rank-summary">
      <div><small><?= count($leaders)>1?'并列预订最多':'预订最多' ?></small><strong><?= CHtml::encode(implode('、',array_column($leaders,'type_name'))) ?></strong></div>
      <div><small><?= count($leaders)>1?'并列首位各有':'首位有效预订' ?></small><strong><?= (int)$typeSales[0]['orders'] ?> 单</strong></div>
      <div><small>共预订</small><strong><?= array_sum(array_column($typeSales,'rooms')) ?> 间</strong></div>
      <div><small>区间入住率</small><strong><?= $report['occupancy_rate'] ?>%</strong></div>
    </div>
    <p class="list-hint">按有效订单数排名。同单同房型多间计 1 单，不含取消、换房和续住。点房型看对应订单。</p>
    <div class="rank-list">
      <?php foreach ($typeSales as $sale): ?>
        <a class="rank-item" href="<?= CHtml::encode($this->createUrl('hotelStay/history',$period+['type_id'=>$sale['room_type_id']])) ?>">
          <span class="rank-no"><?= $sale['rank'] ?></span>
          <span><?= CHtml::encode($sale['type_name']) ?></span>
          <progress max="<?= (int)$typeSales[0]['orders'] ?>" value="<?= (int)$sale['orders'] ?>" aria-label="有效预订占首位比例"></progress>
          <strong><?= $sale['orders'] ?> 单 · <?= $sale['rooms'] ?> 间</strong>
          <small>线上 <?= $sale['online_orders'] ?> / 线下 <?= $sale['orders']-$sale['online_orders'] ?>　↗</small>
        </a>
      <?php endforeach; ?>
    </div>
  <?php else: ?><p class="empty">这段时间没有符合条件的有效预订。可以更换日期或统计方式。</p><?php endif; ?>
</section>

<details class="panel report-money" <?= $detail?'open':'' ?>>
  <summary>营收与收退款明细 · <?= $from ?> 至 <?= $to ?>　入住率 <?= $report['occupancy_rate'] ?>%</summary>
  <div class="desk-summary">
    <div><small>营业收入 · 按营业日，不含押金</small><strong>¥<?= $report['total_revenue'] ?></strong></div>
    <div><small>实际收款 · 含押金和预付</small><strong>¥<?= $report['receipt_total'] ?></strong></div>
    <div><small>退款合计</small><strong>¥<?= $report['refund_total'] ?></strong></div>
    <div><small>收款减退款</small><strong>¥<?= $report['net_cash_flow'] ?></strong></div>
    <div><small>已结账账单应收</small><strong>¥<?= $report['settled_bill_total'] ?></strong></div>
  </div>
  <p class="list-hint">收退款按发生时间，账单按结账时间统计。入住率按<?= CHtml::encode($report['denominator_note']) ?>计算。</p>
  <?php if ($postedSales): ?>
  <div class="scroll"><h2>按营业日入账的房费</h2>
    <table class="tbl"><thead><tr><th>房型</th><th>计费间夜</th><th>平均房价</th><th>房费收入</th></tr></thead><tbody>
    <?php foreach ($postedSales as $sale): ?><tr><td><?= CHtml::encode($sale['type_name']) ?></td><td><?= $sale['room_nights'] ?></td><td><?= $sale['adr']===null?'—':'¥'.$sale['adr'] ?></td><td>¥<?= $sale['revenue'] ?></td></tr><?php endforeach; ?>
    </tbody></table>
  </div>
  <?php endif; ?>

<div class="scroll">
  <div class="phead"><h2>每日入住率与营收明细</h2></div>
  <table class="tbl" data-filter="搜索营业日或金额">
    <thead><tr><th>营业日</th><th>入住间数</th><th>分母(启用房)</th><th>入住率</th><th>房费营收</th><th>餐饮营收</th><th>杂费营收</th><th>结账优惠调整</th><th>当日总营收</th></tr></thead>
    <tbody>
      <?php foreach ($report['daily'] as $row): ?>
        <tr>
          <td><?php echo CHtml::encode($row['business_date']); ?></td>
          <td><?php echo (int)$row['occupied_rooms']; ?></td>
          <td><?php echo (int)$row['enabled_rooms']; ?></td>
          <td><?php echo number_format($row['occupancy_rate'], 1); ?>%</td>
          <td>¥<?php echo CHtml::encode($row['room_revenue']); ?></td>
          <td>¥<?php echo CHtml::encode($row['food_revenue']); ?></td>
          <td>¥<?php echo CHtml::encode($row['misc_revenue']); ?></td>
          <td>¥<?php echo CHtml::encode($row['settlement_adjustment']); ?></td>
          <td><a class="trace-link" href="<?= CHtml::encode($this->createUrl('hotelReport/index',$period+['detail'=>$row['business_date']])) ?>#lines">¥<?= $row['total_revenue'] ?> ↗</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
</details>
<?php if ($detail): ?>
<section id="lines" class="panel scroll"><h2><?= $detail ?> · 营收来源</h2>
<table class="tbl" data-filter="订单号 / 房号 / 费用号 / 经办人"><thead><tr><th>订单 / 账单入口</th><th>房号</th><th>费用号</th><th>项目</th><th>来源单据</th><th>经办人</th><th>应收</th></tr></thead><tbody>
<?php foreach ($lines as $item): ?><tr>
  <td><a class="trace-link" href="<?= $this->createUrl('hotelBilling/index',['order_id'=>$item['order_id']]) ?>"><?= CHtml::encode($item['order_no']) ?></a></td>
  <td><?= CHtml::encode($item['room_no_snapshot'] ?: '整单') ?></td><td><?= CHtml::encode($item['expense_no']) ?></td><td><?= CHtml::encode($item['item_name']) ?></td>
  <td><?= CHtml::encode($item['audit_no'] ?: $item['service_no'] ?: ($item['source']==='checkout'?'退房结算':$item['source'])) ?></td>
  <td><?= CHtml::encode($item['real_name']) ?></td><td>¥<?= $item['receivable_amount'] ?></td>
</tr><?php endforeach; ?></tbody></table>
<?php if (!$lines): ?><p>该营业日尚无入账费用。</p><?php endif; ?></section>
<?php endif; ?>
<?php if ($efficiency): ?><section class="panel scroll"><h2>房务周转 · 按完工时间统计</h2>
<table class="tbl"><thead><tr><th>任务</th><th>完成数</th><th>平均待接单</th><th>平均处理</th><th>平均总耗时</th></tr></thead><tbody>
<?php foreach ($efficiency as $row): ?><tr><td><?= $row['service_type']==='cleaning'?'离房至清扫完成':'报修至维修完成' ?></td><td><?= $row['tasks'] ?></td><td><?= $row['waiting'] ?> 分</td><td><?= $row['handling'] ?> 分</td><td><?= $row['turnaround'] ?> 分</td></tr><?php endforeach; ?>
</tbody></table></section><?php endif; ?>
<?php if ($canFullReport): ?>
<div class="panel" id="reviews">
  <div class="phead"><h2>离店反馈 · 按提交日期</h2></div>
  <?php $this->renderPartial('//layouts/hotel_search',['field'=>'review_q','keyword'=>$reviewQuery,'hint'=>'评价内容 / 评分 / 日期','params'=>$period,'anchor'=>'reviews']); ?>
  <?php if (!$reviews): ?><p class="empty">没有符合条件的离店反馈</p><?php endif; ?>
  <?php foreach ($reviews as $review): ?>
    <div class="li">
      <span class="tag tag-sage"><?php echo (int)$review['rating']; ?> / 5 星</span>
      <div class="meta" style="overflow-wrap:anywhere"><?php echo CHtml::encode($review['review_text'] !== '' ? $review['review_text'] : '仅评分'); ?>
        <span><?php echo CHtml::encode($review['reviewed_at']); ?></span>
      </div>
    </div>
  <?php endforeach; ?>
  <?php $this->renderPartial('//layouts/hotel_pager',['paging'=>$reviewPage,'pageField'=>'review_page','params'=>$period+['review_q'=>$reviewQuery],'anchor'=>'reviews']); ?>
</div>
<?php endif; ?>

<?php if (HotelAuth::can('log.view',$staff)): ?>
<div class="panel" id="businessLogs">
  <div class="phead"><h2>业务操作日志 · 全部日期</h2></div>
  <?php $this->renderPartial('//layouts/hotel_search',['field'=>'log_q','keyword'=>$logQuery,'hint'=>'经办人 / 动作 / 日期 / 对象编号','params'=>$period,'anchor'=>'businessLogs']); ?>
  <?php if (!$logs): ?><p class="empty">没有匹配的操作记录</p><?php endif; ?>
  <div class="scroll"><table class="tbl">
    <thead><tr><th>时间</th><th>操作人</th><th>模块 / 动作</th><th>对象</th><th>结果</th><th>变更与摘要</th></tr></thead>
    <tbody>
      <?php foreach ($logs as $lg): ?>
        <tr>
          <td><?php echo CHtml::encode($lg->created_at); ?></td>
          <td><?php echo CHtml::encode($lg->operator_name); ?></td>
          <td><?php echo CHtml::encode($lg->module . ' / ' . $lg->action); ?></td>
          <td><?php echo CHtml::encode($lg->target_type . '#' . ($lg->target_id ?: '-')); ?></td>
          <td><span class="tag <?php echo $lg->result === 'success' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo CHtml::encode($lg->result); ?></span></td>
          <td style="max-width:340px;font-size:12px;overflow-wrap:anywhere"><?= CHtml::encode($lg->description) ?><details><summary>变更详情</summary>之前：<?= CHtml::encode($lg->before_data ?: '—') ?><br>之后：<?= CHtml::encode($lg->after_data ?: '—') ?></details></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php $this->renderPartial('//layouts/hotel_pager',['paging'=>$logPage,'pageField'=>'log_page','params'=>$period+['log_q'=>$logQuery],'anchor'=>'businessLogs']); ?>
</div>
<?php endif; ?>
