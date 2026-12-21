<div class="panel" style="max-width:640px;margin:40px auto">
  <div class="eyebrow">HTTP <?php echo (int)$status; ?></div>
  <h1 style="margin:6px 0 12px">访问受限或操作异常</h1>
  <p style="color:var(--muted);margin-bottom:20px"><?php echo CHtml::encode($message); ?></p>
  <div class="row">
    <a class="btn btn-primary" href="<?php echo $this->createUrl('hotelDashboard/index'); ?>">返回总览</a>
    <a class="btn btn-ghost" href="javascript:history.back()">返回上一页</a>
  </div>
</div>
