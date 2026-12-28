<div class="panel" style="max-width:460px;margin:24px auto">
  <div class="eyebrow">Guest Registration</div>
  <h1 style="margin-bottom:14px">注册宾客账号</h1>
  <?php if (!empty($error)): ?><div class="alert alert-err" style="margin-bottom:12px"><?php echo CHtml::encode($error); ?></div><?php endif; ?>
  <form method="post" action="<?php echo $this->createUrl('hotelPortal/register'); ?>" style="display:flex;flex-direction:column;gap:14px">
    <input type="hidden" name="_csrf" value="<?php echo CHtml::encode($csrf); ?>" />
    <div class="fgroup"><label>用户名（英文或数字，唯一）</label><input name="username" required /></div>
    <div class="fgroup"><label>您的姓名 / 称呼</label><input name="display_name" required /></div>
    <div class="fgroup"><label>联系电话（会员权益到店核验）</label><input name="phone" type="tel" maxlength="30" pattern="<?= GuestInput::PHONE_PATTERN ?>" title="<?= GuestInput::PHONE_HINT ?>" required /></div>
    <div class="fgroup"><label>设置密码（至少 6 位）</label><input type="password" name="password" minlength="6" required /></div>
    <button type="submit" class="btn btn-primary" style="padding:10px">完成注册并登录</button>
  </form>
</div>
