(function () {
  'use strict';
  const viewer = document.getElementById('photoViewer');
  const previews = Array.from(document.querySelectorAll('.photo-preview'));
  const fullPhoto = viewer.querySelector('img');
  let current = 0;
  function showPhoto(index) {
    current = (index + previews.length) % previews.length;
    const source = previews[current].querySelector('img');
    fullPhoto.alt = source.alt;
    fullPhoto.src = source.src;
    document.getElementById('photoTitle').textContent = source.alt;
    viewer.querySelector('output').value = (current + 1) + ' / ' + previews.length;
  }
  previews.forEach((button, index) => button.onclick = () => {
    showPhoto(index);
    viewer.showModal();
  });
  viewer.querySelector('.photo-controls').hidden = previews.length < 2;
  viewer.querySelectorAll('[data-turn]').forEach(btn => btn.onclick = () => showPhoto(current + Number(btn.dataset.turn)));
  viewer.addEventListener('keydown', e => {
    if (e.key === 'ArrowLeft') showPhoto(current - 1);
    if (e.key === 'ArrowRight') showPhoto(current + 1);
  });
  viewer.addEventListener('click', e => { if (e.target === viewer) viewer.close(); });
  const search = document.getElementById('staySearch');
  const arrival = search.elements.checkin, departure = search.elements.checkout;
  const layout = document.getElementById('bookingLayout');
  const summary = document.getElementById('bookingSummary');
  const form = document.getElementById('portalBookForm');
  const hint = document.getElementById('dateHint');
  const day = 86400000;
  function updateDates() {
    if (arrival.value) {
      const after = n => new Date(arrival.valueAsNumber + n * day).toISOString().slice(0, 10);
      departure.min = after(1);
      departure.max = after(365);
    }
    const nights = (departure.valueAsNumber - arrival.valueAsNumber) / day;
    document.getElementById('stayLength').value = nights > 0 && nights <= 365 ? nights + ' 晚' : '请选择日期';
    if (!layout) return;
    const changed = arrival.value !== arrival.defaultValue || departure.value !== departure.defaultValue;
    layout.hidden = changed;
    hint.hidden = !changed;
    hint.textContent = changed ? '日期已更改，请重新查询余量和报价。' : '';
  }
  arrival.addEventListener('change', () => {
    if (arrival.value && departure.value <= arrival.value) departure.valueAsNumber = arrival.valueAsNumber + day;
    updateDates();
  });
  search.addEventListener('input', updateDates);
  updateDates();
  if (!summary) return;

  const nights = Number(layout.dataset.nights);
  const rooms = Array.from(layout.querySelectorAll('.suite:not(.sold-out)')).map(card => ({
    card, name:card.querySelector('h3').textContent, id:card.dataset.id,
    output:card.querySelector('output'), qty:0,
    rate:Number(card.dataset.rate.replace('.', '')), deposit:Number(card.dataset.deposit.replace('.', ''))
  }));
  const lines = document.getElementById('selectedRooms');
  const clear = document.getElementById('clearRooms');
  const jump = document.getElementById('jumpToSummary');
  const money = cents => '¥' + (cents / 100).toFixed(2);
  const requests = () => rooms.filter(r => r.qty).map(r => ({room_type_id:r.id, quantity:r.qty}));
  function render() {
    let total = 0, deposit = 0;
    const count = rooms.reduce((sum,r) => sum + r.qty, 0);
    lines.replaceChildren();
    rooms.forEach(r => {
      r.output.value = r.qty;
      r.card.classList.toggle('chosen', r.qty > 0);
      r.card.querySelector('[data-step="-1"]').disabled = !r.qty;
      r.card.querySelector('[data-step="1"]').disabled = r.qty >= Number(r.output.dataset.limit) || count >= 100;
      if (!r.qty) return;
      const fee = r.rate * r.qty * nights;
      total += fee;
      deposit += r.deposit * r.qty;
      const line = document.createElement('div'), price = document.createElement('span');
      price.textContent = money(fee);
      line.append(r.name + ' × ' + r.qty, price);
      lines.append(line);
    });
    if (!count) lines.textContent = '点击房型旁的 + 选择间数';
    document.getElementById('estimatedRate').textContent = money(total);
    document.getElementById('depositHint').textContent = count ? '建议押金 ' + money(deposit) + '，不计入房费。' : '入住押金另计，离店时多退少补。';
    jump.hidden = clear.hidden = !count;
    jump.textContent = count + ' 间 · ' + nights + ' 晚　' + money(total) + '　查看预订 ↓';
    if (form) form.querySelector('button').disabled = !count;
  }
  rooms.forEach(r => r.card.querySelectorAll('[data-step]').forEach(btn => {
    btn.onclick = () => { r.qty += Number(btn.dataset.step); render(); };
  }));
  clear.onclick = () => { rooms.forEach(r => r.qty = 0); render(); };
  // 仅在本标签页保留登录前的日期和房型数量，重新按服务端余量核对。
  const draftKey = 'homing.booking';
  if (!form) {
    document.querySelectorAll('.guest-links a, .booking-summary a').forEach(link => {
      if (!/hotelPortal\/(login|register)/.test(link.href)) return;
      link.addEventListener('click', () => {
        try {
          sessionStorage.setItem(draftKey, JSON.stringify({time:Date.now(), checkin:arrival.value, checkout:departure.value, rooms:requests()}));
        } catch (_) { /* 浏览器可禁用本地存储 */ }
      });
    });
    render();
    return;
  }
  try {
    const draft = JSON.parse(sessionStorage.getItem(draftKey));
    if (draft && Date.now() - draft.time < 1800000 && draft.checkin >= arrival.min) {
      if (!location.search.includes('checkin=') && (arrival.value !== draft.checkin || departure.value !== draft.checkout)) {
        arrival.value = draft.checkin; departure.value = draft.checkout; search.submit(); return;
      }
      if (draft.checkin === arrival.value && draft.checkout === departure.value) {
        for (const r of rooms) {
          const item = draft.rooms.find(x => x.room_type_id === r.id);
          if (item && Number.isInteger(item.quantity) && item.quantity > 0 && item.quantity <= Number(r.output.dataset.limit)) r.qty = item.quantity;
        }
        if (draft.rooms.length) {
          hint.hidden = false;
          hint.textContent = '已重新核对余量，请确认房型、间数及价格。';
        }
      }
    }
    sessionStorage.removeItem(draftKey);
  } catch (_) { /* 无可恢复的选择 */ }
  render();
  const group = form.elements.group_name;
  const changeType = () => {
    const team = form.elements.order_type.value === 'group';
    group.parentElement.hidden = group.disabled = !team;
    group.required = team;
  };
  form.elements.order_type.onchange = changeType;
  changeType();
  let key = HotelApp.newRequestKey('portal');
  form.onsubmit = function(e) {
    e.preventDefault();
    updateDates();
    if (layout.hidden || !requests().length) return;
    const payload = Object.fromEntries(new FormData(form));
    payload.request_key = key;
    payload.planned_checkin_date = arrival.value;
    payload.planned_checkout_date = departure.value;
    payload.room_requests = requests();
    HotelApp.postJson(form.action, payload, {button:form.querySelector('button'), notice:document.getElementById('portalNotice')})
      .then(() => { location.href = form.dataset.orders; })
      .catch(err => { if (err && err.success === false) key = HotelApp.newRequestKey('portal'); });
  };
})();
