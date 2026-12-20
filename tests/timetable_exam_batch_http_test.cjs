const assert=require('node:assert/strict'),cp=require('node:child_process'),fs=require('node:fs'),os=require('node:os'),path=require('node:path'),net=require('node:net');
async function run(legacy,publishedPrefix=false,missingPool=false){
 const dir=fs.mkdtempSync(path.join(os.tmpdir(),'cds-exam-http-'));let server,logs='';
 const listener=net.createServer();await new Promise(r=>listener.listen(0,'127.0.0.1',r));const port=listener.address().port;await new Promise(r=>listener.close(r));
 try{
  server=cp.spawn('php',['-d','opcache.enable_cli=0','-d','opcache.jit_buffer_size=0','-d',`session.save_path=${dir}`,'-S',`127.0.0.1:${port}`,'tests/timetable_exam_batch_http_fixture.php'],{env:{...process.env,CDS_EXAM_BATCH_FIXTURE:dir,CDS_EXAM_BATCH_LEGACY:legacy?'1':'0',CDS_EXAM_BATCH_PREFIX:publishedPrefix?'1':'0',CDS_EXAM_BATCH_MISSING_POOL:missingPool?'1':'0'},stdio:['ignore','pipe','pipe']});server.stdout.on('data',x=>logs+=x);server.stderr.on('data',x=>logs+=x);
  const base=`http://127.0.0.1:${port}`;let cookie='';
  async function request(url,post){const response=await fetch(base+url,{method:post?'POST':'GET',redirect:'manual',headers:{...(cookie?{cookie}:{}),...(post?{'Content-Type':'application/x-www-form-urlencoded'}:{})},...(post?{body:new URLSearchParams(post)}:{})});if(response.headers.get('set-cookie'))cookie=response.headers.get('set-cookie').split(';')[0];return response;}
  let ready=false;for(let i=0;i<50;i++){try{const r=await request('/state');if(r.ok){ready=true;break;}}catch{}await new Promise(r=>setTimeout(r,100));}assert.ok(ready,logs);
  const state=async()=>{const r=await request('/state');assert.equal(r.status,200,logs);return r.json();};
  const before=await state();assert.equal(before.writes,0);
  let r=await request('/tkb_exam.php',before.post);assert.equal(r.status,303);assert.equal(r.headers.get('location'),'/tkb_editor.php?exam_batch=1');
  assert.deepEqual(await state(),before,'POST preview does not write state');
  r=await request('/tkb_editor.php?exam_batch=1');const html=await r.text();assert.match(html,/Áp dụng 6 thay đổi/);assert.match(html,/Toán/);assert.match(html,/chưa lưu/);assert.doesNotMatch(html,/<script[^>]*>[^<]*(?:fetch|submit)\(/);
  if(legacy)assert.match(html,/Giữ nguyên 2 tiết chưa khớp phân công hiện tại/,'Legacy rows are disclosed in the real preview');
  if(missingPool)assert.match(html,/4 tiết còn thiếu/,'New inventory is disclosed before explicit apply');
  const form=html.match(/<form[^>]*id="examBatchApplyForm"[\s\S]*?<\/form>/)?.[0];assert.ok(form,'Real explicit apply form exists');
  const fields=Object.fromEntries([...form.matchAll(/<input type="hidden" name="([^"]+)" value="([^"]*)">/g)].map(m=>[m[1],m[2]]));assert.equal(fields.exam_action,'batch_apply');
  await request('/tkb_editor.php');assert.deepEqual(await state(),before,'Repeated viewing never applies');
  r=await request('/tkb_exam.php?viewer=1',fields);assert.equal(r.status,403);assert.deepEqual(await state(),before,'Viewer cannot save');
  r=await request('/tkb_exam.php',fields);assert.equal(r.status,303);const after=await state();assert.equal(after.writes,1);assert.equal(after.data.plans[0].entries.length,legacy?8:7);assert.equal(after.data.plans[0].unplaced.length,legacy?1:0);assert.equal(after.data.plans[0].undo_stack.length,1);
  if(legacy){assert.deepEqual(after.data.plans[0].entries.find(e=>e.activity_id==='published_legacy-group'),before.data.plans[0].entries.find(e=>e.activity_id==='published_legacy-group'));assert.deepEqual(after.data.plans[0].unplaced,before.data.plans[0].unplaced.filter(e=>e.id==='old-pending'));}
  if(publishedPrefix){assert.ok(after.data.plans[0].manual_mode);assert.deepEqual(after.data.plans[0].manual_open_sessions,before.data.plans[0].manual_open_sessions);if(!missingPool)assert.ok(after.data.plans[0].entries.every(e=>!e.activity_id.startsWith('v20260909164041_')),'Original stored activity IDs are kept');else{assert.equal(after.data.plans[0].entries.filter(e=>e.activity_id.startsWith('v20260909164041_')).length,4,'Only the four newly authorized exam activities use current IDs');for(const e of before.data.plans[0].entries)assert.ok(after.data.plans[0].entries.some(n=>n.activity_id===e.activity_id),'Every original ID is kept');}assert.deepEqual(after.data.double_lessons,before.data.double_lessons,'Projected constraint keys are not saved');}
  r=await request('/tkb_editor.php?exam_batch=1');assert.doesNotMatch(await r.text(),/id="examBatchApplyForm"/,'Apply consumes session preview');
  await request('/tkb_exam.php',fields);assert.deepEqual(await state(),after,'Replay does not save twice');
  await request('/tkb_exam.php',{...after.post,csrf:'bad'});assert.deepEqual(await state(),after,'Invalid CSRF leaves schedule unchanged');
  assert.doesNotMatch(logs,/PHP (?:Warning|Fatal error|Parse error)/);
  console.log('PASS HTTP batch'+(legacy?' with unmatched imported and pending rows':'')+(publishedPrefix?' with manual plan and published-prefix assignments':'')+(missingPool?' and missing weekly-load pool':'')+': real endpoint/form/session, preview zero saves, viewer403, explicit atomic apply/undo, consumed preview and replay/CSRF protection');
 }catch(error){console.error(logs);throw error;}finally{if(server&&server.exitCode===null){server.kill();await new Promise(r=>server.once('exit',r));}fs.rmSync(dir,{recursive:true,force:true});}
}
(async()=>{await run(false);await run(true);await run(false,true);await run(false,false,true);await run(false,true,true);})().catch(e=>{console.error(e);process.exitCode=1;});

