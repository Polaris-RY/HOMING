<?php
$canWrite = HotelAuth::can('profile.write', $staff);
$amenities = array();
if ($selected && !empty($selected->birthday_amenities_json)) {
    $decoded = json_decode($selected->birthday_amenities_json, true);
    if (is_array($decoded)) {
        $amenities = $decoded;
    }
}
?>
<div class="topbar">
  <div>
    <h1>宾客档案</h1>
    <div class="list-hint"><?= $canWrite?'选择档案后可编辑资料、核对重复记录':'只读 · 档案由营销部维护' ?></div>
  </div>
  <form method="get" class="row">
    <input type="hidden" name="r" value="hotelProfile/index" />
    <input type="search" name="q" value="<?= CHtml::encode($q) ?>" placeholder="姓名 / 手机 / 档案号 / 会员号" aria-label="查找宾客档案" maxlength="100">
    <button type="submit" class="btn btn-ghost btn-sm">搜索</button>
    <?php if ($q!==''): ?><a class="btn btn-ghost btn-sm" href="<?= $this->createUrl('hotelProfile/index') ?>">清除</a><?php endif; ?>
    <?php if ($canWrite): ?><a class="btn btn-primary" href="<?= $this->createUrl('hotelProfile/index',['new'=>1]) ?>#editProfile">新建档案</a><?php endif; ?>
  </form>
</div>

<?php if ($birthdays): $this->renderPartial('//hotelDashboard/_tasks',['tasks'=>['orders'=>[],'lost'=>[],'birthdays'=>$birthdays],'today'=>HotelDate::getOpenBusinessDate(),'heading'=>'住中生日关怀']); endif; ?>
<?php if ($duplicates): ?>
  <?php $this->renderPartial('_pairs',compact('duplicates','comparison','q','canWrite')); ?>
<?php endif; ?>

