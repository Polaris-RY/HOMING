<?php
$canExp = HotelAuth::can('billing.write', $staff);
$canPay = HotelAuth::can('payment.write', $staff);
$catLabels = HotelExpenseItem::categoryLabels();
$purpLabels = HotelPayment::purposeLabels();
$methLabels = HotelPayment::methodLabels();
?>
<div class="topbar">
  <div>
    <div class="eyebrow">Expenses &amp; Payments · <?php echo CHtml::encode($openDate); ?></div>
    <h1>消费记账、冲销与收退款流水</h1>
  </div>
  <form method="get" class="row">
    <input type="hidden" name="r" value="hotelBilling/index" />
    <select name="order_id" onchange="this.form.submit()" style="border:1px solid var(--marble);border-radius:999px;padding:7px 14px;background:#fff">
      <?php foreach ($orders as $o): ?>
        <option value="<?php echo (int)$o->id; ?>" <?php echo ($selectedOrder && $selectedOrder->id == $o->id) ? 'selected' : ''; ?>>
          <?php echo CHtml::encode($o->order_no . ' · ' . $o->contact_name . ' (' . HotelOrder::statusLabels()[$o->status] . ')'); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </form>
</div>

<div id="billNotice"></div>

<?php if (!$selectedOrder): ?>
  <div class="panel"><div class="empty">当前没有可记账的预订或在住订单</div></div>
<?php else: ?>
<?php $canExp = $canExp && $selectedOrder->status === 'checked_in';
      $canPay = $canPay && in_array($selectedOrder->status, ['reserved','checked_in'], true); ?>
<?php if ($selectedOrder->status === 'checked_in'): ?>
  <div class="row"><a class="btn btn-ghost" href="<?php echo $this->createUrl('hotelCheckout/index', ['order_id'=>$selectedOrder->id]); ?>">查看退房差额 →</a><small>以下是已入账明细，待补房费与最终优惠请看退房预览。</small></div>
<?php elseif ($selectedOrder->status === 'reserved'): ?>
  <p class="alert">订单尚未入住，可登记定金或退款。办理入住后可记餐饮和杂费。</p>
<?php endif; ?>
<div class="grid kpis">
  <div class="panel kpi"><div class="label">费用原价合计</div><div class="val">¥<?php echo CHtml::encode($expSum['original_total']); ?></div></div>
  <div class="panel kpi"><div class="label">会员优惠合计</div><div class="val">¥<?php echo CHtml::encode($expSum['discount_total']); ?></div></div>
  <div class="panel kpi"><div class="label">账单应收合计</div><div class="val">¥<?php echo CHtml::encode($expSum['receivable_total']); ?></div></div>
  <div class="panel kpi"><div class="label">已收净额（收-退）</div><div class="val">¥<?php echo CHtml::encode($paySum['net_received_total']); ?></div><div class="sub">收 ¥<?php echo CHtml::encode($paySum['receipt_total']); ?> / 退 ¥<?php echo CHtml::encode($paySum['refund_total']); ?></div></div>
</div>

