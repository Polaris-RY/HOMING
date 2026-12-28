document.querySelectorAll('.complaint-form').forEach(form => {
  const {complaint_type: type, problem_location: position, photo, description} = form.elements;
  const notice = form.querySelector('[role=status]');
  const submit = form.querySelector('button[type=submit]');
  function updateRequirements() {
    const needsPhoto = type.value !== 'other';
    position.closest('label').hidden = position.disabled = !needsPhoto;
    position.required = photo.required = needsPhoto;
  }
  type.onchange = updateRequirements;
  updateRequirements();
  photo.onchange = () => {
    const image = photo.files[0];
    photo.setCustomValidity(image && image.size > 5 * 1024 * 1024 ? '图片不能超过 5 MB' : '');
  };
  description.oninput = () => description.setCustomValidity(description.value.trim() ? '' : '请填写问题描述');
  form.onsubmit = async event => {
    event.preventDefault();
    if (submit.disabled) return;
    submit.disabled = true;
    try {
      const response = await fetch(form.action, {method:'POST',headers:{Accept:'application/json'},body:new FormData(form)});
      const result = await response.json();
      if (!response.ok || !result.success) {
        HotelApp.showNotice(notice,false,result.message || '提交失败，请重新核对。');
        if (response.status === 409 || response.status === 404) {
          const refresh = document.createElement('button');
          refresh.type = 'button';
          refresh.className = 'btn btn-ghost';
          refresh.textContent = '刷新我的订单';
          refresh.onclick = () => window.location.reload();
          notice.append(refresh);
        } else submit.disabled = false;
        return;
      }
      HotelApp.showNotice(notice,true,result.message);
      history.replaceState(null,'','#service-' + result.data.id);
      window.location.reload();
    } catch (error) {
      submit.disabled = false;
      HotelApp.showNotice(notice,false,'暂时无法确认提交结果，请刷新订单查看服务记录。');
    }
  };
});
