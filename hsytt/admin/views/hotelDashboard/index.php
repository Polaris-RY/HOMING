<?php
$d = $dashboard;
$shortcuts = [
    'admin'=>['hotelAdmin/index#employees'=>'员工账号','hotelAdmin/index#types'=>'房型房价','hotelAdmin/index#rooms'=>'客房档案','hotelAdmin/index#members'=>'会员权益'],
    'manager'=>['hotelNightAudit/index'=>'核对与夜审','hotelReport/index'=>'经营报表'],
    'housekeeping'=>['hotelService/index'=>'处理工单','hotelService/index#newService'=>'发起服务'],
    'reception'=>['hotelStay/index'=>'入住与续住','hotelCheckout/index'=>'退房结账'],
];
?>
<div class="topbar">
  <div>
    <div class="eyebrow">Business Date · <?php echo CHtml::encode($d['open_business_date']); ?></div>
    <h1><?php echo CHtml::encode(HotelUser::roleLabels()[$staff->role]); ?>工作台</h1>
  </div>
  <div class="row">
    <?php foreach ($shortcuts[$staff->role] as $target=>$label): $parts=explode('#',$target); ?>
      <a class="btn btn-ghost" href="<?php echo $this->createUrl($parts[0]) . (isset($parts[1]) ? '#' . $parts[1] : ''); ?>"><?php echo $label; ?></a>
    <?php endforeach; ?>
    <?php if (HotelAuth::can('reservation.write', $staff)): ?>
      <a class="btn btn-primary" href="<?php echo $this->createUrl('hotelReservation/index'); ?>">+ 新建预订</a>
    <?php endif; ?>
    <a class="btn btn-ghost" href="<?php echo $this->createUrl('hotelRoomStatus/index'); ?>">查看房态</a>
  </div>
</div>

<div class="grid kpis">
  <div class="panel kpi">
    <div class="label">当前入住率（分母：启用房 <?php echo (int)$d['enabled_rooms']; ?> 间）</div>
    <div class="val"><?php echo number_format($d['occupancy_rate'], 1); ?>%</div>
    <div class="sub">在住 <?php echo (int)$d['occupied_rooms']; ?> / <?php echo (int)$d['enabled_rooms']; ?> 间</div>
  </div>
  <div class="panel kpi">
    <div class="label">今日抵 / 离（订单数）</div>
    <div class="val"><?php echo (int)$d['arriving_count']; ?> / <?php echo (int)$d['departing_count']; ?></div>
    <div class="sub">待办理入住 <?php echo (int)$d['pending_arrival_count']; ?> 单</div>
  </div>
  <div class="panel kpi">
    <?php if ($d['today_revenue'] !== null): ?>
      <div class="label">当日营业收入</div>
      <div class="val">¥<?php echo CHtml::encode($d['today_revenue']); ?></div>
      <div class="sub">在住均价 ¥<?php echo CHtml::encode($d['adr']); ?></div>
    <?php else: ?>
      <div class="label">待清扫客房</div>
      <div class="val"><?php echo (int)$cleaning; ?> 间</div>
      <div class="sub">维修中 <?php echo (int)$maintenance; ?> 间</div>
    <?php endif; ?>
  </div>
  <div class="panel kpi">
    <div class="label">待处理服务工单</div>
    <div class="val"><?php echo (int)$d['pending_service_count']; ?></div>
    <div class="sub" style="color:var(--gold)">礼遇布置 <?php echo (int)$d['celebration_count']; ?> 项</div>
  </div>
</div>

<?php if ($tasks !== null): ?>
  <?php $this->renderPartial('_tasks', ['tasks'=>$tasks, 'today'=>$d['open_business_date']]); ?>
<?php endif; ?>
<?php if (HotelAuth::can('service.view', $staff)): ?>
<div class="grid <?php echo HotelAuth::can('reservation.view', $staff) ? 'two' : ''; ?>">
  <?php if (HotelAuth::can('reservation.view', $staff)): ?>
  <div class="panel">
    <div class="phead">
      <h2>今日宾客抵达</h2>
      <a href="<?php echo $this->createUrl('hotelReservation/index', array('status' => 'today')); ?>" style="color:var(--gold);font-size:12px">查看全部</a>
    </div>
    <?php if (empty($d['arrivals'])): ?>
      <div class="empty">今日暂无待抵达或新入住订单</div>
    <?php else: ?>
      <div class="list">
        <?php foreach ($d['arrivals'] as $arr): ?>
          <div class="li">
            <div class="avatar"><?php echo CHtml::encode(mb_substr($arr['contact_name'], 0, 1, 'UTF-8')); ?></div>
            <div class="meta">
              <b><?php echo CHtml::encode($arr['contact_name']); ?></b>
              <span><?php echo CHtml::encode($arr['room_summary']); ?><?php echo $arr['expected_arrival_time'] ? (' · 预计 ' . CHtml::encode($arr['expected_arrival_time'])) : ''; ?></span>
            </div>
            <span class="tag <?php echo $arr['status'] === 'checked_in' ? 'tag-dark' : 'tag-gold'; ?>">
              <?php echo $arr['status'] === 'checked_in' ? '已入住' : '待抵达'; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <?php endif; ?>
  <div class="panel">
    <div class="phead">
      <h2>清洁、维修与服务</h2>
      <a class="tag tag-sage" href="<?php echo $this->createUrl('hotelService/index'); ?>">全部待办 <?php echo (int)$d['pending_service_count']; ?> →</a>
    </div>
    <?php if (empty($d['services'])): ?>
      <div class="empty">当前无待处理服务工单</div>
    <?php else: ?>
      <div>
        <?php $typeLabels = HotelServiceRecord::typeLabels(); ?>
        <?php foreach ($d['services'] as $srv): ?>
          <div class="li">
            <div style="width:52px;font-family:var(--serif);color:var(--gold);flex-shrink:0">
              <?php echo CHtml::encode($srv['scheduled_time'] ?: '--:--'); ?>
            </div>
            <div class="meta">
              <b><?php echo CHtml::encode($srv['room_no'] . ' · ' . ($typeLabels[$srv['service_type']] ?? $srv['service_type'])); ?></b>
              <span><?php echo CHtml::encode($srv['description']); ?><?php echo $srv['assignee_name'] ? (' · ' . CHtml::encode($srv['assignee_name'])) : ''; ?></span>
            </div>
            <span class="tag"><?php echo $srv['status'] === 'processing' ? '处理中' : '待处理'; ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php endif; ?>
<div class="panel">
  <div class="phead">
    <h2>楼层入住概况（按当前启用客房统计）</h2>
    <a href="<?php echo $this->createUrl('hotelRoomStatus/index'); ?>" style="color:var(--gold);font-size:12px">进入房态图</a>
  </div>
  <?php if (empty($d['floor_stats'])): ?>
    <div class="empty">暂无启用客房数据</div>
  <?php else: ?>
    <div class="bars">
      <?php foreach ($d['floor_stats'] as $fs):
        $total = (int)$fs['total_rooms'];
        $occ = (int)$fs['occupied_rooms'];
        $pct = $total > 0 ? round(($occ / $total) * 100) : 0;
      ?>
        <div class="bar">
          <span><?php echo CHtml::encode($fs['floor']); ?> 层</span>
          <i><b style="width:<?php echo $pct; ?>%"></b></i>
          <span><?php echo $occ; ?>/<?php echo $total; ?> (<?php echo $pct; ?>%)</span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
