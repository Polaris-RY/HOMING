<div class="topbar">
  <div>
    <div class="eyebrow">Reports &amp; Audit Logs</div>
    <h1>经营统计报表与审计日志</h1>
  </div>
  <form method="get" class="row">
    <input type="hidden" name="r" value="hotelReport/index" />
    <input type="date" name="start_date" value="<?php echo CHtml::encode($report['start_date']); ?>" />
    <span>—</span>
    <input type="date" name="end_date" value="<?php echo CHtml::encode($report['end_date']); ?>" />
    <button type="submit" class="btn btn-dark btn-sm">查询</button>
    <?php if ($canFullReport): ?>
      <a class="btn btn-primary btn-sm" href="<?php echo $this->createUrl('hotelReport/exportCsv', array('start_date' => $report['start_date'], 'end_date' => $report['end_date'])); ?>">导出 CSV</a>
    <?php endif; ?>
    <button type="button" class="btn btn-ghost btn-sm no-print" onclick="window.print()">打印报表</button>
  </form>
</div>

<div class="alert">
  统计口径说明：入住率分母统一采用<b><?php echo CHtml::encode($report['denominator_note']); ?></b>；营业收入按 <code>expense_items</code> 应收汇总（含冲销，不含押金）；资金净流入按 <code>payments</code> 收款减退款计算。
</div>

<div class="grid kpis">
  <div class="panel kpi"><div class="label">区间营业收入</div><div class="val">¥<?php echo CHtml::encode($report['total_revenue']); ?></div></div>
  <div class="panel kpi"><div class="label">区间收款总额</div><div class="val">¥<?php echo CHtml::encode($report['receipt_total']); ?></div></div>
  <div class="panel kpi"><div class="label">区间资金净流入</div><div class="val">¥<?php echo CHtml::encode($report['net_cash_flow']); ?></div><div class="sub">退款 ¥<?php echo CHtml::encode($report['refund_total']); ?></div></div>
  <div class="panel kpi"><div class="label">已结账账单总额</div><div class="val">¥<?php echo CHtml::encode($report['settled_bill_total']); ?></div></div>
</div>

<div class="panel scroll">
  <div class="phead"><h2>每日入住率与营收明细</h2></div>
  <table class="tbl">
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
          <td class="serif">¥<?php echo CHtml::encode($row['total_revenue']); ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if ($canFullReport && $reviews): ?>
<div class="panel">
  <div class="phead"><h2>离店反馈 · 按提交日期显示最近 30 条</h2></div>
  <?php foreach ($reviews as $review): ?>
    <div class="li">
      <span class="tag tag-sage"><?php echo (int)$review['rating']; ?> / 5 星</span>
      <div class="meta" style="overflow-wrap:anywhere"><?php echo CHtml::encode($review['review_text'] !== '' ? $review['review_text'] : '仅评分'); ?>
        <span><?php echo CHtml::encode($review['reviewed_at']); ?></span>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($logs)): ?>
<div class="panel scroll">
  <div class="phead"><h2>最近 50 条业务操作日志（已脱敏）</h2></div>
  <table class="tbl">
    <thead><tr><th>时间</th><th>操作人</th><th>模块 / 动作</th><th>对象</th><th>结果</th><th>变更与摘要</th></tr></thead>
    <tbody>
      <?php foreach ($logs as $lg): ?>
        <tr>
          <td><?php echo CHtml::encode($lg->created_at); ?></td>
          <td><?php echo CHtml::encode($lg->operator_name); ?></td>
          <td><?php echo CHtml::encode($lg->module . ' / ' . $lg->action); ?></td>
          <td><?php echo CHtml::encode($lg->target_type . '#' . ($lg->target_id ?: '-')); ?></td>
          <td><span class="tag <?php echo $lg->result === 'success' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo CHtml::encode($lg->result); ?></span></td>
          <td style="max-width:340px;font-size:12px"><?php echo CHtml::encode($lg->description ?: $lg->after_data ?: '-'); ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
