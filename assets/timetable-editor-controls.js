/* Same scoped exam predicate as the server. It never saves or changes lesson data. */
var timetableExamRules = [];
try { timetableExamRules = JSON.parse(document.getElementById('timetableExamRules')?.textContent || '[]'); } catch (_) {}
function timetableExamMatches(rule, entry) {
  var classes = entry.classes || [], period = Number(entry.period);
  return rule.enabled === true && rule.subject === entry.subject && Number(rule.day) === Number(entry.day) && rule.session === entry.session && period >= Number(rule.period_from) && period <= Number(rule.period_to) && classes.length > 0 && classes.every(function (c) { return (rule.classes || []).includes(c); });
}
function timetableExamEntry(entry) { return timetableExamRules.some(function (r) { return timetableExamMatches(r,entry); }); }
function timetableExamOverlap(a,b) {
  if (Number(a.day) !== Number(b.day) || a.session !== b.session || Number(a.period) !== Number(b.period) || (a.classes || []).some(function (c) { return (b.classes || []).includes(c); })) return false;
  return timetableExamRules.some(function (r) { return timetableExamMatches(r,a) && timetableExamMatches(r,b); });
}
