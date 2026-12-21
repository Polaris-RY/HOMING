<?php
$canWrite = HotelAuth::can('reservation.write', $staff);
$nextDay = HotelDate::addDays($openDate, 1);
$statusLabels = HotelOrder::statusLabels();
?>
<div class="topbar">
  <div>
    <div class="eyebrow">Reservations · <?php echo CHtml::encode($openDate); ?></div>
    <h1>预订管理</h1>
  </div>
  <form method="get" action="" class="row">
    <input type="hidden" name="r" value="hotelReservation/index" />
    <input name="q" value="<?php echo CHtml::encode($queryText); ?>" placeholder="订单号 / 姓名 / 手机 / 团队" style="border:1px solid var(--marble);border-radius:999px;padding:6px 14px;background:#fff" />
    <button type="submit" class="btn btn-ghost btn-sm">搜索</button>
    <a class="btn <?php echo $statusFilter === 'today' ? 'btn-dark' : 'btn-ghost'; ?> btn-sm" href="<?php echo $this->createUrl('hotelReservation/index', array('status' => 'today')); ?>">今日抵达</a>
    <a class="btn <?php echo $statusFilter === 'reserved' ? 'btn-dark' : 'btn-ghost'; ?> btn-sm" href="<?php echo $this->createUrl('hotelReservation/index', array('status' => 'reserved')); ?>">已预订</a>
    <a class="btn <?php echo $statusFilter === '' ? 'btn-dark' : 'btn-ghost'; ?> btn-sm" href="<?php echo $this->createUrl('hotelReservation/index'); ?>">全部</a>
  </form>
</div>

<div id="resNotice"></div>

<?php if ($canWrite): ?>
<div class="panel">
  <div class="phead"><h2>1. 查指定日期余房并创建预订（散客 / 团队）</h2></div>
  <form id="resForm">
    <div class="form-grid">
      <div class="fgroup">
        <label>入住日期</label>
        <input type="date" id="res_in" name="planned_checkin_date" value="<?php echo CHtml::encode($openDate); ?>" required />
        <span class="ferr" data-err-for="planned_checkin_date"></span>
      </div>
      <div class="fgroup">
        <label>离店日期</label>
        <input type="date" id="res_out" name="planned_checkout_date" value="<?php echo CHtml::encode($nextDay); ?>" required />
        <span class="ferr" data-err-for="planned_checkout_date"></span>
      </div>
      <div class="fgroup">
        <label>房型筛选</label>
        <select id="res_rt">
          <option value="">全部房型</option>
          <?php foreach ($roomTypes as $rt): ?>
            <option value="<?php echo (int)$rt->id; ?>"><?php echo CHtml::encode($rt->type_name . ' (¥' . $rt->base_price . ')'); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fgroup" style="justify-content:flex-end">
        <button type="button" id="btnQueryAvail" class="btn btn-dark">查询可用客房</button>
      </div>
    </div>

    <div id="availRoomsBox" style="margin:14px 0;padding:12px;border:1px dashed var(--marble);border-radius:4px">
      <span style="color:var(--muted);font-size:12px">请先点击“查询可用客房”选择具体房间（支持多选团队预订）。</span>
    </div>
    <span class="ferr" data-err-for="room_ids"></span>

    <div class="form-grid" style="margin-top:10px">
      <div class="fgroup">
        <label>订单类型</label>
        <select name="order_type" id="res_otype">
          <option value="individual">散客预订</option>
          <option value="group">团队预订（一单多房）</option>
        </select>
      </div>
      <div class="fgroup">
        <label>团队名称（团队必填）</label>
        <input name="group_name" placeholder="如：星海科技考察团" />
        <span class="ferr" data-err-for="group_name"></span>
      </div>
      <div class="fgroup">
        <label>联系人</label>
        <input name="contact_name" required />
        <span class="ferr" data-err-for="contact_name"></span>
      </div>
      <div class="fgroup">
        <label>联系电话</label>
        <input name="contact_phone" required />
        <span class="ferr" data-err-for="contact_phone"></span>
      </div>
      <div class="fgroup">
        <label>关联会员（退房时按有效折扣结算房费）</label>
        <select name="member_id">
          <option value="">非会员（原价）</option>
          <?php foreach ($members as $m): ?>
            <option value="<?php echo (int)$m->id; ?>"><?php echo CHtml::encode($m->member_no . ' · ' . $m->name . ' (' . $m->discount_rate . ')'); ?></option>
          <?php endforeach; ?>
        </select>
        <span class="ferr" data-err-for="member_id"></span>
      </div>
      <div class="fgroup">
        <label>预订来源</label>
        <select name="source">
          <option value="frontdesk">线下前台</option>
          <option value="phone">电话预订</option>
        </select>
      </div>
      <div class="fgroup">
        <label>预计抵达时间</label>
        <input name="expected_arrival_time" placeholder="例如 18:30" />
      </div>
      <div class="fgroup">
        <label>专属管家</label>
        <select name="butler_id">
          <option value="">未指派</option>
          <?php foreach ($butlers as $b): ?>
            <option value="<?php echo (int)$b->id; ?>"><?php echo CHtml::encode($b->real_name); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div style="margin-top:14px" class="row">
      <button type="submit" class="btn btn-primary">确认创建预订</button>
    </div>
  </form>
