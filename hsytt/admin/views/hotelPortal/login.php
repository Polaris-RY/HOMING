<div class="panel" style="max-width:440px;margin:30px auto">
  <div class="eyebrow">Guest Sign In</div>
  <h1 style="margin-bottom:14px">宾客账号登录</h1>
  <?php if (!empty($error)): ?><div class="alert alert-err" style="margin-bottom:12px"><?php echo CHtml::encode($error); ?></div><?php endif; ?>
  <form method="post" action="<?php echo $this->createUrl('hotelPortal/login'); ?>" style="display:flex;flex-direction:column;gap:14px">
    <input type="hidden" name="_csrf" value="<?php echo CHtml::encode($csrf); ?>" />
    <div class="fgroup"><label>登录账号或手机号</label><input name="username" required /></div>
    <div class="fgroup"><label>密码</label><input type="password" name="password" required /></div>
    <button type="submit" class="btn btn-primary" style="padding:10px">登录门户</button>
    <a href="<?php echo $this->createUrl('hotelPortal/register'); ?>" style="color:var(--gold)">还没有账号？立即注册</a>
  </form>
</div>
