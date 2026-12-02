<?php
/** TrolyAI workspace regression tests. Uses temporary data; no CDS users or network. */
declare(strict_types=1);
$base=sys_get_temp_dir().'/tw-test-'.bin2hex(random_bytes(6));
if(!mkdir($base,0700,true))throw new RuntimeException('No test directory.');
define('DATA_PATH',$base);
require __DIR__.'/../includes/trolyai_workspace_store.php';
function ensure($bool,$reason){if(!$bool)throw new RuntimeException($reason);}
function fails(callable $test){try{$test();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Expected invalid argument.');}
try{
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
    echo "PASS TrolyAI workspace: create, update, delete, validation, per-user isolation\n";
}finally{
    foreach(glob($base.'/trolyai_workspace/*')?:[] as $file)@unlink($file);
    @rmdir($base.'/trolyai_workspace');@rmdir($base);
}
