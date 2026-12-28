<div class="topbar"><div><div class="eyebrow">Front desk · Handover</div><h1>前台交接班</h1></div></div>
<?php if ($last): ?>
<section class="panel"><div class="phead"><h2>上一班交代</h2><?= CHtml::encode($last['real_name'].' · '.$last['closed_at']) ?></div>
  <?= nl2br(CHtml::encode($last['handover'])) ?></section>
<?php endif; ?>
<div class="grid two">
<section class="panel"><h2>仍需跟进</h2>
<p>维修中：<?= CHtml::encode(implode('、',$repairs) ?: '无') ?></p>
<?php foreach ($due as $row): ?><p><?= $row['status']==='reserved' ? '待入住' : '待离店' ?> · <?= CHtml::encode($row['contact_name'].' · '.$row['order_no']) ?></p><?php endforeach; ?>
</section>
<?php if ($shift): ?>
<section class="panel"><h2>我的班次</h2><p><?= $shift['started_at'] ?> 至今 · 仅本人经办</p>
<p>入住 <?= $shift['arrivals'] ?> 单 · 退房 <?= $shift['departures'] ?> 单</p>
<p>收款 ¥<?= $shift['receipts'] ?> · 退款 ¥<?= $shift['refunds'] ?></p>
<p>现金收款 ¥<?= $shift['cash_receipts'] ?> · 现金退款 ¥<?= $shift['cash_refunds'] ?> · 预计现金 <b id="expectedCash">¥<?= $shift['expected_cash'] ?></b></p>
<form class="fgroup" id="handover"><label>交接事项</label><textarea name="handover" maxlength="1000" rows="4" required></textarea>
<label>本班接收备用金<input name="opening_float" type="number" min="0" required step="0.01" value="<?= $shift['opening_float'] ?? '0.00' ?>"></label>
<label>交班实点现金<input name="counted_cash" type="number" min="0" step="0.01" placeholder="点数后填写"></label>
<input type="hidden" name="started_at" value="<?= $shift['started_at'] ?>"><button class="btn btn-primary">确认交班</button><div role="status"></div></form></section>
<script>
const openingFloat = document.querySelector('#handover [name=opening_float]');
openingFloat.oninput = () => {
  const cents = Math.round(Number(openingFloat.value)*100) + <?= HotelMoney::toCents($shift['cash_receipts']) ?> - <?= HotelMoney::toCents($shift['cash_refunds']) ?>;
  document.getElementById('expectedCash').textContent = '¥' + (cents/100).toFixed(2);
};
HotelApp.bindJsonForm(document.getElementById('handover'), '<?= $this->createUrl('hotelShift/close') ?>', {
  notice: document.querySelector('#handover [role=status]'), delay: 0
});
</script>
<?php endif; ?></div>
<section class="panel" id="shiftRecords"><h2>交班记录</h2>
<?php $this->renderPartial('//layouts/hotel_search',['keyword'=>$q,'hint'=>'经办人 / 交班事项 / 日期','anchor'=>'shiftRecords']); ?>
<div class="scroll"><table class="tbl"><thead><tr><th>交班时间</th><th>经办人</th><th>入住 / 退房</th><th>收款 / 退款</th><th>事项</th></tr></thead><tbody>
<?php foreach($history as $row): ?><tr><td><?= $row['closed_at'] ?></td><td><?= CHtml::encode($row['real_name']) ?></td><td><?= $row['arrivals'].' / '.$row['departures'] ?></td><td>¥<?= $row['receipts'].' / ¥'.$row['refunds'] ?></td><td><?= CHtml::encode($row['handover']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if (!$history): ?><p class="empty">没有符合条件的交班记录</p><?php endif; ?>
<?php $this->renderPartial('//layouts/hotel_pager',['paging'=>$paging,'params'=>['q'=>$q],'anchor'=>'shiftRecords']); ?>
</section>
