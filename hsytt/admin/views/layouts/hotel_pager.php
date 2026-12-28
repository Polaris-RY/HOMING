<?php if ($paging['page'] > 1 || $paging['more']): ?>
<nav class="row list-pager no-print" aria-label="翻页">
  <?php foreach ([-1=>'上一页',1=>'下一页'] as $step=>$label): ?>
    <?php if ($step === 1): ?><span>第 <?= $paging['page'] ?> 页</span><?php endif; ?>
    <?php if ($step === -1 ? $paging['page'] > 1 : $paging['more']): ?>
      <a class="btn btn-ghost btn-sm" href="<?= CHtml::encode($this->createUrl($route ?? $this->id.'/index', [($pageField ?? 'page')=>$paging['page']+$step]+($params ?? []))) ?><?= isset($anchor)?'#'.$anchor:'' ?>"><?= $label ?></a>
    <?php endif; ?>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
