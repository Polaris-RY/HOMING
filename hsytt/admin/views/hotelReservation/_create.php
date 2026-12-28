<?php
$base = Yii::app()->request->baseUrl;
Yii::app()->clientScript->registerCssFile($base . '/static/hotel/css/reservation.css?v=1');
?>
<form id="resForm" method="post" action="<?= $this->createUrl('hotelReservation/create') ?>"
      data-available="<?= $this->createUrl('hotelReservation/available') ?>">
  <section class="panel res-picker" aria-labelledby="resPickerTitle">
    <div class="phead">
      <h2 id="resPickerTitle">选择客房</h2>
      <span class="tag tag-sage" id="resStock" hidden></span>
    </div>
    <div class="res-dates">
      <label class="fgroup">入住日期
        <input type="date" id="res_in" name="planned_checkin_date" min="<?= $openDate ?>" value="<?= $openDate ?>" required>
        <span class="ferr" data-err-for="planned_checkin_date"></span>
      </label>
      <label class="fgroup">离店日期
        <input type="date" id="res_out" name="planned_checkout_date" value="<?= HotelDate::addDays($openDate, 1) ?>" required>
        <span class="ferr" data-err-for="planned_checkout_date"></span>
      </label>
      <button type="button" id="btnQueryAvail" class="btn btn-ghost">刷新余房</button>
    </div>
    <div class="res-filter">
      <select id="res_rt" aria-label="房型筛选">
        <option value="">全部房型</option>
        <?php foreach ($roomTypes as $rt): ?>
          <option value="<?= (int)$rt->id ?>"><?= CHtml::encode($rt->type_name) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="search" id="resSearch" aria-label="搜索房号、楼栋或楼层" placeholder="房号 / 楼栋 / 楼层">
    </div>
    <div class="res-guide">
      <span>点击房号选择，可多选，再点取消</span>
      <button type="button" class="trace-link" id="resResetFilter" hidden>清除筛选</button>
    </div>
    <p id="resAvailability" role="status"></p>
    <div id="availRoomsBox" role="region" tabindex="0" aria-label="可选房号"></div>
    <a href="#resDetails" id="resJump" class="btn btn-primary" hidden></a>
    <template id="resRoomType">
      <section class="res-type">
        <div class="res-type-head">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
            <path d="M4 12V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v6M2 19v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5M2 17h20M7 12V9h10v3"/>
          </svg>
          <h3></h3><span class="res-rate"></span>
        </div>
        <p class="res-beds"></p>
        <div class="res-numbers"></div>
        <p class="res-quota"></p>
      </section>
    </template>
  </section>

  <section class="panel res-details" id="resDetails" aria-labelledby="resDetailsTitle">
    <div class="phead">
      <h2 id="resDetailsTitle">线下预订</h2>
      <button type="button" class="trace-link" id="resClear" hidden>清空已选</button>
    </div>
    <div class="res-summary">
      <div id="resSelected"></div>
      <div class="res-total" role="status"><span id="resCount"></span><strong id="resTotal"></strong></div>
      <small>预计房费按原价计算，会员优惠在退房时核定。</small>
    </div>
    <span class="ferr" data-err-for="room_ids"></span>
    <div class="res-fields">
      <label class="fgroup">订单类型
        <select name="order_type" id="res_otype" aria-controls="resGroupField">
          <option value="individual">散客预订</option>
          <option value="group">团队预订</option>
        </select>
      </label>
      <label class="fgroup">预订来源
        <select name="source">
          <option value="frontdesk">线下前台</option>
          <option value="phone">电话预订</option>
        </select>
      </label>
      <label class="fgroup res-wide" id="resGroupField" hidden>团队名称（必填）
        <input name="group_name" placeholder="如：星海科技考察团" maxlength="100" pattern=".*\S.*" disabled>
        <span class="ferr" data-err-for="group_name"></span>
      </label>
      <label class="fgroup">联系人
        <input name="contact_name" required maxlength="50">
        <span class="ferr" data-err-for="contact_name"></span>
      </label>
      <label class="fgroup">联系电话
        <input type="tel" name="contact_phone" required maxlength="30" pattern="<?= GuestInput::PHONE_PATTERN ?>" title="<?= GuestInput::PHONE_HINT ?>">
        <span class="ferr" data-err-for="contact_phone"></span>
      </label>
      <label class="fgroup res-wide">关联会员
        <select name="member_id">
          <option value="">非会员（原价）</option>
          <?php foreach ($members as $m): ?>
            <option value="<?= (int)$m->id ?>"><?= CHtml::encode($m->member_no . ' · ' . $m->name . ' (' . $m->discount_rate . ')') ?></option>
          <?php endforeach; ?>
        </select>
        <span class="ferr" data-err-for="member_id"></span>
      </label>
      <label class="fgroup res-wide">预计抵达时间（选填）
        <input name="expected_arrival_time" type="time">
      </label>
    </div>
    <div id="resCreateNotice" role="status"></div>
    <button type="submit" class="btn btn-primary" disabled>确认创建预订</button>
  </section>
</form>
<script src="<?= $base ?>/static/hotel/js/reservation.js?v=1"></script>
