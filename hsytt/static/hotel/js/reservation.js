(function () {
  'use strict';
  const form = document.getElementById('resForm');
  const get = id => document.getElementById(id);
  const arrival = get('res_in'), departure = get('res_out');
  const typeFilter = get('res_rt'), search = get('resSearch');
  const box = get('availRoomsBox'), status = get('resAvailability');
  const submit = form.querySelector('[type=submit]'), notice = get('resCreateNotice');
  const params = new URLSearchParams(location.search);
  const selected = new Set();
  let pendingIds = new Set(params.has('room') ? [params.get('room')] : []);
  let groups = [], nights = 0, query, saving = false;
  let requestKey = HotelApp.newRequestKey('res');
  const money = cents => '¥' + (cents / 100).toFixed(2).replace(/\.00$/, '');

  function syncOrderType() {
    const group = get('res_otype').value === 'group';
    get('resGroupField').hidden = !group;
    form.elements.group_name.disabled = !group;
    form.elements.group_name.required = group;
  }
  get('res_otype').addEventListener('change', syncOrderType);
  syncOrderType();

  function filterRooms() {
    const keyword = search.value.trim().toLowerCase();
    let visible = 0, available = 0;
    groups.forEach(group => {
      const matchesType = !typeFilter.value || typeFilter.value === group.id;
      let matches = 0;
      group.rooms.forEach(room => {
        room.button.hidden = !matchesType || !room.keyword.includes(keyword);
        if (!room.button.hidden) matches++;
      });
      group.card.hidden = !matches;
      visible += matches;
      available += Math.min(matches, group.limit);
    });
    get('resStock').hidden = !visible;
    get('resStock').textContent = `${nights} 晚 · 可订 ${available} 间`;
    get('resResetFilter').hidden = !typeFilter.value && !keyword;
    if (nights) {
      status.textContent = visible ? '' : groups.length ? '没有符合筛选条件的房间。' : '所选日期暂无可订客房，请调整日期。';
    }
    box.hidden = !visible;
    box.scrollTop = 0;
  }
  typeFilter.addEventListener('change', filterRooms);
  search.addEventListener('input', filterRooms);
  search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
  get('resResetFilter').onclick = () => {
    typeFilter.value = search.value = '';
    filterRooms();
  };

  function toggleRoom(room) {
    if (selected.has(room)) selected.delete(room);
    else selected.add(room);
    renderSelection();
  }

  function renderSelection() {
    groups.forEach(group => {
      const count = group.rooms.filter(room => selected.has(room)).length;
      group.card.classList.toggle('has-selection', count > 0);
      group.card.querySelector('.res-quota').textContent = `本房型可订 ${group.limit} 间` + (count ? ` · 已选 ${count} 间` : '');
      group.rooms.forEach(room => {
        const active = selected.has(room);
        room.button.setAttribute('aria-pressed', String(active));
        room.button.disabled = !active && (count >= group.limit || selected.size >= 100);
      });
    });
    const list = get('resSelected');
    list.replaceChildren();
    let total = 0;
    selected.forEach(room => {
      total += room.rate * nights;
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.setAttribute('aria-label', '移除' + room.label);
      remove.textContent = room.number + ' ×';
      remove.onclick = () => toggleRoom(room);
      list.append(remove);
    });
    if (!selected.size) list.textContent = '尚未选择客房';
    const count = `已选 ${selected.size} 间` + (nights ? ` · ${nights} 晚` : '');
    get('resCount').textContent = count;
    get('resTotal').textContent = money(total);
    get('resJump').textContent = `${count}　${money(total)}　填写预订 ↓`;
    get('resJump').hidden = get('resClear').hidden = !selected.size;
    submit.disabled = saving || !selected.size || !nights;
  }
  get('resClear').onclick = () => { selected.clear(); renderSelection(); };

  function showRooms(data) {
    nights = data.nights;
    const byType = new Map();
    for (const row of data.rooms) {
      const id = String(row.room_type_id);
      const type = data.room_types[id];
      if (!type.available_count) continue;
      if (!byType.has(id)) {
        const card = get('resRoomType').content.firstElementChild.cloneNode(true);
        const rate = Math.round(Number(type.nightly_rate) * 100);
        card.querySelector('h3').textContent = row.type_name;
        card.querySelector('.res-rate').textContent = money(rate) + ' / 晚';
        card.querySelector('.res-beds').textContent = [row.bed_description, `最多 ${row.max_guests} 人`].filter(Boolean).join(' · ');
        byType.set(id, {id, card, rate, rooms:[], limit:type.available_count});
      }
      const group = byType.get(id);
      const place = [row.building, row.floor ? row.floor + '层' : ''].filter(Boolean).join(' · ');
      const button = document.createElement('button');
      button.type = 'button';
      const number = document.createElement('strong'), caption = document.createElement('small');
      number.textContent = row.room_no;
      caption.textContent = place;
      button.append(number, caption);
      const label = `${row.room_no} 房，${place}，${row.type_name}，每晚 ${money(group.rate)}`;
      button.setAttribute('aria-label', label);
      const room = {id:String(row.id), number:row.room_no, label, rate:group.rate, button,
        keyword:`${row.room_no} ${place}`.toLowerCase()};
      button.onclick = () => toggleRoom(room);
      group.rooms.push(room);
      group.card.querySelector('.res-numbers').append(button);
    }
    groups = Array.from(byType.values());
    for (const group of groups) {
      group.limit = Math.min(group.limit, group.rooms.length);
      group.rooms.filter(room => pendingIds.has(room.id)).slice(0, group.limit).forEach(room => selected.add(room));
      box.append(group.card);
    }
    filterRooms();
    renderSelection();
    if (pendingIds.size > selected.size) {
      HotelApp.showNotice(notice, false, '部分房间已不可订，请重新核对已选房间。');
    }
    pendingIds.clear();
  }

  async function refreshRooms() {
    if (query) query.abort();
    const current = query = new AbortController();
    // 连续修改日期时，仅在最新查询返回后恢复仍有名额的房号。
    if (nights) pendingIds = new Set(Array.from(selected, room => room.id));
    selected.clear();
    groups = [];
    nights = 0;
    box.replaceChildren();
    box.hidden = get('resStock').hidden = true;
    notice.replaceChildren();
    form.querySelectorAll('.ferr').forEach(error => { error.textContent = ''; });
    renderSelection();
    if (!arrival.value || !departure.value || !arrival.validity.valid || !departure.validity.valid) {
      status.textContent = '请选择有效日期，离店须晚于入住，最多预订 365 晚。';
      return;
    }
    const url = new URL(form.dataset.available, location.href);
    url.searchParams.set('checkin', arrival.value);
    url.searchParams.set('checkout', departure.value);
    status.textContent = '正在查询余房…';
    try {
      const response = await fetch(url, {headers:{Accept:'application/json'}, cache:'no-store', signal:current.signal});
      const result = await response.json();
      if (current.signal.aborted) return;
      if (!result.success) { status.textContent = result.message; return; }
      showRooms(result.data);
    } catch (error) {
      if (!current.signal.aborted) status.textContent = '余房查询失败，请点击“刷新余房”重试。';
    }
  }

  function updateDates() {
    if (arrival.value) {
      const after = days => new Date(arrival.valueAsNumber + days * 86400000).toISOString().slice(0, 10);
      departure.min = after(1);
      departure.max = after(365);
      if (departure.value && departure.value <= arrival.value) departure.value = departure.min;
    }
    refreshRooms();
  }
  arrival.addEventListener('input', updateDates);
  departure.addEventListener('input', refreshRooms);
  get('btnQueryAvail').onclick = refreshRooms;
  if (params.has('room') && params.get('type')) typeFilter.value = params.get('type');
  updateDates();

  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (submit.disabled) return;
    const payload = Object.fromEntries(new FormData(form));
    payload.room_ids = Array.from(selected, room => room.id);
    payload.request_key = requestKey;
    saving = submit.disabled = true;
    try {
      await HotelApp.postJson(form.action, payload, {form, notice});
      setTimeout(() => location.reload(), 600);
    } catch (error) {
      if (error && error.message && !error.message.includes('重复请求')) requestKey = HotelApp.newRequestKey('res');
      saving = false;
      renderSelection();
    }
  });
})();
