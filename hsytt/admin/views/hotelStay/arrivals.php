<header class="topbar"><h1>办理入住</h1>
<form class="row" method="get"><input type="hidden" name="r" value="hotelStay/index">
  <input name="q" type="search" maxlength="100" aria-label="查询待入住" placeholder="姓名 / 电话 / 房号 / 订单号" value="<?= CHtml::encode($q) ?>"><button class="btn btn-dark">查询</button>
  <a class="btn btn-ghost" href="<?= CHtml::encode($this->createUrl('hotelStay/history',['q'=>$q])) ?>">含已入住与已结账记录 ↗</a>
</form></header>
<section class="panel scroll"><div class="phead"><h2>待入住预订</h2><?= $day ?></div>
<table class="tbl"><thead><tr><th>抵店</th><th>联系人</th><th>预订房型</th><th>离店</th><th>操作</th></tr></thead><tbody>
<?php foreach($orders as $order): $arrival=$order->planned_checkin_date; ?>
<tr><td><?= CHtml::encode($arrival.' '.$order->expected_arrival_time) ?><br><?= CHtml::encode($order->order_no) ?></td><td><?= CHtml::encode($order->contact_name.' · '.$order->contact_phone) ?></td>
<td><?= CHtml::encode(implode('、',array_map(fn($s)=>$s->room_type_name_snapshot,$order->segments))) ?></td><td><?= $order->planned_checkout_date ?></td>
<td><?php if ($arrival===$day): ?><a class="btn btn-primary btn-sm" href="<?= $this->createUrl('hotelStay/checkIn',['order_id'=>$order->id]) ?>">办理入住</a>
<?php else: ?><a class="trace-link" href="<?= $this->createUrl('hotelReservation/index',['q'=>$order->order_no]) ?>"><?= $arrival<$day?'逾期 · 核实预订':'未到入住日' ?></a><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table><?php if(!$orders): ?><p class="empty">没有待入住预订</p><?php endif; ?></section>