<div class="grid two">
  <?php if ($canExp): ?>
  <div class="panel">
    <div class="phead"><h2>新增餐饮 / 杂费（非房费固定不打折）</h2></div>
    <form id="expForm" class="form-grid">
      <input type="hidden" name="order_id" value="<?php echo (int)$selectedOrder->id; ?>" />
      <div class="fgroup"><label>房间分段</label>
        <select name="order_room_id">
          <option value="">整单杂费</option>
          <?php foreach ($selectedOrder->segments as $seg): if ($seg->status === 'cancelled') continue; ?>
            <option value="<?php echo (int)$seg->id; ?>"><?php echo CHtml::encode($seg->room_no_snapshot . ' (' . $seg->status . ')'); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fgroup"><label>类别</label><select name="category"><option value="food">餐饮</option><option value="misc">杂费</option></select></div>
      <div class="fgroup"><label>项目名称</label><input name="item_name" required placeholder="如：晚餐套餐" /><span class="ferr" data-err-for="item_name"></span></div>
      <div class="fgroup"><label>数量</label><input type="number" step="0.01" name="quantity" value="1" min="0.01" required /><span class="ferr" data-err-for="quantity"></span></div>
      <div class="fgroup"><label>单价（元）</label><input type="number" step="0.01" name="unit_price" required /><span class="ferr" data-err-for="unit_price"></span></div>
      <div class="fgroup"><label>备注</label><input name="remark" /></div>
      <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">确认记账</button></div>
    </form>
  </div>
  <?php endif; ?>

  <?php if ($canPay): ?>
  <div class="panel">
    <div class="phead"><h2>登记已确认收款 / 退款流水</h2></div>
    <form id="payForm" class="form-grid">
      <input type="hidden" name="order_id" value="<?php echo (int)$selectedOrder->id; ?>" />
      <div class="fgroup"><label>收付方向</label><select name="direction" id="pay_dir"><option value="receipt">收款</option><option value="refund">退款</option></select></div>
      <div class="fgroup"><label>业务用途</label>
        <select name="purpose" id="pay_purp">
          <?php if ($selectedOrder->status === 'reserved'): ?>
            <option value="prepayment" data-mode="receipt">预订定金 / 预付</option>
            <option value="cancellation_refund" data-mode="refund">取消退款</option>
          <?php else: ?>
            <option value="settlement" data-mode="receipt">结账补收</option>
            <option value="deposit" data-mode="receipt">入住押金</option>
            <option value="deposit_return" data-mode="refund">押金退回</option>
          <?php endif; ?>
        </select>
        <span class="ferr" data-err-for="purpose"></span>
      </div>
      <div class="fgroup"><label>金额（元）</label><input type="number" step="0.01" name="amount" min="0.01" required /><span class="ferr" data-err-for="amount"></span></div>
      <div class="fgroup"><label>方式</label><select name="method"><option value="cash">现金</option><option value="bank_card">银行卡</option><option value="transfer">转账</option></select></div>
      <div class="fgroup"><label>关联原收款（退款必填）</label>
        <select name="original_payment_id">
          <option value="">收款时无需选择</option>
          <?php foreach ($selectedOrder->payments as $py): if ($py->direction !== 'receipt') continue; ?>
            <option value="<?php echo (int)$py->id; ?>"><?php echo CHtml::encode($py->payment_no . ' · ¥' . $py->amount . ' (' . ($purpLabels[$py->purpose] ?? $py->purpose) . ')'); ?></option>
          <?php endforeach; ?>
        </select>
        <span class="ferr" data-err-for="original_payment_id"></span>
      </div>
      <div class="fgroup"><label>外部凭证号（选填）</label><input name="external_reference" maxlength="100" /></div>
      <div class="fgroup"><label>说明（退款必填）</label><input name="remark" placeholder="退款请填原因" /><span class="ferr" data-err-for="remark"></span></div>
      <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-dark">登记流水</button></div>
    </form>
  </div>
  <?php endif; ?>
</div>

