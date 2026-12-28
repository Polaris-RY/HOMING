(function () {
  'use strict';
  const form = document.getElementById('checkinForm');
  const rules = JSON.parse(form.dataset.documentRules);
  let rowId = 0;

  function documentError(type, number) {
    const rule = rules.types[type];
    if (!rule) return '请选择有效的证件类型';
    if (!number) return '请填写证件号码';
    if (!new RegExp('^' + rule.pattern + '$', 'u').test(number)) return rule.hint;
    if (type !== 'id_card') return /^[0-9]{17}[0-9Xx]$/.test(number) ? '居民身份证号码请选择身份证类型' : '';
    if (!rules.regions.includes(Number(number.slice(0, 2)))) return '身份证地区码无效，请核对前两位';
    const birth = number.slice(6, 14);
    const date = new Date(Date.UTC(+birth.slice(0, 4), +birth.slice(4, 6) - 1, +birth.slice(6)));
    if (birth < '19000101' || birth > rules.today || date.toISOString().slice(0, 10).replace(/-/g, '') !== birth) {
      return '身份证出生日期无效或晚于今天';
    }
    if (number.slice(14, 17) === '000') return '身份证顺序码不能为 000';
    const sum = rules.weights.reduce((total, weight, i) => total + Number(number[i]) * weight, 0);
    if (number[17].toUpperCase() !== rules.check[sum % 11]) return '身份证校验码不匹配，请核对完整号码';
    return birth > rules.cutoff ? '本系统仅受理入住营业日已满 18 周岁的住客' : '';
  }

  function showError(row, message) {
    const input = row.querySelector('.g-dno');
    input.setCustomValidity(message);
    input.setAttribute('aria-invalid', String(Boolean(message)));
    row.querySelector('.g-doc-error').textContent = message;
  }

  function validate(row) {
    const type = row.querySelector('.g-dtype').value;
    const input = row.querySelector('.g-dno');
    const number = input.value.trim();
    const error = documentError(type, number);
    if (!error) input.value = type === 'id_card' ? number.toUpperCase() : number;
    showError(row, error);
    return !error;
  }

  function prepareRow(row) {
    const input = row.querySelector('.g-dno'), type = row.querySelector('.g-dtype');
    const birth = row.querySelector('.g-birth');
    birth.addEventListener('input', () => birth.setCustomValidity(birth.validity.rangeOverflow ? '入住营业日须满 18 周岁' : ''));
    const errorId = 'docError' + (++rowId);
    row.querySelector('.g-doc-error').id = errorId;
    input.setAttribute('aria-describedby', errorId);
    function updateType() {
      birth.closest('label').hidden = birth.disabled = type.value === 'id_card';
      birth.required = !birth.disabled;
      birth.value = '';
      birth.setCustomValidity('');
      input.placeholder = rules.types[type.value].hint;
      if (input.value) validate(row);
      else showError(row, '');
    }
    updateType();
    type.addEventListener('change', updateType);
    input.addEventListener('input', () => {
      if (input.value.trim().length >= 18 && type.value === 'id_card') validate(row);
      else showError(row, '');
    });
    input.addEventListener('blur', () => validate(row));
    input.addEventListener('invalid', () => {
      if (input.validity.valueMissing) showError(row, '请填写证件号码');
    });
  }

  function checkDocument(row) {
    if (validate(row)) return row.querySelector('.g-birth').reportValidity();
    row.querySelector('.g-dno').reportValidity();
    return false;
  }

  function checkGuests() {
    const seen = new Set();
    for (const row of form.querySelectorAll('.js-guest-row')) {
      if (!checkDocument(row)) return false;
      const input = row.querySelector('.g-dno');
      const key = row.querySelector('.g-dtype').value + ':' + input.value.toUpperCase();
      if (seen.has(key)) {
        input.setCustomValidity('同一订单中不能重复登记同一证件');
        input.reportValidity();
        input.setCustomValidity('');
        return false;
      }
      seen.add(key);
    }
    return true;
  }

  form.querySelectorAll('.js-guest-row').forEach(prepareRow);
  window.GuestInput = {prepareRow, checkDocument, checkGuests};
})();