<div class="grid profile-layout">
  <div class="panel">
    <div class="phead"><h2>宾客名录 · <?= count($profiles) ?> 份</h2></div>
    <?php if (empty($profiles)): ?>
      <div class="empty">暂无长期宾客档案</div>
    <?php else: ?>
      <div class="list profile-scroll">
        <?php foreach ($profiles as $p): ?>
          <a href="<?= CHtml::encode($this->createUrl('hotelProfile/index', ['id'=>$p->id,'q'=>$q])) ?>#profileDetail" class="li" <?= $selected && $selected->id == $p->id ? 'aria-current="true"' : '' ?>>
            <div class="avatar"><?php echo CHtml::encode(mb_substr($p->name, 0, 1, 'UTF-8')); ?></div>
            <div class="meta">
              <b><?php echo CHtml::encode($p->name); ?></b>
              <span><?php echo CHtml::encode($p->profile_no . ' · ' . ($p->phone ?: '无手机')); ?></span>
            </div>
            <span class="tag tag-gold"><?php echo strtoupper(CHtml::encode($p->vip_level)); ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="profile-detail" id="profileDetail">
    <?php if ($selected): ?>
    <section class="panel">
      <div class="phead"><h2><?= CHtml::encode($selected->name . ($selected->salutation ? ' · '.$selected->salutation : '')) ?> · <?= CHtml::encode($selected->profile_no) ?></h2>
        <?php if ($canWrite): ?><a class="btn btn-primary" href="#editProfile">编辑档案</a><?php endif; ?>
      </div>
      <div class="row"><?= CHtml::encode($selected->phone ?: '未登记电话') ?>
        <?php if ($isBirthdayToday): ?><span class="tag tag-gold">今日生日礼遇</span><?php endif; ?>
        <?php foreach ($linkedMembers as $no): ?><a class="trace-link" href="<?= CHtml::encode($this->createUrl('hotelAdmin/index',['member_q'=>$no])) ?>#members">会员 <?= CHtml::encode($no) ?> ↗</a><?php endforeach; ?>
        <?php if (!$linkedMembers): ?><span>未关联会员卡</span><?php endif; ?>
      </div>
    </section>
    <?php if ($selected->history_note): ?><section class="panel"><h2>回访备注</h2><p><?= nl2br(CHtml::encode($selected->history_note)) ?></p></section><?php endif; ?>
    <?php if ($notes): ?><section class="panel"><h2>前台备注 · 按入住记录</h2>
      <?php foreach($notes as $note): ?><p><?= CHtml::encode($note['note']) ?><br><small><?= CHtml::encode($note['real_name'].' · '.$note['created_at']) ?></small></p><?php endforeach; ?>
    </section><?php endif; ?>
    <div class="panel">
      <div class="phead"><h2>宾客偏好与礼遇</h2><span style="font-size:12px;color:var(--muted)">生日：<?php echo CHtml::encode($selected->birthday ?: '未登记'); ?></span></div>
      <div class="form-grid">
        <div style="border:1px solid var(--marble);padding:10px;border-radius:4px"><small style="color:var(--muted)">枕头偏好</small><div><?php echo CHtml::encode($selected->pillow_pref ?: '未设置'); ?></div></div>
        <div style="border:1px solid var(--marble);padding:10px;border-radius:4px"><small style="color:var(--muted)">浴缸偏好</small><div><?php echo CHtml::encode($selected->bath_pref ?: '未设置'); ?></div></div>
        <div style="border:1px solid var(--marble);padding:10px;border-radius:4px"><small style="color:var(--muted)">饮品偏好</small><div><?php echo CHtml::encode($selected->beverage_pref ?: '未设置'); ?></div></div>
        <div style="border:1px solid var(--marble);padding:10px;border-radius:4px"><small style="color:var(--muted)">饮食禁忌</small><div><?php echo CHtml::encode($selected->diet_pref ?: '无'); ?></div></div>
        <div style="border:1px solid var(--marble);padding:10px;border-radius:4px"><small style="color:var(--muted)">客房偏好</small><div><?php echo CHtml::encode($selected->room_pref ?: '无'); ?></div></div>
        <div style="border:1px solid var(--marble);padding:10px;border-radius:4px"><small style="color:var(--muted)">礼遇布置</small>
          <div>
            <?php if (empty($amenities)): ?>暂无安排<?php else: foreach ($amenities as $am): ?>
              <span class="tag tag-sage"><?php echo CHtml::encode(($am['item'] ?? '') . ' · ' . ($am['status'] ?? '')); ?></span>
            <?php endforeach; endif; ?>
          </div>
        </div>
      </div>
    </div>

    <div class="panel">
      <div class="phead"><h2>入住记录</h2><span>共 <?= count($stayHistory) ?> 次 · 关联整单应收 ¥<?= CHtml::encode($totalSpent) ?></span></div>
      <?php if (empty($stayHistory)): ?>
        <div class="empty">暂无关联历史入住（办理入住时按核验证件关联）</div>
      <?php else: ?>
        <div class="list">
          <?php foreach ($stayHistory as $sh): ?>
            <div class="li">
              <div class="meta">
                <b><?php echo CHtml::encode($sh['planned_checkin_date'] . ' · ' . $sh['room_types']); ?></b>
                <span>订单号：<?= CHtml::encode($sh['order_no'] . ' · ' . (HotelOrder::statusLabels()[$sh['status']] ?? $sh['status'])) ?></span>
                <?php if (HotelAuth::can('billing.view',$staff)): ?><a class="trace-link" href="<?= $this->createUrl('hotelBilling/index',['order_id'=>$sh['order_id']]) ?>">查看整单账务 ↗</a><?php endif; ?>
              </div>
              <span class="serif">¥<?php echo CHtml::encode($sh['receivable_total']); ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($canWrite && ($selected || $creating)): ?>
    <details class="panel" id="editProfile" <?= $creating?'open':'' ?>>
      <summary><?= $selected?'编辑档案 · '.CHtml::encode($selected->profile_no):'新建宾客档案' ?></summary>
      <form id="profForm" class="form-grid">
        <input type="hidden" name="id" value="<?php echo $selected ? (int)$selected->id : 0; ?>" />
        <div class="fgroup"><label>宾客姓名</label><input name="name" value="<?php echo $selected ? CHtml::encode($selected->name) : ''; ?>" required /></div>
        <div class="fgroup"><label>尊称</label><input name="salutation" value="<?php echo $selected ? CHtml::encode($selected->salutation) : ''; ?>" /></div>
        <div class="fgroup"><label>手机</label><input type="tel" name="phone" maxlength="30" pattern="<?= GuestInput::PHONE_PATTERN ?>" title="<?= GuestInput::PHONE_HINT ?>" value="<?php echo $selected ? CHtml::encode($selected->phone) : ''; ?>" /></div>
        <div class="fgroup"><label>生日</label><input type="date" name="birthday" max="<?= date('Y-m-d') ?>" value="<?php echo $selected ? CHtml::encode($selected->birthday) : ''; ?>" /></div>
        <div class="fgroup"><label>贵宾等级</label>
          <select name="vip_level">
            <option value="normal" <?php echo ($selected && $selected->vip_level==='normal')?'selected':''; ?>>普通</option>
            <option value="vip" <?php echo ($selected && $selected->vip_level==='vip')?'selected':''; ?>>VIP</option>
            <option value="svip" <?php echo ($selected && $selected->vip_level==='svip')?'selected':''; ?>>SVIP</option>
          </select>
        </div>
        <div class="fgroup"><label>枕头偏好</label><input name="pillow_pref" value="<?php echo $selected ? CHtml::encode($selected->pillow_pref) : ''; ?>" /></div>
        <div class="fgroup"><label>浴缸偏好</label><input name="bath_pref" value="<?php echo $selected ? CHtml::encode($selected->bath_pref) : ''; ?>" /></div>
        <div class="fgroup"><label>饮品偏好</label><input name="beverage_pref" value="<?php echo $selected ? CHtml::encode($selected->beverage_pref) : ''; ?>" /></div>
        <div class="fgroup"><label>饮食禁忌</label><input name="diet_pref" value="<?php echo $selected ? CHtml::encode($selected->diet_pref) : ''; ?>" /></div>
        <div class="fgroup"><label>客房偏好</label><input name="room_pref" value="<?php echo $selected ? CHtml::encode($selected->room_pref) : ''; ?>" /></div>
        <div class="fgroup"><label>回访备注</label><textarea name="history_note" maxlength="1000"><?= CHtml::encode($selected->history_note ?? '') ?></textarea></div>
        <div class="row"><button type="submit" class="btn btn-primary"><?= $selected?'保存修改':'创建档案' ?></button>
          <a class="btn btn-ghost" href="<?= CHtml::encode($this->createUrl('hotelProfile/index',['id'=>$selected->id ?? 0,'q'=>$q])) ?>#profileDetail">取消</a>
        </div>
      </form>
      <div id="profNotice" role="status"></div>
    </details>
    <?php endif; ?>
  </div>
</div>

<script>
var pf = document.getElementById('profForm');
if (pf) {
  function showEditor(){
    if (location.hash !== '#editProfile') return;
    document.getElementById('editProfile').open = true;
    pf.elements.name.focus();
    document.getElementById('editProfile').scrollIntoView({block:'start'});
  }
  window.addEventListener('hashchange',showEditor);
  showEditor();
  HotelApp.bindJsonForm(pf, '<?= $this->createUrl('hotelProfile/save') ?>', {
    notice: document.getElementById('profNotice'),
    onSuccess(res) {
      const url = new URL(location.href);
      url.searchParams.delete('new');
      url.searchParams.set('id',res.data.id);
      url.hash='profileDetail';
      history.replaceState(null,'',url.href);
      location.reload();
    }
  });
}
</script>
