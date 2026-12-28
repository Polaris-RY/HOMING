<header class="topbar">
  <div><div class="eyebrow">预订 · 入住 · 离店</div><h1>订单与账单查询</h1></div>
  <?php if ($type): ?>
    <a class="btn btn-ghost" href="<?= CHtml::encode($this->createUrl('hotelReport/index',array_intersect_key($filters,array_flip(['start_date','end_date','basis'])))) ?>#ranking">返回房型排行</a>
  <?php endif; ?>
</header>
<section class="panel">
  <?php if ($type): ?><h2><?= CHtml::encode($type->type_name) ?> · 有效预订</h2><?php endif; ?>
  <form method="get" class="list-search" role="search">
    <input type="hidden" name="r" value="hotelStay/history">
    <?php if ($type): ?><input type="hidden" name="type_id" value="<?= (int)$type->id ?>"><?php endif; ?>
    <input type="search" name="q" maxlength="100" aria-label="订单和账单关键词" placeholder="姓名 / 电话 / 房号 / 订单号 / 账单号" value="<?= CHtml::encode($filters['q']) ?>">
    <select name="status" aria-label="订单状态">
      <?php foreach ($statuses as $value=>$label): if ($type && $value==='cancelled') continue; ?>
        <option value="<?= $value ?>" <?= $filters['status']===$value?'selected':'' ?>><?= $label ?></option>
      <?php endforeach; ?>
    </select>
    <select name="basis" aria-label="日期类型">
      <?php foreach ($bases as $value=>$label): ?>
        <option value="<?= $value ?>" <?= $filters['basis']===$value?'selected':'' ?>><?= $label ?></option>
      <?php endforeach; ?>
    </select>
    <input type="date" name="start_date" aria-label="开始日期" value="<?= $filters['start_date'] ?>">
    <input type="date" name="end_date" aria-label="结束日期" value="<?= $filters['end_date'] ?>">
    <button class="btn btn-primary">搜索</button>
    <a class="btn btn-ghost" href="<?= $this->createUrl('hotelStay/history') ?>">重置</a>
  </form>
  <p class="list-hint">也可查团队、房型、会员号、费用号、收退款流水号或外部凭证号。日期留空可查全部历史。</p>
  <?php if (!$history): ?><p class="empty">没有符合条件的订单，请调整关键词或日期范围。</p>
  <?php else: ?>
    <div class="scroll"><table class="tbl history-table">
      <thead><tr><th>订单 / 状态</th><th>预订联系人</th><th>房间与实际住客</th><th>入住与离店</th><th>账单与收款</th><th>查看</th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): $billing=$this->createUrl('hotelBilling/index',['order_id'=>$h['order_id']]); ?>
        <tr>
          <td data-label="订单"><a class="trace-link" href="<?= $billing ?>"><?= CHtml::encode($h['order_no']) ?></a><br>
            <span class="tag tag-sage"><?= CHtml::encode($statuses[$h['order_status']] ?? $h['order_status']) ?></span>
            <small>下单 <?= CHtml::encode($h['created_at']) ?></small>
            <?php if ($h['cancelled_at']): ?><small>取消 <?= $h['cancelled_at'] ?></small><?php endif; ?>
          </td>
          <td data-label="联系人"><?= CHtml::encode($h['contact_name']) ?><small><?= CHtml::encode(HotelCrypto::maskPhone($h['contact_phone'])) ?></small>
            <?php if ($h['order_type']==='group'): ?><small><?= CHtml::encode($h['group_name']) ?></small><?php endif; ?>
          </td>
          <td data-label="客房与住客"><?= CHtml::encode($h['rooms_trace']) ?><small><?= CHtml::encode($h['guests_masked'] ?: '尚无入住登记') ?></small></td>
          <td data-label="入离记录">计划 <?= $h['planned_checkin_date'].' 至 '.$h['planned_checkout_date'] ?>
            <?php if ($h['actual_checkin_at']): ?><small>入住 <?= $h['actual_checkin_at'] ?></small><?php endif; ?>
            <?php if ($h['actual_checkout_at']): ?><small>离店 <?= $h['actual_checkout_at'] ?></small><?php endif; ?>
          </td>
          <td data-label="账单"><?= $h['settled_at']?'结账应收':'已入账' ?> ¥<?= $h['total_receivable'] ?>
            <?php if ($h['settled_at']): ?><small><?= CHtml::encode($h['bill_no']) ?></small><small>净收 ¥<?= $h['net_received_total'] ?> · <?= $h['settled_at'] ?></small><?php endif; ?>
          </td>
          <td><div class="row">
            <a class="btn btn-ghost btn-sm" href="<?= $billing ?>">整单账务</a>
            <?php if ($h['order_status']==='checked_in'): ?><a class="trace-link" href="<?= $this->createUrl('hotelCheckout/index',['order_id'=>$h['order_id']]) ?>">结账预览</a><?php endif; ?>
            <?php if ($h['settled_at']): ?><a class="trace-link" href="<?= $this->createUrl('hotelCheckout/print',['order_id'=>$h['order_id']]) ?>">最终账单</a><?php endif; ?>
            <?php if ($h['order_status']==='checked_in'): ?><a class="trace-link" href="<?= $this->createUrl('hotelStay/index',['stay_id'=>$h['order_id']]) ?>">查看在住</a><?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
  <?php $this->renderPartial('//layouts/hotel_pager',['route'=>'hotelStay/history','paging'=>$paging,'params'=>$filters]); ?>
</section>
