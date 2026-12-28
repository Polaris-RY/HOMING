<?php
// 调用方只传本列表需要保留的筛选项。切换关键词时自动回到第一页。
$route = $route ?? $this->id . '/index';
$anchor = isset($anchor) ? '#' . $anchor : '';
$params = $params ?? [];
$field = $field ?? 'q';
?>
<form method="get" class="list-search no-print" role="search" action="<?= $anchor ?>" aria-label="<?= CHtml::encode($hint) ?>">
  <input type="hidden" name="r" value="<?= CHtml::encode($route) ?>">
  <?php foreach ($params as $key=>$value): ?>
    <input type="hidden" name="<?= CHtml::encode($key) ?>" value="<?= CHtml::encode($value) ?>">
  <?php endforeach; ?>
  <input type="search" name="<?= $field ?>" maxlength="100" placeholder="<?= CHtml::encode($hint) ?>" aria-label="<?= CHtml::encode($hint) ?>" value="<?= CHtml::encode($keyword) ?>">
  <button class="btn btn-primary btn-sm">搜索</button>
  <?php if ($keyword !== ''): ?><a class="btn btn-ghost btn-sm" href="<?= CHtml::encode($this->createUrl($route,$params)) . $anchor ?>">清除</a><?php endif; ?>
</form>
