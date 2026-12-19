const fs = require('node:fs');
const cp = require('node:child_process');
const assert = require('node:assert/strict');
const base = process.env.CDS_UI_BASE_REF;
assert.match(base || '', /^[a-f0-9]{40}$/, 'Supply the PR base commit for preservation checks');
const old = file => cp.execFileSync('git', ['show', `${base}:${file}`], {encoding: 'utf8', maxBuffer: 4 * 1024 * 1024});
for (const [file, marker] of [['tkb_editor.php', '?><!-- CDS TKB editor deployment marker:'], ['tkb_xep.php', '?><!doctype html>'], ['tkb_constraints.php', '?><!doctype html>'], ['tkb_publish.php', '?><!doctype html>']]) {
  const before = old(file), after = fs.readFileSync(file, 'utf8');
  assert.ok(before.includes(marker) && after.includes(marker));
  assert.equal(after.split(marker)[0], before.split(marker)[0], `${file}: controllers and data operations must remain byte-for-byte unchanged`);
  const forms = text => text.match(/<form\b[\s\S]*?<\/form>/g) || [];
  assert.deepEqual(forms(after), forms(before), `${file}: existing form actions, hidden fields and submit behavior are unchanged`);
}
for (const file of ['includes/timetable_builder.php', 'includes/timetable_builder_store.php', 'includes/timetable_editor_ai.php', 'includes/timetable_editor_ai_panel.php', 'assets/timetable-editor-ai.js']) {
  assert.equal(fs.readFileSync(file, 'utf8'), old(file), `${file}: no solver, storage or AI apply changes`);
}
const js = fs.readFileSync('assets/timetable-workbench.js', 'utf8');
assert.doesNotMatch(js, /\bfetch\s*\(|XMLHttpRequest|sendBeacon|\.requestSubmit\s*\(|\.submit\s*\(|localStorage|sessionStorage|location\s*=/, 'Display script must not submit, call APIs or persist data');
assert.doesNotMatch(fs.readFileSync('includes/timetable_workbench_entities.php', 'utf8'), /ttb_save|save_json|file_put_contents|\$_POST|method="post"/i, 'Entity navigation is read-only');
console.log('PASS presentation safety: byte-identical controllers, existing forms, solver/storage/AI; no new write APIs or automatic submission');

