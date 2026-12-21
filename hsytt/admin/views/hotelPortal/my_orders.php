<div class="topbar">
  <div>
    <div class="eyebrow">My Reservations</div>
    <h1>我的在线预订</h1>
  </div>
  <a class="btn btn-primary" href="<?php echo $this->createUrl('hotelPortal/index'); ?>">+ 继续查房预订</a>
</div>

<div id="myOrdersNotice"></div>

<div class="panel scroll">
  <?php if (empty($orders)): ?>
    <div class="empty">您暂无在线预订记录</div>
  <?php else: ?>
    <?php $stLabels = HotelOrder::statusLabels(); ?>
    <table class="tbl">
      <thead><tr><th>订单号</th><th>入住 — 离店</th><th>预订房间</th><th>房费折扣</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($orders as $o): ?>
          <tr>
            <td><b><?php echo CHtml::encode($o->order_no); ?></b></td>
            <td><?php echo CHtml::encode($o->planned_checkin_date . ' — ' . $o->planned_checkout_date); ?></td>
            <td>
              <?php foreach ($o->segments as $seg): ?>
                <div><?php echo CHtml::encode(($seg->room_no_snapshot ?: '到店分房') . ' · ' . $seg->room_type_name_snapshot . ' (¥' . $seg->nightly_rate . '/晚)'); ?></div>
              <?php endforeach; ?>
            </td>
            <td><?php echo CHtml::encode($o->status === 'checked_out' ? $o->discount_rate : '退房时核定'); ?></td>
            <td><span class="tag tag-gold"><?php echo CHtml::encode($stLabels[$o->status] ?? $o->status); ?></span></td>
            <td>
              <?php if ($o->status === 'reserved'): ?>
                <button type="button" class="btn btn-ghost btn-sm js-p-cancel" data-id="<?php echo (int)$o->id; ?>">取消预订</button>
              <?php elseif (in_array($o->status, array('checked_in','checked_out'), true)): ?>
                <a class="btn btn-ghost btn-sm" href="<?php echo CHtml::encode($this->createUrl('hotelPortal/myOrders', array('statement_order'=>$o->id))); ?>#statements">查看账单</a>
                <?php if ($o->status === 'checked_out'): ?>
                  <a class="btn btn-ghost btn-sm" href="<?php echo $this->createUrl('hotelPortal/inbox'); ?>#departure-<?php echo (int)$o->id; ?>">住宿纪念卡</a>
                <?php endif; ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php if ($selected): ?>
<div class="panel" id="statements">
  <div class="phead"><h2>每日账单 · <?php echo CHtml::encode($selected->order_no); ?></h2></div>
  <?php if (!$statements): ?><p>首次夜审后可查看每日明细。</p><?php endif; ?>
  <?php foreach ($statements as $day): ?>
    <details open>
      <summary><?php echo CHtml::encode($day['business_date'] . ' · 当日消费 ¥' . $day['receivable_total']); ?></summary>
      <?php foreach ($day['items'] as $item): ?>
        <p><?php echo CHtml::encode(($item['room_no_snapshot'] ?: '整单') . ' · ' . $item['item_name'] . '　¥' . $item['receivable_amount']); ?></p>
      <?php endforeach; ?>
    </details>
  <?php endforeach; ?>
  <p>每日账单记录夜审时的消费，押金计入收款，房费优惠在退房时结算。</p>
  <?php if ($selected->bill && $selected->bill->status === 'settled'): ?>
    <b>已结账 · 原价 ¥<?php echo CHtml::encode($selected->bill->original_total); ?>，优惠 ¥<?php echo CHtml::encode($selected->bill->discount_total); ?>，实付 ¥<?php echo CHtml::encode($selected->bill->net_received_total); ?></b>
  <?php endif; ?>
</div>
<?php endif; ?>

<script>
document.querySelectorAll('.js-p-cancel').forEach(function(btn){
  btn.addEventListener('click', function(){
    var reason = window.prompt('请输入取消预订原因：', '行程变更');
    if (!reason) return;
    HotelApp.postJson('<?php echo $this->createUrl('hotelPortal/cancelOrder'); ?>', {
      order_id: btn.getAttribute('data-id'),
      cancel_reason: reason
    }, { button: btn, notice: document.getElementById('myOrdersNotice') })
    .then(function(){ setTimeout(function(){ location.reload(); }, 500); }).catch(function(){});
  });
});
</script>
