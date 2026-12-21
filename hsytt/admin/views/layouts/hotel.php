<?php
$staff = HotelAuth::currentStaff(false);
$csrf = HotelAuth::csrfToken();
$openDate = HotelDate::getOpenBusinessDate();
$curCtrl = Yii::app()->controller->id;
$roleLabels = HotelUser::roleLabels();
$baseUrl = Yii::app()->request->baseUrl;
$brand = Yii::app()->params['brand'];

$navItems = array(
    array('id' => 'hotelDashboard', 'label' => '总览', 'perm' => 'dashboard.view'),
    array('id' => 'hotelRoomStatus', 'label' => '房态', 'perm' => 'room_status.view'),
    array('id' => 'hotelReservation', 'label' => '预订', 'perm' => 'reservation.view'),
    array('id' => 'hotelStay', 'label' => '入住与住客查询', 'perm' => 'stay.view'),
    array('id' => 'hotelProfile', 'label' => '宾客档案', 'perm' => 'profile.view'),
    array('id' => 'hotelService', 'label' => '服务工单', 'perm' => 'service.view'),
    array('id' => 'hotelBilling', 'label' => '费用与收款', 'perm' => 'billing.view'),
    array('id' => 'hotelCheckout', 'label' => '退房结账', 'perm' => 'billing.view'),
    array('id' => 'hotelNightAudit', 'label' => '夜审', 'perm' => 'night_audit.view'),
    array('id' => 'hotelReport', 'label' => '经营报表', 'perm' => 'report.view'),
    array('id' => 'hotelAdmin', 'label' => '基础配置', 'perm' => 'admin.manage'),
);
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="hotel-csrf" content="<?php echo CHtml::encode($csrf); ?>" />
<title><?php echo CHtml::encode($this->pageTitle . ' · ' . $brand['name'] . '酒店'); ?></title>
<link rel="stylesheet" href="<?php echo $baseUrl; ?>/static/hotel/css/hotel.css?v=0.3" />
<link rel="stylesheet" href="<?php echo $baseUrl; ?>/static/hotel/css/workspace.css?v=1" />
<script src="<?php echo $baseUrl; ?>/static/hotel/js/hotel.js?v=0.1"></script>
</head>
<body>
<div class="app">
  <aside class="side">
    <div class="mono">
      <div class="mono-mark">H</div>
      <div>
        <div class="serif" style="font-size:16px"><?php echo CHtml::encode($brand['name'] . ' · ' . $brand['english']); ?></div>
        <small style="letter-spacing:0"><?php echo CHtml::encode($brand['motto']); ?></small>
      </div>
    </div>
    <nav class="nav" aria-label="主导航">
      <?php foreach ($navItems as $item): ?>
        <?php if ($staff && HotelAuth::can($item['perm'], $staff)): ?>
          <a href="<?php echo $this->createUrl($item['id'] . '/index'); ?>"<?php echo ($curCtrl === $item['id']) ? ' aria-current="page"' : ''; ?>>
            <span><?php echo CHtml::encode($item['label']); ?></span>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
      <a href="<?php echo $this->createUrl('hotelPortal/index'); ?>" target="_blank" rel="noopener"><span>客户在线端 ↗</span></a>
    </nav>
    <div class="side-foot">
      <?php if ($staff): ?>
        <div class="identity"><?php echo CHtml::encode($roleLabels[$staff->role] . ' · ' . $staff->real_name); ?></div>
        <div>营业日 <?php echo CHtml::encode($openDate); ?></div>
        <div>
          <form method="post" action="<?php echo $this->createUrl('hotelAuth/logout'); ?>"><input type="hidden" name="_csrf" value="<?php echo CHtml::encode(HotelAuth::csrfToken()); ?>" /><button type="submit" class="tag">安全退出</button></form>
        </div>
      <?php endif; ?>
    </div>
  </aside>
  <main class="main">
    <?php echo $content; ?>
  </main>
</div>
</body>
</html>
