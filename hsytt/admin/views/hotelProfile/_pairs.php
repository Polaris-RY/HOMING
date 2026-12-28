<?php $pending = count(array_filter($duplicates,static fn($p)=>$p['decision']==='pending')); ?>
<details class="panel" id="profilePairs" <?= $q!==''?'open':'' ?>>
  <summary>疑似重复档案 · <?= $pending ?> 组待核实，<?= count($duplicates)-$pending ?> 组已核对</summary>
  <p class="list-hint">同一人可能有多份宾客档案，会员卡另行管理。核对结果只作标记，原档案、入住记录和账单均保留。</p>
  <?php foreach ($duplicates as $pair): ?>
    <section class="review-pair" id="pair-<?= $pair['id'].'-'.$pair['other_id'] ?>">
      <div class="row"><strong><?= $pair['same_document']?'证件相同':'姓名和电话相同' ?></strong>
        <span class="tag tag-<?= $pair['decision']==='pending'?'gold':'sage' ?>"><?= ProfileReviewService::LABELS[$pair['decision']] ?></span>
        <small><?= CHtml::encode(trim($pair['real_name'].' '.$pair['reviewed_at'])) ?></small>
      </div>
      <div class="grid review-cards">
        <?php foreach ([$pair['id'],$pair['other_id']] as $id): $p=$comparison[$id];
          $url=CHtml::encode($this->createUrl('hotelProfile/index',['id'=>$id,'q'=>$q])); ?>
          <div>
            <b><?= CHtml::encode($p['name'].' · '.$p['profile_no']) ?></b>
            <p><?= CHtml::encode(($p['phone'] ?: '无电话').' · '.($p['birthday'] ?: '未登记生日')) ?></p>
            <p><?= $p['verified']?'已登记证件':'无证件记录' ?> · 入住 <?= (int)$p['stays'] ?> 次 · <?= CHtml::encode($p['member_no'] ?: '未关联会员卡') ?></p>
            <div class="row"><a class="trace-link" href="<?= $url ?>#profileDetail">查看记录</a>
              <?php if ($canWrite): ?><a class="btn btn-ghost btn-sm" href="<?= $url ?>#editProfile">编辑此档案</a><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($canWrite): ?>
        <form class="row review-actions">
          <input type="hidden" name="id" value="<?= (int)$pair['id'] ?>"><input type="hidden" name="other_id" value="<?= (int)$pair['other_id'] ?>">
          <?php if ($pair['decision']!=='pending'): ?><button class="btn btn-ghost btn-sm" value="pending">重新核对</button>
          <?php else: ?>
            <?php if (!$pair['different_documents']): ?><button class="btn btn-primary btn-sm" value="duplicate">标记为重复</button><?php endif; ?>
            <?php if (!$pair['same_document']): ?><button class="btn btn-ghost btn-sm" value="different">确认是不同人</button><?php endif; ?>
          <?php endif; ?>
          <div role="status"></div>
        </form>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
</details>
<script>
if (location.hash.startsWith('#pair-') || location.hash==='#profilePairs') document.getElementById('profilePairs').open=true;
document.querySelectorAll('.review-actions').forEach(form=>{
  form.onsubmit=e=>{
    e.preventDefault();
    const payload=Object.fromEntries(new FormData(form));
    payload.decision=e.submitter.value;
    HotelApp.postJson('<?= $this->createUrl('hotelProfile/reviewPair') ?>',payload,{button:e.submitter,notice:form.querySelector('[role=status]')})
      .then(()=>{history.replaceState(null,'','#'+form.closest('section').id);location.reload();}).catch(()=>{});
  };
});
</script>
