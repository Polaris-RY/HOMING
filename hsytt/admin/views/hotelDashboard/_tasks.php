<section class="panel task-panel">
  <div class="phead"><h2><?= $heading ?? '前台今日待办' ?></h2><span class="tag tag-sage"><?php echo CHtml::encode($today); ?></span></div>
  <div id="taskNotice" role="status"></div>
  <?php if (!array_filter($tasks)): ?><div class="empty">今日暂无待办</div><?php endif; ?>
  <?php foreach ($tasks['orders'] as $row):
      $arrival = $row['status'] === 'reserved';
      $late = $row['due_date'] < $today;
      $route = $arrival ? ($late ? 'hotelReservation/index' : 'hotelStay/checkIn') : 'hotelCheckout/index';
      $params = $arrival && $late ? ['q'=>$row['order_no']] : ['order_id'=>$row['id']]; ?>
    <div class="li">
      <span class="tag <?php echo $late ? 'tag-danger' : 'tag-sage'; ?>"><?php echo $arrival ? ($late ? '逾期未到' : '待入住') : ($late ? '超期未退' : '待退房'); ?></span>
      <div class="meta"><?php echo CHtml::encode($row['contact_name'] . ' · ' . $row['order_no']); ?>
        <span><?php echo CHtml::encode($row['due_date'] . ($arrival ? ' ' . $row['expected_arrival_time'] : '')); ?></span>
      </div>
      <a class="btn btn-ghost btn-sm" href="<?php echo CHtml::encode($this->createUrl($route, $params)); ?>"><?php echo $arrival ? ($late ? '核对预订' : '办理入住') : '查看结账'; ?></a>
    </div>
  <?php endforeach; ?>
  <?php foreach ($tasks['birthdays'] as $row): ?>
    <div class="li">
      <span class="tag tag-gold">生日礼遇</span>
      <div class="meta"><?php echo CHtml::encode($row['room_no_snapshot'] . ' · ' . $row['name']); ?>
        <span><?php echo $row['date'] === $today ? '今天生日' : CHtml::encode($row['date'] . ' 生日'); ?> · 请先确认宾客意愿</span>
      </div>
      <?php if ($row['status']): ?>
        <span class="tag tag-sage">礼遇已安排</span>
      <?php elseif (!HotelAuth::can('profile.write')): ?><span>营销部跟进</span>
      <?php else: ?>
        <button class="btn btn-primary btn-sm js-celebrate" data-key="<?php echo CHtml::encode($row['key']); ?>">安排生日贺卡</button>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php foreach ($tasks['lost'] as $item): ?>
    <div class="li">
      <span class="tag tag-gold">遗留物品</span>
      <div class="meta"><?php echo CHtml::encode($item['room_no_snapshot'] . ' 房 · ' . $item['item_name'] . ' · 存放在 ' . $item['storage_location']); ?>
        <span><?php echo CHtml::encode($item['found_at'] . ' · ' . $item['order_no'] . ' · ' . $item['contact_name'] . ' ' . $item['contact_phone']); ?></span>
        <span><?php echo $item['customer_account_id'] ? '已发站内提醒' : '线下预订，请电话联系'; ?></span>
      </div>
      <button class="btn btn-ghost btn-sm js-lost" data-id="<?php echo (int)$item['id']; ?>" data-action="<?php echo $item['contacted_at'] ? 'return' : 'contact'; ?>"><?php echo $item['contacted_at'] ? '核实归还' : '已联系客人'; ?></button>
    </div>
  <?php endforeach; ?>
</section>
<script>
document.querySelectorAll('.js-lost').forEach(function(btn){
  btn.onclick = function(){
    if (btn.dataset.action === 'return' && !confirm('已核实物品特征和领取人，并实际归还？')) return;
    HotelApp.postJson('<?php echo $this->createUrl('hotelDashboard/lostItem'); ?>', {id:btn.dataset.id,action:btn.dataset.action},
      {button:btn,notice:document.getElementById('taskNotice')}).then(function(){ location.reload(); }).catch(function(){});
  };
});
document.querySelectorAll('.js-celebrate').forEach(function(btn){
  btn.onclick = function(){
    HotelApp.postJson('<?php echo $this->createUrl('hotelDashboard/celebrate'); ?>', {key:btn.dataset.key},
      {button:btn,notice:document.getElementById('taskNotice')}).then(function(){ location.reload(); }).catch(function(){});
  };
});
</script>
