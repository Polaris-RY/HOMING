<div class="topbar">
  <div>
    <div class="eyebrow">Room Status · <?php echo CHtml::encode($openDate); ?></div>
    <h1>实时房态总览</h1>
  </div>
  <div class="row">
    <a href="<?php echo $this->createUrl('hotelRoomStatus/index'); ?>" class="btn <?php echo $selectedFloor === '' ? 'btn-dark' : 'btn-ghost'; ?> btn-sm">全部楼层</a>
    <?php foreach ($floors as $fl): ?>
      <a href="<?php echo $this->createUrl('hotelRoomStatus/index', array('floor' => $fl)); ?>" class="btn <?php echo $selectedFloor === (string)$fl ? 'btn-dark' : 'btn-ghost'; ?> btn-sm"><?php echo CHtml::encode($fl); ?> 层</a>
    <?php endforeach; ?>
  </div>
</div>

<div id="roomStatusNotice"></div>

<div class="panel">
  <div class="phead">
    <h2>房间一览</h2>
    <div class="legend">
      <span><i class="dot s-occ"></i>在住</span>
      <span><i class="dot s-vac"></i>空净</span>
      <span><i class="dot s-arr"></i>空净且今日预抵</span>
      <span><i class="dot s-dirty"></i>待清洁</span>
      <span><i class="dot s-ooo"></i>维修</span>
    </div>
  </div>
  <div class="row" id="roomFilters" style="margin-bottom:16px">
    <?php foreach ([''=>'全部房态'] + HotelRoom::statusLabels() + ['disabled'=>'停用'] as $value=>$label): ?>
      <button class="btn btn-ghost btn-sm" type="button" data-state="<?php echo $value; ?>" aria-pressed="<?php echo $value === '' ? 'true':'false'; ?>"><?php echo CHtml::encode($label); ?></button>
    <?php endforeach; ?>
    <label class="fgroup"><input id="roomSearch" type="search" aria-label="搜索房号或房型" placeholder="房号 / 房型 / 房名" /></label>
    <span id="roomCount" role="status"></span>
  </div>
  <div class="rooms" id="roomGrid">
    <?php
    $clsMap = array('occupied' => 'occ', 'vacant' => 'vac', 'cleaning' => 'dirty', 'maintenance' => 'ooo');
    $lblMap = HotelRoom::statusLabels();
    foreach ($rooms as $r):
      $fl = $r['floor'] ?: '其他';
      if ($selectedFloor !== '' && $selectedFloor !== (string)$fl) {
          continue;
      }
      $st = $r['current_status'];
      $cls = isset($clsMap[$st]) ? $clsMap[$st] : 'vac';
      $arrMark = ($st === 'vacant' && !empty($r['arriving_today_guest']));
      if ($arrMark) {
          $cls .= ' arr';
      }
      if ((int)$r['is_enabled'] !== 1) {
          $cls .= ' disabled-room';
      }
    ?>
      <div class="room <?php echo $cls; ?>" data-state="<?php echo (int)$r['is_enabled'] ? CHtml::encode($st) : 'disabled'; ?>">
        <div style="font-size:11px;opacity:.85"><?php echo (int)$r['is_enabled'] === 1 ? ($staff->role === 'housekeeping' ? CHtml::encode($r['floor']) . ' 层' : '¥' . CHtml::encode($r['base_price'])) : '已停用'; ?></div>
        <div class="no"><?php echo CHtml::encode($r['room_no']); ?></div>
        <div class="ty"><?php echo CHtml::encode($r['type_name']); ?></div>
        <?php if ($r['remark']): ?><div class="gs"><?php echo CHtml::encode($r['remark']); ?></div><?php endif; ?>
        <div class="gs">
          <?php if ($st === 'occupied'): ?>
            在住<?php if (HotelAuth::can('stay.view', $staff)) echo ' · ' . CHtml::encode($r['active_guest']); ?>
          <?php elseif ($arrMark): ?>
            今日预抵<?php if (HotelAuth::can('stay.view', $staff)) echo ' · ' . CHtml::encode($r['arriving_today_guest']); ?>
          <?php else: ?>
            <?php echo CHtml::encode($lblMap[$st] ?? $st); ?>
          <?php endif; ?>
        </div>
        <?php if ($st === 'occupied' && $r['active_order_id'] && HotelAuth::can('stay.write', $staff)): ?>
          <div><a class="btn btn-ghost btn-sm" href="<?php echo $this->createUrl('hotelBilling/index',['order_id'=>$r['active_order_id']]); ?>">记账</a>
          <a class="btn btn-ghost btn-sm" href="<?php echo $this->createUrl('hotelCheckout/index',['order_id'=>$r['active_order_id']]); ?>">退房</a></div>
        <?php endif; ?>
        <?php if (HotelAuth::can('room_status.maintain', $staff) && (int)$r['is_enabled'] === 1 && in_array($st, array('vacant', 'cleaning'), true)): ?>
          <button class="btn btn-ghost btn-sm js-maint-btn" data-room-id="<?php echo (int)$r['id']; ?>" data-room-no="<?php echo CHtml::encode($r['room_no']); ?>" style="margin-top:6px;font-size:11px;padding:3px 8px">报修</button>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<script>
(function(){
  const search = document.getElementById('roomSearch');
  const filters = document.querySelectorAll('#roomFilters [data-state]');
  let state = '';
  function filter(){
    let count = 0;
    document.querySelectorAll('#roomGrid .room').forEach(function(room){
      room.hidden = (state && room.dataset.state !== state) || !room.textContent.includes(search.value.trim());
      if (!room.hidden) count++;
    });
    document.getElementById('roomCount').textContent = count ? count + ' 间' : '未找到匹配客房';
  }
  filters.forEach(btn => btn.onclick = function(){
    state = btn.dataset.state;
    filters.forEach(item => item.setAttribute('aria-pressed', item === btn));
    filter();
  });
  search.oninput = filter;
  filter();
})();
document.querySelectorAll('.js-maint-btn').forEach(function(btn){
  btn.addEventListener('click', function(){
    var roomNo = btn.getAttribute('data-room-no');
    var desc = window.prompt('请输入房间 ' + roomNo + ' 的维修故障描述：', '设施检修');
    if (!desc) return;
    HotelApp.postJson('<?php echo $this->createUrl('hotelRoomStatus/setMaintenance'); ?>', {
      room_id: btn.getAttribute('data-room-id'),
      description: desc
    }, {
      button: btn,
      notice: document.getElementById('roomStatusNotice'),
      keyPrefix: 'maint'
    }).then(function(){ location.reload(); }).catch(function(){});
  });
});
</script>
