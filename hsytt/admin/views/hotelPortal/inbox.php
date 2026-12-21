<?php $brand = Yii::app()->params['brand']; ?>
<div class="topbar">
  <div>
    <div class="eyebrow"><?php echo CHtml::encode($brand['english']); ?> · Guest Book</div>
    <h1>我的消息与积分</h1>
  </div>
  <a class="btn btn-ghost" href="<?php echo $this->createUrl('hotelPortal/myOrders'); ?>">查看我的订单</a>
</div>
<?php if ($summary['points'] !== null): ?>
<section class="panel kpi growth-panel">
  <div class="phead">
    <div><div class="label">我的累计积分</div><div class="val"><?php echo (int)$summary['points']; ?> 分 · <?php echo CHtml::encode($growth['title']); ?></div></div>
    <span class="tag tag-sage"><?php echo CHtml::encode(Yii::app()->params['memberLevels'][$member->level_code]['label'] ?? '会员'); ?> · <?php echo $member->status === 'active' ? '房费按 ' . (floatval($member->discount_rate)*100) . '% 结算' : '已停用'; ?></span>
  </div>
  <progress max="100" value="<?php echo (float)$growth['progress']; ?>" aria-label="本阶段成长进度"></progress>
  <div class="row">
    <?php foreach (Yii::app()->params['growth'] as $threshold=>$label): ?>
      <span class="tag <?php echo $summary['points'] >= $threshold ? 'tag-sage' : ''; ?>"><?php echo CHtml::encode($label . ' · ' . $threshold); ?></span>
    <?php endforeach; ?>
  </div>
  <p><?php echo $growth['next'] ? '再积 ' . (int)$growth['remaining'] . ' 分，即可点亮「' . CHtml::encode($growth['next']) . '」。' : '已点亮最高称号「归人」，欢迎常回来。'; ?></p>
  <div class="sub">每单实付每满 1 元积 1 分。成长称号随积分自动升级，房费折扣以会员卡为准，评价不影响积分。</div>
</section>
<?php endif; ?>
<?php if (!$messages): ?><div class="panel empty">暂无消息。夜审后可在这里查看每日账单，退房后会收到住宿纪念卡。</div><?php endif; ?>
<?php foreach ($messages as $msg):
    $departure = $msg['kind'] === 'departure';
    $orderId = (int)$msg['order_id'];
    $lost = $msg['kind'] === 'lost';
?>
<section class="panel <?php echo $departure ? 'stay-card' : ''; ?>" id="<?php echo $departure ? 'departure-' . $orderId : ($lost ? 'lost-' . (int)substr($msg['id'],5) : 'daily-' . (int)$msg['id']); ?>">
  <div class="phead">
    <h2><?php echo $departure ? '住宿纪念卡' : ($lost ? '遗留物品提醒 · ' . CHtml::encode($msg['order_no']) : '每日账单'); ?></h2>
    <div class="row">
      <small><?php echo CHtml::encode($msg['created_at']); ?></small>
      <?php if (!$msg['read_at']): ?><span class="tag tag-sage">未读</span><?php endif; ?>
    </div>
  </div>
  <?php if ($departure): ?>
    <?php $this->renderPartial('_postcard', ['msg'=>$msg, 'brand'=>$brand]); ?>
  <?php else: ?>
    <p><?php echo CHtml::encode($msg['message']); ?></p>
  <?php endif; ?>
  <div class="row no-print" style="margin:14px 0">
    <a class="btn btn-ghost btn-sm" href="<?php echo CHtml::encode($this->createUrl('hotelPortal/myOrders', ['statement_order'=>$orderId])); ?>#statements">查看账单</a>
    <?php if ($departure): ?>
      <a class="btn btn-primary btn-sm" href="<?php echo $this->createUrl('hotelPortal/index'); ?>">再次预订</a>
      <button type="button" class="btn btn-ghost btn-sm js-print-card">打印 / 保存纪念卡</button>
    <?php endif; ?>
    <?php if (!$msg['read_at']): ?>
      <button type="button" class="btn btn-ghost btn-sm js-read" data-id="<?php echo CHtml::encode($msg['id']); ?>">标为已读</button>
    <?php endif; ?>
  </div>
  <?php if ($departure && $msg['rating']): ?>
    <p style="overflow-wrap:anywhere"><span class="tag tag-sage">我的评价 · <?php echo (int)$msg['rating']; ?> 星</span> <?php echo CHtml::encode($msg['review_text']); ?></p>
  <?php elseif ($departure && $msg['points'] !== null): ?>
    <details>
      <summary style="cursor:pointer">为本次入住评分（自愿）</summary>
      <form class="js-review grid" style="margin-top:14px">
        <input type="hidden" name="order_id" value="<?php echo $orderId; ?>" />
        <div class="row" role="group" aria-label="入住评分">
          <?php for ($star = 1; $star <= 5; $star++): ?>
            <label class="btn btn-ghost"><input type="radio" name="rating" value="<?php echo $star; ?>" required /> <?php echo $star; ?> 星</label>
          <?php endfor; ?>
        </div>
        <label class="fgroup">想对酒店说的话（选填，仅供经理查看）
          <textarea name="review_text" maxlength="500" rows="3" placeholder="哪一点让您印象最深？下次我们还能做得更好吗？"></textarea>
        </label>
        <div class="row"><button class="btn btn-primary" type="submit">提交评价</button><small>每笔订单可评价一次，最多 500 字。</small></div>
      </form>
    </details>
  <?php endif; ?>
  <div class="js-result" role="status"></div>
</section>
<?php endforeach; ?>
<script>
(function(){
  document.querySelectorAll('.js-print-card').forEach(function(button){
    button.onclick = function(){
      var section = button.closest('section');
      document.body.classList.add('printing-card');
      section.classList.add('selected-card');
      window.print();
    };
  });
  window.addEventListener('afterprint', function(){
    document.body.classList.remove('printing-card');
    document.querySelectorAll('.selected-card').forEach(function(el){ el.classList.remove('selected-card'); });
  });
  function submit(button, url, data){
    var section = button.closest('section');
    HotelApp.postJson(url, data, {button:button,notice:section.querySelector('.js-result')})
      .then(function(){ history.replaceState(null, '', '#' + section.id); location.reload(); }).catch(function(){});
  }
  document.querySelectorAll('.js-read').forEach(function(button){
    button.addEventListener('click', function(){
      submit(button, '<?php echo $this->createUrl('hotelPortal/readNotification'); ?>', {id:button.dataset.id});
    });
  });
  document.querySelectorAll('.js-review').forEach(function(form){
    form.addEventListener('submit', function(e){
      e.preventDefault();
      submit(form.querySelector('button'), '<?php echo $this->createUrl('hotelPortal/review'); ?>', Object.fromEntries(new FormData(form)));
    });
  });
})();
</script>