</div>
<?php endif; ?>

<div class="panel scroll">
  <div class="phead"><h2>2. 订单列表（团队显示汇总及各房分段明细）</h2></div>
  <?php if (empty($orders)): ?>
    <div class="empty">暂无符合条件的预订订单</div>
  <?php else: ?>
    <table class="tbl">
      <thead><tr><th>订单号 / 类型</th><th>联系人 / 团队</th><th>入住 — 离店</th><th>房间明细</th><th>折扣 / 净收款</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
        <?php foreach ($orders as $o): ?>
          <tr>
            <td>
              <b><?php echo CHtml::encode($o['order_no']); ?></b><br/>
              <span style="font-size:11px;color:var(--muted)"><?php echo $o['order_type'] === 'group' ? '团队' : '散客'; ?> · <?php echo CHtml::encode($o['source']); ?></span>
            </td>
            <td>
              <b><?php echo CHtml::encode($o['contact_name']); ?></b><br/>
              <span style="font-size:12px;color:var(--muted)"><?php echo CHtml::encode($o['contact_phone']); ?><?php echo $o['group_name'] ? (' · ' . CHtml::encode($o['group_name'])) : ''; ?></span>
            </td>
            <td><?php echo CHtml::encode($o['planned_checkin_date'] . ' — ' . $o['planned_checkout_date']); ?></td>
            <td>
              <?php foreach ($o['segments'] as $seg): ?>
                <div style="font-size:12px">
                  <?php echo CHtml::encode($seg['room_no_snapshot'] . ' ' . $seg['room_type_name_snapshot'] . ' (¥' . $seg['nightly_rate'] . ') [' . $seg['status'] . ']'); ?>
                </div>
              <?php endforeach; ?>
            </td>
            <td>
              <?php echo $o['status'] === 'checked_out' ? '房费按 ' . (floatval($o['discount_rate']) * 100) . '%' : ($o['status'] === 'cancelled' ? '—' : '退房时核定'); ?><br/>
              <span style="font-size:12px;color:var(--muted)">净收 ¥<?php echo CHtml::encode(number_format((float)$o['net_received'], 2, '.', '')); ?></span>
            </td>
            <td><span class="tag <?php echo $o['status'] === 'checked_in' ? 'tag-dark' : ($o['status'] === 'reserved' ? 'tag-gold' : ''); ?>"><?php echo CHtml::encode($statusLabels[$o['status']] ?? $o['status']); ?></span></td>
            <td>
              <div class="row">
                <?php if ($o['status'] === 'reserved' && $o['planned_checkin_date'] === $openDate && HotelAuth::can('stay.write', $staff)): ?>
                  <a class="btn btn-primary btn-sm" href="<?php echo $this->createUrl('hotelStay/checkIn', array('order_id' => $o['id'])); ?>">办理入住</a>
                <?php endif; ?>
                <?php if ($o['status'] === 'reserved' && $canWrite): ?>
                  <button type="button" class="btn btn-ghost btn-sm js-cancel-order" data-id="<?php echo (int)$o['id']; ?>" data-no="<?php echo CHtml::encode($o['order_no']); ?>">取消</button>
                <?php endif; ?>
                <?php if (HotelAuth::can('billing.view', $staff) && in_array($o['status'], array('reserved', 'checked_in'), true)): ?>
                  <a class="btn btn-ghost btn-sm" href="<?php echo $this->createUrl('hotelBilling/index', array('order_id' => $o['id'])); ?>">账务</a>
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
(function(){
  var qBtn = document.getElementById('btnQueryAvail');
  var box = document.getElementById('availRoomsBox');
  if (qBtn && box) {
    qBtn.addEventListener('click', function(){
      var ci = document.getElementById('res_in').value;
      var co = document.getElementById('res_out').value;
      var rt = document.getElementById('res_rt').value;
      var url = '<?php echo $this->createUrl('hotelReservation/available'); ?>&checkin=' + encodeURIComponent(ci) + '&checkout=' + encodeURIComponent(co) + '&room_type_id=' + encodeURIComponent(rt);
      fetch(url, {headers:{'Accept':'application/json'}}).then(function(r){return r.json();}).then(function(res){
        if (!res.success) {
          HotelApp.showNotice(document.getElementById('resNotice'), false, res.message);
          return;
        }
        var rooms = res.data.rooms || [];
        if (!rooms.length) {
          box.innerHTML = '<span style="color:var(--danger)">所选日期区间暂无可用客房</span>';
          return;
        }
        box.innerHTML = '<div style="margin-bottom:8px;font-size:12px;color:var(--muted)">共 ' + res.data.nights + ' 晚，勾选所需客房：</div>' +
          '<div class="row">' + rooms.map(function(rm){
            return '<label style="border:1px solid var(--marble);padding:6px 12px;border-radius:4px;background:#fff;display:inline-flex;gap:6px;align-items:center">' +
              '<input type="checkbox" class="js-room-cb" value="' + rm.id + '"/> ' +
              '<b>' + rm.room_no + '</b> ' + rm.type_name + ' (¥' + rm.base_price + '/晚)' +
            '</label>';
          }).join('') + '</div>';
      });
    });
  }

  var form = document.getElementById('resForm');
  var currentRk = HotelApp.newRequestKey('res');
  if (form) {
    form.addEventListener('submit', function(e){
      e.preventDefault();
      var payload = { request_key: currentRk, room_ids: [] };
      new FormData(form).forEach(function(v, k){ payload[k] = v; });
      form.querySelectorAll('.js-room-cb:checked').forEach(function(cb){ payload.room_ids.push(cb.value); });
      HotelApp.postJson('<?php echo $this->createUrl('hotelReservation/create'); ?>', payload, {
        form: form,
        button: form.querySelector('button[type="submit"]'),
        notice: document.getElementById('resNotice')
      }).then(function(){
        currentRk = HotelApp.newRequestKey('res');
        setTimeout(function(){ location.reload(); }, 600);
      }).catch(function(err){
        if (err && err.message && err.message.indexOf('重复请求') === -1) {
          currentRk = HotelApp.newRequestKey('res');
        }
      });
    });
  }

  document.querySelectorAll('.js-cancel-order').forEach(function(btn){
    btn.addEventListener('click', function(){
      var reason = window.prompt('请输入取消订单 ' + btn.getAttribute('data-no') + ' 的原因：', '客人取消行程');
      if (!reason) return;
      HotelApp.postJson('<?php echo $this->createUrl('hotelReservation/cancel'); ?>', {
        order_id: btn.getAttribute('data-id'),
        cancel_reason: reason
      }, {
        button: btn,
        notice: document.getElementById('resNotice')
      }).then(function(){ setTimeout(function(){ location.reload(); }, 500); }).catch(function(){});
    });
  });
})();
</script>
