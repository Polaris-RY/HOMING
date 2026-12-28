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

  /** JSON 提交共用 CSRF、按钮状态和错误提示；业务传入的请求标识优先。 */
  async function postJson(url, payload, opts = {}) {
    const {button, notice, form} = opts;
    if (button) button.disabled = true;
    clearFieldErrors(form);

    if (!payload.request_key && !payload.settle_request_key) {
      payload.request_key = newRequestKey(opts.keyPrefix || 'act');
    }

    let result;
    try {
      const response = await fetch(url, {
        method: 'POST',
        headers: {'Content-Type':'application/json', Accept:'application/json', 'X-CSRF-Token':getCsrfToken()},
        body: JSON.stringify(payload)
      });
      result = await response.json();
    } catch (error) {
      showNotice(notice, false, '网络通信异常，可保持原提交重试（不重复扣款或建单）');
      throw error;
    } finally {
      if (button) button.disabled = false;
    }
    if (!result || !result.success) {
      showNotice(notice, false, result && result.message || '操作失败');
      applyFieldErrors(form, result && result.errors);
      throw result;
    }
    showNotice(notice, true, result.message || '操作成功');
    return result;
  }

  // 单值表单通用流程；多房间、同住人和文件上传保留各自的组装方式。
  function bindJsonForm(form, url, options = {}) {
    if (!form) return;
    const {notice, keyPrefix, confirm, onSuccess, delay = 500} = options;
    let requestKey;
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const button = event.submitter || form.querySelector('button[type=submit]');
      if (button && button.disabled) return;
      const payload = Object.fromEntries(new FormData(form));
      if (confirm && !confirm(payload)) return;
      if (keyPrefix) {
        requestKey = requestKey || newRequestKey(keyPrefix);
        payload.request_key = requestKey;
      }
      let result;
      try {
        result = await postJson(url, payload, {form, button, notice});
      } catch (error) {
        // 只有服务端明确拒绝才更换标识；网络中断后重试复用同一标识。
        if (error && error.success === false && error.message && !error.message.includes('重复请求')) requestKey = null;
        return;
      }
      requestKey = null;
      if (onSuccess) onSuccess(result);
      else {
        if (button) button.disabled = true;
        setTimeout(() => window.location.reload(), delay);
      }
    });
  }

  window.HotelApp = {
    getCsrfToken: getCsrfToken,
    newRequestKey: newRequestKey,
    showNotice: showNotice,
    bindJsonForm: bindJsonForm,
    postJson: postJson
  };
})(window, document);
