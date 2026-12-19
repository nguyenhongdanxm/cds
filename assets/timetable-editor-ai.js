(function () {
  'use strict';
  var panel = document.getElementById('sideAi');
  if (!panel) return;
  if (panel.dataset.open === '1') document.querySelector('[data-side="ai"]')?.click();
  var form = document.getElementById('editorAiCommandForm');
  var selectedId = '';
  document.querySelectorAll('.lesson[data-entry]').forEach(function (button) {
    button.addEventListener('click', function () {
      try {
        var entry = JSON.parse(button.dataset.entry);
        selectedId = String(entry.activity_id || entry.id || '');
        document.getElementById('editorAiSelection').textContent = 'Tiết đang chọn: ' + button.innerText.trim().replace(/\s+/g, ' ');
      } catch (_) { selectedId = ''; }
    });
  });
  form?.addEventListener('submit', function () {
    var values = {ai_scope: document.getElementById('editorAiScope')?.value || 'screen', ai_view_mode: panel.dataset.mode || '', ai_view_class: panel.dataset.class || '', ai_view_teacher: panel.dataset.teacher || '', ai_selected_id: selectedId};
    Object.keys(values).forEach(function (name) {
      var input = form.querySelector('[name="' + name + '"]');
      if (!input) { input = document.createElement('input'); input.type = 'hidden'; input.name = name; form.appendChild(input); }
      input.value = values[name];
    });
  });
  document.getElementById('editorAiCheck')?.addEventListener('click', function () {
    document.getElementById('editorAiCommand').value = 'Kiểm tra lỗi TKB';
    form.requestSubmit();
  });
  [form, document.getElementById('editorAiApplyForm')].forEach(function (item) {
    item?.addEventListener('submit', function () {
      item.querySelectorAll('button').forEach(function (button) { button.disabled = true; });
      document.getElementById('editorAiProgress').textContent = item === form
        ? 'Đang hiểu yêu cầu và kiểm tra lịch. Chưa áp dụng thay đổi…'
        : 'Đang kiểm tra lại và lưu bản nháp…';
    });
  });
})();

