<?php
$canCreate = HotelAuth::can('service.create', $staff);
$canHandle = HotelAuth::can('service.handle', $staff);
$canCancel = HotelAuth::can('service.cancel', $staff);
$typeLabels = HotelServiceRecord::typeLabels();
$stLabels = HotelServiceRecord::statusLabels();
?>
<div class="topbar">
  <div>
    <div class="eyebrow">Room &amp; Butler Services</div>
    <h1>客房服务工单</h1>
  </div>
  <div class="row">
    <a class="btn <?php echo $statusFilter === '' ? 'btn-dark' : 'btn-ghost'; ?> btn-sm" href="<?php echo $this->createUrl('hotelService/index'); ?>">全部</a>
    <a class="btn <?php echo $statusFilter === 'pending' ? 'btn-dark' : 'btn-ghost'; ?> btn-sm" href="<?php echo $this->createUrl('hotelService/index', array('status' => 'pending')); ?>">待处理</a>
    <a class="btn <?php echo $statusFilter === 'processing' ? 'btn-dark' : 'btn-ghost'; ?> btn-sm" href="<?php echo $this->createUrl('hotelService/index', array('status' => 'processing')); ?>">处理中</a>
    <a class="btn <?php echo $statusFilter === 'completed' ? 'btn-dark' : 'btn-ghost'; ?> btn-sm" href="<?php echo $this->createUrl('hotelService/index', array('status' => 'completed')); ?>">已完成</a>
  </div>
</div>

<div id="srvNotice"></div>

<?php if ($preferences): ?>
<div class="panel">
  <div class="phead"><h2>在住服务提示</h2></div>
  <?php foreach ($preferences as $pref): ?>
    <div class="row">
      <b><?php echo CHtml::encode($pref['room_no']); ?> 房</b>
      <?php foreach (['pillow_pref'=>'枕头','bath_pref'=>'沐浴','beverage_pref'=>'饮品','diet_pref'=>'饮食','room_pref'=>'客房'] as $key=>$label): ?>
        <?php if ($pref[$key]): ?><span class="tag"><?php echo CHtml::encode($label . '：' . $pref[$key]); ?></span><?php endif; ?>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($canCreate): ?>
<details class="panel" id="newService" <?php if (!$canHandle) echo 'open'; ?>>
  <summary>发起服务工单</summary>
  <form id="srvForm" class="form-grid">
    <div class="fgroup">
      <label>客房</label>
      <select name="room_id" required>
        <?php foreach ($rooms as $r): ?>
          <option value="<?php echo (int)$r->id; ?>"><?php echo CHtml::encode($r->room_no . ' · ' . HotelRoom::statusLabels()[$r->current_status]); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="fgroup">
      <label>关联住宿（随房号选择）</label>
      <select name="order_room_id">
        <option value="">空房 / 不关联住客</option>
        <?php foreach ($activeSegments as $seg): ?>
          <option data-room="<?php echo (int)$seg->room_id; ?>" value="<?php echo (int)$seg->id; ?>"><?php echo CHtml::encode($seg->room_no_snapshot . ' · 在住'); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="fgroup">
      <label>服务类型</label>
      <select name="service_type">
        <?php foreach ($typeLabels as $tk => $tl): ?><option value="<?php echo $tk; ?>"><?php echo CHtml::encode($tl); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="fgroup">
      <label>服务场景</label>
      <select name="service_scene">
        <option value="in_stay">住中服务（不改房态）</option>
        <option value="vacant_room">空房维护</option>
      </select>
    </div>
    <div class="fgroup"><label>计划执行时间</label><input name="scheduled_time" placeholder="如 18:00" /></div>
    <div class="fgroup"><label>优先级</label><select name="priority"><option value="normal">普通</option><option value="urgent">加急</option></select></div>
    <div class="fgroup"><label>指派给</label>
      <select name="assigned_to">
        <option value="">未指派</option>
        <?php foreach ($housekeepers as $hk): ?><option value="<?php echo (int)$hk->id; ?>"><?php echo CHtml::encode($hk->real_name); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="fgroup"><label>服务内容 / 故障描述</label><input name="description" required /></div>
    <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">提交工单</button></div>
  </form>
</details>
<?php endif; ?>

