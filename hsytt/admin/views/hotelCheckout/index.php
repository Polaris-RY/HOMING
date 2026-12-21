<?php
$canSettle = HotelAuth::can('checkout.write', $staff);
?>
<div class="topbar">
  <div>
    <div class="eyebrow">Checkout &amp; Settlement</div>
    <h1>退房账单预览与结账</h1>
  </div>
  <form method="get" class="row">
    <input type="hidden" name="r" value="hotelCheckout/index" />
    <select name="order_id" onchange="this.form.submit()" style="border:1px solid var(--marble);border-radius:999px;padding:7px 14px;background:#fff">
      <option value="">选择待退房在住订单...</option>
      <?php foreach ($checkedInOrders as $o): ?>
        <option value="<?php echo (int)$o->id; ?>" <?php echo ($preview && $preview['order']->id == $o->id) ? 'selected' : ''; ?>>
          <?php echo CHtml::encode($o->order_no . ' · ' . $o->contact_name); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </form>
</div>

<div id="coNotice"></div>

<?php if ($preview):
  $ord = $preview['order'];
  $exp = $preview['expense_summary'];
  $pay = $preview['payment_summary'];
  $bal = $preview['balance_due'];
  $cmp = HotelMoney::cmp($bal, '0.00');
?>
<div class="panel">
  <div class="phead">
    <h2>订单 <?php echo CHtml::encode($ord->order_no . ' · ' . $ord->contact_name); ?></h2>
    <?php if (!empty($preview['bill'])): ?>
      <span class="tag tag-gold">账单号 <?php echo CHtml::encode($preview['bill']->bill_no . ' (' . $preview['bill']->status . ')'); ?></span>
    <?php endif; ?>
  </div>

  <?php if ($canSettle && $ord->status === 'checked_in' && ($members || $ord->member_id)): ?>
    <form class="row" id="verifyMember" style="margin-bottom:16px">
      <label for="checkoutMember">整单房费优惠</label>
      <select id="checkoutMember">
        <option value="0">不使用会员</option>
        <?php foreach ($members as $member): ?>
          <option value="<?php echo (int)$member->id; ?>" <?php echo $ord->member_id == $member->id ? 'selected' : ''; ?>>
            <?php echo CHtml::encode($member->member_no . ' · ' . $member->name . ' · 房费按 ' . ((float)$member->discount_rate * 100) . '% 结算'); ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-ghost btn-sm">已核验，更新预览</button>
      <span id="memberChanged" hidden>会员已更改，请更新预览后再结账。</span>
    </form>
    <script>
    document.getElementById('verifyMember').addEventListener('submit', function(e){
      e.preventDefault();
      HotelApp.postJson('<?php echo $this->createUrl('hotelStay/bindMember'); ?>', {
        order_id: <?php echo (int)$ord->id; ?>, member_id: document.getElementById('checkoutMember').value
      }, {button:this.querySelector('button'), notice:document.getElementById('coNotice')})
        .then(function(){ location.href = '<?php echo $this->createUrl('hotelCheckout/index', array('order_id'=>$ord->id)); ?>'; }).catch(function(){});
    });
    </script>
  <?php endif; ?>

  <?php if (!empty($preview['unresolved_services'])): ?>
    <div class="alert alert-err" style="margin-bottom:14px">
      当前有 <?php echo count($preview['unresolved_services']); ?> 项未完成住中服务工单，请先在“服务工单”页完成或取消后再办理结账。
    </div>
  <?php endif; ?>

  <?php if (!empty($preview['pending_room_charges'])): ?>
    <div class="alert" style="margin-bottom:14px">
      结账时将自动补记以下 <?php echo count($preview['pending_room_charges']); ?> 晚未入账房费：
      <?php foreach ($preview['pending_room_charges'] as $pc): ?>
        <span class="tag"><?php echo CHtml::encode($pc['room_no'] . ' ' . $pc['night_date'] . ' ¥' . $pc['receivable_amount']); ?></span>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="grid kpis" style="margin-bottom:16px">
    <div class="panel kpi"><div class="label">费用原价合计</div><div class="val">¥<?php echo CHtml::encode($exp['original_total']); ?></div></div>
    <div class="panel kpi"><div class="label">会员优惠</div><div class="val">¥<?php echo CHtml::encode($exp['discount_total']); ?></div></div>
    <div class="panel kpi"><div class="label">最终应收（含补记）</div><div class="val">¥<?php echo CHtml::encode($exp['receivable_total']); ?></div></div>
    <div class="panel kpi">
      <div class="label">待处理差额（应收 - 净收 ¥<?php echo CHtml::encode($pay['net_received_total']); ?>）</div>
      <div class="val" style="color:<?php echo $cmp === 0 ? 'var(--sage)' : 'var(--danger)'; ?>">
        <?php if ($cmp > 0): ?>补收 ¥<?php echo CHtml::encode($bal); ?>
        <?php elseif ($cmp < 0): ?>退回 ¥<?php echo CHtml::encode(HotelMoney::negate($bal)); ?>
        <?php else: ?>¥0.00 (已平账)<?php endif; ?>
      </div>
    </div>
  </div>

  <div class="row">
    <?php if (HotelAuth::can('payment.write', $staff)): ?>
      <a class="btn btn-ghost" href="<?php echo $this->createUrl('hotelBilling/index', array('order_id' => $ord->id)); ?>">前往登记补收/退款</a>
    <?php endif; ?>
    <?php if ($canSettle && $ord->status === 'checked_in'): ?>
      <button type="button" id="btnSettle" class="btn btn-primary" data-oid="<?php echo (int)$ord->id; ?>" <?php if ($cmp || $preview['unresolved_services']) echo 'disabled'; ?>>确认整单结账退房</button>
      <?php if ($cmp): ?><span>请先处理差额，再确认退房。</span><?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($preview['bill'])): ?>
      <a class="btn btn-dark" target="_blank" href="<?php echo $this->createUrl('hotelCheckout/print', array('order_id' => $ord->id)); ?>">打印账单</a>
    <?php endif; ?>
  </div>
