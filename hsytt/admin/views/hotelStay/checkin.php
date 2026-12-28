<div class="topbar">
  <div>
    <div class="eyebrow">Check-in · <?php echo CHtml::encode($order->order_no); ?></div>
    <h1>办理到店入住</h1>
  </div>
  <a class="btn btn-ghost" href="<?php echo $this->createUrl('hotelStay/index'); ?>">返回列表</a>
</div>

<div id="checkinNotice"></div>
<?php if ($order->remark): ?><div class="alert">预订备注：<?php echo CHtml::encode($order->remark); ?></div><?php endif; ?>

<?php $cutoff = GuestInput::adultCutoff(HotelDate::getOpenBusinessDate()); ?>
<form id="checkinForm" autocomplete="off" data-document-rules="<?= CHtml::encode(json_encode([
    'types'=>GuestInput::DOCUMENTS, 'regions'=>GuestInput::ID_REGIONS, 'weights'=>GuestInput::ID_WEIGHTS,
    'check'=>GuestInput::ID_CHECK, 'today'=>date('Ymd'), 'cutoff'=>str_replace('-', '', $cutoff),
], JSON_UNESCAPED_UNICODE)) ?>">
  <section class="panel desk-summary">
    <div><small>预订联系人</small><strong><?= CHtml::encode($order->contact_name) ?></strong></div>
    <div><small>住期 · <?= HotelDate::nightsBetween($order->planned_checkin_date,$order->planned_checkout_date) ?> 晚</small><strong><?= $order->planned_checkin_date ?> 至 <?= $order->planned_checkout_date ?></strong></div>
    <div><small>本单会员</small><strong><?= CHtml::encode(Yii::app()->params['memberLevels'][$order->member->level_code ?? '']['label'] ?? '未绑定') ?></strong></div>
    <div><small>预计房费原价</small><strong>¥<?= $estimate ?></strong></div>
    <div><small>已收净额（含押金）</small><strong>¥<?= $paid ?></strong></div>
    <label class="fgroup">团体名称（留空为个人）<input id="ci_group" maxlength="100" value="<?= CHtml::encode($order->group_name) ?>"></label>
  </section>
  <p class="list-hint">请逐人核对证件。本系统仅受理入住营业日已满 18 周岁的住客（出生日期不晚于 <?= $cutoff ?>）。</p>
  <input type="hidden" id="ci_order_id" value="<?php echo (int)$order->id; ?>" />
  <?php $selectedRoom=(int)($_GET['room'] ?? 0); $suggested = '0.00'; foreach ($order->segments as $seg): if ($seg->status !== 'reserved') continue;
    $suggested = HotelMoney::add($suggested, $seg->roomType->default_deposit); ?>
    <div class="panel" style="margin-bottom:16px" data-seg-id="<?php echo (int)$seg->id; ?>">
      <div class="phead">
        <h2><?php echo CHtml::encode(($seg->room_no_snapshot ?: '待分房') . ' · ' . $seg->room_type_name_snapshot); ?></h2>
        <span class="tag tag-gold">容量上限 <?php echo (int)$seg->max_guests_snapshot; ?> 人 · 每晚 ¥<?php echo CHtml::encode($seg->nightly_rate); ?></span>
      </div>
      <div class="fgroup"><label>分配具体房号</label>
        <select class="js-assigned-room" required>
          <option value="">请选择同房型空净房</option>
          <?php if ($seg->room_id): ?><option selected value="<?php echo (int)$seg->room_id; ?>"><?php echo CHtml::encode($seg->room_no_snapshot); ?></option><?php endif; ?>
          <?php foreach (RoomAvailabilityService::findAvailableRooms($seg->planned_start_date, $seg->planned_end_date, $seg->room_type_id) as $candidate): ?>
            <?php if ($candidate['current_status'] !== 'vacant') continue; ?>
            <?php $choose=!$seg->room_id && $selectedRoom==$candidate['id']; if ($choose) $selectedRoom=0; ?>
            <option value="<?= (int)$candidate['id'] ?>" <?= $choose?'selected':'' ?>><?= CHtml::encode($candidate['building'].' · '.$candidate['room_no'].' '.$candidate['remark']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="js-guests-list">
        <div class="form-grid js-guest-row" style="margin-bottom:10px">
          <div class="fgroup"><label>住客姓名</label><input class="g-name" aria-label="住客姓名" value="<?php echo CHtml::encode($order->contact_name); ?>" required maxlength="50" pattern=".*\S.*" /></div>
          <div class="fgroup"><label>证件类型</label><select class="g-dtype" aria-label="证件类型"><option value="id_card">身份证</option><option value="passport">护照</option><option value="other">其他</option></select></div>
          <div class="fgroup">
            <label>证件号码（加密存储）</label>
            <input class="g-dno" aria-label="证件号码" required autocomplete="off" spellcheck="false" autocapitalize="characters" placeholder="18 位身份证，末位可为 X" />
            <span class="ferr g-doc-error" aria-live="polite"></span>
          </div>
          <label class="fgroup" hidden>证件出生日期<input class="g-birth" type="date" min="1900-01-01" max="<?= $cutoff ?>" disabled></label>
          <div class="fgroup"><label>联系电话</label><input class="g-phone" aria-label="联系电话" type="tel" maxlength="30" pattern="<?= GuestInput::PHONE_PATTERN ?>" title="<?= GuestInput::PHONE_HINT ?>" value="<?php echo CHtml::encode($order->contact_phone); ?>" /></div>
          <div class="fgroup"><label>主要住客</label><select class="g-primary"><option value="1">是（主住客）</option><option value="0">否（随行）</option></select></div>
          <div class="fgroup"><label>服务备注 · 交营销部核实</label><input class="g-note" maxlength="300" placeholder="仅记录本次需求"></div>
        </div>
      </div>
      <button type="button" class="btn btn-ghost btn-sm js-add-guest">+ 添加同住人</button>
      <button type="button" class="btn btn-ghost btn-sm js-welcome">已核验主住客 · 查看接待建议</button>
      <div class="js-advice" role="status"></div>
    </div>
  <?php endforeach; ?>

  <div class="panel" style="margin-bottom:16px">
    <div class="phead"><h2>押金核对</h2>已收 ¥<?= $paid ?> · 按建议押金尚差 ¥<?= max(0,HotelMoney::sub($suggested,$paid)) ?></div>
    <div class="form-grid">
      <div class="fgroup"><label>实收押金（整单建议 ¥<?php echo CHtml::encode($suggested); ?>，未收填 0）</label><input type="number" step="0.01" id="dep_amt" value="0" min="0" max="9999999999.99" required /></div>
      <div class="fgroup"><label>收款方式</label><select id="dep_method"><option value="cash">现金</option><option value="bank_card">银行卡</option><option value="transfer">转账</option></select></div>
      <div class="fgroup"><label>外部凭证号 / 备注</label><input id="dep_ref" maxlength="100" placeholder="转账/POS参考号" /></div>
    </div>
  </div>

  <div class="row">
    <button type="submit" class="btn btn-primary" style="padding:10px 24px">确认办理入住</button>
  </div>
</form>

<script src="<?= Yii::app()->request->baseUrl ?>/static/hotel/js/guest-input.js?v=2"></script>
<script>
document.querySelectorAll('.js-welcome').forEach(function(btn){
  var panel = btn.closest('[data-seg-id]');
  var notice = panel.querySelector('.js-advice');
  var select = panel.querySelector('.js-assigned-room');
  var version = 0;
  panel.querySelector('.js-guests-list').addEventListener('input', function(){ version++; notice.replaceChildren(); });
  btn.onclick = function(){
    var primary = Array.from(panel.querySelectorAll('.js-guest-row')).filter(function(row){ return row.querySelector('.g-primary').value === '1'; });
    if (primary.length !== 1) { notice.textContent = '请指定一位主住客。'; return; }
    var row = primary[0], current = ++version;
    if (!row.querySelector('.g-name').reportValidity() || !GuestInput.checkDocument(row)) return;
    var otherRooms = function(){return Array.from(document.querySelectorAll('.js-assigned-room')).filter(function(s){return s !== select && s.value;}).map(function(s){return s.value;});};
    HotelApp.postJson('<?php echo $this->createUrl('hotelStay/welcome'); ?>', {
      segment_id:panel.dataset.segId, name:row.querySelector('.g-name').value, document_type:row.querySelector('.g-dtype').value,
      document_no:row.querySelector('.g-dno').value, birth_date:row.querySelector('.g-birth').value, selected_rooms:otherRooms()
    }, {button:btn,notice:notice}).then(function(res){
      if (current !== version) { notice.replaceChildren(); return; }
      var d = res.data;
      var title = d.visits ? '欢迎回来！曾入住 ' + d.visits + ' 次，上次住 ' + d.last_room + ' 房。' : '暂无已离店记录。';
      if (d.preference) title += ' 偏好：' + d.preference;
      if (d.birthday) title += ' · 住中生日：' + d.birthday + '，由营销部跟进礼遇。';
      if (!d.rooms.length) title += ' 暂无匹配建议，请手动选房。';
      HotelApp.showNotice(notice, true, title);
      d.rooms.forEach(function(room){
        var choice = document.createElement('button');
        choice.type = 'button'; choice.className = 'btn btn-ghost btn-sm';
        choice.textContent = '选 ' + room.number + ' · ' + room.reasons.join('、');
        choice.onclick = function(){
          if (otherRooms().includes(String(room.id))) { notice.textContent='同团已选此房，请重新获取建议。'; return; }
          select.value = String(room.id); select.focus();
        };
        notice.appendChild(choice);
      });
    }).catch(function(){});
  };
});
document.querySelectorAll('.js-add-guest').forEach(function(btn){
  btn.addEventListener('click', function(){
    var list = btn.parentElement.querySelector('.js-guests-list');
    var row = list.querySelector('.js-guest-row').cloneNode(true);
    row.querySelector('.g-name').value = '';
    row.querySelector('.g-dtype').value = 'id_card';
    row.querySelector('.g-dno').value = '';
    row.querySelector('.g-birth').value = '';
    row.querySelector('.g-note').value = '';
    row.querySelector('.g-phone').value = '';
    const remove=document.createElement('button'); remove.type='button';remove.textContent='移除同住人';remove.className='btn btn-ghost';
    remove.onclick=()=>{row.remove();list.dispatchEvent(new Event('input'));};row.appendChild(remove);
    row.querySelector('.g-primary').value = '0';
    GuestInput.prepareRow(row);
    list.appendChild(row);
    list.dispatchEvent(new Event('input'));
  });
});

(function(){
  var form = document.getElementById('checkinForm');
  var depRk = HotelApp.newRequestKey('dep');
  form.addEventListener('submit', function(e){
    e.preventDefault();
    if (!GuestInput.checkGuests()) return;
    var guestsBySeg = {};
    var assignments = {};
    document.querySelectorAll('[data-seg-id]').forEach(function(panel){
      var sid = panel.getAttribute('data-seg-id');
      assignments[sid] = panel.querySelector('.js-assigned-room').value;
      guestsBySeg[sid] = [];
      panel.querySelectorAll('.js-guest-row').forEach(function(row){
        guestsBySeg[sid].push({
          name: row.querySelector('.g-name').value,
          note: row.querySelector('.g-note').value,
          document_type: row.querySelector('.g-dtype').value,
          document_no: row.querySelector('.g-dno').value,
          birth_date: row.querySelector('.g-birth').value,
          phone: row.querySelector('.g-phone').value,
          is_primary: row.querySelector('.g-primary').value === '1' ? 1 : 0
        });
      });
    });
    var amt = parseFloat(document.getElementById('dep_amt').value || '0');
    var payload = {
      order_id: document.getElementById('ci_order_id').value,
      assignments: assignments,
      group_name: document.getElementById('ci_group').value,
      guests_by_segment: guestsBySeg,
      deposit: amt > 0 ? {
        amount: document.getElementById('dep_amt').value,
        method: document.getElementById('dep_method').value,
        external_reference: document.getElementById('dep_ref').value,
        request_key: depRk
      } : null
    };
    HotelApp.postJson('<?php echo $this->createUrl('hotelStay/checkIn'); ?>', payload, {
      button: form.querySelector('button[type="submit"]'),
      notice: document.getElementById('checkinNotice')
    }).then(function(){
      setTimeout(function(){ location.href = '<?php echo $this->createUrl('hotelStay/index'); ?>'; }, 700);
    }).catch(function(){});
  });
})();
</script>