<div class="panel scroll">
  <div class="phead"><h2>工单列表</h2><small>送餐完成后，由前台核实记账。</small></div>
  <?php if (empty($records)): ?>
    <div class="empty">暂无服务工单</div>
  <?php else: ?>
    <table class="tbl">
      <thead><tr><th>工单号 / 计划时间</th><th>房号</th><th>类型 / 场景</th><th>内容</th><th>状态 / 经办</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($records as $sr): ?>
          <tr>
            <td><b><?php echo CHtml::encode($sr->service_no); ?></b><br/><span style="font-size:11px;color:var(--gold)"><?php echo CHtml::encode($sr->scheduled_time ?: '即时'); ?></span></td>
            <td><?php echo CHtml::encode($sr->room ? $sr->room->room_no : '-'); ?></td>
            <td><?php if ($sr->priority==='urgent'): ?><span class="tag tag-danger">加急</span><?php endif; ?>
              <?php echo CHtml::encode(($typeLabels[$sr->service_type] ?? $sr->service_type) . ' / ' . (['in_stay'=>'住中','checkout_cleaning'=>'离店','vacant_room'=>'空房'][$sr->service_scene] ?? '其他')); ?></td>
            <td><?php echo CHtml::encode($sr->description); ?><?php echo $sr->result_note ? ('<br/><span style="font-size:11px;color:var(--muted)">结果：' . CHtml::encode($sr->result_note) . '</span>') : ''; ?></td>
            <td><span class="tag <?php echo $sr->status === 'completed' ? 'tag-sage' : ($sr->status === 'pending' ? 'tag-gold' : ''); ?>"><?php echo CHtml::encode($stLabels[$sr->status] ?? $sr->status); ?></span></td>
            <td>
              <div class="row">
                <?php if ($canHandle && $sr->status === 'pending'): ?>
                  <button type="button" class="btn btn-ghost btn-sm js-start" data-id="<?php echo (int)$sr->id; ?>">接单</button>
                <?php endif; ?>
                <?php if ($canHandle && in_array($sr->status, array('pending', 'processing'), true)): ?>
                  <button type="button" class="btn btn-primary btn-sm js-complete" data-id="<?php echo (int)$sr->id; ?>" data-type="<?php echo CHtml::encode($sr->service_type); ?>">完成</button>
                <?php endif; ?>
                <?php if ($canCancel && in_array($sr->status, array('pending', 'processing'), true)): ?>
                  <button type="button" class="btn btn-ghost btn-sm js-cancel" data-id="<?php echo (int)$sr->id; ?>">取消</button>
                <?php endif; ?>
                <?php if ($canHandle && $sr->service_scene === 'checkout_cleaning' && $sr->service_type === 'cleaning'
                  && $sr->status !== 'cancelled' && $sr->orderRoom && $sr->orderRoom->order->status === 'checked_out'): ?>
                  <details><summary style="cursor:pointer">登记遗留物品</summary>
                    <form class="js-found fgroup">
                      <input type="hidden" name="service_id" value="<?php echo (int)$sr->id; ?>" />
                      <input name="item_name" placeholder="物品名称" maxlength="100" required />
                      <input name="storage_location" placeholder="保管位置" maxlength="100" required />
                      <button class="btn btn-primary btn-sm">确认保管并提醒</button>
                      <div role="status"></div>
                    </form>
                  </details>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<script>
document.querySelectorAll('.js-found').forEach(function(form){
  var key = HotelApp.newRequestKey('found');
  form.onsubmit = function(e){
    e.preventDefault();
    var data = Object.fromEntries(new FormData(form)); data.request_key = key;
    HotelApp.postJson('<?php echo $this->createUrl('hotelService/lostItem'); ?>', data,
      {button:form.querySelector('button'),notice:form.querySelector('[role=status]')})
      .then(function(){ form.reset(); key = HotelApp.newRequestKey('found'); }).catch(function(){});
  };
});
var srvForm = document.getElementById('srvForm');
if (srvForm) {
  var section = document.getElementById('newService');
  function openService(){ if (location.hash === '#newService') section.open = true; }
  openService(); window.addEventListener('hashchange', openService);
  var sf = srvForm.elements;
  function syncRoom(){
    var segment = Array.from(sf.order_room_id.options).find(opt => opt.dataset.room === sf.room_id.value);
    sf.order_room_id.value = segment ? segment.value : '';
    sf.service_scene.value = segment ? 'in_stay' : 'vacant_room';
    Array.from(sf.service_scene.options).forEach(opt => opt.disabled = !opt.selected);
    Array.from(sf.order_room_id.options).forEach(opt => opt.disabled = !opt.selected);
  }
  sf.room_id.onchange = syncRoom;
  syncRoom();
  srvForm.addEventListener('submit', function(e){
    e.preventDefault();
    var p = {};
    new FormData(srvForm).forEach(function(v,k){ p[k]=v; });
    HotelApp.postJson('<?php echo $this->createUrl('hotelService/create'); ?>', p, {
      button: srvForm.querySelector('button[type="submit"]'),
      notice: document.getElementById('srvNotice'),
      keyPrefix: 'srv'
    }).then(function(){ setTimeout(function(){ location.reload(); }, 500); }).catch(function(){});
  });
}
document.querySelectorAll('.js-start').forEach(function(b){
  b.addEventListener('click', function(){
    HotelApp.postJson('<?php echo $this->createUrl('hotelService/start'); ?>', {service_id: b.getAttribute('data-id')}, {button:b, notice:srvNotice})
      .then(function(){ setTimeout(function(){ location.reload(); }, 400); }).catch(function(){});
  });
});
document.querySelectorAll('.js-complete').forEach(function(b){
  b.addEventListener('click', function(){
    var note = window.prompt('请输入处理结果备注：', '已按标准完成');
    if (note === null) return;
    var needsClean = false;
    if (b.getAttribute('data-type') === 'maintenance') {
      needsClean = window.confirm('维修完成后是否需要先转入待清洁（确定=转待清洁，取消=直接核对恢复空闲）？');
    }
    HotelApp.postJson('<?php echo $this->createUrl('hotelService/complete'); ?>', {
      service_id: b.getAttribute('data-id'),
      result_note: note,
      needs_cleaning: needsClean ? 1 : 0
    }, {button:b, notice:srvNotice}).then(function(){ setTimeout(function(){ location.reload(); }, 500); }).catch(function(){});
  });
});
document.querySelectorAll('.js-cancel').forEach(function(b){
  b.addEventListener('click', function(){
    var note = window.prompt('请输入取消工单原因：', '客人取消需求');
    if (!note) return;
    HotelApp.postJson('<?php echo $this->createUrl('hotelService/cancel'); ?>', {
      service_id: b.getAttribute('data-id'),
      result_note: note
    }, {button:b, notice:srvNotice}).then(function(){ setTimeout(function(){ location.reload(); }, 500); }).catch(function(){});
  });
});
</script>
