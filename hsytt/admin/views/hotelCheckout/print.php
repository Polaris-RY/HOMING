<?php
$catLabels = HotelExpenseItem::categoryLabels();
$purpLabels = HotelPayment::purposeLabels();
?>
<div class="topbar no-print">
  <div>
    <div class="eyebrow">Printable Folio · <?php echo CHtml::encode($bill->bill_no); ?></div>
    <h1>宾客结算账单</h1>
  </div>
  <button type="button" class="btn btn-primary" onclick="window.print()">立即打印</button>
</div>

<div class="panel" style="max-width:860px;margin:0 auto">
  <div class="phead">
    <div>
      <?php $brand = Yii::app()->params['brand']; ?>
      <div class="eyebrow"><?php echo CHtml::encode($brand['name'] . ' · ' . $brand['english']); ?></div>
      <small><?php echo CHtml::encode($brand['motto']); ?></small>
      <h2>结算账单 <?php echo CHtml::encode($bill->bill_no); ?></h2>
    </div>
    <div style="text-align:right;font-size:12px;color:var(--muted)">
      <div>订单号：<?php echo CHtml::encode($order->order_no); ?></div>
      <div>状态：<?php echo $bill->status === 'settled' ? '已结账' : '待结账草稿'; ?></div>
      <div>结账时间：<?php echo CHtml::encode($bill->settled_at ?: '-'); ?></div>
    </div>
  </div>

  <p style="margin-bottom:14px;font-size:13px">
    <b>宾客联系人：</b><?php echo CHtml::encode($order->contact_name . ' (' . HotelCrypto::maskPhone($order->contact_phone) . ')'); ?>
    &nbsp;|&nbsp; <b>计划入离：</b><?php echo CHtml::encode($order->planned_checkin_date . ' 至 ' . $order->planned_checkout_date); ?>
    &nbsp;|&nbsp; <b>房费折扣：</b><?php echo CHtml::encode($order->discount_rate); ?>
  </p>

  <h3 style="margin:12px 0 6px;font-size:14px">一、消费明细</h3>
  <table class="tbl">
    <thead><tr><th>服务日期</th><th>类别</th><th>项目名称</th><th>数量</th><th>单价</th><th>原价</th><th>优惠</th><th>应收</th></tr></thead>
    <tbody>
      <?php foreach ($order->expenses as $ex): ?>
        <tr>
          <td><?php echo CHtml::encode($ex->service_date); ?></td>
          <td><?php echo CHtml::encode($catLabels[$ex->category] ?? $ex->category); ?></td>
          <td><?php echo CHtml::encode($ex->item_name); ?></td>
          <td><?php echo CHtml::encode($ex->quantity); ?></td>
          <td>¥<?php echo CHtml::encode($ex->unit_price); ?></td>
          <td>¥<?php echo CHtml::encode($ex->original_amount); ?></td>
          <td>¥<?php echo CHtml::encode($ex->discount_amount); ?></td>
          <td class="serif">¥<?php echo CHtml::encode($ex->receivable_amount); ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <h3 style="margin:16px 0 6px;font-size:14px">二、收退款流水</h3>
  <table class="tbl">
    <thead><tr><th>流水号</th><th>时间</th><th>类型</th><th>用途</th><th>金额</th></tr></thead>
    <tbody>
      <?php foreach ($order->payments as $py): ?>
        <tr>
          <td><?php echo CHtml::encode($py->payment_no); ?></td>
          <td><?php echo CHtml::encode($py->paid_at); ?></td>
          <td><?php echo $py->direction === 'receipt' ? '收款' : '退款'; ?></td>
          <td><?php echo CHtml::encode($purpLabels[$py->purpose] ?? $py->purpose); ?></td>
          <td class="serif">¥<?php echo CHtml::encode($py->amount); ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--gold);display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px">
    <div>原价合计：<b>¥<?php echo CHtml::encode($bill->original_total); ?></b> &nbsp;|&nbsp; 优惠合计：<b>¥<?php echo CHtml::encode($bill->discount_total); ?></b></div>
    <div class="serif" style="font-size:16px">
      最终应收：<b>¥<?php echo CHtml::encode($bill->receivable_total); ?></b> &nbsp;|&nbsp;
      净收款：<b>¥<?php echo CHtml::encode($bill->net_received_total); ?></b>
    </div>
  </div>
</div>
