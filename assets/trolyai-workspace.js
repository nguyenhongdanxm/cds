(function () {
  'use strict';

  const config = window.CDS_TROLYAI;
  const byId = (id) => document.getElementById(id);
  const assistant = byId('aiAssistant');
  const task = byId('aiTask');
  const input = byId('aiInput');
  const reference = byId('aiReference');
  const status = byId('aiStatus');
  const editor = byId('tw-result-input');
  const submit = byId('aiSubmit');
  const download = byId('aiDownload');
  const followUp = byId('tw-follow-up');
  const saveResult = byId('tw-save-result');
  const saveNote = byId('tw-save-note');
  const copy = byId('aiCopy');
  const speak = byId('tw-speak');
  const template = byId('aiTemplate');
  const today = config.today;
  const workspaceTabs = new Set(['tasks', 'notes', 'history', 'jobs']);
  const queueJob = byId('tw-queue-job');
  const backgroundAssistants = new Set(['vanban', 'phaply', 'dayhoc']);
  let activeTab = 'chat';
  let queue = Promise.resolve();
  let records = {};
  let result;
  let context;
  let pending = false;
  let savedHistory = '';
  const driveForm = byId('tw-drive-form');
  let publishing = false;

  function announce(message, error = false) {
    if (!status) return;
    status.classList.toggle('tw-error', error);
    status.textContent = message;
  }

  function action(label, fn) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'tw-ghost';
    button.textContent = label;
    button.addEventListener('click', fn);
    return button;
  }

  async function jsonResponse(response) {
    const data = await response.json().catch(() => null);
    if (!response.ok || !data?.ok) {
      throw new Error(data?.message || 'Không nhận được phản hồi hợp lệ từ máy chủ CDS.');
    }
    return data;
  }

  function workspace(operation, values = {}) {
    const multipart = values instanceof FormData;
    const payload = { csrf: config.workspaceCsrf, action: operation };
    if (multipart) Object.entries(payload).forEach(([key, value]) => values.set(key, value));
    const request = async () => {
      const response = await fetch('trolyai_workspace_api.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: multipart ? { Accept: 'application/json' }
          : { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: multipart ? values : JSON.stringify({ ...values, ...payload })
      });
      const { data } = await jsonResponse(response);
      if (operation !== 'document.publish' && operation !== 'data.preview') {
        records = data;
        renderLists();
      }
      return data;
    };
    const next = queue.then(request);
    queue = next.catch(() => {});
    return next;
  }

  function mutate(operation, values) {
    return workspace(operation, values).catch((error) => window.alert(error.message));
  }

  function showTab(tab, updateUrl = true) {
    const panel = byId('tw-panel-' + tab);
    if (!panel) return;
    activeTab = tab;
    document.querySelectorAll('.tw-panel').forEach((node) => node.classList.toggle('active', node === panel));
    document.querySelectorAll('.tw-nav').forEach((button) => {
      const selected = button.dataset.tab === tab;
      button.classList.toggle('active', selected);
      if (selected) button.setAttribute('aria-current', 'page');
      else button.removeAttribute('aria-current');
    });
    if (updateUrl) window.history.replaceState(null, '', '#' + tab);
    if (workspaceTabs.has(tab) && byId('tw-task-form')) mutate('list');
  }

  document.querySelectorAll('[data-tab], [data-open-tab]').forEach((button) => {
    button.addEventListener('click', () => showTab(button.dataset.tab || button.dataset.openTab));
  });
  document.querySelectorAll('[data-quick]').forEach((button) => {
    button.addEventListener('click', () => {
      showTab('chat');
      if (!assistant || !Object.hasOwn(config.assistants, button.dataset.quick)) {
        announce('Tài khoản chưa có quyền sử dụng trợ lý này.', true);
        return;
      }
      assistant.value = button.dataset.quick;
      clearContext();
      configure(button.dataset.task);
      input.focus();
    });
  });

  const personalSkills = byId('tw-personal-skills');
  personalSkills?.addEventListener('toggle', () => {
    if (personalSkills.open) mutate('list');
  });
  const skillSearch = byId('tw-builtin-search');
  const skillGroup = byId('tw-builtin-group');
  const skillCards = Array.from(document.querySelectorAll('[data-skill-card]'));
  const searchKey = (value) => value.toLowerCase().replace(/đ/g, 'd')
    .normalize('NFD').replace(/\p{M}/gu, '');

  function filterSkills() {
    const terms = searchKey(skillSearch.value).trim().split(/\s+/);
    let visible = 0;
    for (const card of skillCards) {
      const id = card.dataset.skillCard;
      const skill = config.builtinSkills[id];
      const searchable = searchKey([id, skill.title, skill.description, skill.group_label].join(' '));
      card.hidden = Boolean(skillGroup.value && skill.group !== skillGroup.value)
        || !terms.every((term) => searchable.includes(term));
      if (!card.hidden) visible++;
    }
    byId('tw-builtin-count').textContent = visible + ' kỹ năng';
    byId('tw-builtin-empty').hidden = visible > 0;
  }

  skillSearch?.addEventListener('input', filterSkills);
  skillGroup?.addEventListener('change', filterSkills);
  document.querySelectorAll('[data-builtin-skill]').forEach((button) => {
    button.addEventListener('click', () => {
      const id = button.dataset.builtinSkill;
      const skill = config.builtinSkills[id];
      const card = skillCards.find((item) => item.dataset.skillCard === id);
      if (!assistant || !Object.hasOwn(config.assistants, skill.assistant) || !card) return;
      assistant.value = skill.assistant;
      configure(skill.task);
      useContext(skill.title, card.querySelector('.tw-skill-content').textContent);
    });
  });

  byId('tw-ioffice-import')?.addEventListener('click', () => {
    showTab('tasks');
    byId('tw-import-tasks').open = true;
    byId('tw-task-import').querySelector('input[type="file"]').focus();
  });

  function configure(preferred = task.value) {
    const labels = config.assistants[assistant.value]?.tasks || {};
    task.replaceChildren(...Object.entries(labels).map(([value, label]) => new Option(label, value)));
    if (Object.hasOwn(labels, preferred)) task.value = preferred;
    const dataMode = assistant.value === 'dulieu';
    if (queueJob) queueJob.hidden = !backgroundAssistants.has(assistant.value);
    byId('tw-template-wrap').hidden = assistant.value !== 'vanban';
    byId('tw-data-wrap').hidden = !dataMode;
    ['tw-reference-wrap', 'tw-source-wrap', 'tw-files-wrap'].forEach((id) => {
      byId(id).hidden = dataMode;
    });
    input.placeholder = dataMode ? 'Hỏi về nguồn, lớp và thời gian đã chọn'
      : 'Nhập công việc muốn AI thực hiện';
  }

  const dataControls = {
    data_source: 'aiDataSource', data_from: 'aiDataFrom', data_to: 'aiDataTo', data_class: 'aiDataClass'
  };
  function schoolFilters() {
    return Object.fromEntries(Object.entries(dataControls).map(([key, id]) => [key, byId(id).value]));
  }

  const dataLabels = {
    total: 'Tổng', active: 'Đang công tác', male: 'Nam', female: 'Nữ',
    gender_unknown: 'Chưa khai báo giới tính', classes_with_students: 'Lớp có học sinh',
    by_class: 'Theo lớp', by_ethnicity: 'Theo dân tộc', by_position: 'Theo chức vụ',
    meals: 'Theo bữa', by_day: 'Theo ngày', report_count: 'Số phiếu',
    locked_rice_kg: 'Gạo đã chốt (kg)', meal_total: 'Tổng suất ăn', visits: 'Số lượt',
    unique_students: 'Số học sinh', recorded: 'Tiết đã ghi', signed: 'Đã ký',
    unsigned_recorded: 'Đã ghi, chưa ký', by_teacher: 'Theo giáo viên', by_status: 'Theo trạng thái',
    sang: 'Sáng', trua: 'Trưa', toi: 'Tối', note: 'Ghi chú'
  };
  function metrics(data) {
    const list = document.createElement('dl');
    for (const [key, value] of Object.entries(data)) {
      const label = document.createElement('dt');
      const item = document.createElement('dd');
      label.textContent = dataLabels[key] || key;
      if (value && typeof value === 'object') {
        if (Object.keys(value).length) item.append(metrics(value));
        else item.textContent = 'Không có bản ghi';
      } else {
        item.textContent = typeof value === 'number' ? value.toLocaleString('vi-VN') : String(value ?? '—');
      }
      list.append(label, item);
    }
    return list;
  }

  const preview = byId('tw-data-preview');
  if (preview) {
    const results = byId('tw-data-results');
    let previewVersion = 0;
    Object.values(dataControls).forEach((id) => byId(id).addEventListener('change', () => {
      previewVersion++;
      results.hidden = true;
      results.replaceChildren();
    }));
    preview.addEventListener('click', async () => {
      const version = ++previewVersion;
      preview.disabled = true;
      results.hidden = false;
      results.textContent = 'Đang đọc số liệu CDS…';
      try {
        const snapshot = await workspace('data.preview', schoolFilters());
        if (version !== previewVersion) return;
        results.replaceChildren();
        const stamp = document.createElement('p');
        stamp.className = 'tw-help';
        stamp.textContent = 'Truy xuất ' + new Date(snapshot.retrieved_at).toLocaleString('vi-VN');
        results.append(stamp);
        for (const source of Object.values(snapshot.datasets)) {
          const section = document.createElement('details');
          const title = document.createElement('summary');
          title.textContent = source.label;
          section.append(title);
          section.open = true;
          if (source.unavailable) {
            const message = document.createElement('p');
            message.textContent = source.note;
            section.append(message);
          } else {
            section.append(metrics(source.data));
          }
          results.append(section);
        }
      } catch (error) {
        if (version === previewVersion) results.textContent = error.message;
      } finally {
        preview.disabled = false;
      }
    });
  }

  function clearContext() {
    context = undefined;
    if (assistant) byId('tw-context').hidden = true;
  }

  function useContext(title, content) {
    if (!assistant) return;
    showTab('chat');
    if (assistant.value === 'dulieu') {
      const option = [...assistant.options].find(({ value }) => value !== 'dulieu');
      if (!option) {
        clearContext();
        announce('Trợ lý dữ liệu CDS chỉ dùng số liệu từ nguồn đã chọn.', true);
        return;
      }
      assistant.value = option.value;
      configure();
    }
    context = { title, content };
    byId('tw-context-label').textContent = title;
    byId('tw-context').hidden = false;
    input.focus();
  }

  function editedAnswer() {
    return editor.value.trim();
  }

  function resultControls() {
    const answer = editedAnswer();
    const unavailable = pending || !answer;
    copy.disabled = unavailable;
    download.hidden = result?.assistant !== 'vanban';
    download.disabled = unavailable;
    followUp.disabled = unavailable || result?.assistant === 'dulieu';
    saveResult.disabled = unavailable || answer === savedHistory;
    saveNote.disabled = unavailable;
    speak.disabled = unavailable;
    if (driveForm) {
      driveForm.hidden = result?.assistant !== 'vanban';
      driveForm.querySelector('button').disabled = unavailable || publishing;
    }
  }

  function renderResult(message, job) {
    const output = byId('aiResult');
    output.className = 'tw-output' + (job ? '' : ' empty');
    output.textContent = message;
    if (driveForm) {
      driveForm.reset();
      byId('tw-drive-link').hidden = true;
    }
    result = job;
    savedHistory = job?.saved ? message : '';
    editor.value = job ? message : '';
    byId('tw-editor').hidden = !job;
    if (job?.sources?.length) {
      const sources = document.createElement('div');
      sources.className = 'tw-info';
      sources.textContent = 'Nguồn số liệu: ' + job.sources.map(({ label }) => label).join(', ')
        + '. Truy xuất: ' + (job.retrieved || 'không rõ');
      output.appendChild(sources);
    }
    resultControls();
  }

  if (assistant) {
    configure();
    resultControls();
    assistant.addEventListener('change', () => {
      clearContext();
      configure();
    });
    byId('tw-clear-context').addEventListener('click', clearContext);
    editor.addEventListener('input', () => {
      if (driveForm) byId('tw-drive-link').hidden = true;
      resultControls();
    });
    driveForm?.addEventListener('submit', async (event) => {
      event.preventDefault();
      const job = result;
      const content = editedAnswer();
      if (publishing || job?.assistant !== 'vanban' || !content
        || !window.confirm('Tạo tài liệu trong thư mục Văn bản dùng chung của trường?')) return;
      publishing = true;
      resultControls();
      try {
        const title = new FormData(driveForm).get('title');
        const { document_url: url } = await workspace('document.publish', { title, content });
        if (result === job && content === editedAnswer()) {
          const link = byId('tw-drive-link');
          link.href = url;
          link.hidden = false;
          announce('Đã tạo Google Docs trong thư mục Văn bản.');
        }
      } catch (error) {
        announce(error.message, true);
      } finally {
        publishing = false;
        resultControls();
      }
    });
    submit.addEventListener('click', async () => {
      if (pending) return;
      const dataMode = assistant.value === 'dulieu';
      const source = byId('aiSourceFile').files[0];
      const attachments = [...byId('aiReferenceFiles').files];
      const job = { assistant: assistant.value, task: task.value, prompt: input.value.trim() };
      if (!job.prompt && dataMode && task.value === 'overview') {
        job.prompt = 'Đánh giá các số liệu trong nguồn, lớp và thời gian đã chọn. Nêu nguồn và hạn chế.';
      }
      if (!job.prompt && (dataMode || !source)) {
        announce('Vui lòng nhập yêu cầu hoặc chọn văn bản chính.', true);
        input.focus();
        return;
      }
      const form = new FormData();
      const data = {
        assistant: job.assistant,
        task: job.task,
        input: job.prompt,
        csrf: config.aiCsrf,
        provider: byId('aiRequestProvider').value,
        template_id: job.assistant === 'vanban' ? template.value : ''
      };
      if (dataMode) {
        Object.assign(data, schoolFilters());
      } else {
        data.reference = [reference.value.trim(), context?.content].filter(Boolean).join('\n\n');
        if (source) form.append('source_document', source);
        attachments.forEach((file) => form.append('references[]', file));
      }
      for (const [key, value] of Object.entries(data)) form.append(key, value);

      pending = true;
      submit.disabled = true;
      resultControls();
      announce('Đang xử lý yêu cầu…');
      try {
        const reply = await jsonResponse(await fetch('ai_api.php', {
          method: 'POST', credentials: 'same-origin', body: form, headers: { Accept: 'application/json' }
        }));
        renderResult(reply.content, {
          ...job, template_id: reply.template_id, sources: reply.sources, retrieved: reply.retrieved_at
        });
        announce('Hoàn thành. Có thể biên tập kết quả trước khi lưu.');
      } catch (error) {
        announce(error.message, true);
      } finally {
        pending = false;
        submit.disabled = false;
        resultControls();
      }
    });

    queueJob?.addEventListener('click', async () => {
      const prompt = input.value.trim();
      if (!prompt || byId('aiSourceFile').files.length || byId('aiReferenceFiles').files.length) {
        announce('Chạy nền cần yêu cầu dạng văn bản. Chọn Thực hiện nếu đính kèm tệp.', true);
        return;
      }
      queueJob.disabled = true;
      try {
        await workspace('job.create', {
          assistant: assistant.value, task: task.value, input: prompt,
          provider: byId('aiRequestProvider').value,
          reference: [reference.value.trim(), context?.content].filter(Boolean).join('\n\n'),
          template_id: assistant.value === 'vanban' ? template.value : ''
        });
        showTab('jobs');
      } catch (error) {
        announce(error.message, true);
      } finally {
        queueJob.disabled = false;
      }
    });

    followUp.addEventListener('click', () => {
      if (Object.hasOwn(config.assistants, result.assistant || '')) {
        assistant.value = result.assistant;
        configure(result.task);
        template.value = result.template_id || '';
      }
      input.value = '';
      byId('aiSourceFile').value = '';
      byId('aiReferenceFiles').value = '';
      reference.value = '';
      useContext('Kết quả đang mở', 'Yêu cầu trước: ' + result.prompt + '\n\nKết quả trước: ' + editedAnswer());
      announce('Nhập yêu cầu tiếp theo.');
    });
    saveResult.addEventListener('click', async () => {
      const answer = editedAnswer();
      const job = result;
      saveResult.disabled = true;
      try {
        await workspace('history.create', {
          prompt: job.prompt, answer, assistant: job.assistant, task: job.task, template_id: job.template_id || ''
        });
        if (job === result) savedHistory = answer;
        announce('Đã lưu lịch sử riêng.');
      } catch (error) {
        announce(error.message, true);
      } finally {
        resultControls();
      }
    });

    saveNote.addEventListener('click', () => {
      const answer = editedAnswer();
      if ([...answer].length > 12000) {
        announce('Tài liệu dài hơn 12.000 ký tự. Hãy rút gọn trước khi lưu.', true);
        return;
      }
      showTab('notes');
      editForm(byId('tw-note-form'), {
        title: [...result.prompt.replace(/\s+/g, ' ')].slice(0, 120).join('') || 'Kết quả AI',
        content: answer
      });
    });

    copy.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(editedAnswer());
        announce('Đã sao chép nội dung.');
      } catch {
        announce('Trình duyệt không cho phép sao chép.', true);
      }
    });

    download.addEventListener('click', () => {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = 'ai_document_download.php';
      form.hidden = true;
      const data = { csrf: config.aiCsrf, content: editedAnswer(), template_id: result.template_id || '' };
      for (const [key, value] of Object.entries(data)) {
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = key;
        field.value = value;
        form.appendChild(field);
      }
      document.body.appendChild(form);
      form.submit();
      form.remove();
    });
  }

  function setupForm(type, defaultLabel) {
    const form = byId('tw-' + type + '-form');
    if (!form) return;
    const cancel = form.querySelector('[data-cancel-edit]');
    const submitButton = form.querySelector('.tw-action');
    form.dataset.label = defaultLabel;
    const clear = () => {
      form.reset();
      delete form.dataset.id;
      submitButton.textContent = defaultLabel;
      cancel.hidden = true;
    };
    cancel.addEventListener('click', clear);
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(form));
      const id = form.dataset.id;
      if (id) values.id = id;
      submitButton.disabled = true;
      try {
        await workspace(type + (id ? '.update' : '.create'), values);
        clear();
      } catch (error) {
        window.alert(error.message);
      } finally {
        submitButton.disabled = false;
      }
    });
  }

  function editForm(form, record) {
    form.reset();
    for (const field of form.elements) {
      if (field.name) field.value = record[field.name] ?? field.value;
    }
    if (record.id) form.dataset.id = record.id;
    else delete form.dataset.id;
    form.querySelector('[data-cancel-edit]').hidden = false;
    form.querySelector('.tw-action').textContent = record.id ? 'Lưu thay đổi' : form.dataset.label;
    form.elements.namedItem('title').focus();
  }

  setupForm('task', 'Thêm công việc');
  setupForm('note', 'Lưu ghi chú');
  setupForm('skill', 'Lưu kỹ năng');
  for (const type of ['skill', 'task']) {
    const form = byId('tw-' + type + '-import');
    form?.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('button');
      button.disabled = true;
      try {
        await workspace(type + '.import', new FormData(form));
        form.reset();
      } catch (error) {
        window.alert(error.message);
      } finally {
        button.disabled = false;
      }
    });
  }

  function panelList(type, entries, render, emptyMessage) {
    const list = byId('tw-' + type + '-list');
    if (!list) return;
    list.replaceChildren(...entries.map(render));
    if (!list.children.length) list.textContent = emptyMessage;
  }

  function row(title, details, meta, buttons, className = '') {
    const item = document.createElement('div');
    item.className = 'tw-item ' + className;
    const main = document.createElement('div');
    if (details) {
      const disclosure = document.createElement('details');
      const summary = document.createElement('summary');
      const body = document.createElement('p');
      summary.textContent = title;
      body.textContent = details;
      disclosure.append(summary, body);
      main.append(disclosure);
    } else {
      const heading = document.createElement('strong');
      heading.textContent = title;
      main.append(heading);
    }
    if (meta) {
      const label = document.createElement('small');
      label.textContent = meta;
      main.append(label);
    }
    const actions = document.createElement('div');
    actions.className = 'tw-row';
    actions.append(...buttons);
    item.append(main, actions);
    return item;
  }

  function removeButton(type, id) {
    return action('Xóa', () => {
      if (window.confirm('Xóa mục này?')) mutate(type + '.delete', { id });
    });
  }

  function matching(type, matches) {
    const query = byId('tw-' + type + '-search')?.value.trim().toLocaleLowerCase('vi') || '';
    return (records[type + 's'] || records[type] || []).filter((entry) => matches(entry)
      .filter(Boolean).join('\n').toLocaleLowerCase('vi').includes(query));
  }

  function isLate(entry) {
    return entry.status === 'open' && entry.due_date && entry.due_date < today;
  }

  function renderLists() {
    const filter = byId('tw-task-filter')?.value || 'all';
    const tasks = matching('task', (entry) => [entry.title, entry.details, entry.reference_number])
      .filter((entry) => filter === 'all' || (filter === 'late' ? isLate(entry) : entry.status === filter))
      .sort((a, b) => Number(a.status === 'done') - Number(b.status === 'done')
        || (a.due_date || '9999').localeCompare(b.due_date || '9999')
        || Number(b.priority === 'high') - Number(a.priority === 'high'));
    panelList('task', tasks, (entry) => {
      const done = entry.status === 'done';
      const late = isLate(entry);
      const meta = [done ? 'Đã hoàn thành' : late ? 'Quá hạn' : 'Đang thực hiện', entry.reference_number,
        entry.due_date?.split('-').reverse().join('/'), entry.priority === 'high' ? 'Ưu tiên cao' : '']
        .filter(Boolean).join(' · ');
      return row(entry.title, entry.details, meta, [
        action('Sửa', () => editForm(byId('tw-task-form'), entry)),
        action('Giao cho AI', () => {
          if (!assistant) return;
          showTab('chat');
          clearContext();
          input.value = [entry.title, entry.reference_number && 'Số văn bản ' + entry.reference_number,
            entry.details].filter(Boolean).join('\n\n');
          input.focus();
        }),
        action(done ? 'Mở lại' : 'Hoàn thành', () => mutate('task.update', {
          id: entry.id, status: done ? 'open' : 'done'
        })),
        removeButton('task', entry.id)
      ], done ? 'done' : late ? 'late' : '');
    }, 'Không có công việc phù hợp.');

    for (const type of ['note', 'skill']) {
      panelList(type, matching(type, (entry) => [entry.title, entry.content]), (entry) =>
        row(entry.title, entry.content, '', [
          action('Sửa', () => editForm(byId('tw-' + type + '-form'), entry)),
          action('Dùng cho AI', () => useContext(entry.title, entry.title + '\n' + entry.content)),
          removeButton(type, entry.id)
        ]), type === 'note' ? 'Chưa có ghi chú phù hợp.' : 'Chưa có kỹ năng cá nhân.');
    }

    panelList('history', matching('history', (entry) => [entry.prompt, entry.answer]), (entry) =>
      row(entry.prompt || 'Kết quả từ tài liệu', entry.answer, new Date(entry.created_at).toLocaleString('vi-VN'), [
        action('Tiếp tục', () => {
          if (pending || !assistant) return;
          showTab('chat');
          const allowed = Object.hasOwn(config.assistants, entry.assistant || '');
          if (allowed) {
            assistant.value = entry.assistant;
            configure(entry.task);
            template.value = entry.template_id || '';
          }
          input.value = '';
          byId('aiSourceFile').value = '';
          byId('aiReferenceFiles').value = '';
          reference.value = '';
          if (assistant.value === 'dulieu') {
            clearContext();
            announce('Chọn lại nguồn, lớp và thời gian để truy xuất số liệu mới.');
          } else {
            useContext('Hội thoại đã lưu', 'Yêu cầu trước: ' + entry.prompt + '\n\nKết quả trước: ' + entry.answer);
            announce('Nhập yêu cầu tiếp theo.');
          }
          renderResult(entry.answer, { ...entry, assistant: allowed ? entry.assistant : '', saved: true });
          input.focus();
        }),
        removeButton('history', entry.id)
      ]), 'Chưa có hội thoại phù hợp.');
    const states = {
      queued: 'Đang chờ', running: 'Đang xử lý', done: 'Đã xong', error: 'Cần kiểm tra', cancelled: 'Đã hủy'
    };
    panelList('job', records.jobs || [], (entry) => {
      const buttons = [];
      if (entry.status === 'queued') {
        buttons.push(action('Hủy lượt chạy', () => mutate('job.cancel', { id: entry.id })));
      } else if (entry.status !== 'running') {
        buttons.push(removeButton('job', entry.id));
      }
      if (entry.status === 'done') {
        buttons.unshift(action('Mở kết quả', () => {
          if (pending || !assistant) return;
          const allowed = Object.hasOwn(config.assistants, entry.assistant);
          showTab('chat');
          if (allowed) {
            assistant.value = entry.assistant;
            configure(entry.task);
            template.value = entry.template_id || '';
          }
          renderResult(entry.answer, { ...entry, assistant: allowed ? entry.assistant : '' });
          announce('Đã mở kết quả tác vụ nền.');
        }));
      }
      return row(entry.prompt, entry.answer, states[entry.status], buttons);
    }, 'Chưa có tác vụ nền.');
    const calendar = byId('tw-calendar');
    if (calendar) calendar.disabled = !(records.tasks || []).some((entry) => entry.due_date && entry.status === 'open');
  }

  ['task-search', 'note-search', 'history-search', 'task-filter'].forEach((id) => {
    byId('tw-' + id)?.addEventListener('input', renderLists);
  });

  byId('tw-calendar')?.addEventListener('click', () => {
    // Fold UTF-8 lines at 75 octets as required by the iCalendar format.
    const encoder = new TextEncoder();
    const fold = (line) => {
      let size = 0;
      let result = '';
      for (const char of line) {
        const bytes = encoder.encode(char).length;
        if (size + bytes > 75) {
          result += '\r\n ';
          size = 1;
        }
        result += char;
        size += bytes;
      }
      return result;
    };
    const escape = (value) => value.replace(/\\/g, '\\\\').replace(/\r\n|\r|\n/g, '\\n').replace(/[;,]/g, '\\$&');
    const ics = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//CDS//TrolyAI Workspace//VI'];
    for (const entry of records.tasks || []) {
      if (!entry.due_date || entry.status === 'done') continue;
      const stamp = new Date(entry.updated_at || entry.created_at).toISOString().replace(/[-:]|\.\d+/g, '');
      ics.push('BEGIN:VEVENT', 'UID:' + entry.id + '@' + location.hostname, 'DTSTAMP:' + stamp,
        'DTSTART;VALUE=DATE:' + entry.due_date.replace(/-/g, ''), 'SUMMARY:' + escape(entry.title),
        'DESCRIPTION:' + escape([entry.reference_number, entry.details].filter(Boolean).join('\n')), 'END:VEVENT');
    }
    ics.push('END:VCALENDAR', '');
    const href = URL.createObjectURL(new Blob([ics.map(fold).join('\r\n')], { type: 'text/calendar;charset=utf-8' }));
    const anchor = document.createElement('a');
    anchor.href = href;
    anchor.download = 'Lich-cong-viec-CDS.ics';
    anchor.click();
    setTimeout(() => URL.revokeObjectURL(href), 2000);
  });

  const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (input && Recognition && window.isSecureContext) {
    const button = byId('tw-dictate');
    const recognition = new Recognition();
    recognition.lang = 'vi-VN';
    recognition.continuous = true;
    recognition.interimResults = true;
    let recording = false;
    let original = '';
    button.hidden = false;
    recognition.onresult = (event) => {
      const spoken = [...event.results].map((segment) => segment[0].transcript).join(' ').trim();
      input.value = [original, spoken].filter(Boolean).join(' ').slice(0, 12000);
    };
    recognition.onerror = () => announce('Không nhận được giọng nói. Kiểm tra quyền micro và ngôn ngữ.', true);
    recognition.onend = () => {
      recording = false;
      button.textContent = 'Nhập giọng nói';
    };
    button.addEventListener('click', () => {
      if (recording) {
        recognition.stop();
        return;
      }
      original = input.value.trim();
      try {
        recognition.start();
        recording = true;
        button.textContent = 'Dừng nhập giọng nói';
        announce('Đang nghe qua tính năng nhận dạng của trình duyệt.');
      } catch {
        announce('Không khởi động được micro.', true);
      }
    });
  }
  if (speak && window.speechSynthesis) {
    speak.hidden = false;
    speak.addEventListener('click', () => {
      if (window.speechSynthesis.speaking || window.speechSynthesis.pending) {
        window.speechSynthesis.cancel();
        return;
      }
      const voice = window.speechSynthesis.getVoices().find((option) => /^vi(?:-|$)/i.test(option.lang));
      if (!voice) {
        announce('Trình duyệt chưa có giọng đọc tiếng Việt.', true);
        return;
      }
      const answer = editedAnswer();
      const chunks = answer.match(/[\s\S]{1,200}(?:\s|$)|[\s\S]{1,200}/gu) || [];
      for (const chunk of chunks) {
        const utterance = new SpeechSynthesisUtterance(chunk);
        utterance.voice = voice;
        utterance.lang = 'vi-VN';
        window.speechSynthesis.speak(utterance);
      }
    });
  }

  showTab(location.hash.slice(1) || 'chat', false);
  if (byId('tw-job-list')) {
    setInterval(() => {
      if (activeTab === 'jobs' && !document.hidden && (records.jobs || [])
        .some((job) => job.status === 'queued' || job.status === 'running')) {
        workspace('list').catch(() => {});
      }
    }, 10000);
  }
})();
