<?php
$canWrite = HotelAuth::can('stay.write', $staff);
$statusLabels = HotelOrder::statusLabels();
?>
<div class="topbar">
  <div>
    <div class="eyebrow">Stay &amp; History · <?php echo CHtml::encode($openDate); ?></div>
    <h1><?= $canWrite?'换房与续住':'住客查询' ?></h1>
  </div>
  <a class="btn btn-ghost" href="<?= CHtml::encode($this->createUrl('hotelStay/history',['q'=>$q])) ?>">查全部历史与账单 ↗</a>
</div>
<?php if (!$canWrite) $this->renderPartial('//layouts/hotel_search',['keyword'=>$q,'hint'=>'订单号 / 住客 / 电话 / 房号 / 团队']); ?>

<div id="stayNotice"></div>

<div class="panel scroll">
  <div class="phead"><h2><?= $canWrite?'当前订单':'待入住与在住订单' ?></h2></div>
  <?php if (empty($activeOrders)): ?>
    <div class="empty">当前暂无待入住或在住订单</div>
  <?php else: ?>
    <table class="tbl">
      <thead><tr><th>订单号</th><th>联系人</th><th>计划入离</th><th>有效房间分段与住客</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($activeOrders as $o): ?>
          <tr class="stay-target" id="stay-<?= (int)$o->id ?>">
            <td><b><?php echo CHtml::encode($o->order_no); ?></b></td>
            <td><?php echo CHtml::encode($o->contact_name . ' (' . $o->contact_phone . ')'); ?></td>
            <td><?php echo CHtml::encode($o->planned_checkin_date . ' — ' . $o->planned_checkout_date); ?></td>
            <td>
              <?php foreach ($o->segments as $seg): if ($seg->status === 'cancelled') continue; ?>
                <div style="margin-bottom:4px;font-size:12px">
                  <b><?php echo CHtml::encode(($seg->room_no_snapshot ?: '待分房') . ' · ' . $seg->room_type_name_snapshot); ?></b> [<?php echo CHtml::encode($seg->status); ?>]
                  <?php echo CHtml::encode($seg->planned_start_date . ' ~ ' . $seg->planned_end_date . ' ¥' . $seg->nightly_rate); ?>
                  <?php foreach ($seg->guests as $g): ?>
                    · <?php echo CHtml::encode($g->name . '(' . $g->document_no_masked . ')'); ?>
                    <?php if (HotelAuth::can('guest.decrypt_doc', $staff)): ?>
                      <button type="button" class="btn btn-ghost btn-sm js-decrypt" data-gid="<?php echo (int)$g->id; ?>" style="padding:1px 6px;font-size:11px">查看证件</button>
                    <?php endif; ?>
                  <?php endforeach; ?>
                  <?php if ($canWrite && $seg->status === 'active'): ?>
                    <button type="button" class="btn btn-ghost btn-sm js-open-chg" data-oid="<?php echo (int)$o->id; ?>" data-sid="<?php echo (int)$seg->id; ?>" data-rno="<?php echo CHtml::encode($seg->room_no_snapshot); ?>" style="padding:2px 8px;font-size:11px">换房</button>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </td>
            <td><span class="tag <?php echo $o->status === 'checked_in' ? 'tag-dark' : 'tag-gold'; ?>"><?php echo CHtml::encode($statusLabels[$o->status] ?? $o->status); ?></span></td>
            <td>
              <div class="row">
                <a class="trace-link" href="<?= $this->createUrl('hotelBilling/index',['order_id'=>$o->id]) ?>">整单账务</a>
                <?php if ($canWrite && $o->status === 'reserved'): ?>
                  <a class="btn btn-primary btn-sm" href="<?php echo $this->createUrl('hotelStay/checkIn', array('order_id' => $o->id)); ?>">办理入住</a>
                <?php elseif ($canWrite && $o->status === 'checked_in'): ?>
                  <button type="button" class="btn btn-ghost btn-sm js-extend" data-oid="<?php echo (int)$o->id; ?>" data-out="<?php echo CHtml::encode($o->planned_checkout_date); ?>">续住</button>
                  <a class="btn btn-dark btn-sm" href="<?php echo $this->createUrl('hotelCheckout/index', array('order_id' => $o->id)); ?>">去退房</a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php if ($canWrite): ?>
