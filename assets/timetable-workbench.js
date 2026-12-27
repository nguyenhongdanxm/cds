/* Display controls only. This file never submits forms, calls APIs or writes timetable data. */
(function () {
  'use strict';
  var app = document.querySelector('.ttb-editor-workbench .app');
  if (!app) return;
  var compare = document.getElementById('workbenchCompareToggle');
  var preview = app.querySelector('.teacher-preview-card');
  if (preview) preview.id = 'workbenchTeacherPreview';
  compare?.addEventListener('click', function () {
    var hidden = app.classList.toggle('wb-compare-hidden');
    compare.setAttribute('aria-expanded', String(!hidden));
    compare.textContent = hidden ? 'Hiện bảng' : 'Ẩn bảng';
  });
  var area = app.querySelector('.schedule-area.dual');
  function fitComparison() {
    if (area) area.classList.toggle('wb-compare-beside', area.clientWidth >= 950 && window.innerWidth > 1000);
  }
  if (area && window.ResizeObserver) new ResizeObserver(fitComparison).observe(area);
  window.addEventListener('resize', fitComparison);
  fitComparison();
  var search = document.getElementById('workbenchSearch');
  var rail = document.getElementById('workbenchEntities');
  var empty = document.getElementById('workbenchEntityEmpty');
  var side = document.getElementById('unplacedDropZone');
  var aiPanel = document.getElementById('sideAi');
  function normalize(value) {
    return String(value || '').toLocaleLowerCase('vi').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').trim();
  }
  function filterEntities() {
    if (!rail || !search) return;
    app.classList.toggle('wb-search-active', Boolean(search.value.trim()));
    var query = normalize(search.value), count = 0;
    rail.querySelectorAll('[data-wb-entity]').forEach(function (item) {
      var visible = normalize(item.dataset.wbEntity).indexOf(query) !== -1;
      item.hidden = !visible;
      if (visible) count++;
    });
    if (empty) empty.hidden = count !== 0;
  }
  search?.addEventListener('input', filterEntities);
  document.addEventListener('keydown', function (event) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && search) {
      event.preventDefault(); search.focus(); search.select();
    }
  });
  document.getElementById('workbenchDensity')?.addEventListener('change', function (event) {
    document.body.classList.remove('wb-density-comfortable', 'wb-density-compact');
    if (['comfortable', 'compact'].indexOf(event.target.value) !== -1) document.body.classList.add('wb-density-' + event.target.value);
  });
  // Store one display preference only; never store school or timetable records.
  var toolsKey = 'cds.tkb.ui.tools';
  try { if (localStorage.getItem(toolsKey) === 'hidden') app.classList.add('wb-tools-collapsed'); } catch (_) {}
  document.documentElement.classList.remove('wb-tools-pref-hidden');
  function rememberTools() {
    try { localStorage.setItem(toolsKey, app.classList.contains('wb-tools-collapsed') ? 'hidden' : 'visible'); } catch (_) {}
  }
  function syncPanelButtons() {
    var collapsed = app.classList.contains('wb-tools-collapsed');
    document.querySelectorAll('[data-wb-panel-toggle]').forEach(function (button) {
      button.setAttribute('aria-expanded', String(!collapsed));
    });
  }
  document.querySelectorAll('[data-wb-panel-toggle]').forEach(function (button) {
    button.addEventListener('click', function () {
      app.classList.toggle('wb-tools-collapsed'); rememberTools(); syncPanelButtons();
    });
  });
  document.getElementById('workbenchAiToggle')?.addEventListener('click', function () {
    app.classList.remove('wb-tools-collapsed'); rememberTools(); syncPanelButtons();
    document.querySelector('[data-side="ai"]')?.click();
    if (window.matchMedia('(max-width: 1000px)').matches) side?.scrollIntoView({block: 'start', behavior: 'auto'});
    document.getElementById('editorAiCommand')?.focus({preventScroll: true});
  });
  function syncSide() {
    if (!side) return;
    var active = side.querySelector('.side-tabs [data-side].active');
    side.classList.toggle('wb-ai-active', active?.dataset.side === 'ai');
    side.querySelectorAll('.side-tabs [data-side]').forEach(function (button) {
      button.setAttribute('aria-pressed', String(button === active));
    });
  }
  side?.querySelectorAll('.side-tabs [data-side]').forEach(function (button) { button.addEventListener('click', syncSide); });
  syncSide(); syncPanelButtons();
  // Open explanatory panels only on explicit navigation; never save timetable data.
  document.querySelectorAll('[data-side-open]').forEach(function (button) {
    button.addEventListener('click', function () {
      var target = button.dataset.sideOpen;
      if (target === 'diagnostics') {
        var scopeFilter = document.getElementById('diagnosticScope');
        if (scopeFilter) scopeFilter.checked = false;
        var diagnosticSearch = document.getElementById('diagnosticSearch');
        if (diagnosticSearch) diagnosticSearch.value = '';
        var kindFilter = document.getElementById('diagnosticKind');
        if (kindFilter) kindFilter.value = '';
        filterDiagnostics();
      }
      side?.querySelector('.side-tabs [data-side="' + target + '"]')?.click();
      if (target === 'diagnostics') document.getElementById('sideDiagnostics').scrollTop = 0;
      document.getElementById(target === 'diagnostics' ? 'diagnosticsTitle' : 'unplacedSearch')?.focus({preventScroll: true});
    });
  });
  var diagnostics = document.querySelector('.wb-diagnostics');
  function filterDiagnostics() {
    if (!diagnostics) return;
    var query = normalize(document.getElementById('diagnosticSearch')?.value);
    var kind = document.getElementById('diagnosticKind')?.value || '';
    var scoped = Boolean(document.getElementById('diagnosticScope')?.checked);
    var cards = diagnostics.querySelectorAll('[data-diagnostic-kind]'), count = 0;
    cards.forEach(function (card) {
      var classes = JSON.parse(card.dataset.diagnosticClasses || '[]');
      var teachers = JSON.parse(card.dataset.diagnosticTeachers || '[]');
      var inScope = diagnostics.dataset.diagnosticMode === 'class' ? classes.includes(diagnostics.dataset.diagnosticClass) : teachers.includes(diagnostics.dataset.diagnosticTeacher);
      var visible = (!kind || card.dataset.diagnosticKind === kind) && (!query || normalize(card.textContent).includes(query)) && (!scoped || inScope);
      card.hidden = !visible; if (visible) count++;
    });
    var result = document.getElementById('diagnosticResultCount');
    if (result) result.textContent = count + ' / ' + cards.length + ' nhóm lỗi';
    var noResults = document.getElementById('diagnosticEmpty');
    if (noResults) noResults.hidden = count !== 0;
  }
  ['diagnosticSearch', 'diagnosticKind', 'diagnosticScope'].forEach(function (id) {
    var input = document.getElementById(id);
    input?.addEventListener(id === 'diagnosticSearch' ? 'input' : 'change', filterDiagnostics);
  });
  filterDiagnostics();
  if (new URL(window.location.href).searchParams.get('diagnostics') === '1') {
    side?.querySelector('.side-tabs [data-side="diagnostics"]')?.click();
  }
  if (aiPanel) {
    var field = document.getElementById('editorAiCommand');
    var prompts = document.createElement('div'); prompts.className = 'wb-ai-prompts';
    prompts.setAttribute('aria-label', 'Điền yêu cầu mẫu, chưa gửi');
    var mode = aiPanel.dataset.mode;
    var scope = mode === 'teacher' ? 'giáo viên ' + aiPanel.dataset.teacher : mode === 'class' ? 'lớp ' + aiPanel.dataset.class : 'toàn trường';
    [['Kiểm tra lịch', 'Kiểm tra lỗi TKB'], ['Xếp tiết còn thiếu', 'Xếp tiết còn thiếu ' + scope], ['Giảm tiết trống', mode === 'teacher' ? 'Giảm tiết trống cho ' + scope : 'Giảm tiết trống cho toàn trường']].forEach(function (item) {
      var button = document.createElement('button'); button.type = 'button'; button.textContent = item[0];
      button.title = 'Điền nội dung để xem lại trước khi gửi';
      button.addEventListener('click', function () {
        if (!field) return; field.value = item[1].trim(); field.focus({preventScroll: true});
        field.dispatchEvent(new Event('input', {bubbles: true}));
      });
      prompts.appendChild(button);
    });
    aiPanel.insertBefore(prompts, document.getElementById('editorAiCommandForm'));
  }
})();
