<div class="topbar">
  <div>
    <div class="eyebrow">Night Audit · Sequentially Controlled</div>
    <h1>每日夜审与营业日关闭</h1>
  </div>
</div>

<div id="naNotice"></div>

<div class="panel">
  <div class="phead">
    <h2>当前开放营业日：<?php echo CHtml::encode($inspection['open_business_date']); ?></h2>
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

  <form id="naForm" class="row">
    <?php $tooEarly = Yii::app()->params['hotel']['env'] !== 'test' && $inspection['open_business_date'] >= date('Y-m-d'); ?>
    <input type="hidden" name="business_date" value="<?php echo CHtml::encode($inspection['open_business_date']); ?>" />
    <button type="submit" class="btn btn-primary" <?php if ($tooEarly || $inspection['anomalies']) echo 'disabled'; ?>>执行当日夜审并关闭营业日</button>
    <?php if ($tooEarly): ?><span>请在 <?php echo HotelDate::addDays($inspection['open_business_date'], 1); ?> 00:00 后刷新页面再夜审。</span><?php endif; ?>
    <?php if ($inspection['anomalies']): ?><a class="btn btn-ghost" href="<?php echo $this->createUrl('hotelStay/index'); ?>">核对入住记录</a><?php endif; ?>
  </form>
</div>

<div class="panel scroll">
  <div class="phead"><h2>夜审执行历史</h2></div>
  <?php if (empty($history)): ?>
    <div class="empty">暂无夜审执行记录</div>
  <?php else: ?>
    <table class="tbl">
      <thead><tr><th>任务号</th><th>营业日</th><th>状态</th><th>尝试次数</th><th>新增房费条数</th><th>新增应收合计</th><th>执行人</th><th>完成时间 / 错误摘要</th></tr></thead>
      <tbody>
        <?php foreach ($history as $h): ?>
          <tr>
            <td><?php echo CHtml::encode($h->audit_no); ?></td>
            <td><b><?php echo CHtml::encode($h->business_date); ?></b></td>
            <td><span class="tag <?php echo $h->status === 'completed' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo ['completed'=>'已完成','failed'=>'失败','running'=>'执行中'][$h->status] ?? '待核对'; ?></span></td>
            <td><?php echo (int)$h->attempt_count; ?></td>
            <td><?php echo (int)$h->generated_count; ?></td>
            <td class="serif">¥<?php echo CHtml::encode($h->generated_receivable_total); ?></td>
            <td><?php echo CHtml::encode($h->operator ? $h->operator->real_name : '-'); ?></td>
            <td><?php echo CHtml::encode($h->error_message ?: ($h->finished_at ?: '-')); ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<script>
document.getElementById('naForm').addEventListener('submit', function(e){
  e.preventDefault();
  var p = {};
  new FormData(this).forEach(function(v,k){ p[k]=v; });
  if (!window.confirm('确认对营业日 ' + p.business_date + ' 执行夜审？完成后该营业日将关闭。')) return;
  HotelApp.postJson('<?php echo $this->createUrl('hotelNightAudit/run'); ?>', p, {
    button: this.querySelector('button[type="submit"]'),
    notice: document.getElementById('naNotice')
  }).then(function(){ setTimeout(function(){ location.reload(); }, 600); }).catch(function(){});
});
</script>