<div class="panel" id="changeRoomPanel" style="display:none">
  <div class="phead"><h2>换房办理（原房转待清扫，新房当日计费）</h2></div>
  <form id="chgForm" class="form-grid">
    <input type="hidden" name="order_id" id="chg_oid" />
    <input type="hidden" name="from_segment_id" id="chg_sid" />
    <div class="fgroup"><label>原房间</label><input id="chg_from_no" readonly /></div>
      <div class="fgroup"><label>目标空净房 · 确认时复核住期</label><select name="to_room_id" id="chg_to_rid" required><option value="">选择房号</option>
      <?php foreach(HotelRoom::model()->with('roomType')->findAll(['condition'=>"t.is_enabled=1 AND t.current_status='vacant' AND t.care_status<>'dirty'",'order'=>'t.room_no']) as $room): ?>
        <option value="<?= $room->id ?>"><?= CHtml::encode($room->building.' '.$room->room_no.' · '.$room->roomType->type_name.' ¥'.$room->roomType->base_price) ?></option>
      <?php endforeach; ?></select></div>
    <div class="fgroup"><label>生效营业日</label><input type="date" name="effective_date" id="chg_eff" value="<?php echo CHtml::encode($openDate); ?>" required /></div>
    <div class="fgroup"><label>换房原因</label><input name="change_reason" id="chg_reason" value="客人申请换房" required /></div>
    <div class="fgroup" style="justify-content:flex-end">
      <div class="row">
        <button type="button" id="btnPrevChg" class="btn btn-ghost">预览差额</button>
        <button type="submit" class="btn btn-primary">确认换房</button>
      </div>
    </div>
  </form>
  <div id="chgPreviewBox" style="margin-top:10px;font-size:13px;color:var(--muted)"></div>
</div>
<?php endif; ?>

<script>
document.querySelectorAll('.js-decrypt').forEach(function(btn){
  btn.addEventListener('click', function(){
    HotelApp.postJson('<?php echo $this->createUrl('hotelStay/decryptDocument'); ?>', {
      guest_id: btn.getAttribute('data-gid')
    }, { button: btn, notice: document.getElementById('stayNotice') })
    .then(function(res){ alert('证件原文：' + res.data.document_no); }).catch(function(){});
  });
});

document.querySelectorAll('.js-open-chg').forEach(function(btn){
  btn.addEventListener('click', function(){
    document.getElementById('changeRoomPanel').style.display = 'block';
    document.getElementById('changeRoomPanel').scrollIntoView({block:'center'});
    document.getElementById('chg_oid').value = btn.getAttribute('data-oid');
    document.getElementById('chg_sid').value = btn.getAttribute('data-sid');
    document.getElementById('chg_from_no').value = btn.getAttribute('data-rno');
  });
});

var btnPrev = document.getElementById('btnPrevChg');
if (btnPrev) {
  btnPrev.addEventListener('click', function(){
    var url = '<?php echo $this->createUrl('hotelStay/previewChangeRoom'); ?>' +
      '&order_id=' + encodeURIComponent(chg_oid.value) +
      '&from_segment_id=' + encodeURIComponent(chg_sid.value) +
      '&to_room_id=' + encodeURIComponent(chg_to_rid.value) +
      '&effective_date=' + encodeURIComponent(chg_eff.value);
    fetch(url, {headers:{'Accept':'application/json'}}).then(function(r){return r.json();}).then(function(res){
      if (!res.success) { HotelApp.showNotice(stayNotice, false, res.message); return; }
      var d = res.data;
      chgPreviewBox.textContent = '剩余 ' + d.remaining_nights + ' 晚：原房 ' + d.old_room_no + ' 应收 ¥' + d.old_remaining_receivable +
        ' → 新房 ' + d.new_room_no + ' 应收 ¥' + d.new_remaining_receivable + '（差额：¥' + d.difference + '）';
    });
  });
}

HotelApp.bindJsonForm(document.getElementById('chgForm'), '<?= $this->createUrl('hotelStay/changeRoom') ?>', {
  notice: document.getElementById('stayNotice'), delay: 600
});

document.querySelectorAll('.js-extend').forEach(function(btn){
  btn.addEventListener('click', function(){
    var curOut = btn.getAttribute('data-out');
    var newOut = window.prompt('请输入续住后的新离店日期（需晚于 ' + curOut + '，格式 YYYY-MM-DD）：', curOut);
    if (!newOut) return;
    HotelApp.postJson('<?php echo $this->createUrl('hotelStay/extend'); ?>', {
      order_id: btn.getAttribute('data-oid'),
      new_checkout_date: newOut,
      reason: '前台办理续住'
    }, { button: btn, notice: document.getElementById('stayNotice') })
    .then(function(){ setTimeout(function(){ location.reload(); }, 600); }).catch(function(){});
  });
});
</script>
