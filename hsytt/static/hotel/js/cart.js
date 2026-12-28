(async function () {
  'use strict';
  const get = id => document.getElementById(id);
  const form = get('payForm'), panel = get('paymentPanel'), notice = get('cartNotice');
  const key = 'homing.cart';
  let cart;
  try { cart = JSON.parse(sessionStorage.getItem(key)); } catch (_) { cart = null; }
  if (!cart || cart.account !== form.dataset.account || !Array.isArray(cart.rooms) || !cart.rooms.length) {
    get('cartEmpty').hidden = false;
    return;
  }
  get('cartApp').hidden = false;
  get('clearCart').onclick = () => { sessionStorage.removeItem(key); location.reload(); };
  for (const field of ['contact_name','contact_phone','remark','expected_arrival_time']) {
    if (cart.contact && typeof cart.contact[field] === 'string') form.elements[field].value = cart.contact[field];
  }

  // 确认前按入住日重新取价，避免周末仍显示基础价。金额在浏览器以分累计。
  const nights = (Date.parse(cart.checkout) - Date.parse(cart.checkin)) / 86400000;
  const money = cents => '¥' + (cents / 100).toFixed(2);
  let total = 0, deposit = 0;
  try {
    const url = new URL(form.dataset.available, location.href);
    url.searchParams.set('checkin',cart.checkin);
    url.searchParams.set('checkout',cart.checkout);
    const result = await (await fetch(url, {cache:'no-store',headers:{Accept:'application/json'}})).json();
    if (!result.success) throw new Error(result.message);
    const types = new Map(result.data.room_types.map(t => [String(t.id),t]));
    const lines = document.createDocumentFragment();
    for (const item of cart.rooms) {
      const type = types.get(String(item.room_type_id)), qty = item.quantity;
      if (!type || !Number.isInteger(qty) || qty < 1 || qty > type.available_count) {
        throw new Error('房型或余量已变化，请重新选房。');
      }
      const price = Math.round(Number(type.base_price) * 100) * qty * nights;
      total += price;
      deposit += Math.round(Number(type.default_deposit) * 100) * qty;
      const line = document.createElement('p');
      line.textContent = `${type.type_name} × ${qty}　${money(price)}`;
      lines.appendChild(line);
    }
    get('cartDates').textContent = `${cart.checkin} 至 ${cart.checkout} · ${nights} 晚`;
    get('cartLines').replaceChildren(lines);
    get('cartTotal').textContent = money(total);
    get('cartDeposit').textContent = money(deposit);
  } catch (error) {
    HotelApp.showNotice(notice,false,error.message || '无法获取报价，请重新选房。');
    return;
  }
  const show = get('showPay');
  show.disabled = false;
  form.onsubmit = event => {
    event.preventDefault();
    panel.hidden = false;
    show.disabled = true;
    get('payCode').textContent = '演示金额 ' + money(deposit);
    const qr = get('fakeQr');
    qr.replaceChildren();
    for (let i=0; i<441; i++) {
      const cell = document.createElement('i');
      if ((i*17+deposit+i*i)%11 < 5) cell.className = 'on';
      qr.appendChild(cell);
    }
    panel.scrollIntoView({block:'nearest'});
  };
  get('cancelPay').onclick = () => { panel.hidden = true; show.disabled = false; };
  get('confirmPay').onclick = async function () {
    if (!form.reportValidity()) return;
    const payload = {...Object.fromEntries(new FormData(form)), checkin:cart.checkin, checkout:cart.checkout,
      room_requests:cart.rooms, simulate_success:'1', order_request_key:cart.orderKey, request_key:cart.payKey};
    try {
      await HotelApp.postJson(form.action,payload,{button:this,notice});
      this.disabled = true;
      sessionStorage.removeItem(key);
      location.href = form.dataset.orders;
    } catch (_) { notice.scrollIntoView({block:'nearest'}); }
  };
})();
