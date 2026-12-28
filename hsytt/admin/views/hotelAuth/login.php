<?php $baseUrl = Yii::app()->request->baseUrl; $brand = Yii::app()->params['brand']; ?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>员工登录 · <?php echo CHtml::encode(Yii::app()->name); ?></title>
<link rel="stylesheet" href="<?php echo $baseUrl; ?>/static/hotel/css/hotel.css?v=0.4" />
</head>
<body>
<section class="login">
  <div class="login-art">
    <div class="mono">
      <div class="mono-mark">H</div>
      <div><div class="serif" style="font-size:18px"><?php echo CHtml::encode($brand['name'] . ' · ' . $brand['english']); ?></div><small>HOSPITALITY MANAGEMENT SYSTEM</small></div>
    </div>
    <div class="login-welcome">
      <small style="letter-spacing:.26em;color:var(--gold)">WELCOME HOME</small>
      <p class="serif" style="font-size:30px;line-height:1.4;margin-top:10px"><?php echo str_replace('，', '，<br/>', CHtml::encode($brand['motto'])); ?></p>
    </div>
    <div style="font-size:12px;color:rgba(246,243,236,.6)">
      <a href="<?php echo $this->createUrl('hotelPortal/index'); ?>" style="color:var(--gold)">宾客预订 ↗</a>
    </div>
  </div>
  <div class="login-form">
    <form class="login-card" method="post" action="<?php echo $this->createUrl('hotelAuth/login'); ?>">
      <input type="hidden" name="_csrf" value="<?php echo CHtml::encode($csrf); ?>" />
      <div>
        <div class="eyebrow">归庭 · 员工入口</div>
        <h1>员工工作台登录</h1>
      </div>
      <?php if (!empty($error)): ?>
        <div class="alert alert-err"><?php echo CHtml::encode($error); ?></div>
      <?php endif; ?>
      <div class="field">
        <label for="u">员工账号</label>
        <input id="u" name="username" required autocomplete="username" placeholder="请输入员工登录名" />
      </div>
      <div class="field">
        <label for="p">登录密码</label>
        <input id="p" name="password" type="password" required autocomplete="current-password" placeholder="请输入密码" />
      </div>
      <button type="submit" class="btn btn-primary" style="padding:12px;justify-content:center">进入系统</button>
      <p style="font-size:12px;color:var(--muted)">前厅部 / 客房部 / 值班经理</p>
    </form>
  </div>
</section>
</body>
</html>
