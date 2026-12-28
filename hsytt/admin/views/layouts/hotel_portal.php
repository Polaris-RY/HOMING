<?php
$customer = HotelAuth::currentCustomer(false);
$csrf = HotelAuth::csrfToken();
$baseUrl = Yii::app()->request->baseUrl;
$brand = Yii::app()->params['brand'];
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="hotel-csrf" content="<?php echo CHtml::encode($csrf); ?>" />
<title><?php echo CHtml::encode($this->pageTitle . ' · ' . $brand['name']); ?></title>
<link rel="stylesheet" href="<?php echo $baseUrl; ?>/static/hotel/css/hotel.css?v=0.4" />
<link rel="stylesheet" href="<?php echo $baseUrl; ?>/static/hotel/css/portal.css?v=6" />
<script src="<?php echo $baseUrl; ?>/static/hotel/js/hotel.js?v=0.2"></script>
</head>
<body class="guest-portal">
<header class="portal-nav">
  <a class="mono" href="<?php echo $this->createUrl('hotelPortal/index'); ?>">
    <div class="mono-mark">H</div>
    <div>
      <strong><?php echo CHtml::encode($brand['name'] . ' · ' . $brand['english']); ?></strong>
      <small><?php echo strtolower($this->action->id) === 'index' ? '精品酒店 · 客房预订' : CHtml::encode($brand['motto']); ?></small>
    </div>
  </a>
  <?php $active = strtolower($this->action->id); ?>
  <nav class="guest-links" aria-label="宾客导航">
    <a href="<?php echo $this->createUrl('hotelPortal/index'); ?>" <?php if ($active==='index') echo 'aria-current="page"'; ?>>查房预订</a>
    <?php if ($customer): ?>
       <a href="<?php echo $this->createUrl('hotelPortal/cart'); ?>" <?php if ($active==='cart') echo 'aria-current="page"'; ?>>购物车<span id="cartCount"></span></a>
       <a href="<?php echo $this->createUrl('hotelPortal/myOrders'); ?>" <?php if ($active==='myorders') echo 'aria-current="page"'; ?>>我的订单</a>
      <a href="<?php echo $this->createUrl('hotelPortal/inbox'); ?>" <?php if ($active==='inbox') echo 'aria-current="page"'; ?>>消息与积分<span id="noticeCount" aria-live="polite"></span></a>
      <form method="post" action="<?php echo $this->createUrl('hotelPortal/logout'); ?>"><input type="hidden" name="_csrf" value="<?php echo CHtml::encode($csrf); ?>" /><button type="submit" title="<?php echo CHtml::encode($customer->display_name); ?>">安全退出</button></form>
    <?php else: ?>
      <a href="<?php echo $this->createUrl('hotelPortal/login'); ?>" <?php if ($active==='login') echo 'aria-current="page"'; ?>>宾客登录</a>
      <a href="<?php echo $this->createUrl('hotelPortal/register'); ?>" <?php if ($active==='register') echo 'aria-current="page"'; ?>>注册账号</a>
    <?php endif; ?>
  </nav>
</header>
<main class="portal-wrap">
  <?php echo $content; ?>
</main>
<footer class="guest-footer no-print"><span><?php echo CHtml::encode($brand['name'] . ' · ' . $brand['english']); ?></span><a href="<?php echo $this->createUrl('hotelAuth/login'); ?>">员工入口 ↗</a></footer>
<?php if ($customer): ?>
<script>
(function(){
   function updateNotices(){
    if (document.hidden) return;
    fetch('<?php echo $this->createUrl('hotelPortal/noticeCount'); ?>', {headers:{Accept:'application/json'},cache:'no-store'})
      .then(function(r){ return r.json(); })
      .then(function(res){
        if (res.success) document.getElementById('noticeCount').textContent = res.data.unread ? ' · ' + res.data.unread + ' 条未读' : '';
      }).catch(function(){});
   }
   function updateCart(){
     try {
       const cart = JSON.parse(sessionStorage.getItem('homing.cart') || 'null');
       if (cart && cart.account !== '<?= (int)$customer->id ?>') { sessionStorage.removeItem('homing.cart'); return; }
       const n = cart ? cart.rooms.reduce((sum,row)=>sum+Number(row.quantity),0) : 0;
       document.getElementById('cartCount').textContent = n ? ' · '+n+' 间' : '';
     } catch(e){}
   }
   updateNotices();
    updateCart();
    document.querySelector('.guest-links form').addEventListener('submit', () => {
      try { sessionStorage.removeItem('homing.cart'); } catch(e){}
    });
  document.addEventListener('visibilitychange', updateNotices);
   setInterval(updateNotices, 60000);
   window.addEventListener('storage',updateCart);
})();
</script>
<?php endif; ?>
</body>
</html>
