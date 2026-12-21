<?php
$brand = Yii::app()->params['brand'];
$base = Yii::app()->request->baseUrl;
// 图片仅在宾客查房页按房型编码读取。未提供实拍时直接排版文字。
$photo = static function ($code) use ($base) {
    if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $code)) { return null; }
    foreach (['webp','jpg','jpeg','png'] as $ext) {
        $file = '/static/hotel/photos/' . $code . '.' . $ext;
        if (is_file(ROOT_PATH . $file)) { return $base . $file; }
    }
    return null;
};
$cover = $photo('courtyard');
$showPhoto = static function ($src, $caption, $hero = false) {
    if (!$src) { return; }
    ?>
    <button class="photo-preview" type="button" aria-haspopup="dialog" aria-label="查看<?php echo CHtml::encode($caption); ?>大图">
      <img src="<?php echo CHtml::encode($src); ?>" alt="<?php echo CHtml::encode($caption); ?>" <?php echo $hero ? 'fetchpriority="high"' : 'loading="lazy"'; ?> />
      <span aria-hidden="true">⤢</span>
    </button>
    <?php
};
$available = array_filter($rooms, static fn($room) => $room['available_count'] > 0);
?>
<section class="welcome <?php echo $cover ? 'with-cover' : ''; ?>">
  <div>
    <div class="eyebrow"><?php echo CHtml::encode($brand['english']); ?> &nbsp; / &nbsp; 庭院里的灯</div>
    <h1><?php echo CHtml::encode($brand['motto']); ?></h1>
    <p>入夜，庭院里的灯沿着小径一盏盏亮起。<br>喜欢安静的房间，或是睡惯了低枕？预订时告诉我们。</p>
  </div>
  <?php $showPhoto($cover, $brand['name'] . ' · 庭院入口', true); ?>
</section>
<form method="get" class="stay-search" id="staySearch">
  <input type="hidden" name="r" value="hotelPortal/index" />
  <label>入住日期<input type="date" name="checkin" id="p_in" min="<?php echo $openDate; ?>" value="<?php echo CHtml::encode($checkin); ?>" required /></label>
  <label>离店日期<input type="date" name="checkout" id="p_out" value="<?php echo CHtml::encode($checkout); ?>" required /></label>
  <output id="stayLength" aria-live="polite"><?php echo (int)$nights; ?> 晚</output>
  <button type="submit" class="btn btn-dark">查询可订房型</button>
