<div class="topbar"><div><div class="eyebrow">Cart · Payment</div><h1>购物车</h1></div><a class="btn btn-ghost" href="<?= $this->createUrl('hotelPortal/index') ?>">继续选房</a></div>
<div id="cartNotice"></div>
<section class="panel" id="cartEmpty" hidden><div class="empty">购物车为空，请先选择房型。</div></section>
<div class="cart-layout" id="cartApp" hidden>
  <section class="panel"><div class="phead"><h2>已选房型</h2><button class="btn btn-ghost btn-sm" id="clearCart">清空</button></div>
    <p id="cartDates"></p><div id="cartLines"></div>
    <div class="estimate"><span>预计房费</span><strong id="cartTotal">¥0.00</strong></div>
    <div class="estimate"><span>本次预付金</span><strong id="cartDeposit">¥0.00</strong></div>
    <form id="payForm" class="portal-form" method="post" action="<?= $this->createUrl('hotelPortal/pay') ?>"
          data-account="<?= (int)$customer->id ?>" data-available="<?= $this->createUrl('hotelPortal/available') ?>"
          data-orders="<?= $this->createUrl('hotelPortal/myOrders') ?>">
      <label>预订联系人<input name="contact_name" maxlength="50" value="<?= CHtml::encode($customer->display_name) ?>" required></label>
      <label>联系电话<input name="contact_phone" type="tel" maxlength="30" pattern="<?= GuestInput::PHONE_PATTERN ?>" title="<?= GuestInput::PHONE_HINT ?>" value="<?= CHtml::encode($customer->phone) ?>" required></label>
      <label>入住备注<input name="remark" maxlength="500" placeholder="如安静、远离电梯"></label>
      <label>预计抵达时间（选填）<input name="expected_arrival_time" type="time"></label>
      <button type="submit" class="btn btn-primary" id="showPay" disabled>核对预付金</button>
    </form>
  </section>
  <aside class="panel payment-panel" id="paymentPanel" hidden>
    <div class="eyebrow">HOMING PAY</div><h2>模拟支付预付金</h2>
    <p>此处为演示支付，不会扣款。请核对金额后确认预订。</p>
    <div class="fake-qr" id="fakeQr" aria-label="演示支付码"></div><code id="payCode"></code>
    <button class="btn btn-primary" id="confirmPay">确认演示支付并预订</button>
    <button class="btn btn-ghost" id="cancelPay">返回修改</button>
  </aside>
</div>
<script src="<?= Yii::app()->request->baseUrl ?>/static/hotel/js/cart.js?v=1"></script>
