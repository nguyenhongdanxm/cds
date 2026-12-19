/* Explicit drag scope; saving still goes through the existing validated move/swap actions. */
(function () {
  'use strict';
  var host = document.querySelector('.wb-display-controls');
  if (!host || typeof allEntries === 'undefined') return;
  var details = document.createElement('details'); details.className = 'wb-drag-controls';
  var summary = document.createElement('summary'); summary.textContent = 'Kéo thả'; details.appendChild(summary);
  var box = document.createElement('div'); box.className = 'wb-drag-options'; details.appendChild(box);
  function checkbox(id, text) {
    var label = document.createElement('label'), input = document.createElement('input'); input.type = 'checkbox'; input.id = id;
    label.append(input, document.createTextNode(' ' + text)); box.appendChild(label); return input;
  }
  var enabled = checkbox('editorFreeDrag', 'Bật kéo thả tự do theo phạm vi');
  function select(id, text, values) {
    var label = document.createElement('label'); label.textContent = text;
    var input = document.createElement('select'); input.id = id; input.className = 'form-select form-select-sm';
    values.forEach(function (pair) { var option = document.createElement('option'); option.value = pair[0]; option.textContent = pair[1]; input.appendChild(option); });
    label.appendChild(input); box.appendChild(label); return input;
  }
  var subjects = Array.from(new Set(allEntries.map(function (e) { return e.subject; }))).sort(function (a,b) { return a.localeCompare(b,'vi'); });
  var subject = select('editorDragSubject', 'Môn được kéo', [['','Tất cả môn']].concat(subjects.map(function (s) { return [s,s]; })));
  var day = select('editorDragDay', 'Thứ nguồn', [['','Tất cả ngày']].concat(days.map(function (d) { return [String(d), d === 8 ? 'Chủ nhật' : 'Thứ ' + d]; })));
  var locks = checkbox('editorDragLocked', 'Cho kéo cả tiết khóa tay trong phạm vi');
  var help = document.createElement('p'); help.className = 'small text-muted mb-1'; help.textContent = 'Giữ tiết cố định, ô bận, ràng buộc môn/phòng và chặn trùng GV/lớp. Chỉ lưu khi thả vào ô hợp lệ; có thể Hoàn tác.'; box.appendChild(help);
  var status = document.createElement('div'); status.id = 'editorDragStatus'; status.className = 'small'; status.setAttribute('role','status'); box.appendChild(status);
  host.appendChild(details);
  var buttons = Array.from(document.querySelectorAll('.lesson[data-entry]')).filter(function (b) { return !b.closest('.teacher-preview-card'); });
  function entryFor(button) { try { var e = JSON.parse(button.dataset.entry); return Object.assign({}, allEntries.find(function (x) { return x.activity_id === (e.activity_id || e.id); }) || {}, e); } catch (_) { return null; } }
  function matches(entry) { return entry && (!subject.value || entry.subject === subject.value) && (!day.value || String(entry.day) === day.value); }
  function allowed(entry) { return matches(entry) && !entry.fixed_day && (!entry.locked || locks.checked); }
  var originalMark = window.markTargets;
  if (originalMark) window.markTargets = function (entry, button, source) {
    if (enabled.checked && source !== 'unplaced' && !allowed(entry)) { clearTargets(); selected = null; return; }
    originalMark(entry, button, source);
    // A swap must keep both lessons inside the chosen scope and respect the lock option.
    if (enabled.checked) editableCells().forEach(function (cell) {
      if (cell.dataset.action !== 'swap') return;
      var other = allEntries.find(function (e) { return e.activity_id === cell.dataset.targetId; });
      if (!allowed(other)) { delete cell.dataset.action; delete cell.dataset.targetId; cell.classList.remove('swap-ok'); cell.classList.add('move-no'); cell.title = 'Tiết đổi chỗ nằm ngoài phạm vi hoặc đang khóa.'; }
    });
  };
  function refresh() {
    var count = 0;
    subject.disabled = day.disabled = locks.disabled = !enabled.checked;
    buttons.forEach(function (button) {
      var entry = entryFor(button); if (!entry) return;
      button.draggable = enabled.checked ? allowed(entry) : !entry.locked && !entry.fixed_day;
      button.classList.toggle('wb-drag-ready', enabled.checked && button.draggable);
      if (button.draggable) count++;
    });
    if (typeof clearTargets === 'function') { clearTargets(); selected = null; }
    status.textContent = enabled.checked ? count + ' tiết trên màn hình có thể kéo. Chế độ tự tắt khi tải lại trang.' : 'Kéo thả thường giữ nguyên; bật để chọn môn/thứ và cho phép kéo tiết khóa tay.';
    summary.textContent = enabled.checked ? 'Kéo thả: Bật' : 'Kéo thả';
  }
  buttons.forEach(function (button) {
    button.addEventListener('dragstart', function (event) {
      if (!enabled.checked) return;
      var entry = entryFor(button);
      event.stopImmediatePropagation();
      if (!allowed(entry)) { event.preventDefault(); return; }
      renderTeacherPreview(entry.teacher); window.markTargets(entry, button, 'placed'); button.classList.add('dragging');
      if (event.dataTransfer) { event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', String(entry.activity_id || entry.id)); }
    }, true);
  });
  [enabled,subject,day,locks].forEach(function (input) { input.addEventListener('change',refresh); });
  refresh();
})();
