const fs = require('node:fs');
const cp = require('node:child_process');
const assert = require('node:assert/strict');
const base = process.env.CDS_UI_BASE_REF;
assert.match(base || '', /^[a-f0-9]{40}$/, 'Supply the PR base commit for preservation checks');
const old = file => cp.execFileSync('git', ['show', `${base}:${file}`], {encoding: 'utf8', maxBuffer: 4 * 1024 * 1024});
for (const [file, marker] of [['tkb_editor.php', '?><!-- CDS TKB editor deployment marker:'], ['tkb_xep.php', '?><!doctype html>'], ['tkb_constraints.php', '?><!doctype html>'], ['tkb_publish.php', '?><!doctype html>']]) {
  const before = old(file), after = fs.readFileSync(file, 'utf8');
  assert.ok(before.includes(marker) && after.includes(marker));
  // Permit only the two reviewed manual pair-validation replacements; freeze every other controller byte.
  const oldManualCheck = "$errors=array_values(array_unique(array_merge(ttb_validate_entries($copy['entries'],$activities),ttb_subject_constraint_errors($data,$copy['entries']))));if($errors)throw new RuntimeException($errors[0]);";
  const newManualCheck = "$errors=ttb_manual_edit_errors($data,$activities,(array)$plan['entries'],(array)$copy['entries']);if($errors)throw new RuntimeException($errors[0]);$copy['errors']=array_values(array_unique(array_merge(ttb_validate_entries($copy['entries'],$activities,$data),ttb_subject_constraint_errors($data,$copy['entries']))));";
  const controller = text => file==='tkb_editor.php' ? text.replace('if(count($list)>1&&!ttb_exam_group_allowed($data,$list)){','if(count($list)>1){') : file==='tkb_xep.php' ? text.split(newManualCheck).join(oldManualCheck) : text;
  assert.equal(controller(after.split(marker)[0]), controller(before.split(marker)[0]), `${file}: controllers and data operations must remain byte-for-byte unchanged`);
  const forms = text => text.match(/<form\b[\s\S]*?<\/form>/g) || [];
  assert.deepEqual(forms(after), forms(before), `${file}: existing form actions, hidden fields and submit behavior are unchanged`);
}
for (const file of ['includes/timetable_builder_store.php']) {
  assert.equal(fs.readFileSync(file, 'utf8'), old(file), `${file}: no solver, storage or AI apply changes`);
}
const js = fs.readFileSync('assets/timetable-workbench.js', 'utf8');
assert.doesNotMatch(js, /\bfetch\s*\(|XMLHttpRequest|sendBeacon|\.requestSubmit\s*\(|\.submit\s*\(|sessionStorage|location\s*=/, 'Display script must not submit, call APIs or persist data');
const functions = source => {const matches=Array.from(source.matchAll(/^function (\w+)\(/gm));return Object.fromEntries(matches.map((m,i)=>[m[1],source.slice(m.index,matches[i+1]?.index??source.length).trim()]));};
const oldBuilder=functions(old('includes/timetable_builder.php')),newBuilder=functions(fs.readFileSync('includes/timetable_builder.php','utf8'));
const examChanges=new Set(['ttb_default','ttb_data','ttb_workspace_create','ttb_validate_entries','ttb_subject_limit_error','ttb_subject_constraint_errors','ttb_generate','ttb_plan_from_published']);
for(const [name,body]of Object.entries(oldBuilder))if(!examChanges.has(name))assert.equal(newBuilder[name],body,name+': unrelated builder behavior preserved, including save/publication');
for(const name of Object.keys(newBuilder))if(!(name in oldBuilder))assert.ok(name.startsWith('ttb_exam_'),'Only exam helpers are added');
const ai = fs.readFileSync('includes/timetable_editor_ai.php','utf8');
assert.equal(ai.split('function tte_ai_apply(')[1],old('includes/timetable_editor_ai.php').split('function tte_ai_apply(')[1],'AI apply validation, lock, stale checks and save are unchanged');
const panelForms = text => text.match(/<form\b[\s\S]*?<\/form>/g) || [];
assert.deepEqual(panelForms(fs.readFileSync('includes/timetable_editor_ai_panel.php','utf8')),panelForms(old('includes/timetable_editor_ai_panel.php')),'Existing AI preview/apply forms stay intact');
assert.equal((js.match(/localStorage\./g)||[]).length,2,'Only read/write the tools preference');
assert.match(js,/localStorage\.getItem\(toolsKey\)/);
assert.match(js,/localStorage\.setItem\(toolsKey, app\.classList\.contains\('wb-tools-collapsed'\) \? 'hidden' : 'visible'\)/);
assert.match(js,/var toolsKey = 'cds\.tkb\.ui\.tools'/);
assert.doesNotMatch(fs.readFileSync('assets/timetable-editor-controls.js','utf8'),/\bfetch\s*\(|XMLHttpRequest|sendBeacon|\.submit\s*\(|requestSubmit|localStorage|sessionStorage/,'Drag controls use existing validation and do not save on toggle');
assert.doesNotMatch(fs.readFileSync('includes/timetable_workbench_entities.php', 'utf8'), /ttb_save|save_json|file_put_contents|\$_POST|method="post"/i, 'Entity navigation is read-only');
console.log('PASS safety: preserved forms, storage/publication and AI apply; bounded exam changes, tools preference only and no automatic submission');


for(const file of ['includes/timetable_editor_diagnostics.php','includes/timetable_editor_diagnostics_panel.php'])assert.doesNotMatch(fs.readFileSync(file,'utf8'),/ttb_save|save_json|file_put_contents|\\$_POST|method="post"/i,'Diagnostic explanation cannot write records');
