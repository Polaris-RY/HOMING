<div class="topbar">
  <div>
    <div class="eyebrow">Night Audit · Sequentially Controlled</div>
    <h1>每日夜审与营业日关闭</h1>
  </div>
</div>

<div id="naNotice"></div>

<div class="panel">
  <div class="phead">
    <h2>01 · 业务检查　<?= $inspection['open_business_date'] ?></h2>
    <span class="tag tag-gold">只能按连续营业日关闭</span>
  </div>
  <?php if (!empty($inspection['anomalies'])): ?>
    <div class="alert alert-err" style="margin-bottom:14px">
      发现数据异常，需先核实处理后才可执行夜审：<br/>
      <?php foreach ($inspection['anomalies'] as $an): ?>
        • <?php echo CHtml::encode($an); ?><br/>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="alert alert-ok" style="margin-bottom:14px">
      房态与在住住客一致性检查通过。符合条件分段 <?php echo (int)$inspection['eligible_segment_count']; ?> 条，待补充房费 <?php echo (int)$inspection['pending_charge_count']; ?> 笔（预计应收 ¥<?php echo CHtml::encode($inspection['estimated_receivable']); ?>）。
    </div>
  <?php endif; ?>

  <?php if ($inspection['attention']): ?><p>跟进提醒（不阻塞夜审）：<?= CHtml::encode(implode('、',array_column($inspection['attention'],'room_no'))) ?> 房有维修单。<a class="trace-link" href="<?= $this->createUrl('hotelService/index') ?>">查看进度</a></p><?php endif; ?>
  <div class="row"><a class="btn btn-ghost" href="<?= $this->createUrl('hotelReservation/index',['status'=>'today']) ?>">核对到店</a>
  <a class="btn btn-ghost" href="<?= $this->createUrl('hotelStay/index') ?>">核对入住</a>
  <button class="btn btn-ghost" onclick="location.reload()">重新检查</button></div>
</div>
<section class="panel audit-step scroll"><h2>02 · 账务核对</h2>
  <p>已入账 ¥<?= $totals['total_revenue'] ?> · 当日收款 ¥<?= $totals['receipt_total'] ?> · 退款 ¥<?= $totals['refund_total'] ?> · 已结账单 ¥<?= $totals['settled_bill_total'] ?></p>
  <details><summary>房费试算 · 待入账 <?= $inspection['pending_charge_count'] ?> 笔，已入账跳过 <?= count($inspection['lines'])-$inspection['pending_charge_count'] ?> 笔</summary>
  <table class="tbl" data-filter="房号 / 订单号 / 处理结果"><thead><tr><th>房号</th><th>账单入口</th><th>约定房费</th><th>处理</th></tr></thead><tbody>
  <?php foreach ($inspection['lines'] as $line): ?><tr><td><?= CHtml::encode($line['room']) ?></td><td><a class="trace-link" href="<?= $this->createUrl('hotelBilling/index',['order_id'=>$line['id']]) ?>"><?= CHtml::encode($line['order']) ?></a></td><td>¥<?= $line['rate'] ?></td><td><?= $line['posted']?'已入账，跳过':'待入账' ?></td></tr><?php endforeach; ?>
  </tbody></table></details>
</section>
<div class="panel audit-step"><h2>03 · 确认新增房费 ¥<?= $inspection['estimated_receivable'] ?></h2>
  <p>仅登记房费并推进营业日，不收款、不退房。</p>
  <form id="naForm" class="row">
    <label><input type="checkbox" required> 已核实本次试算和收退款</label>
    <?php $tooEarly = Yii::app()->params['hotel']['env'] !== 'test' && $inspection['open_business_date'] >= date('Y-m-d'); ?>
    <input type="hidden" name="business_date" value="<?php echo CHtml::encode($inspection['open_business_date']); ?>" />
    <button type="submit" class="btn btn-primary" <?php if ($tooEarly || $inspection['anomalies']) echo 'disabled'; ?>>执行当日夜审并关闭营业日</button>
    <?php if ($tooEarly): ?><span>请在 <?php echo HotelDate::addDays($inspection['open_business_date'], 1); ?> 00:00 后刷新页面再夜审。</span><?php endif; ?>
  </form>
</div>

<div class="panel" id="auditHistory">
  <div class="phead"><h2>04 · 关账结果与营业日报</h2></div>
  <?php $this->renderPartial('//layouts/hotel_search',['keyword'=>$q,'hint'=>'任务号 / 营业日 / 执行人 / 错误摘要','anchor'=>'auditHistory']); ?>
  <?php if (empty($history)): ?>
    <div class="empty">暂无夜审执行记录</div>
  <?php else: ?>
    <div class="scroll"><table class="tbl">
      <thead><tr><th>任务号</th><th>营业日</th><th>状态</th><th>尝试次数</th><th>新增房费条数</th><th>新增应收合计</th><th>执行人</th><th>完成时间 / 错误摘要</th></tr></thead>
      <tbody>
        <?php foreach ($history as $h): ?>
          <tr>
            <td><?php echo CHtml::encode($h->audit_no); ?></td>
            <td><a class="trace-link" href="<?= $this->createUrl('hotelReport/index',['start_date'=>$h->business_date,'end_date'=>$h->business_date,'detail'=>$h->business_date]) ?>"><?= $h->business_date ?> ↗</a></td>
            <td><span class="tag <?php echo $h->status === 'completed' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo ['completed'=>'已完成','failed'=>'失败','running'=>'执行中'][$h->status] ?? '待核对'; ?></span></td>
            <td><?php echo (int)$h->attempt_count; ?></td>
            <td><?php echo (int)$h->generated_count; ?></td>
            <td class="serif">¥<?php echo CHtml::encode($h->generated_receivable_total); ?></td>
            <td><?php echo CHtml::encode($h->operator ? $h->operator->real_name : '-'); ?></td>
            <td><?php echo CHtml::encode($h->error_message ?: ($h->finished_at ?: '-')); ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
  <?php $this->renderPartial('//layouts/hotel_pager',['paging'=>$paging,'params'=>['q'=>$q],'anchor'=>'auditHistory']); ?>
</div>

<script>
HotelApp.bindJsonForm(document.getElementById('naForm'), '<?= $this->createUrl('hotelNightAudit/run') ?>', {
  notice: document.getElementById('naNotice'), delay: 600,
  confirm: p => window.confirm('确认对营业日 ' + p.business_date + ' 执行夜审？完成后该营业日将关闭。')
});
</script>