</div>
<?php else: ?>
  <div class="panel"><div class="empty">当前没有待结账的在住订单</div></div>
<?php endif; ?>

<div class="panel scroll">
  <div class="phead"><h2>近期已结账账单</h2></div>
  <?php if (empty($settledBills)): ?>
    <div class="empty">暂无已结账记录</div>
  <?php else: ?>
    <table class="tbl">
      <thead><tr><th>账单号</th><th>订单号</th><th>宾客</th><th>应收合计</th><th>净收合计</th><th>结账时间</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($settledBills as $b): ?>
          <tr>
            <td><b><?php echo CHtml::encode($b->bill_no); ?></b></td>
            <td><?php echo CHtml::encode($b->order ? $b->order->order_no : '-'); ?></td>
            <td><?php echo CHtml::encode($b->order ? $b->order->contact_name : '-'); ?></td>
            <td class="serif">¥<?php echo CHtml::encode($b->receivable_total); ?></td>
            <td class="serif">¥<?php echo CHtml::encode($b->net_received_total); ?></td>
            <td><?php echo CHtml::encode($b->settled_at); ?></td>
            <td><a class="btn btn-ghost btn-sm" target="_blank" href="<?php echo $this->createUrl('hotelCheckout/print', array('order_id' => $b->order_id)); ?>">打印账单</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<script>
(function(){
  var btn = document.getElementById('btnSettle');
  if (!btn) return;
  var member = document.getElementById('checkoutMember');
  if (member) {
    var initial = member.value, blocked = btn.disabled;
    member.onchange = function(){
      document.getElementById('memberChanged').hidden = member.value === initial;
      btn.disabled = blocked || member.value !== initial;
    };
  }
  var rk = HotelApp.newRequestKey('settle');
  btn.addEventListener('click', function(){
    if (!window.confirm('确认费用与收退款已核对无误，完成整单退房结账？')) return;
    HotelApp.postJson('<?php echo $this->createUrl('hotelCheckout/settle'); ?>', {
      order_id: btn.getAttribute('data-oid'),
      settle_request_key: rk,
      remark: '前台正常结账'
    }, { button: btn, notice: document.getElementById('coNotice') })
    .then(function(){ setTimeout(function(){ location.reload(); }, 600); })
    .catch(function(){});
  });
})();
</script>
