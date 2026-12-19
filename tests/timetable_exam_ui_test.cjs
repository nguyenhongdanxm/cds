const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
const rule={enabled:true,subject:'Toán',day:2,session:'Sáng',period_from:1,period_to:2,classes:['10A','10B','10C']};
const ctx={document:{querySelectorAll:()=>[],getElementById:()=>({textContent:JSON.stringify([rule])})}};
vm.runInNewContext(fs.readFileSync('assets/timetable-editor-controls.js','utf8'),ctx);
const a={subject:'Toán',classes:['10A'],day:2,session:'Sáng',period:1};const b={...a,classes:['10B']};
assert.equal(ctx.timetableExamOverlap(a,b),true);
for(const change of [{classes:['10A']},{classes:['11A']},{subject:'Văn'},{day:3},{session:'Chiều'},{period:3}])assert.equal(ctx.timetableExamOverlap(a,{...b,...change}),false,JSON.stringify(change));
ctx.timetableExamRules=[];assert.equal(ctx.timetableExamOverlap(a,b),false);
console.log('PASS exam UI: exact subject/day/session/period/class scope and no class-overlap exemption');
