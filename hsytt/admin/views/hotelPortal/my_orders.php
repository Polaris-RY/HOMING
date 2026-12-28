<div class="topbar">
  <div>
    <div class="eyebrow">My Reservations</div>
    <h1>我的在线预订</h1>
  </div>
  <div class="row">
    <button type="button" class="btn btn-ghost" onclick="location.reload()">刷新订单</button>
    <a class="btn btn-primary" href="<?php echo $this->createUrl('hotelPortal/index'); ?>">+ 继续查房预订</a>
  </div>
</div>

<div id="myOrdersNotice"></div>

<?php if (!$orders): ?><div class="panel empty">您暂无在线预订记录</div><?php endif; ?>
<?php $stLabels = HotelOrder::statusLabels(); ?>
<?php foreach ($orders as $o):
    $orderId = (int)$o->id;
    $rooms = $activeSegments[$orderId] ?? [];
    $paid = PaymentService::paymentTotals($o->payments);
    $net = $paid['net_received_total'];
    $refunded = HotelMoney::cmp($paid['refund_total'],'0') > 0;
    $inStay = $o->status === 'checked_in';
?>
<article class="panel guest-order" id="order-<?= $orderId ?>">
  <div class="phead">
    <h2><?= CHtml::encode($o->planned_checkin_date . ' 至 ' . $o->planned_checkout_date) ?></h2>
    <span class="tag <?= $inStay?'tag-sage':'tag-gold' ?>"><?= CHtml::encode($stLabels[$o->status] ?? $o->status) ?></span>
  </div>
  <div class="order-overview">
    <div>
      <?php foreach ($o->segments as $seg): ?>
        <?php if ($inStay && $seg->status!=='active') continue; ?>
        <p><?= CHtml::encode(($seg->room_no_snapshot ? $seg->room_no_snapshot.' 房 · ' : '') . $seg->room_type_name_snapshot . ' · ¥' . $seg->nightly_rate . '/晚') ?></p>
      <?php endforeach; ?>
      <small>订单号 <?= CHtml::encode($o->order_no) ?></small>
    </div>
    <div>
      <?php if ($refunded && HotelMoney::cmp($net,'0')===0): ?>已全额退款
      <?php elseif (HotelMoney::cmp($net,'0')>0): ?>
        <?= $o->status==='reserved'?'已付':'实付' ?> ¥<?= CHtml::encode($net) ?>
        <?php if ($refunded): ?><small>已退 ¥<?= CHtml::encode($paid['refund_total']) ?></small><?php endif; ?>
      <?php elseif ($o->status==='reserved'): ?>待支付
      <?php else: ?>实付 ¥0.00<?php endif; ?>
    </div>
    <div class="row">
      <?php if ($o->status==='reserved'): ?>
        <?php if (HotelMoney::cmp($net,'0')>0): ?>
          <small>请到前台办理入住，取消预订请先联系前台退款。</small>
        <?php else: ?>
          <button type="button" class="btn btn-ghost btn-sm js-p-cancel" data-id="<?= $orderId ?>">取消预订</button>
        <?php endif; ?>
      <?php elseif ($inStay || $o->status==='checked_out'): ?>
        <a class="btn btn-ghost btn-sm" href="<?= CHtml::encode($this->createUrl('hotelPortal/myOrders',['statement_order'=>$orderId])) ?>#statements">查看账单</a>
        <?php if ($o->status==='checked_out'): ?>
          <a class="btn btn-ghost btn-sm" href="<?= $this->createUrl('hotelPortal/inbox') ?>#departure-<?= $orderId ?>">住宿纪念卡</a>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($rooms): ?>
    <?php $this->renderPartial('_complaint',compact('rooms','orderId')); ?>
  <?php endif; ?>
  <?php if (!empty($complaints[$orderId])): ?>
    <?php $this->renderPartial('_serviceHistory',['records'=>$complaints[$orderId]]); ?>
  <?php endif; ?>
</article>
<?php endforeach; ?>
<?php if (!empty($complaints[0])): ?>
  <section class="panel"><?php $this->renderPartial('_serviceHistory',['records'=>$complaints[0]]); ?></section>
<?php endif; ?>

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
<?php if ($activeSegments): ?><script src="<?= Yii::app()->request->baseUrl ?>/static/hotel/js/complaint.js?v=1"></script><?php endif; ?>
