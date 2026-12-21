(function (window, document) {
  'use strict';

  function getCsrfToken() {
    var meta = document.querySelector('meta[name="hotel-csrf"]');
    return meta ? meta.getAttribute('content') : '';
  }

  function newRequestKey(prefix) {
    var p = prefix || 'rk';
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return p + '-' + window.crypto.randomUUID();
    }
    return p + '-' + Date.now() + '-' + Math.random().toString(16).slice(2, 10);
  }

  function showNotice(container, ok, msg) {
    if (!container) return;
    container.innerHTML = '';
    var div = document.createElement('div');
    div.className = 'alert ' + (ok ? 'alert-ok' : 'alert-err');
    div.textContent = msg;
    container.appendChild(div);
  }

  function clearFieldErrors(form) {
    if (!form) return;
    form.querySelectorAll('.ferr[data-err-for]').forEach(function (el) {
      el.textContent = '';
    });
  }

  function applyFieldErrors(form, errors) {
    if (!form || !errors) return;
    Object.keys(errors).forEach(function (k) {
      var el = form.querySelector('.ferr[data-err-for="' + k + '"]');
      if (el) el.textContent = errors[k];
    });
  }

  /**
   * 统一 POST JSON 请求：附带 CSRF、幂等 request_key（重试沿用同一 key），并防重提交
   */
  function postJson(url, payload, opts) {
    opts = opts || {};
    var btn = opts.button || null;
    var notice = opts.notice || null;
    var form = opts.form || null;
    if (btn) btn.disabled = true;
    clearFieldErrors(form);

    if (!payload.request_key && !payload.settle_request_key) {
      payload.request_key = newRequestKey(opts.keyPrefix || 'act');
    }

    return fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': getCsrfToken()
      },
      body: JSON.stringify(payload)
    })
      .then(function (resp) {
        return resp.json().then(function (body) {
          return { status: resp.status, body: body };
        });
      })
      .then(function (res) {
        if (btn) btn.disabled = false;
        if (res.body && res.body.success) {
          if (notice) showNotice(notice, true, res.body.message || '操作成功');
          return res.body;
        }
        var errMsg = (res.body && res.body.message) ? res.body.message : '操作失败';
        if (notice) showNotice(notice, false, errMsg);
        if (res.body && res.body.errors) {
          applyFieldErrors(form, res.body.errors);
        }
        throw res.body;
      })
      .catch(function (err) {
        if (btn) btn.disabled = false;
        if (err && typeof err.success === 'boolean') throw err;
        if (notice) showNotice(notice, false, '网络通信异常，可保持原提交重试（不重复扣款或建单）');
        throw err;
      });
  }

  window.HotelApp = {
    getCsrfToken: getCsrfToken,
    newRequestKey: newRequestKey,
    showNotice: showNotice,
    postJson: postJson
  };
})(window, document);
