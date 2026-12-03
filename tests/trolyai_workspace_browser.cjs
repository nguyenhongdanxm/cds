const { chromium } = require('playwright');
const { execFileSync, spawn } = require('node:child_process');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');

async function availablePort() {
  const server = net.createServer();
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  const { port } = server.address();
  await new Promise((resolve) => server.close(resolve));
  return port;
}

async function run() {
  const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'cds-trolyai-test-'));
  const deployed = path.join(scratch, 'public');
  const sessions = path.join(scratch, 'sessions');
  const php = process.env.PHP_BINARY || 'php';
  const phpArgs = ['-d', 'display_errors=0', '-d', 'session.save_path=' + sessions];
  const root = path.resolve(__dirname, '..');
  const env = { ...process.env, CDS_DEPLOY_PATH: deployed, CDS_INSTANCE_CONFIG: path.join(scratch, 'instance.json') };
  let browser, server;
  try {
    fs.mkdirSync(sessions);
    fs.writeFileSync(env.CDS_INSTANCE_CONFIG, JSON.stringify({ deployment: { profile: 'school' }, ai: { enabled: true } }));
    fs.mkdirSync(path.join(deployed, 'data'), { recursive: true });
    fs.writeFileSync(path.join(deployed, 'data', 'untouched.json'), '{"untouched":true}');
    const deploy = execFileSync(php, [...phpArgs, 'tools/deploy_cds.php'], { cwd: root, env, encoding: 'utf8' });
    assert.match(deploy, /CDS_DEPLOY_OK/);
    assert.equal(fs.readFileSync(path.join(deployed, 'data', 'untouched.json'), 'utf8'), '{"untouched":true}');

    const fixture = `
      ob_start();
      define('CDS_SKIP_DRIVE_ACTION_REGISTRATION', true);
      require 'includes/auth.php';
      $accounts = [
        ['id'=>'a','username'=>'alpha','name'=>'Alpha','role'=>'admin'],
        ['id'=>'b','username'=>'beta','name'=>'Beta','role'=>'custom','perms'=>['ai.vanban']],
        ['id'=>'c','username'=>'gamma','name'=>'Gamma','role'=>'custom'],
        ['id'=>'d','username'=>'delta','name'=>'Delta','role'=>'custom','perms'=>['ai.dulieu','csdl.students'],'classes'=>['10A']],
      ];
      foreach ($accounts as &$account) {
        $account['active'] = true;
        $account['password_hash'] = password_hash('fixture-only-password', PASSWORD_DEFAULT);
      }
      unset($account);
      if (!save_users($accounts)) exit(10);
      file_put_contents(DATA_PATH.'/classes.json',json_encode([['id'=>'A','name'=>'10A'],['id'=>'B','name'=>'10B']]));
      file_put_contents(DATA_PATH.'/students.json',json_encode([
        ['id'=>'1','class_id'=>'A','active'=>true,'gender'=>'Nam','cccd'=>'fixture-private-id'],
        ['id'=>'2','class_id'=>'B','active'=>true,'gender'=>'Nữ'],
      ]));
      foreach ($accounts as $account) {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        if (!attempt_login($account['username'], 'fixture-only-password')) exit(11);
        if ($account['username'] === 'gamma') $_SESSION['trolyai_workspace_csrf'] = 'fixture-gamma';
        echo session_id(), " ", $account['username'], "\\n";
        session_write_close();
        session_id('');
      }
      ob_end_flush();
    `;
    const users = Object.fromEntries(execFileSync(php, [...phpArgs, '-r', fixture], {
      cwd: deployed, env, encoding: 'utf8'
    }).trim().split('\n').map((line) => line.split(' ').reverse()));
    const port = await availablePort();
    const url = 'http://127.0.0.1:' + port;
    server = spawn(php, [...phpArgs, '-S', '127.0.0.1:' + port, '-t', deployed], { env, stdio: ['ignore', 'ignore', 'pipe'] });
    let serverLog = '';
    server.stderr.on('data', (chunk) => { serverLog += chunk; });
    let started = false;
    for (let attempt = 0; attempt < 30; attempt++) {
      try { await fetch(url + '/trolyai_workspace_api.php'); started = true; break; }
      catch { await new Promise((resolve) => setTimeout(resolve, 100)); }
    }
    assert.ok(started, serverLog);

    const anonymous = await fetch(url + '/trolyai_workspace_api.php');
    assert.equal(anonymous.status, 401);
    const worker = () => execFileSync(php, [...phpArgs, 'bin/trolyai-worker.php'], { cwd: deployed, env, encoding: 'utf8' });
    worker();
    const deniedPage = await fetch(url + '/trolyai.php', { redirect: 'manual' });
    assert.equal(deniedPage.status, 302);
    assert.match(deniedPage.headers.get('location'), /login\.php/);
    const missingDocCsrf = await fetch(url + '/ai_document_download.php', {
      method: 'POST', headers: { Cookie: 'PHPSESSID=' + users.gamma }, body: new URLSearchParams({ content: 'Kiểm tra' })
    });
    assert.equal(missingDocCsrf.status, 403);
    assert.match(await missingDocCsrf.text(), /Phiên làm việc không hợp lệ/);

    browser = await chromium.launch({
      ...(process.env.CDS_TEST_CHROMIUM ? { executablePath: process.env.CDS_TEST_CHROMIUM } : {}),
      args: ['--no-sandbox']
    });
    const context = await browser.newContext();
    await context.route('https://cdn.jsdelivr.net/**', (route) => route.abort());
    await context.addCookies([{ name: 'PHPSESSID', value: users.alpha, url }]);
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(url + '/trolyai.php?assistant=vanban');
    assert.equal(await page.locator('#aiAssistant').inputValue(), 'vanban');
    const csrf = await page.evaluate(() => window.CDS_TROLYAI.workspaceCsrf);
    assert.equal(await page.locator('#tw-queue-job').isVisible(), true);
    const request = (account, values) => fetch(url + '/trolyai_workspace_api.php', {
      method: 'POST', headers: { Cookie: 'PHPSESSID=' + account, 'Content-Type': 'application/json' },
      body: JSON.stringify(values)
    });
    assert.equal((await request(users.alpha, { action: 'list', csrf: 'wrong' })).status, 403);
    assert.equal((await request(users.alpha, { action: 'job.claim', csrf })).status, 400);
    await page.locator('#aiInput').fill('Lập kế hoạch chạy nền');
    const queued = page.waitForResponse((response) => response.url().endsWith('/trolyai_workspace_api.php')
      && response.request().postDataJSON().action === 'job.create');
    await page.locator('#tw-queue-job').click();
    const creation = await queued;
    assert.equal(creation.status(), 200, await creation.text() + serverLog);
    await page.locator('#tw-job-list').getByText('Đang chờ').waitFor();
    worker();
    await page.locator('[data-tab="jobs"]').click();
    await page.locator('#tw-job-list').getByText('Cần kiểm tra').waitFor();
    await page.locator('[data-tab="chat"]').click();
    assert.equal((await request(users.gamma, { action: 'list', csrf: 'fixture-gamma' })).status, 403);
    const method = await fetch(url + '/trolyai_workspace_api.php', { headers: { Cookie: 'PHPSESSID=' + users.alpha } });
    assert.equal(method.status, 405);
    await page.locator('[data-tab="connections"]').click();
    assert.equal(await page.getByRole('link', { name: 'Mở cổng VNPT iOffice' }).getAttribute('href'), 'https://vpdttq.vnptioffice.vn/qlvbdh/main?lang=vi');
    assert.equal(await page.getByRole('link', { name: 'Cấu hình tài khoản iOffice' }).getAttribute('href'), '/ioffice_settings.php#ioffice');
    assert.equal(await page.getByRole('link', { name: 'Cấu hình tài khoản CSDL ngành' }).getAttribute('href'), '/ioffice_settings.php#csdl-nganh');
    assert.equal(await page.getByRole('link', { name: 'Mở CSDL ngành' }).getAttribute('href'), 'https://truong.tuyenquang.edu.vn/Login.aspx?returnUrl=~/default.aspx');
    assert.equal(await page.getByRole('link', { name: 'Hồ sơ học sinh' }).isVisible(), true);
    await page.getByRole('button', { name: 'Xem và phân tích số liệu' }).click();
    await page.locator('#aiDataSource').selectOption('students');
    await page.locator('#tw-data-preview').click();
    const numbers = page.locator('#tw-data-results');
    await numbers.getByText('Tổng', { exact: true }).waitFor();
    assert.match(await numbers.innerText(), /10B/);
    assert.doesNotMatch(await numbers.innerText(), /fixture-private-id/);
    await page.locator('#aiDataClass').selectOption('10A');
    assert.equal(await numbers.isVisible(), false);
    await page.locator('[data-tab="connections"]').click();
    await page.getByRole('button', { name: 'Nhập danh sách CSV' }).click();
    assert.equal(await page.locator('#tw-task-import').isVisible(), true);
    await page.locator('#tw-import-tasks > summary').click();
    const taskForm = page.locator('#tw-task-form');
    await taskForm.locator('[name=title]').fill('Kiểm tra chuyên môn');
    await taskForm.locator('[name=reference_number]').fill('KH-12');
    await taskForm.locator('[name=due_date]').fill('2020-11-30');
    await taskForm.locator('[name=details]').fill('Đối chiếu hồ sơ; xác nhận theo tổ.');
    await taskForm.getByRole('button', { name: 'Thêm công việc' }).click();
    const taskRow = page.locator('#tw-task-list .tw-item').filter({ hasText: 'Kiểm tra chuyên môn' });
    await taskRow.getByText(/Quá hạn/).waitFor();
    await taskRow.getByRole('button', { name: 'Sửa' }).click();
    await taskForm.locator('[name=priority]').selectOption('high');
    await taskForm.getByRole('button', { name: 'Lưu thay đổi' }).click();
    await taskRow.getByText(/Ưu tiên cao/).waitFor();
    await page.locator('#tw-task-filter').selectOption('late');
    assert.equal(await taskRow.count(), 1);
    const calendar = page.waitForEvent('download');
    await page.locator('#tw-calendar').click();
    const calendarFile = fs.readFileSync(await (await calendar).path(), 'utf8');
    assert.match(calendarFile, /DTSTART;VALUE=DATE:20201130\r\n/);
    assert.match(calendarFile, /DESCRIPTION:KH-12\\nĐối chiếu hồ sơ\\;/);
    await page.getByText('Nhập danh sách công việc từ CSV').click();
    await page.locator('#tw-task-import input').setInputFiles({
      name: 'viec.csv', mimeType: 'text/csv', buffer: Buffer.from('Tên công việc,Số văn bản,Hạn xử lý\nĐối chiếu kế hoạch,23/KH,2020-11-01\n')
    });
    await page.locator('#tw-task-import button').click();
    await page.locator('#tw-task-list').getByText('Đối chiếu kế hoạch').waitFor();

    await page.locator('[data-tab="skills"]').click();
    assert.equal(await page.locator('[data-skill-card]:visible').count(), 38);
    await page.locator('#tw-builtin-group').selectOption('giao-vien');
    assert.equal(await page.locator('[data-skill-card]:visible').count(), 20);
    await page.locator('#tw-builtin-search').fill('KE HOACH BAI DAY');
    const lessonSkill = page.locator('[data-skill-card="soan-ke-hoach-bai-day"]');
    assert.equal(await lessonSkill.isVisible(), true);
    assert.equal(await page.locator('[data-skill-card="the-thuc-van-ban-theo-nd30"]').isVisible(), false);
    await lessonSkill.getByRole('button', { name: 'Dùng cho AI' }).click();
    assert.equal(await page.locator('#aiAssistant').inputValue(), 'dayhoc');
    assert.equal(await page.locator('#aiTask').inputValue(), 'lesson');
    assert.equal(await page.locator('#tw-context-label').textContent(), 'Soạn kế hoạch bài dạy');
    await page.locator('[data-builtin-skill="the-thuc-van-ban-theo-nd30"]:visible').click();
    assert.equal(await page.locator('#aiAssistant').inputValue(), 'vanban');
    assert.equal(await page.locator('#aiTask').inputValue(), 'standardize');
    assert.equal(await page.locator('#tw-context-label').textContent(), 'Rà soát thể thức văn bản theo Nghị định 30');

    await page.locator('[data-tab="skills"]').click();
    await page.locator('#tw-personal-skills > summary').click();
    await page.locator('#tw-skill-import input').setInputFiles({
      name: 'SKILL.md', mimeType: 'text/markdown', buffer: Buffer.from('# Chuẩn hóa kế hoạch\nĐối chiếu theo tài liệu của trường.')
    });
    await page.locator('#tw-skill-import button').click();
    const skill = page.locator('#tw-skill-list .tw-item').filter({ hasText: 'Chuẩn hóa kế hoạch' });
    await skill.getByRole('button', { name: 'Dùng cho AI' }).click();
    await page.locator('#tw-context-label').getByText('Chuẩn hóa kế hoạch').waitFor();
    await page.locator('#aiInput').fill('Soạn kế hoạch theo văn bản chỉ đạo');
    await page.locator('#aiTemplate').selectOption('builtin:ke_hoach');
    let providerRequest;
    await page.route('**/ai_api.php', async (route) => {
      providerRequest = route.request().postData();
      await route.fulfill({
        json: { ok: true, content: 'KẾ HOẠCH\nKiểm tra hồ sơ', template_id: 'builtin:ke_hoach' }
      });
    });
    await page.locator('#aiSubmit').click();
    await page.locator('#tw-result-input').waitFor();
    assert.match(providerRequest, /Chuẩn hóa kế hoạch/);
    await page.locator('#tw-result-input').fill('KẾ HOẠCH\nNội dung đã biên tập');
    const word = page.waitForEvent('download');
    await page.locator('#aiDownload').click();
    const wordFile = await (await word).path();
    assert.equal(fs.readFileSync(wordFile).subarray(0, 2).toString(), 'PK');
    const documentXml = execFileSync('unzip', ['-p', wordFile, 'word/document.xml'], { encoding: 'utf8' });
    assert.match(documentXml, /Nội dung đã biên tập/);
    await page.locator('#tw-save-result').click();
    await page.locator('#aiStatus').getByText('Đã lưu lịch sử riêng.').waitFor();
    await page.locator('[data-tab="history"]').click();
    await page.locator('#tw-history-list').getByRole('button', { name: 'Tiếp tục' }).click();
    assert.equal(await page.locator('#aiInput').inputValue(), '');
    assert.equal(await page.locator('#aiTemplate').inputValue(), 'builtin:ke_hoach');
    assert.match(await page.locator('#tw-result-input').inputValue(), /đã biên tập/);
    await page.locator('#tw-save-note').click();
    await page.locator('#tw-note-form .tw-action').click();
    await page.locator('#tw-note-list').getByText('Soạn kế hoạch theo văn bản chỉ đạo').waitFor();

    for (const width of [390, 320]) {
      await page.setViewportSize({ width, height: 800 });
      for (const panel of ['tasks', 'notes', 'history', 'skills', 'jobs', 'chat', 'connections']) {
        await page.locator('[data-tab="' + panel + '"]').click();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), panel + ' at width ' + width);
      }
    }

    const second = await browser.newContext();
    await second.route('https://cdn.jsdelivr.net/**', (route) => route.abort());
    await second.addCookies([{ name: 'PHPSESSID', value: users.beta, url }]);
    const other = await second.newPage();
    await other.goto(url + '/trolyai.php?assistant=vanban#tasks');
    await other.locator('[data-tab="skills"]').click();
    assert.equal(await other.locator('[data-skill-card="soan-ke-hoach-bai-day"] button').isEnabled(), false);
    assert.equal(await other.locator('[data-skill-card="the-thuc-van-ban-theo-nd30"] button').isEnabled(), true);
    const secondCsrf = await other.evaluate(() => window.CDS_TROLYAI.workspaceCsrf);
    const cannotPreview = await request(users.beta, { action: 'data.preview', csrf: secondCsrf, data_source: 'students' });
    assert.equal(cannotPreview.status, 403);
    await other.locator('[data-tab="connections"]').click();
    assert.equal(await other.getByRole('link', { name: 'Cấu hình tài khoản iOffice' }).count(), 0);
    assert.equal(await other.getByRole('link', { name: 'Hồ sơ học sinh' }).count(), 0);
    const scoped = await browser.newContext();
    await scoped.route('https://cdn.jsdelivr.net/**', (route) => route.abort());
    await scoped.addCookies([{ name: 'PHPSESSID', value: users.delta, url }]);
    const scopedPage = await scoped.newPage();
    await scopedPage.goto(url + '/trolyai.php?assistant=dulieu');
    const scopedCsrf = await scopedPage.evaluate(() => window.CDS_TROLYAI.workspaceCsrf);
    const outsideClass = await request(users.delta, { action: 'data.preview', csrf: scopedCsrf, data_source: 'students', data_class: '10B' });
    assert.equal(outsideClass.status, 400);
    const scopedResponse = await request(users.delta, { action: 'data.preview', csrf: scopedCsrf, data_source: 'students' });
    assert.equal(scopedResponse.status, 200);
    const scopeData = (await scopedResponse.json()).data.datasets.students.data;
    assert.equal(scopeData.total, 1);
    assert.deepEqual(scopeData.by_class, { '10A': 1 });
    const secondList = await request(users.beta, { action: 'list', csrf: secondCsrf });
    assert.equal(secondList.status, 200);
    const result = (await secondList.json()).data;
    assert.deepEqual(result.tasks, []);
    assert.deepEqual(result.notes, []);
    assert.deepEqual(result.history, []);
    assert.deepEqual(result.skills, []);
    assert.deepEqual(result.jobs, []);
    const publishDenied = await request(users.beta, {
      action: 'document.publish', csrf: secondCsrf, title: 'Không được gửi', content: 'Nội dung'
    });
    assert.equal(publishDenied.status, 403);
    const aiDenied = await fetch(url + '/ai_api.php', {
      method: 'POST', headers: { Cookie: 'PHPSESSID=' + users.beta, 'Content-Type': 'application/json' },
      body: JSON.stringify({ assistant: 'dulieu', task: 'ask', input: 'test', csrf: await other.evaluate(() => window.CDS_TROLYAI.aiCsrf) })
    });
    assert.equal(aiDenied.status, 403);
    assert.deepEqual(errors, []);
    console.log('PASS deployed Workspace: CDS login, CSRF, per-user isolation, CSV, calendar, skills, queue and CLI worker, AI submission, history, document edit and actual Word, mobile');
  } finally {
    if (browser) await browser.close();
    if (server) {
      server.kill();
      await new Promise((resolve) => {
        if (server.exitCode !== null || server.signalCode !== null) resolve();
        else server.once('exit', resolve);
      });
    }
    fs.rmSync(scratch, { recursive: true, force: true });
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
