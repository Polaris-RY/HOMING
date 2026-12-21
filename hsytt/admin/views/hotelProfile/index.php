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
    <div class="eyebrow">Guest Profiles &amp; Preferences (D03)</div>
    <h1><?php echo $selected ? CHtml::encode($selected->name . ($selected->salutation ? ' · ' . $selected->salutation : '')) : '长期宾客档案'; ?></h1>
  </div>
  <form method="get" class="row">
    <input type="hidden" name="r" value="hotelProfile/index" />
    <input name="q" value="<?php echo CHtml::encode($q); ?>" placeholder="姓名 / 手机 / 档案号" style="border:1px solid var(--marble);border-radius:999px;padding:6px 14px;background:#fff" />
    <button type="submit" class="btn btn-ghost btn-sm">搜索</button>
    <?php if ($selected): ?>
      <span class="tag tag-dark"><?php echo strtoupper(CHtml::encode($selected->vip_level)); ?></span>
      <?php if ($isBirthdayToday): ?><span class="tag tag-gold">今日生日礼遇</span><?php endif; ?>
    <?php endif; ?>
  </form>
</div>

<div id="profNotice"></div>

<div class="grid two">
  <div class="panel">
    <div class="phead"><h2>宾客名录</h2></div>
    <?php if (empty($profiles)): ?>
      <div class="empty">暂无长期宾客档案</div>
    <?php else: ?>
      <div class="list">
        <?php foreach ($profiles as $p): ?>
          <a href="<?php echo $this->createUrl('hotelProfile/index', array('id' => $p->id)); ?>" class="li" style="<?php echo ($selected && $selected->id == $p->id) ? 'background:rgba(176,144,98,.08);padding-left:8px;border-radius:4px' : ''; ?>">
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

  <div>
    <?php if ($selected): ?>
    <div class="panel" style="margin-bottom:18px">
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

    <div class="panel" style="margin-bottom:18px">
      <div class="phead"><h2>历史入住汇总</h2><span style="font-size:12px;color:var(--muted)">共 <?php echo count($stayHistory); ?> 次 · 累计 ¥<?php echo CHtml::encode($totalSpent); ?></span></div>
      <?php if (empty($stayHistory)): ?>
        <div class="empty">暂无关联历史入住（办理入住时按核验证件关联）</div>
      <?php else: ?>
        <div class="list">
          <?php foreach ($stayHistory as $sh): ?>
            <div class="li">
              <div class="meta">
                <b><?php echo CHtml::encode($sh['planned_checkin_date'] . ' · ' . $sh['room_types']); ?></b>
                <span>订单号：<?php echo CHtml::encode($sh['order_no'] . ' · 状态：' . $sh['status']); ?></span>
              </div>
              <span class="serif">¥<?php echo CHtml::encode($sh['receivable_total']); ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($canWrite): ?>
    <div class="panel">
      <div class="phead"><h2>新建 / 更新宾客偏好档案</h2></div>
      <form id="profForm" class="form-grid">
        <input type="hidden" name="id" value="<?php echo $selected ? (int)$selected->id : 0; ?>" />
        <div class="fgroup"><label>宾客姓名</label><input name="name" value="<?php echo $selected ? CHtml::encode($selected->name) : ''; ?>" required /></div>
        <div class="fgroup"><label>尊称</label><input name="salutation" value="<?php echo $selected ? CHtml::encode($selected->salutation) : ''; ?>" /></div>
        <div class="fgroup"><label>手机</label><input name="phone" value="<?php echo $selected ? CHtml::encode($selected->phone) : ''; ?>" /></div>
        <div class="fgroup"><label>生日</label><input type="date" name="birthday" value="<?php echo $selected ? CHtml::encode($selected->birthday) : ''; ?>" /></div>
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
        <div class="fgroup" style="justify-content:flex-end"><button type="submit" class="btn btn-primary">保存当前档案</button></div>
      </form>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
var pf = document.getElementById('profForm');
if (pf) {
  pf.addEventListener('submit', function(e){
    e.preventDefault();
    var p = {};
    new FormData(pf).forEach(function(v,k){ p[k]=v; });
    HotelApp.postJson('<?php echo $this->createUrl('hotelProfile/save'); ?>', p, {
      button: pf.querySelector('button[type="submit"]'),
      notice: document.getElementById('profNotice')
    }).then(function(){ setTimeout(function(){ location.reload(); }, 500); }).catch(function(){});
  });
}
</script>
