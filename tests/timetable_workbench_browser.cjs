const {chromium} = require('playwright');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const {spawn} = require('node:child_process');
const assert = require('node:assert/strict');
(async () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'cds-workbench-'));
  const artifactDir = path.resolve('artifacts/timetable-workbench');
  fs.mkdirSync(artifactDir, {recursive: true});
  fs.writeFileSync(path.join(dir, 'state.json'), JSON.stringify({timetable: 'synthetic unchanged', pccm: [1, 2, 3], constraints: {fixed: true}}));
  let server, browser, page, logs = '';
  try {
    const port = await new Promise(resolve => { const listener = net.createServer().listen(0, '127.0.0.1', () => {const value = listener.address().port; listener.close(() => resolve(value));}); });
    server = spawn('php', ['-d', 'opcache.enable_cli=0', '-d', 'opcache.jit_buffer_size=0', '-S', `127.0.0.1:${port}`, path.join(__dirname, 'timetable_workbench_fixture.php')], {env: {...process.env, CDS_WORKBENCH_FIXTURE: dir}, stdio: ['ignore', 'pipe', 'pipe']});
    server.stdout.on('data', value => { logs += value; });
    server.stderr.on('data', value => { logs += value; });
    const base = `http://127.0.0.1:${port}`;
    let ready = false;
    for (let i = 0; i < 80; i++) { try { if ((await fetch(base + '/state')).ok) { ready = true; break; } } catch {} await new Promise(resolve => setTimeout(resolve, 100)); }
    assert.ok(ready, logs);
    const initial = await (await fetch(base + '/state')).json();
    browser = await chromium.launch({headless: true, ...(process.env.CDS_TEST_CHROMIUM ? {executablePath: process.env.CDS_TEST_CHROMIUM} : {})});
    page = await browser.newPage({viewport: {width: 1600, height: 1000}});
    const errors = [], posts = [], resources = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('request', request => { if (request.method() !== 'GET') posts.push(request.method() + ' ' + request.url()); });
    page.on('response', response => { if (response.status() >= 400) resources.push(response.status() + ' ' + response.url()); });
    const forms = () => page.locator('form').evaluateAll(list => list.map(form => ({action: form.getAttribute('action'), method: form.method, hidden: Array.from(form.querySelectorAll('input[type=hidden]')).map(input => [input.name, input.value])})));
    await page.goto(base + '/tkb_editor.php');
    await page.locator('.wb-ai-prompts').waitFor({state:'attached'});
    const originalForms = await forms();
    assert.equal(await page.locator('#workbenchEntities a').count(), 14);
    const regions = await page.evaluate(() => {
      const rect = selector => {const r = document.querySelector(selector).getBoundingClientRect(); return {x:r.x,y:r.y,width:r.width,height:r.height};};
      return {rail:rect('#editorSteps'), grid:rect('.class-editor-card'), side:rect('.side')};
    });
    assert.ok(regions.rail.x < regions.grid.x && regions.grid.x < regions.side.x, 'Workflow rail, board and AI tools form three columns');
    assert.ok(regions.grid.width > 500 && regions.side.width >= 300, JSON.stringify(regions));
    assert.equal(await page.locator('#workbenchDensity').inputValue(),'compact');
    const compactRow = await page.locator('.class-editor-card tbody tr').first().evaluate(node=>node.getBoundingClientRect().height);
    assert.ok(compactRow < 58, 'Compact mode reduces row height, including locked lessons: '+compactRow);
    await page.locator('#workbenchCompareToggle').click();
    assert.equal(await page.locator('.teacher-preview-card').isVisible(),false);
    await page.locator('#workbenchCompareToggle').click();
    assert.equal(await page.locator('.teacher-preview-card').isVisible(),true);
    await page.locator('#workbenchAiToggle').click();
    assert.equal(await page.locator('#sideAi').isVisible(), true);
    await page.getByRole('button', {name: 'Kiểm tra lịch', exact: true}).click();
    assert.equal(await page.locator('#editorAiCommand').inputValue(), 'Kiểm tra lỗi TKB');
    assert.equal(posts.length, 0, 'A prompt chip fills text only; it does not call AI or apply a proposal');
    await page.locator('#workbenchDensity').selectOption('comfortable');
    assert.equal(await page.locator('.class-editor-card .lesson strong').first().evaluate(node => getComputedStyle(node).fontSize), '15px');
    await page.locator('#workbenchSearch').fill('6b');
    assert.equal(await page.locator('#workbenchEntities a:visible').count(), 1);
    await page.locator('#workbenchSearch').fill('');
    await page.locator('#workbenchSearch').press('Control+k');
    assert.equal(await page.locator('#workbenchSearch').evaluate(node => document.activeElement === node), true);
    await page.getByRole('button', {name:'Công cụ',exact:true}).click();
    assert.equal(await page.locator('.side').isVisible(), false);
    await page.goto(base+'/tkb_editor.php?mode=teacher');
    assert.equal(await page.locator('.side').isVisible(),false,'Tools remain hidden after changing mode');
    await page.reload();
    assert.equal(await page.locator('.side').isVisible(),false,'Tools remain hidden after reload');
    await page.goto(base+'/tkb_editor.php');
    await page.locator('#workbenchAiToggle').click();
    assert.equal(await page.locator('.side').isVisible(), true);
    assert.deepEqual(await forms(), originalForms, 'Display controls preserve all existing form actions, CSRF and preview/apply tokens');
    await page.locator('.wb-drag-controls>summary').click();
    await page.locator('#editorFreeDrag').check();
    const locked=page.locator('.class-editor-card .lesson.locked').first();
    assert.equal(await locked.getAttribute('draggable'),'false','Manual lock stays protected until explicitly included');
    const subject=await locked.locator('strong').innerText();
    await page.locator('#editorDragSubject').selectOption(subject);
    await page.locator('#editorDragDay').selectOption('2');
    await page.locator('#editorDragLocked').check();
    assert.equal(await locked.getAttribute('draggable'),'true','Explicit option permits dragging a manual lock');
    const fixed=page.locator('.class-editor-card .lesson.fixed').first();
    assert.equal(await fixed.getAttribute('draggable'),'false','Fixed lesson remains immovable');
    await locked.dispatchEvent('dragstart');
    assert.equal(await page.evaluate(()=>selected.activity_id),'6A-2-1');
    assert.ok(await page.locator('.class-editor-card td.move-no').count()>0,'Existing slot rules still mark forbidden positions');
    await page.screenshot({path:path.join(artifactDir,'drag-scope.png'),fullPage:true});
    await page.locator('#editorDragDay').selectOption('3');
    assert.equal(await locked.getAttribute('draggable'),'false','Day filter limits sources');
    await page.locator('#editorFreeDrag').uncheck();
    assert.equal(await locked.getAttribute('draggable'),'false','Disabling free mode restores manual locks');
    await page.locator('.wb-drag-controls>summary').click();
    await page.locator('#workbenchDensity').selectOption('compact');
    await page.getByRole('button', {name:'Công cụ',exact:true}).click();
    await page.setViewportSize({width:1366,height:768});
    await page.waitForFunction(()=>document.querySelector('.schedule-area').classList.contains('wb-compare-beside'));
    const fit = await page.evaluate(()=>{
      const a=document.querySelector('.class-editor-card').getBoundingClientRect(),b=document.querySelector('.teacher-preview-card').getBoundingClientRect();
      const board=document.querySelector('.class-editor-card .matrix-scroll');
      return {sameRow:Math.abs(a.top-b.top)<3, beside:b.left>=a.right, bottom:Math.max(a.bottom,b.bottom),overflow:board.scrollHeight-board.clientHeight};
    });
    assert.ok(fit.sameRow && fit.beside && fit.bottom <= 768 && fit.overflow < 4,JSON.stringify(fit));
    await page.screenshot({path:path.join(artifactDir,'desktop-1366-compact.png'),fullPage:true});
    await page.setViewportSize({width:1600,height:1000});
    await page.locator('#workbenchAiToggle').click();
    await page.screenshot({path:path.join(artifactDir,'desktop.png'),fullPage:true});
    await page.locator('#focusToggle').click();
    assert.equal(await page.locator('.app').evaluate(node => node.classList.contains('focus-mode')), true);
    await page.locator('#focusToggle').click();
    await page.setViewportSize({width:390,height:844});
    await page.locator('#workbenchDensity').selectOption('normal');
    await page.locator('#workbenchSearch').fill('6B');
    assert.equal(await page.locator('#workbenchEntities a:visible').count(),1,'Search stays usable on a narrow screen');
    await page.locator('#workbenchSearch').fill('');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), 'Wide schedule scrolls inside its panel, not the whole page');
    await page.screenshot({path:path.join(artifactDir,'mobile.png'),fullPage:true});
    await page.locator('.wb-drag-controls>summary').click();
    assert.ok(await page.locator('.wb-drag-options').evaluate(node=>{const r=node.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth&&r.top>=0&&r.bottom<=innerHeight;}),'Drag options fit mobile viewport');
    await page.screenshot({path:path.join(artifactDir,'drag-mobile.png'),fullPage:true});
    await page.locator('.wb-drag-controls>summary').click();
    await page.setViewportSize({width:1600,height:1000});
    for (const mode of ['teacher','classes','teachers','unplaced','diagnostics']) {
      await page.goto(base + '/tkb_editor.php?mode=' + mode);
      await page.locator('.wb-ai-prompts').waitFor({state:'attached'});
      assert.equal(await page.locator('.ttb-editor-workbench').count(),1,mode);
    }
    await page.goto(base + '/tkb_editor.php?mode=teacher');
    await page.locator('#workbenchSearch').fill('nguyen');
    assert.equal(await page.locator('#workbenchEntities a:visible').count(),1,'Vietnamese entity search ignores accents and case');
    await page.goto(base + '/tkb_editor.php?empty=1');
    assert.ok((await page.locator('body').innerText()).includes('Chưa có phương án'));
    await page.goto(base + '/tkb_xep.php');
    assert.equal(await page.locator('.wb-home-layout>.tabs').count(),1);
    assert.equal(await page.locator('.wb-home-content').count(),1);
    await page.screenshot({path:path.join(artifactDir,'workspace-home.png'),fullPage:true});
    await page.setViewportSize({width:390,height:844});
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2),'Workspace home fits a narrow viewport');
    for (const route of ['tkb_constraints.php','tkb_publish.php']) {
      await page.setViewportSize({width:1600,height:900});
      await page.goto(base+'/'+route);
      assert.equal(await page.locator('.wb-flow-layout>.steps').count(),1);
      assert.equal(await page.locator('.wb-flow-content').count(),1);
      assert.equal(await page.locator('.steps>a.active').count(),1);
      assert.equal(await page.locator('body').evaluate(n=>getComputedStyle(n).backgroundColor),'rgb(241, 245, 245)');
      if(route==='tkb_constraints.php') {
        const before = await forms();
        for(const name of ['teacher','availability','schooldays','lesson','subject','class','room','summary']) {
          await page.locator('[data-panel="'+name+'"]').click();
          assert.equal(await page.locator('[data-content="'+name+'"]').isVisible(),true,name);
        }
        assert.deepEqual(await forms(),before,'Constraint navigation preserves hidden fields and form actions');
      } else {
        assert.equal(await page.locator('#publishButton').isDisabled(),true,'GDĐP acknowledgements still required');
        assert.equal(await page.locator('[name="confirm_publish"]').isChecked(),false);
        assert.equal(await page.locator('[name="gdp_review_token"]').inputValue(),'synthetic-review-token');
      }
      await page.screenshot({path:path.join(artifactDir,route.replace('.php','')+'.png'),fullPage:true});
      await page.setViewportSize({width:390,height:844});
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2),route+' fits mobile');
      await page.screenshot({path:path.join(artifactDir,route.replace('.php','')+'-mobile.png'),fullPage:true});
    }
    const after = await (await fetch(base + '/state')).json();
    assert.deepEqual(after,initial,'Synthetic school-data hash is unchanged after all viewing/display interactions');
    assert.deepEqual(posts,[],'Opening, navigation, search, density and AI panel generate zero POSTs');
    assert.deepEqual(errors,[],'No browser errors');assert.deepEqual(resources,[],'No broken page resources');
    const servedLogs = logs.slice(Math.max(0, logs.indexOf('Development Server')));
    assert.ok(!/Fatal error|Warning:|Parse error/.test(servedLogs),servedLogs);
    console.log('PASS real editor presentation: desktop/mobile, all modes, empty state, AI text-only suggestions, preserved forms, zero POSTs and unchanged fixture data');
  } catch (error) {
    if (page) await page.screenshot({path:path.join(artifactDir,'failure.png'),fullPage:true}).catch(()=>{});
    throw error;
  } finally {
    if (browser) await browser.close();
    if (server) {server.kill();await new Promise(resolve=>server.once('exit',resolve));}
    fs.rmSync(dir,{recursive:true,force:true});
  }
})().catch(error=>{console.error(error);process.exit(1);});

