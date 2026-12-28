<?php
$desk = HotelAuth::can('stay.write',$staff);
$showOrders = HotelAuth::can('stay.view',$staff);
$canMaintain = HotelAuth::can('room_status.maintain',$staff);
$labels = HotelRoom::PMS_LABELS;
$counts = [];
foreach ($rooms as $i=>$room) {
    $state = HotelRoom::pmsCode($room);
    $counts[$state] = ($counts[$state] ?? 0)+1;
    $rooms[$i]['state']=$state;
}
$filters = ['building'=>['楼栋',array_unique(array_column($rooms,'building'))], 'floor'=>['楼层',$floors],
    'type'=>['房型',array_unique(array_column($rooms,'type_name'))]];
if ($showOrders) { $filters['source']=['客源',['个人','团体']]; }
$filters['tag']=['标签',$showOrders ? ['维修','欠费','已查房 OK'] : ['维修','已查房 OK']];
?>
<header class="topbar"><div><div class="eyebrow">Rooms · <?= $openDate ?></div><h1>实时房态</h1></div>
<div class="row"><button type="button" class="btn btn-ghost" onclick="location.reload()">刷新房态</button>
<?php if ($desk): ?><a class="btn btn-primary" href="<?= $this->createUrl('hotelReservation/index',['status'=>'today']) ?>">今日到店 · 新建预订</a><?php endif; ?></div></header>
<div id="roomStatusNotice"></div>
<form class="panel" id="roomFilters">
  <div class="row state-pills">
  <?php foreach ([''=>'全部']+$labels as $code=>$label): ?>
    <button type="button" class="btn btn-ghost btn-sm" data-state="<?= $code ?>" aria-pressed="<?= $code===''?'true':'false' ?>"><?= $code ?: '全部' ?> · <?= $code==='' ? count($rooms) : ($counts[$code] ?? 0) ?></button>
  <?php endforeach; ?>
  <input name="keyword" type="search" aria-label="快速筛选" placeholder="房号 / 房型 / 代码">
  <button type="button" class="btn btn-ghost btn-sm" id="moreFilters">更多筛选</button>
  <button type="button" id="clearBoard" class="btn btn-ghost btn-sm">重置</button>
  <small id="roomCount" role="status"></small>
  </div>
  <dialog id="filterDialog"><h2>更多筛选</h2>
  <div class="board-filters">
  <?php foreach ($filters as $key=>[$label,$values]): ?>
    <label class="fgroup"><?= $label ?><select name="<?= $key ?>"><option value="">全部</option>
    <?php foreach ($values as $value): ?><option <?= $key==='floor' && (string)$value===$selectedFloor?'selected':'' ?>><?= CHtml::encode($value) ?></option><?php endforeach; ?>
    </select></label>
  <?php endforeach; ?>
  </div>
  <button type="button" class="btn btn-primary" id="applyFilters">查看结果</button></dialog>
</form>
<div class="board-rooms" id="boardSections" data-staff="<?= (int)$staff->id ?>-<?= CHtml::encode($staff->role) ?>">
<?php foreach ($rooms as $r):
    $short = HotelRoom::shortType($r['type_code'],$r['type_name']);
    $status = $r['state'];
    $checked = $status==='VC' && $r['care_status']==='inspected';
    $tags = $r['repair'] ? ['维修'] : [];
    if ($checked) { $tags[]='已查房 OK'; }
    if ($showOrders && $r['due']>0) { $tags[]='欠费'; }
    $source = $showOrders && $r['order_id'] ? ($r['order_type']==='group'?'团体':'个人') : '';
    $oid = (int)$r['order_id']; ?>
  <details class="room-tile" data-state="<?= CHtml::encode($status) ?>" data-type="<?= CHtml::encode($r['type_name']) ?>"
    data-keyword="<?= CHtml::encode(implode(' ',[$r['room_no'],$short,$r['type_name'],$r['type_code'],$r['building'],$status,($checked?'OK':'')])) ?>" data-building="<?= CHtml::encode($r['building']) ?>"
    data-floor="<?= CHtml::encode($r['floor'] ?: '其他') ?>" data-source="<?= $source ?>" data-tag="<?= implode(' ',$tags) ?>">
    <summary><span><b><?= CHtml::encode($r['room_no']) ?></b><strong class="room-code"><?= $status ?></strong></span>
      <span><?= CHtml::encode($short) ?><strong>¥<?= (float)$r['price'] ?></strong></span>
      <span class="room-flags">
      <?php if ($r['cleaning']==2): ?><em class="working">清扫中</em><?php endif; ?>
      <?php if ($checked): ?><em class="inspected">OK</em><?php endif; ?>
      <?php if ($r['repair'] && $status!=='OO'): ?><em>维修</em><?php endif; ?>
      <?php if (in_array('欠费',$tags,true)): ?><em>欠费</em><?php endif; ?></span>
    </summary>
    <div class="tile-info">
      <b><?= CHtml::encode($r['building'].' · '.$r['floor'].'F · '.$r['type_name']) ?></b><br><?= CHtml::encode($r['remark']) ?>
      <?php if ($r['repair']): ?><p>工程 · <?= $r['repair']==2?'处理中':'待接单' ?></p><?php endif; ?>
      <?php if ($r['cleaning']): ?><p>清扫 · <?= $r['cleaning']==2?'处理中':'待接单' ?></p><?php endif; ?>
      <?php if ($showOrders && $r['next_day']): ?><p>下次占用 <?= $r['next_day'] ?></p><?php endif; ?>
      <?php if ($showOrders && $oid): ?>
        <p><?= $source ?> · <?= CHtml::encode($r['guest']) ?> · <?= $r['planned_checkout_date'] ?> 离店</p>
        <?php if ($r['due']>0): ?><p>整单待收 ¥<?= $r['due'] ?></p><?php endif; ?>
        <a href="<?= $this->createUrl('hotelStay/index',['stay_id'=>$oid]) ?>"><?= $desk?'换房 / 续住':'查看入住' ?></a>
        <a href="<?= $this->createUrl('hotelCheckout/index',['order_id'=>$oid]) ?>"><?= $desk?'结账':'查看账单' ?></a>
      <?php elseif ($desk && $status==='VC'): ?>
        <?php if ($r['arrival']): ?>
          <a href="<?= $this->createUrl('hotelStay/checkIn',['order_id'=>$r['arrival']]) ?>">办理预分房入住</a>
        <?php else: foreach ($arrivals as $a): if ($a['room_type_id']!=$r['room_type_id']) continue; ?>
          <a href="<?= $this->createUrl('hotelStay/checkIn',['order_id'=>$a['id'],'room'=>$r['id']]) ?>">入住 · <?= CHtml::encode($a['contact_name']) ?></a>
        <?php endforeach; ?><a href="<?= $this->createUrl('hotelReservation/index',['room'=>$r['id'],'type'=>$r['room_type_id']]) ?>">预订此房</a><?php endif; ?>
      <?php endif; ?>
      <?php if ($canMaintain && $status==='VC' && !$checked): ?>
        <button type="button" class="btn btn-ghost btn-sm" data-inspect="<?= (int)$r['id'] ?>">确认查房通过</button>
      <?php endif; ?>
      <?php if ($canMaintain && in_array($status,['VC','VD'],true)): ?>
        <button class="btn btn-ghost btn-sm" data-maint="<?= (int)$r['id'] ?>">报修停用</button>
      <?php endif; ?>
      <?php if ($canMaintain && $status!=='OS' && !$r['cleaning']): ?>
        <a href="<?= CHtml::encode($this->createUrl('hotelService/index',['room_id'=>$r['id']]).'#newService') ?>">登记清扫</a>
      <?php endif; ?>
      <?php if (HotelAuth::can('service.view',$staff) && ($r['cleaning'] || $r['repair'])): ?>
        <a href="<?= CHtml::encode($this->createUrl('hotelService/index',['room_id'=>$r['id']]).'#serviceList') ?>"><?= $canMaintain?'处理工单':'查看工单' ?></a>
      <?php endif; ?>
    </div>
  </details>
