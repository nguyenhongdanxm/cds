<?php
/** TrolyAI workspace regression tests. Uses temporary data; no CDS users or network. */
declare(strict_types=1);
$base=sys_get_temp_dir().'/tw-test-'.bin2hex(random_bytes(6));
if(!mkdir($base,0700,true))throw new RuntimeException('No test directory.');
define('DATA_PATH',$base);
require __DIR__.'/../includes/trolyai_workspace_store.php';
require __DIR__.'/../includes/trolyai_workspace_skill.php';
require __DIR__.'/../includes/trolyai_workspace_csv.php';
require __DIR__.'/../includes/trolyai_workspace_catalog.php';
function ensure($bool,$reason){if(!$bool)throw new RuntimeException($reason);}
function fails(callable $test){try{$test();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Expected invalid argument.');}
try{
    $catalog=cds_tw_builtin_skills(cds_ai_assistants());
    ensure(count($catalog)===38,'All 38 included skills have unique IDs');
    $groups=[];
    foreach($catalog as $id=>$entry){
        ensure($entry['id']===$id && $entry['assistant']!=='' && $entry['task']!=='','Every skill has a supported route');
        ensure(cds_tw_content_fields($entry,6000)['title']===$entry['title'],'Catalog content meets Workspace limits');
        $groups[$entry['group']]=($groups[$entry['group']]??0)+1;
    }
    ensure($groups===['chung'=>7,'can-bo'=>11,'giao-vien'=>20],'Preserve the three groups from the skill package');
    ensure($catalog['the-thuc-van-ban-theo-nd30']['task']==='standardize','Route administrative formatting correctly');
    $teachers=cds_tw_builtin_skills(array_intersect_key(cds_ai_assistants(),['dayhoc'=>true]));
    ensure($teachers['soan-ke-hoach-bai-day']['assistant']==='dayhoc' && $teachers['the-thuc-van-ban-theo-nd30']['assistant']==='','Skill routing respects the granted assistants');
    $userA=['id'=>'alpha'];$userB=['id'=>'beta'];
    $empty=cds_tw_run($userA,'list',[]);
    ensure(count($empty['tasks'])===0&&count($empty['notes'])===0,'Empty initial state');
    $a=cds_tw_run($userA,'task.create',['title'=>'Nhiệm vụ thử']);
    ensure(count($a['tasks'])===1,'Create task');
    $taskId=$a['tasks'][0]['id'];
    $a=cds_tw_run($userA,'task.update',['id'=>$taskId,'status'=>'done']);
    ensure($a['tasks'][0]['status']==='done','Complete task');
    $a=cds_tw_run($userA,'note.create',['title'=>'Ghi chú','content'=>'Lưu ý kiểm thử']);
    ensure(count($a['notes'])===1,'Create note');
    ensure(count(cds_tw_run($userB,'list',[])['tasks'])===0,'Tenant isolation');
    fails(fn()=>cds_tw_run($userA,'task.update',['id'=>$taskId,'status'=>'admin']));
    fails(fn()=>cds_tw_run($userA,'note.create',['title'=>'','content'=>'empty']));
    fails(fn()=>cds_tw_run($userA,'unknown',[]));
    $a=cds_tw_run($userA,'task.delete',['id'=>$taskId]);
    ensure(count($a['tasks'])===0,'Delete task');
    $id=$a['notes'][0]['id'];$a=cds_tw_run($userA,'note.delete',['id'=>$id]);
    ensure(count($a['notes'])===0,'Delete note');
    $legacyPath=$base.'/trolyai_workspace/'.hash('sha256','cds-trolyai-v1:legacy').'.json';
    file_put_contents($legacyPath, '{"tasks":[{"id":"old","title":"Cũ","status":"open"}],"history":[{"id":"h-old","prompt":"Cũ","answer":"Cũ"}]}');
    $legacy=['id'=>'legacy'];
    $a=cds_tw_run($legacy,'task.update',['id'=>'old','due_date'=>'2028-02-29','priority'=>'high','title'=>'Đã sửa']);
    ensure($a['tasks'][0]['title']==='Đã sửa' && $a['history'][0]['id']==='h-old','Upgrade old records in place');
    $previous=file_get_contents($legacyPath);
    fails(fn()=>cds_tw_run($legacy,'task.update',['id'=>'old','due_date'=>'2026-02-29']));
    ensure(file_get_contents($legacyPath)===$previous,'Rejected update preserves existing data');
    fails(fn()=>cds_tw_run($userB,'task.update',['id'=>'old','status'=>'done']));

    $csv=$base.'/tasks.csv';
    file_put_contents($csv, "\xEF\xBB\xBFTên công việc;Số văn bản;Hạn xử lý;Chi tiết\n"
        .'"Rà soát kế hoạch";12/KH;05/12/2026;"Nội dung; tiếp theo"'."\n");
    $rows=cds_tw_read_task_csv(['error'=>UPLOAD_ERR_OK,'tmp_name'=>$csv,'size'=>filesize($csv),'name'=>'export.CSV']);
    ensure($rows[0]['due_date']==='2026-12-05' && $rows[0]['details']==='Nội dung; tiếp theo','CSV columns, date and quoting');
    $a=cds_tw_run($userA,'task.import',['rows'=>$rows]);
    $again=cds_tw_run($userA,'task.import',['rows'=>$rows]);
    ensure($again['tasks']===$a['tasks'] && count($a['tasks'])===1,'Repeat import is idempotent');
    fails(fn()=>cds_tw_run($userA,'task.import',['rows'=>[['title'=>'Good'],['title'=>'']]]));
    ensure(count(cds_tw_run($userA,'list',[])['tasks'])===1,'Batch failures are atomic');

    $zipPath=$base.'/skills.zip';
    $zip=new ZipArchive();
    ensure($zip->open($zipPath,ZipArchive::CREATE)===true,'Create skill sample');
    $zip->addFromString('checklist/SKILL.md',"# Kiểm tra hồ sơ\nRà soát các mục theo biểu mẫu.");
    $zip->addFromString('checklist/script.php','<?php throw new RuntimeException();');
    $zip->addFromString('../SKILL.md','# Bỏ qua mục có đường dẫn không hợp lệ');
    $zip->close();
    $upload=['error'=>UPLOAD_ERR_OK,'tmp_name'=>$zipPath,'size'=>filesize($zipPath),'name'=>'skills.zip'];
    $skill=cds_tw_read_skill($upload);
    ensure($skill['title']==='Kiểm tra hồ sơ' && !str_contains($skill['content'],'RuntimeException'),'ZIP imports only the selected text');
    $a=cds_tw_run($userA,'skill.create',$skill);
    ensure(count($a['skills'])===1 && cds_tw_run($userB,'list',[])['skills']===[],'Skills are private');
    $zip->open($zipPath);
    $zip->addFromString('duplicate/SKILL.md','# Ambiguous');
    $zip->close();
    fails(fn()=>cds_tw_read_skill($upload));

    $a=cds_tw_run($userA,'history.create',['prompt'=>'','answer'=>'Từ tệp','assistant'=>'vanban','task'=>'draft','template_id'=>'builtin:ke_hoach']);
    ensure($a['history'][0]['template_id']==='builtin:ke_hoach','History keeps task and template, including file-only prompts');
    fails(fn()=>cds_tw_run($userB,'history.delete',['id'=>$a['history'][0]['id']]));
    $request=['assistant'=>'vanban','task'=>'draft','input'=>'Lập kế hoạch','template_id'=>'builtin:ke_hoach'];
    fails(fn()=>cds_tw_run($userA,'job.create',['assistant'=>'dulieu']+$request));
    $job=cds_tw_run($userA,'job.create',$request)['jobs'][0];
    ensure($job['status']==='queued','Queue an AI request');
    fails(fn()=>cds_tw_run($userB,'job.cancel',['id'=>$job['id']]));
    $claimed=cds_tw_run($userA,'job.claim',['id'=>$job['id']])['jobs'][0];
    fails(fn()=>cds_tw_run($userA,'job.claim',['id'=>$job['id']]));
    fails(fn()=>cds_tw_run($userA,'job.cancel',['id'=>$job['id']]));
    $shouldNotCall=static function(){throw new RuntimeException('Provider should not be called');};
    $revoked=cds_tw_job_execute($claimed,['active'=>true],fn()=>false,$shouldNotCall);
    ensure($revoked['status']==='error','Recheck permission before making billable calls');
    $result=cds_tw_job_execute($claimed,['active'=>true],fn()=>true,static function($assistant,$task,$prompt,$reference){
        ensure($assistant==='vanban' && $task==='draft' && $prompt==='Lập kế hoạch' && str_contains($reference,'LOẠI MẪU: Kế hoạch'),'Correct model input and template');
        return ['ok'=>true,'content'=>'KẾ HOẠCH'];
    });
    $finished=cds_tw_run($userA,'job.finish',$result+['id'=>$job['id']])['jobs'][0];
    ensure($finished['status']==='done' && $finished['answer']==='KẾ HOẠCH','Persist the answer for later access');
    fails(fn()=>cds_tw_run($userA,'job.finish',$result+['id'=>$job['id']]));
    ensure(cds_tw_run($userA,'job.delete',['id'=>$job['id']])['jobs']===[],'Delete finished job');
    echo "PASS TrolyAI workspace: old records, atomic updates, tasks, CSV, skills, history, worker queue and per-user isolation\n";
}finally{
    foreach(glob($base.'/trolyai_workspace/*')?:[] as $file)@unlink($file);
    foreach(glob($base.'/*.*')?:[] as $file)@unlink($file);
    @rmdir($base.'/trolyai_workspace');@rmdir($base);
}