</form>
<div id="dateHint" role="status" <?php if (!$dateError) echo 'hidden'; ?>><?php echo CHtml::encode($dateError); ?></div>
<?php if (!$dateError): ?>
<div class="booking-layout" id="bookingLayout" data-nights="<?php echo (int)$nights; ?>">
  <section class="suite-list">
    <div class="phead"><h2>选择客房</h2><span><?php echo count($available); ?> 种房型可订 · 到店分房</span></div>
    <?php if (!$available): ?><p class="alert">所选日期暂无可订房型，请尝试调整入住或离店日期。</p><?php endif; ?>
    <?php foreach ($rooms as $rm):
        $name = CHtml::encode($rm['type_name']);
        $image = $photo($rm['type_code']);
        $qty = (int)$rm['available_count']; ?>
      <article class="suite<?php echo $qty ? '' : ' sold-out'; ?>" data-code="<?php echo CHtml::encode($rm['type_code']); ?>" data-id="<?php echo (int)$rm['id']; ?>" data-rate="<?php echo CHtml::encode($rm['base_price']); ?>" data-deposit="<?php echo CHtml::encode($rm['default_deposit']); ?>">
        <?php $showPhoto($image, $rm['type_name']); ?>
        <div class="suite-body">
          <div class="suite-heading"><h3><?php echo $name; ?></h3><span><?php echo $qty ? '余 ' . $qty . ' 间' : '已订满'; ?></span></div>
          <p class="suite-bed"><?php echo CHtml::encode($rm['bed_description']); ?> · 最多 <?php echo (int)$rm['max_guests']; ?> 人</p>
          <p><?php echo CHtml::encode($rm['description']); ?></p>
          <div class="suite-bottom">
            <div><strong>¥<?php echo CHtml::encode(preg_replace('/\.00$/','',$rm['base_price'])); ?></strong> / 晚
              <small>建议押金 ¥<?php echo CHtml::encode($rm['default_deposit']); ?> / 间</small>
            </div>
            <?php if ($qty): ?>
              <div class="stepper" role="group" aria-label="<?php echo $name; ?>间数">
                <button type="button" data-step="-1" aria-label="减少<?php echo $name; ?>" disabled>−</button>
                <output aria-live="polite" data-limit="<?php echo min(100,$qty); ?>">0</output>
                <button type="button" data-step="1" aria-label="增加<?php echo $name; ?>">+</button>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
  <?php if ($available): ?>
  <aside class="booking-summary" id="bookingSummary">
    <div class="eyebrow">Your stay</div>
    <div class="phead"><h2>本次入住</h2><button type="button" id="clearRooms" hidden>清空选择</button></div>
    <p><?php echo CHtml::encode($checkin . ' 至 ' . $checkout); ?> · <?php echo (int)$nights; ?> 晚</p>
    <div id="selectedRooms" aria-live="polite">点击房型旁的 + 选择间数</div>
    <div class="estimate"><span>预计房费</span><strong id="estimatedRate">¥0.00</strong></div>
    <p id="depositHint">入住押金另计，离店时多退少补。</p>
    <p>到店付款，会员房费优惠在退房时核定。</p>
    <?php if ($customer): ?>
      <form id="portalBookForm" action="<?php echo $this->createUrl('hotelPortal/book'); ?>" method="post" data-orders="<?php echo $this->createUrl('hotelPortal/myOrders'); ?>">
        <label>预订联系人<input name="contact_name" autocomplete="name" maxlength="50" value="<?php echo CHtml::encode($customer->display_name); ?>" required /></label>
        <label>联系电话<input name="contact_phone" type="tel" autocomplete="tel" maxlength="30" value="<?php echo CHtml::encode($customer->phone); ?>" required /></label>
        <div class="booking-pair">
          <label>订单类型<select name="order_type"><option value="individual">散客</option><option value="group">团队</option></select></label>
          <label>预计抵达（选填）<input type="time" name="expected_arrival_time" /></label>
        </div>
        <label hidden>团队名称<input name="group_name" maxlength="100" disabled /></label>
        <label>入住偏好（选填）<input name="remark" placeholder="如安静、近电梯、需要儿童床围" maxlength="500" /></label>
        <div id="portalNotice" role="status"></div>
        <button type="submit" class="btn btn-primary" disabled>提交在线预订</button>
      </form>
    <?php else: ?>
      <a class="btn btn-primary" href="<?php echo $this->createUrl('hotelPortal/login'); ?>">登录后预订</a>
      <a class="register-link" href="<?php echo $this->createUrl('hotelPortal/register'); ?>">首次来访？注册宾客账号</a>
    <?php endif; ?>
  </aside>
  <a id="jumpToSummary" href="#bookingSummary" hidden></a>
  <?php endif; ?>
</div>
<?php endif; ?>
<dialog id="photoViewer" aria-labelledby="photoTitle">
  <form method="dialog"><h2 id="photoTitle"></h2><button type="submit" aria-label="关闭大图" autofocus>关闭 ×</button></form>
  <img alt="" />
  <div class="photo-controls">
    <button type="button" data-turn="-1">← 上一张</button>
    <output aria-live="polite"></output>
    <button type="button" data-turn="1">下一张 →</button>
  </div>
</dialog>
<script src="<?php echo $base; ?>/static/hotel/js/booking.js?v=2"></script>
