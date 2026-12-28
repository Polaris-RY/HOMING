<?php
$canWrite = HotelAuth::can('reservation.write', $staff);
$statusLabels = HotelOrder::statusLabels();
?>
<div class="topbar">
  <div>
    <div class="eyebrow">Reservations · <?php echo CHtml::encode($openDate); ?></div>
    <h1>预订管理</h1>
  </div>
  <?php if ($canWrite): ?><a class="btn btn-ghost" href="#orderList">查找订单 ↓</a><?php endif; ?>
</div>

<div id="resNotice"></div>

<?php if ($canWrite): ?>
  <?php $this->renderPartial('_create', compact('openDate', 'roomTypes', 'members')); ?>
<?php endif; ?>

<div class="panel" id="orderList">
  <div class="phead"><h2>订单列表</h2><?php if ($canWrite): ?><a class="trace-link" href="#resForm">新建预订 ↑</a><?php endif; ?></div>
  <form method="get" action="#orderList" class="row" style="margin-bottom:14px">
    <input type="hidden" name="r" value="hotelReservation/index" />
    <input type="hidden" name="status" value="<?= CHtml::encode($statusFilter) ?>">
    <input name="q" type="search" maxlength="100" value="<?php echo CHtml::encode($queryText); ?>" aria-label="查找订单" placeholder="订单号 / 姓名 / 房号 / 账单号" style="border:1px solid var(--marble);border-radius:6px;padding:6px 14px;background:#fff" />
    <button type="submit" class="btn btn-ghost btn-sm">搜索</button>
    <?php foreach (['today'=>'今日抵达','reserved'=>'已预订',''=>'全部'] as $value=>$label): ?>
      <a class="btn <?= $statusFilter === $value ? 'btn-dark' : 'btn-ghost' ?> btn-sm" href="<?= CHtml::encode($this->createUrl('hotelReservation/index',['status'=>$value,'q'=>$queryText])) ?>#orderList"><?= $label ?></a>
    <?php endforeach; ?>
    <?php if ($queryText!==''): ?><a class="trace-link" href="<?= $this->createUrl('hotelReservation/index') ?>#orderList">重置</a><?php endif; ?>
  </form>
  <?php if (empty($orders)): ?>
    <div class="empty">暂无符合条件的预订订单</div>
  <?php else: ?>
    <div class="scroll">
    <table class="tbl">
      <thead><tr><th>订单号 / 类型</th><th>联系人 / 团队</th><th>入住 — 离店</th><th>房间明细</th><th>折扣 / 净收款</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($orders as $o): ?>
          <tr>
            <td>
              <b><?php echo CHtml::encode($o['order_no']); ?></b><br/>
              <span style="font-size:11px;color:var(--muted)"><?php echo $o['order_type'] === 'group' ? '团队' : '散客'; ?> · <?php echo CHtml::encode($o['source']); ?></span>
            </td>
            <td>
              <b><?php echo CHtml::encode($o['contact_name']); ?></b><br/>
              <span style="font-size:12px;color:var(--muted)"><?php echo CHtml::encode($o['contact_phone']); ?><?php echo $o['order_type'] === 'group' && $o['group_name'] ? (' · ' . CHtml::encode($o['group_name'])) : ''; ?></span>
            </td>
            <td><?php echo CHtml::encode($o['planned_checkin_date'] . ' — ' . $o['planned_checkout_date']); ?></td>
            <td>
              <?php foreach ($o['segments'] as $seg): ?>
                <div style="font-size:12px">
                  <?php echo CHtml::encode($seg['room_no_snapshot'] . ' ' . $seg['room_type_name_snapshot'] . ' (¥' . $seg['nightly_rate'] . ') [' . $seg['status'] . ']'); ?>
                </div>
              <?php endforeach; ?>
            </td>
            <td>
              <?php echo $o['status'] === 'checked_out' ? '房费按 ' . (floatval($o['discount_rate']) * 100) . '%' : ($o['status'] === 'cancelled' ? '—' : '退房时核定'); ?><br/>
              <span style="font-size:12px;color:var(--muted)">净收 ¥<?php echo CHtml::encode(number_format((float)$o['net_received'], 2, '.', '')); ?></span>
            </td>
            <td><span class="tag <?php echo $o['status'] === 'checked_in' ? 'tag-dark' : ($o['status'] === 'reserved' ? 'tag-gold' : ''); ?>"><?php echo CHtml::encode($statusLabels[$o['status']] ?? $o['status']); ?></span></td>
            <td>
              <div class="row">
                <?php if ($o['status'] === 'reserved' && $o['planned_checkin_date'] === $openDate && HotelAuth::can('stay.write', $staff)): ?>
                  <a class="btn btn-primary btn-sm" href="<?php echo $this->createUrl('hotelStay/checkIn', array('order_id' => $o['id'])); ?>">办理入住</a>
                <?php endif; ?>
                <?php if ($o['status'] === 'reserved' && $canWrite): ?>
                  <button type="button" class="btn btn-ghost btn-sm js-cancel-order" data-id="<?php echo (int)$o['id']; ?>" data-no="<?php echo CHtml::encode($o['order_no']); ?>">取消</button>
                <?php endif; ?>
                <?php if (HotelAuth::can('billing.view', $staff)): ?>
                  <a class="btn btn-ghost btn-sm" href="<?php echo $this->createUrl('hotelBilling/index', array('order_id' => $o['id'])); ?>">账务</a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
  <?php $this->renderPartial('//layouts/hotel_pager',['paging'=>$paging,'params'=>['q'=>$queryText,'status'=>$statusFilter],'anchor'=>'orderList']); ?>
</div>

<script>
(function(){
  document.querySelectorAll('.js-cancel-order').forEach(function(btn){
    btn.addEventListener('click', function(){
      var reason = window.prompt('请输入取消订单 ' + btn.getAttribute('data-no') + ' 的原因：', '客人取消行程');
      if (!reason) return;
      HotelApp.postJson('<?php echo $this->createUrl('hotelReservation/cancel'); ?>', {
        order_id: btn.getAttribute('data-id'),
        cancel_reason: reason
      }, {
        button: btn,
        notice: document.getElementById('resNotice')
      }).then(function(){ setTimeout(function(){ location.reload(); }, 500); }).catch(function(){});
    });
  });
})();
</script>
