<?php
$canCreate = HotelAuth::can('service.create', $staff);
$canHandle = HotelAuth::can('service.handle', $staff);
$canCancel = HotelAuth::can('service.cancel', $staff);
$typeLabels = HotelServiceRecord::typeLabels();
$stLabels = HotelServiceRecord::statusLabels();
?>
<div class="topbar">
  <div>
    <div class="eyebrow">Room Services</div>
    <h1>客房服务工单</h1>
  </div>
  <div class="row">
    <?php foreach ([''=>'全部'] + $stLabels as $status=>$label): ?>
      <a class="btn <?= $statusFilter===$status?'btn-dark':'btn-ghost' ?> btn-sm" href="<?= CHtml::encode($this->createUrl('hotelService/index',['room_id'=>$selectedRoom->id ?? 0,'status'=>$status,'q'=>$q])) ?>#serviceList"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div id="srvNotice"></div>
<?php $serviceFilters=['room_id'=>$selectedRoom->id ?? 0,'status'=>$statusFilter];
$this->renderPartial('//layouts/hotel_search',['keyword'=>$q,'hint'=>'工单号 / 房号 / 类型 / 内容 / 经办人 / 日期','params'=>$serviceFilters,'anchor'=>'serviceList']); ?>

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
          <option value="<?= (int)$r->id ?>" <?= $selectedRoom && $selectedRoom->id==$r->id?'selected':'' ?>><?= CHtml::encode($r->room_no.' · '.$r->pmsLabel) ?></option>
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
        <option value="in_stay">住中服务（保留在住）</option>
        <option value="vacant_room">空房维护</option>
      </select>
    </div>
    <div class="fgroup"><label>计划执行时间</label><input name="scheduled_time" placeholder="如 18:00" /></div>
    <div class="fgroup"><label>优先级</label><select name="priority"><option value="normal">普通</option><option value="urgent">加急</option></select></div>
    <div class="fgroup"><label>服务内容 / 故障描述</label><input name="description" required /></div>
    <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">提交工单</button></div>
  </form>
</details>
<?php endif; ?>

<div class="panel" id="serviceList">
  <div class="phead"><h2>工单列表<?= $selectedRoom ? CHtml::encode(' · '.$selectedRoom->room_no.' · '.$selectedRoom->pmsLabel) : '' ?></h2>
    <?php if ($selectedRoom): ?><a class="trace-link" href="<?= $this->createUrl('hotelService/index') ?>">显示全部房间</a><?php endif; ?>
  </div>
  <?php if (empty($records)): ?>
    <div class="empty">暂无服务工单</div>
  <?php else: ?>
    <div class="scroll"><table class="tbl">
      <thead><tr><th>工单号 / 计划时间</th><th>房号</th><th>类型 / 场景</th><th>内容</th><th>状态 / 经办</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($records as $sr): ?>
          <tr>
            <td><b><?php echo CHtml::encode($sr->service_no); ?></b><br/><span style="font-size:11px;color:var(--gold)"><?php echo CHtml::encode($sr->scheduled_time ?: '即时'); ?></span></td>
            <td><?php echo CHtml::encode($sr->room ? $sr->room->room_no : '-'); ?></td>
            <td><?php if ($sr->priority==='urgent'): ?><span class="tag tag-danger">加急</span><?php endif; ?>
              <?php echo CHtml::encode(($typeLabels[$sr->service_type] ?? $sr->service_type) . ' / ' . (['in_stay'=>'住中','checkout_cleaning'=>'离店','vacant_room'=>'空房'][$sr->service_scene] ?? '其他')); ?></td>
            <td><?php if ($sr->complaint_type): ?><span class="tag tag-gold"><?= CHtml::encode(['maintenance'=>'维修','cleaning'=>'清扫','other'=>'其他'][$sr->complaint_type] ?? $sr->complaint_type) ?></span><?php endif; ?>
              <?php if ($sr->problem_location): ?><b><?= CHtml::encode($sr->problem_location) ?></b><br><?php endif; ?>
              <?php echo CHtml::encode($sr->description); ?><?php if ($sr->photo_path): ?><br><a class="trace-link" target="_blank" href="<?= CHtml::encode(Yii::app()->request->baseUrl.$sr->photo_path) ?>">查看客户图片 ↗</a><?php endif; ?>
              <?php echo $sr->result_note ? ('<br/><span style="font-size:11px;color:var(--muted)">结果：' . CHtml::encode($sr->result_note) . '</span>') : ''; ?></td>
            <td><span class="tag"><?= CHtml::encode($stLabels[$sr->status] ?? $sr->status) ?></span> <?= CHtml::encode($sr->handler->real_name ?? '') ?>
              <details><summary>处理时间</summary>提交 <?= CHtml::encode($sr->created_at) ?><br>接单 <?= CHtml::encode($sr->started_at ?: '—') ?><br>结束 <?= CHtml::encode($sr->completed_at ?: $sr->cancelled_at ?: '—') ?></details></td>
            <td>
              <div class="row">
                <?php if ($canHandle && $sr->status === 'pending'): ?>
                  <button type="button" class="btn btn-ghost btn-sm js-start" data-id="<?php echo (int)$sr->id; ?>">接单</button>
                <?php endif; ?>
                <?php if ($canHandle && in_array($sr->status, array('pending', 'processing'), true)): ?>
                  <button type="button" class="btn btn-primary btn-sm js-complete" data-id="<?php echo (int)$sr->id; ?>" data-type="<?php echo CHtml::encode($sr->service_type); ?>">完成</button>
                <?php endif; ?>
                <?php if ($canCancel && $sr->service_scene!=='checkout_cleaning' && in_array($sr->status, array('pending', 'processing'), true)): ?>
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
    </table></div>
  <?php endif; ?>
  <?php $this->renderPartial('//layouts/hotel_pager',['paging'=>$paging,'params'=>$serviceFilters+['q'=>$q],'anchor'=>'serviceList']); ?>
</div>

<script>
document.querySelectorAll('.js-found').forEach(form => {
  HotelApp.bindJsonForm(form, '<?= $this->createUrl('hotelService/lostItem') ?>', {
    notice: form.querySelector('[role=status]'), keyPrefix: 'found', onSuccess: () => form.reset()
  });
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
  HotelApp.bindJsonForm(srvForm, '<?= $this->createUrl('hotelService/create') ?>', {
    notice: document.getElementById('srvNotice'), keyPrefix: 'srv'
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
    var amount = b.dataset.type==='meal' ? window.prompt('确认本次送餐收费金额（免费填 0，完成后自动记入房账）') : '0';
    if (amount===null || amount.trim()==='') return;
    if (b.getAttribute('data-type') === 'maintenance') {
      needsClean = window.confirm('维修后是否需要清扫？确定会安排清扫，取消则保留原清洁状态。');
    }
    HotelApp.postJson('<?php echo $this->createUrl('hotelService/complete'); ?>', {
      service_id: b.getAttribute('data-id'),
      result_note: note,
      amount: amount.trim(),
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
