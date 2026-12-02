/* TrolyAI Workspace — JS without external dependencies. */
(function(){
  'use strict';
  var cfg=window.CDS_TROLYAI||{}, assistants=cfg.assistants||{};
  var $=function(id){return document.getElementById(id)};
  var assistant=$('aiAssistant'),task=$('aiTask'),source=$('aiSourceFile'),files=$('aiReferenceFiles'),
      input=$('aiInput'),reference=$('aiReference'),result=$('aiResult'),status=$('aiStatus'),
      copy=$('aiCopy'),download=$('aiDownload'),submit=$('aiSubmit'),template=$('aiTemplate');
  var lastResult='',lastTemplate='',lastPrompt='',workspaceLoaded=false,saveResult=$('tw-save-result');
  function text(el,str){if(el)el.textContent=String(str==null?'':str)}
  function setError(message){text(status,message);if(status)status.classList.add('tw-error')}
  function clearError(){if(status)status.classList.remove('tw-error')}
  function showTab(tab){
    document.querySelectorAll('.tw-panel').forEach(function(p){p.classList.toggle('active',p.id==='tw-panel-'+tab)});
    document.querySelectorAll('.tw-nav').forEach(function(n){var yes=n.dataset.tab===tab;n.classList.toggle('active',yes);n.setAttribute('aria-current',yes?'page':'false')});
    if((tab==='tasks'||tab==='notes'||tab==='history')&&!workspaceLoaded)loadWorkspace();
  }
  document.querySelectorAll('[data-tab]').forEach(function(b){b.addEventListener('click',function(){showTab(b.dataset.tab)})});
  document.querySelectorAll('[data-open-tab]').forEach(function(b){b.addEventListener('click',function(){showTab(b.dataset.openTab)})});
  function configure(){
    if(!assistant||!task)return;
    var name=assistant.value,labels=(assistants[name]||{}).tasks||{};
    var old=task.value;task.replaceChildren();
    Object.keys(labels).forEach(function(k){var o=new Option(labels[k],k);task.add(o)});
    if(Object.prototype.hasOwnProperty.call(labels,old))task.value=old;
    var doc=name==='vanban',data=name==='dulieu';
    [['tw-template-wrap',doc],['tw-data-wrap',data],['tw-reference-wrap',!data],['tw-source-wrap',!data],['tw-files-wrap',!data]].forEach(function(v){var el=$(v[0]);if(el)el.hidden=!v[1]});
    if(download)download.hidden=!doc;
    if(data&&input)input.placeholder='Hỏi số liệu CDS trong nguồn, lớp và thời gian đã chọn...';
    else if(input)input.placeholder='Nhập công việc muốn AI thực hiện...';
  }
  if(assistant){assistant.addEventListener('change',configure);configure()}
  document.querySelectorAll('[data-quick]').forEach(function(b){b.addEventListener('click',function(){
    if(!assistant||!Object.prototype.hasOwnProperty.call(assistants,b.dataset.quick)){showTab('chat');setError('Tài khoản chưa có quyền trợ lý này.');return}
    showTab('chat');assistant.value=b.dataset.quick;configure();
    if(b.dataset.task&&Array.from(task.options).some(function(o){return o.value===b.dataset.task}))task.value=b.dataset.task;
    if(input)input.focus();
  })});
  if(submit)submit.addEventListener('click',async function(){
    clearError();
    var dataMode=assistant.value==='dulieu',prompt=input.value.trim(),hasFile=source&&source.files&&source.files.length;
    if(!prompt&&dataMode&&task.value==='overview')prompt='Đánh giá các số liệu trong nguồn, lớp và thời gian đã chọn; nêu nguồn và hạn chế.';
    if(!prompt&&!hasFile){setError('Vui lòng nhập nội dung hoặc chọn văn bản.');input.focus();return}
    var f=new FormData();
    [['csrf',cfg.aiCsrf],['assistant',assistant.value],['task',task.value],['provider',($('aiRequestProvider')||{}).value||''],['input',prompt],['reference',reference?reference.value.trim():''],['template_id',assistant.value==='vanban'&&template?template.value:'']].forEach(function(p){f.append(p[0],p[1])});
    if(dataMode)[['data_source','aiDataSource'],['data_from','aiDataFrom'],['data_to','aiDataTo'],['data_class','aiDataClass']].forEach(function(p){var el=$(p[1]);if(el)f.append(p[0],el.value)});
    if(!dataMode&&source&&source.files[0])f.append('source_document',source.files[0]);
    if(!dataMode&&files)Array.from(files.files).forEach(function(v){f.append('references[]',v)});
    submit.disabled=true;lastPrompt=prompt;if(saveResult)saveResult.disabled=true;lastResult='';lastTemplate='';if(copy)copy.disabled=true;if(download)download.disabled=true;
    result.className='tw-output empty';text(result,'Đang xử lý yêu cầu...');text(status,'Đang kết nối máy chủ AI...');
    try{
      var response=await fetch('ai_api.php',{method:'POST',credentials:'same-origin',body:f,headers:{'Accept':'application/json'}});
      var raw=await response.text(),json;
      try{json=JSON.parse(raw)}catch(_){throw new Error('Máy chủ không trả về JSON hợp lệ.')}
      if(!response.ok||!json.ok)throw new Error(json.message||'Không xử lý được yêu cầu.');
      lastResult=String(json.content||'');lastTemplate=String(json.template_id||'');
      result.className='tw-output';text(result,lastResult||'Không có nội dung trả về.');
      if(dataMode&&Array.isArray(json.sources)){
        var block=document.createElement('div');block.className='tw-info';block.style.marginTop='15px';
        text(block,'Nguồn số liệu: '+json.sources.map(function(s){return s.label||'Nguồn CDS'}).join(', ')+'. Truy xuất: '+(json.retrieved_at||'không rõ'));
        result.appendChild(block);
      }
      if(copy)copy.disabled=!lastResult;
      if(saveResult)saveResult.disabled=!lastResult||!lastPrompt;
      if(download)download.disabled=!lastResult||assistant.value!=='vanban';
      text(status,'Hoàn thành. Hãy kiểm tra kết quả trước khi sử dụng.');
    }catch(e){result.className='tw-output empty';text(result,'Không lấy được kết quả.');setError('Lỗi: '+e.message)}
    finally{submit.disabled=false}
  });
  if(saveResult)saveResult.addEventListener('click',async function(){
    if(!lastResult||!lastPrompt)return;
    saveResult.disabled=true;
    try{renderWorkspace(await workspace('history.create',{prompt:lastPrompt,answer:lastResult}));text(status,'Đã lưu lịch sử riêng.')}
    catch(e){setError(e.message);saveResult.disabled=false}
  });
  if(copy)copy.addEventListener('click',async function(){
    if(!lastResult)return;try{await navigator.clipboard.writeText(lastResult);text(status,'Đã sao chép.')}
    catch(e){setError('Trình duyệt không cho phép sao chép.')}
  });
  if(download)download.addEventListener('click',function(){
    if(!lastResult||!assistant||assistant.value!=='vanban')return;
    var f=document.createElement('form');f.method='POST';f.action='ai_document_download.php';f.hidden=true;
    [['csrf',cfg.aiCsrf],['content',lastResult],['template_id',lastTemplate]].forEach(function(p){var x=document.createElement('input');x.type='hidden';x.name=p[0];x.value=p[1];f.appendChild(x)});
    document.body.appendChild(f);f.submit();setTimeout(function(){f.remove()},1500);
  });
  async function workspace(action,params){
    var req=Object.assign({csrf:cfg.workspaceCsrf,action:action},params||{});
    var res=await fetch('trolyai_workspace_api.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(req)});
    var data=await res.json();
    if(!res.ok||!data.ok)throw new Error(data.message||'Không lưu được công việc.');
    return data.data;
  }
  function button(label,fn){
    var b=document.createElement('button');b.type='button';b.className='tw-ghost';text(b,label);b.addEventListener('click',fn);return b;
  }
  async function mutate(action,params){
    try{renderWorkspace(await workspace(action,params));}
    catch(err){alert('Không thực hiện được: '+err.message)}
  }
  function renderWorkspace(data){
    workspaceLoaded=true;
    var history=$('tw-history-list');
    if(history){
      history.replaceChildren();
      (data.history||[]).forEach(function(h){
        var row=document.createElement('div');row.className='tw-item';
        var left=document.createElement('div'),title=document.createElement('strong'),body=document.createElement('p');
        text(title,h.prompt);text(body,h.answer);left.append(title,body);
        var actions=document.createElement('div');actions.className='tw-row';
        actions.append(button('Tiếp tục',function(){if(!input||!reference)return;showTab('chat');input.value=h.prompt;reference.value=h.answer;input.focus()}),button('Xóa',function(){if(confirm('Xóa hội thoại?'))mutate('history.delete',{id:h.id})}));
        row.append(left,actions);history.appendChild(row);
      });
      if(!history.children.length)text(history,'Chưa lưu hội thoại.');
    }
    var tasks=$('tw-task-list'),notes=$('tw-note-list');
    if(tasks){
      tasks.replaceChildren();
      var taskRows=Array.isArray(data.tasks)?data.tasks:[];
      if(!taskRows.length){var e=document.createElement('p');e.className='tw-help';text(e,'Chưa có công việc nào.');tasks.appendChild(e)}
      taskRows.forEach(function(t){
        var row=document.createElement('div');row.className='tw-item'+(t.status==='done'?' done':'');
        var left=document.createElement('div'),title=document.createElement('strong');text(title,t.title);left.appendChild(title);
        var meta=document.createElement('small');text(meta,(t.status==='done'?'Đã hoàn thành':'Đang thực hiện')+' · '+new Date(t.created_at).toLocaleDateString('vi-VN'));left.appendChild(meta);
        var actions=document.createElement('div');actions.className='tw-row';
        actions.appendChild(button(t.status==='done'?'Mở lại':'Hoàn thành',function(){mutate('task.update',{id:t.id,status:t.status==='done'?'open':'done'})}));
        actions.appendChild(button('Xóa',function(){if(confirm('Xóa công việc này?'))mutate('task.delete',{id:t.id})}));
        row.appendChild(left);row.appendChild(actions);tasks.appendChild(row);
      });
    }
    if(notes){
      notes.replaceChildren();
      var noteRows=Array.isArray(data.notes)?data.notes:[];
      if(!noteRows.length){var empty=document.createElement('p');empty.className='tw-help';text(empty,'Chưa có ghi chú nào.');notes.appendChild(empty)}
      noteRows.forEach(function(n){
        var row=document.createElement('div');row.className='tw-item';
        var left=document.createElement('div'),title=document.createElement('strong');text(title,n.title);left.appendChild(title);
        var body=document.createElement('p');text(body,n.content);left.appendChild(body);
        row.appendChild(left);row.appendChild(button('Dùng cho AI',function(){if(!reference)return;showTab('chat');reference.value+=(reference.value?'\n\n':'')+n.title+'\n'+n.content;input.focus()}));row.appendChild(button('Xóa',function(){if(confirm('Xóa ghi chú này?'))mutate('note.delete',{id:n.id})}));notes.appendChild(row);
      });
    }
  }
  async function loadWorkspace(){try{renderWorkspace(await workspace('list'))}catch(e){workspaceLoaded=false;alert('Không tải được công việc: '+e.message)}}
  var taskForm=$('tw-task-form');if(taskForm)taskForm.addEventListener('submit',async function(e){
    e.preventDefault();var title=$('tw-task-title').value.trim();if(!title)return;
    try{renderWorkspace(await workspace('task.create',{title:title}));taskForm.reset()}
    catch(err){alert(err.message)}
  });
  var noteForm=$('tw-note-form');if(noteForm)noteForm.addEventListener('submit',async function(e){
    e.preventDefault();var title=$('tw-note-title').value.trim(),content=$('tw-note-body').value.trim();if(!title||!content)return;
    try{renderWorkspace(await workspace('note.create',{title:title,content:content}));noteForm.reset()}
    catch(err){alert(err.message)}
  });
  if(location.hash){var name=location.hash.slice(1);if(document.getElementById('tw-panel-'+name))showTab(name)}
})();