<div class="panel scroll">
  <div class="phead"><h2>消费明细（仅开放营业日 <?php echo CHtml::encode($openDate); ?> 的正常消费支持全额冲销）</h2></div>
  <?php if (empty($selectedOrder->expenses)): ?>
    <div class="empty">暂无消费明细</div>
  <?php else: ?>
    <table class="tbl">
      <thead><tr><th>费用号</th><th>营业日 / 服务日</th><th>类别</th><th>项目</th><th>原价</th><th>优惠</th><th>应收</th><th>来源</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($selectedOrder->expenses as $ex): ?>
          <tr>
            <td><?php echo CHtml::encode($ex->expense_no); ?></td>
            <td><?php echo CHtml::encode($ex->business_date . ' / ' . $ex->service_date); ?></td>
            <td><?php echo CHtml::encode($catLabels[$ex->category] ?? $ex->category); ?></td>
            <td><?php echo CHtml::encode($ex->item_name); ?></td>
            <td>¥<?php echo CHtml::encode($ex->original_amount); ?></td>
            <td>¥<?php echo CHtml::encode($ex->discount_amount); ?></td>
            <td class="serif">¥<?php echo CHtml::encode($ex->receivable_amount); ?></td>
            <td><?php echo CHtml::encode($ex->source); ?></td>
            <td>
              <?php if ($canExp && $ex->entry_type === 'charge' && $ex->business_date === $openDate): ?>
                <button type="button" class="btn btn-ghost btn-sm js-reverse" data-id="<?php echo (int)$ex->id; ?>">冲销</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="panel scroll">
  <div class="phead"><h2>收退款流水明细</h2></div>
  <?php if (empty($selectedOrder->payments)): ?>
    <div class="empty">暂无收退款流水</div>
  <?php else: ?>
    <table class="tbl">
      <thead><tr><th>流水号</th><th>时间</th><th>方向</th><th>用途</th><th>方式</th><th>金额</th><th>说明</th></tr></thead>
      <tbody>
        <?php foreach ($selectedOrder->payments as $py): ?>
          <tr>
            <td><?php echo CHtml::encode($py->payment_no); ?></td>
            <td><?php echo CHtml::encode($py->paid_at); ?></td>
            <td><span class="tag <?php echo $py->direction === 'receipt' ? 'tag-sage' : 'tag-danger'; ?>"><?php echo $py->direction === 'receipt' ? '收款' : '退款'; ?></span></td>
            <td><?php echo CHtml::encode($purpLabels[$py->purpose] ?? $py->purpose); ?></td>
            <td><?php echo CHtml::encode($methLabels[$py->method] ?? $py->method); ?></td>
            <td class="serif">¥<?php echo CHtml::encode($py->amount); ?></td>
            <td><?php echo CHtml::encode($py->remark ?: '-'); ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<?php endif; ?>

<script>
var payment = document.getElementById('payForm');
if (payment) {
  var fields = payment.elements;
  fields.direction.onchange = function(){
    var refund = fields.direction.value === 'refund';
    for (var option of fields.purpose.options) option.hidden = option.disabled = option.dataset.mode !== fields.direction.value;
    fields.purpose.value = Array.from(fields.purpose.options).find(o => !o.disabled).value;
    fields.original_payment_id.closest('.fgroup').hidden = fields.original_payment_id.disabled = !refund;
    fields.original_payment_id.required = fields.remark.required = refund;
  };
  fields.direction.onchange();
}
function bindBillingForm(formId, url, prefix){
  var f = document.getElementById(formId);
  if(!f) return;
  var rk = HotelApp.newRequestKey(prefix);
  f.addEventListener('submit', function(e){
    e.preventDefault();
    var p = { request_key: rk };
    new FormData(f).forEach(function(v,k){ p[k]=v; });
    HotelApp.postJson(url, p, {
      form: f,
      button: f.querySelector('button[type="submit"]'),
      notice: document.getElementById('billNotice')
    }).then(function(){
      rk = HotelApp.newRequestKey(prefix);
      setTimeout(function(){ location.reload(); }, 500);
    }).catch(function(err){
      if(err && err.message && err.message.indexOf('重复请求') === -1){ rk = HotelApp.newRequestKey(prefix); }
    });
  });
}
bindBillingForm('expForm', '<?php echo $this->createUrl('hotelBilling/addExpense'); ?>', 'exp');
bindBillingForm('payForm', '<?php echo $this->createUrl('hotelBilling/recordPayment'); ?>', 'pay');

document.querySelectorAll('.js-reverse').forEach(function(btn){
  btn.addEventListener('click', function(){
    var reason = window.prompt('请输入全额冲销原因：', '前台误操作冲销');
    if (!reason) return;
    HotelApp.postJson('<?php echo $this->createUrl('hotelBilling/reverseExpense'); ?>', {
      expense_id: btn.getAttribute('data-id'),
      remark: reason
    }, { button: btn, notice: document.getElementById('billNotice'), keyPrefix: 'rev' })
    .then(function(){ setTimeout(function(){ location.reload(); }, 500); }).catch(function(){});
  });
});
</script>
