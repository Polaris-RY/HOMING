// 只用于已经完整加载的表格；历史记录由服务端先查询后分页。
document.querySelectorAll('table[data-filter]').forEach(table => {
  const rows = Array.from(table.tBodies[0].rows);
  const bar = document.createElement('div');
  bar.className = 'table-filter no-print';
  const field = document.createElement('input');
  field.type = 'search';
  field.placeholder = table.dataset.filter;
  field.setAttribute('aria-label', table.dataset.filter);
  const count = document.createElement('output');
  bar.append(field, count);
  const container = table.parentElement;
  if (container.classList.contains('scroll') && !container.classList.contains('panel')) container.before(bar);
  else table.before(bar);
  function update() {
    const query = field.value.trim().toLowerCase();
    let matches = 0;
    for (const row of rows) {
      row.hidden = !row.textContent.toLowerCase().includes(query);
      if (!row.hidden) matches++;
    }
    count.textContent = matches ? `${matches} / ${rows.length} 条` : '没有匹配的记录';
  }
  field.oninput = update;
  update();
});