<?php endforeach; ?>
</div>
<script>
(() => {
  const form=document.querySelector('#roomFilters'), buttons=form.querySelectorAll('[data-state]');
  let state='';
  const dialog=document.querySelector('#filterDialog');
  document.querySelector('#moreFilters').onclick=()=>dialog.showModal();
  document.querySelector('#applyFilters').onclick=()=>dialog.close();
  function refresh(){
    const terms=Array.from(new FormData(form));
    let count=0;
    buttons.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.state===state)));
    document.querySelectorAll('.room-tile').forEach(tile=>{
      tile.hidden=Boolean(state && tile.dataset.state!==state) || terms.some(([k,v])=>v &&
        (k==='keyword'||k==='tag' ? !tile.dataset[k].toUpperCase().includes(v.trim().toUpperCase()) : tile.dataset[k]!==v));
      if(!tile.hidden) count++;
    });
    const n=terms.filter(([k,v])=>k!=='keyword' && v).length;
    document.querySelector('#moreFilters').textContent='更多筛选'+(n?' · '+n:'');
    document.querySelector('#roomCount').textContent=count ? '符合条件 '+count+' 间' : '没有匹配的房间';
  }
  buttons.forEach(b=>b.onclick=()=>{state=b.dataset.state;refresh();});
  form.oninput=refresh; form.onsubmit=e=>e.preventDefault();
  document.querySelector('#clearBoard').onclick=()=>{form.querySelectorAll('input,select').forEach(i=>i.value='');state='';refresh();};
  refresh();
  // 切回工作台时自动同步房态，仅替换看板，保留当前筛选。
  document.addEventListener('visibilitychange',async()=>{
    if(document.hidden) return;
    try {
      const response=await fetch(location.href,{cache:'no-store'});
      if(!response.ok || response.redirected) return;
      const page=new DOMParser().parseFromString(await response.text(),'text/html');
      const fresh=page.querySelector('#boardSections');
      if(!fresh || fresh.dataset.staff!==document.querySelector('#boardSections').dataset.staff) {location.reload();return;}
      document.querySelector('#boardSections').replaceWith(fresh);
      const updated=page.querySelectorAll('.state-pills button');
      buttons.forEach((b,i)=>b.textContent=updated[i].textContent);
      refresh();
    } catch (_) { document.querySelector('#roomStatusNotice').textContent='房态同步失败，请刷新重试。'; }
  });
  document.addEventListener('click',e=>{
    const inspect=e.target.closest('[data-inspect]');
    if(inspect){
      HotelApp.postJson('<?= $this->createUrl('hotelRoomStatus/inspectRoom') ?>',{room_id:inspect.dataset.inspect},
        {button:inspect,notice:document.getElementById('roomStatusNotice')}).then(()=>location.reload()).catch(()=>{});
      return;
    }
    const button=e.target.closest('[data-maint]'); if(!button) return;
    const description=prompt('停用维修原因'); if(!description?.trim()) return;
    HotelApp.postJson('<?= $this->createUrl('hotelRoomStatus/setMaintenance') ?>',{room_id:button.dataset.maint,description},
      {button,notice:document.getElementById('roomStatusNotice'),keyPrefix:'maint'}).then(()=>location.reload()).catch(()=>{});
  });
})();
</script>
