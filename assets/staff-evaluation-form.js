(function(){
 'use strict';
 // Danh sách tài khoản chỉ có một bản trong trang; chép vào từng ô chọn.
 var options=document.getElementById('se-user-options');
 if(options)document.querySelectorAll('select[data-se-users]').forEach(function(select){var value=select.value;Array.from(select.options).slice(1).forEach(function(o){if(options.content.querySelector('option[value="'+CSS.escape(o.value)+'"]'))o.remove();});select.append(options.content.cloneNode(true));select.value=value;});
 // Chỉ gửi những dòng đã sửa.
 document.querySelectorAll('form[data-se-dirty]').forEach(function(form){
  var note=form.querySelector('[data-se-dirty-count]');
  function touch(event){var row=event.target.closest('[data-se-row]');if(!row)return;row.dataset.dirty='1';row.classList.add('se-dirty');if(note)note.textContent=form.querySelectorAll('[data-dirty]').length+' dòng chưa lưu';}
  form.addEventListener('input',touch);form.addEventListener('change',touch);
  form.addEventListener('submit',function(){form.querySelectorAll('[data-se-row]:not([data-dirty]) [name]').forEach(function(x){x.disabled=true;});});
  window.addEventListener('pageshow',function(event){if(event.persisted)location.reload();});
 });
 function set(field,value){field.value=value;field.dispatchEvent(new Event('change',{bubbles:true}));}
 var match=document.querySelector('[data-se-match]');if(match)match.addEventListener('click',function(){
  var rows=Array.from(document.querySelectorAll('[data-se-staff-row]')),names={},accounts={},used={};rows.forEach(function(r){names[r.dataset.name]=(names[r.dataset.name]||0)+1;var v=r.querySelector('[name$="[user_id]"]').value;if(v)used[v]=true;});
  options.content.querySelectorAll('option').forEach(function(o){(accounts[o.dataset.name]=accounts[o.dataset.name]||[]).push(o.value);});var n=0;
  rows.forEach(function(r){var s=r.querySelector('[name$="[user_id]"]'),c=accounts[r.dataset.name]||[];if(!s.value&&names[r.dataset.name]===1&&c.length===1&&!used[c[0]]){set(s,c[0]);n++;}});
  match.textContent=n?'Đã điền '+n+' tài khoản, hãy kiểm tra rồi Lưu phân công':'Không có tên trùng khớp duy nhất';});
 var levels=document.querySelector('[data-se-fill-levels]');if(levels)levels.addEventListener('click',function(){document.querySelectorAll('[data-se-suggested]').forEach(function(row){var value=row.dataset.seSuggested;if(value)row.querySelectorAll('[data-se-level]').forEach(function(select){if(!select.value)set(select,value);});});});
 var all=document.querySelector('[data-se-all]'),picks=Array.from(document.querySelectorAll('[data-se-pick]')),picked=document.querySelector('[data-se-picked]');function countPicks(){if(picked)picked.textContent='Đã chọn '+picks.filter(function(x){return x.checked;}).length+' hồ sơ';}
 if(all){all.disabled=!picks.length;all.addEventListener('change',function(){picks.forEach(function(x){x.checked=all.checked;});countPicks();});picks.forEach(function(x){x.addEventListener('change',countPicks);});}
 document.querySelectorAll('[data-se-criteria]').forEach(function(body){var out=body.closest('details').querySelector('[data-se-criteria-total]');function sum(){var t={A:0,B:0};body.querySelectorAll('tr').forEach(function(r){if(r.querySelector('[name$="[drop]"]').checked||!r.querySelector('[name$="[name]"]').value.trim())return;t[r.querySelector('[name$="[group]"]').value]+=Number(r.querySelector('[name$="[max]"]').value)||0;});t.A=Math.round(t.A*100)/100;t.B=Math.round(t.B*100)/100;out.textContent='Chung '+t.A+'/30 · Nhiệm vụ '+t.B+'/70'+(t.A===30&&t.B===70?'':' · Chưa khớp');}body.addEventListener('input',sum);body.addEventListener('change',sum);sum();});
 document.querySelectorAll('.se-person-detail').forEach(function(detail){
  var position=detail.querySelector('[data-se-position-input]'),profile=detail.querySelector('[data-se-profile]'),employment=detail.querySelector('[data-se-employment]'),external=detail.querySelector('[data-se-external]');
  function refresh(){detail.querySelector('[data-se-position]').textContent=position.value.trim()||'Chưa ghi chức danh';detail.querySelector('[data-se-profile-label]').textContent=profile.options[profile.selectedIndex].text;detail.querySelector('[data-se-employment-label]').textContent=employment.value==='hopdong'?'Hợp đồng':'Viên chức';detail.querySelector('[data-se-contract-basis]').hidden=employment.value!=='hopdong';detail.querySelector('[data-se-external-label]').hidden=!external.checked;}
  detail.addEventListener('input',refresh);detail.addEventListener('change',refresh);detail.querySelector('[data-se-close-detail]').addEventListener('click',function(){detail.open=false;detail.querySelector('summary').focus();});refresh();
 });
 function searchable(text){return text.toLocaleLowerCase('vi').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/đ/g,'d');}
 var search=document.querySelector('[data-se-staff-search]');if(search){search.addEventListener('input',function(){var q=searchable(search.value.trim()),count=0;document.querySelectorAll('[data-se-staff-row]').forEach(function(row){var name=searchable(row.querySelector('td').textContent);row.hidden=q!==''&&!name.includes(q);if(!row.hidden)count++;});document.querySelector('[data-se-search-empty]').hidden=count!==0;});}
 // Open collapsed invalid controls when native validation asks the user to correct them.
 document.addEventListener('invalid',function(event){var parent=event.target.parentElement;while(parent){if(parent.tagName==='DETAILS')parent.open=true;parent=parent.parentElement;}var row=event.target.closest('[data-se-staff-row]');if(row&&row.hidden){row.hidden=false;if(search)search.value='';}},true);
 var form=document.getElementById('se-self-evaluation-form');
 function revealIssue(link,focus){var field=link.dataset.seIssueField,target=field.charAt(0)==='#'?document.getElementById(field.slice(1)):(form&&form.elements.namedItem(field));if(!target||!target.tagName)return;var parent=target;while(parent){if(parent.tagName==='DETAILS')parent.open=true;parent=parent.parentElement;}if(target.matches('input,textarea,select')){target.setAttribute('aria-invalid','true');target.classList.add('se-invalid');if(focus)target.focus();}if(focus)target.scrollIntoView({block:'center',behavior:'smooth'});}
 var issueLinks=Array.from(document.querySelectorAll('[data-se-issue-field]'));issueLinks.forEach(function(link){revealIssue(link,false);link.addEventListener('click',function(event){event.preventDefault();revealIssue(link,true);});});if(issueLinks.length)revealIssue(issueLinks[0],true);
 if(!form)return;
 form.addEventListener('input',function(event){if(event.target.matches('input,textarea,select')){event.target.removeAttribute('aria-invalid');event.target.classList.remove('se-invalid');}});
 var inputs=Array.from(form.querySelectorAll('input[data-score-group]'));
 function update(){
  var sums={A:0,B:0},complete={A:true,B:true};
  inputs.forEach(function(input){var key=input.dataset.scoreGroup,value=input.value.trim();if(value===''||!input.validity.valid||!Number.isFinite(Number(value))){complete[key]=false;return;}sums[key]+=Number(value);});
  ['A','B','total'].forEach(function(key){var output=form.querySelector('[data-se-total="'+key+'"]');if(!output)return;var valid=key==='total'?complete.A&&complete.B:complete[key];output.textContent=valid?String(Math.round((key==='total'?sums.A+sums.B:sums[key])*100)/100):'Chưa đủ căn cứ';});
 }
 form.addEventListener('input',update);update();
 var fill=document.querySelector('[data-se-fill]');if(fill)fill.addEventListener('click',function(){inputs.forEach(function(input){if(input.value===''&&input.dataset.seSuggest!=='')input.value=input.dataset.seSuggest;});update();});
})();
