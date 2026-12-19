const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync('assets/timetable-editor-ai.js', 'utf8');
function run(open) {
  const elements = {};
  function element(id) { return elements[id] = {dataset: {}, handlers: {}, children: [], value: '', disabled: false, textContent: '',
    addEventListener(type, fn) { const previous = this.handlers[type]; this.handlers[type] = previous ? () => { previous(); fn(); } : fn; },
    querySelectorAll() { return this.buttons || []; },
    querySelector(selector) { const name = selector.match(/name="([^"]+)"/)?.[1]; return this.children.find(x=>x.name===name); },
    appendChild(child) { this.children.push(child); },
    click() { this.clicks = (this.clicks || 0) + 1; this.handlers.click?.(); },
    requestSubmit() { this.requests = (this.requests || 0) + 1; this.handlers.submit(); }
  }; }
  ['sideAi','editorAiCommandForm','editorAiApplyForm','editorAiCheck','editorAiCommand','editorAiProgress','editorAiScope','editorAiSelection','lesson','aiTab'].forEach(element);
  elements.sideAi.dataset={open,mode:'teacher',teacher:'Nguyễn An',class:'6A'};
  elements.editorAiScope.value='screen';elements.lesson.dataset.entry=JSON.stringify({id:'a_1'});elements.lesson.innerText='Toán\n6A';
  for (const id of ['editorAiCommandForm','editorAiApplyForm']) elements[id].buttons = [{disabled: false}];
  vm.runInNewContext(source, {document: {getElementById: id => elements[id], querySelector: () => elements.aiTab, querySelectorAll:()=>[elements.lesson], createElement:()=>({})}});
  return elements;
}
let el = run('1');
assert.equal(el.aiTab.clicks, 1);
assert.equal(el.editorAiApplyForm.requests, undefined, 'Opening AI never applies');
el.lesson.click();assert.match(el.editorAiSelection.textContent,/Toán 6A/);
el.editorAiCheck.handlers.click();
assert.equal(el.editorAiCommand.value, 'Kiểm tra lỗi TKB');
assert.equal(el.editorAiCommandForm.requests, 1);
assert.equal(el.editorAiCommandForm.buttons[0].disabled, true);
assert.match(el.editorAiProgress.textContent, /Chưa áp dụng/);
assert.equal(el.editorAiApplyForm.requests, undefined, 'Check only submits preview');
const fields=Object.fromEntries(el.editorAiCommandForm.children.map(x=>[x.name,x.value]));
assert.deepEqual(fields,{ai_scope:'screen',ai_view_mode:'teacher',ai_view_class:'6A',ai_view_teacher:'Nguyễn An',ai_selected_id:'a_1'});
el.editorAiCheck.handlers.click();assert.equal(el.editorAiCommandForm.children.length,5,'Repeated submissions do not duplicate context fields');
el.editorAiApplyForm.handlers.submit();
assert.equal(el.editorAiApplyForm.buttons[0].disabled, true);
assert.match(el.editorAiProgress.textContent, /kiểm tra lại/);
el = run('0');assert.equal(el.aiTab.clicks, undefined, 'Normal editor keeps current tab');
assert.equal(el.editorAiCommandForm.requests,undefined,'Selection and scope setup never send requests');
console.log('PASS editor UI: context, selection, explicit preview/apply, check action and submit protection');
