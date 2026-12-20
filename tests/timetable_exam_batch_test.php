<?php
require __DIR__.'/support/timetable_exam_batch_fixture.php';
function rejects(callable $call,string $label):void{$state=$GLOBALS['state'];$writes=$GLOBALS['writes'];try{$call();}catch(RuntimeException $e){check($state===$GLOBALS['state']&&$writes===$GLOBALS['writes'],'Rejected operation wrote: '.$label);return;}throw new LogicException('Expected rejection: '.$label);}
[$batchData,$batchAssignments]=batchFixture();$GLOBALS['state']=$batchData;$GLOBALS['assignments']=$batchAssignments;
$post=batchPost($batchData,$batchAssignments);$before=$batchData['plans'][0];
check(ttb_ai_errors($batchData,$batchAssignments,$before)===[],'Valid baseline fixture');
$preview=tte_exam_batch_preview($post,$batchData,$batchAssignments,'csrf');$candidate=$preview['candidate'];
check($GLOBALS['writes']===0&&$GLOBALS['state']===$batchData,'Preview is read-only');
check(count($preview['changes'])===6&&count($candidate['entries'])===7&&!$candidate['unplaced'],'Exam pairs placed and occupied pair relocated without loss');
check(ttb_ai_errors($batchData,$batchAssignments,$candidate)===[],'Real validators accept all simultaneous periods and relocated pair');
$map=array_column($candidate['entries'],null,'activity_id');
foreach(['examA','examB']as$a)foreach([1,2]as$p)check($map[$a.'_'.$p]['day']===5&&$map[$a.'_'.$p]['period']===$p,'Exact exam position');
check($map['blocker_1']['day']===2&&$map['blocker_1']['period']===1&&$map['blocker_2']['period']===2,'Displaced pair uses vacated cells atomically');
check($map['outside_1']===array_column($before['entries'],null,'activity_id')['outside_1'],'Outside class unchanged');
$apply=$post+['preview_token'=>$preview['token']];$apply['exam_action']='batch_apply';
tte_exam_batch_apply($apply,$preview,'csrf');$saved=$GLOBALS['state'];$after=$saved['plans'][0];
check($GLOBALS['writes']===1&&count($after['undo_stack'])===1&&$after['custom']==='keep-plan','One save, one undo and plan metadata kept');
check($saved['exam_sessions']===$batchData['exam_sessions'],'Apply keeps exam rules unchanged');
ttb_plan_undo($after);foreach(['entries','unplaced','score','errors']as$key)check($after[$key]===$before[$key],'Undo exact '.$key);
rejects(fn()=>tte_exam_batch_apply($apply,$preview,'csrf'),'Replay');$GLOBALS['state']=$batchData;
foreach(['csrf'=>'bad','workspace_id'=>'other','plan_id'=>'other','fingerprint'=>'stale']as$key=>$value){$bad=$apply;$bad[$key]=$value;rejects(fn()=>tte_exam_batch_apply($bad,$preview,'csrf'),'Apply '.$key);$bad=$post;$bad[$key]=$value;rejects(fn()=>tte_exam_batch_preview($bad,$batchData,$batchAssignments,'csrf'),'Preview '.$key);}
$bad=$preview;$bad['created_at']=time()-901;rejects(fn()=>tte_exam_batch_apply($apply,$bad,'csrf'),'Expired');
$bad=$apply;$bad['preview_token']='wrong';rejects(fn()=>tte_exam_batch_apply($bad,$preview,'csrf'),'Token');
$GLOBALS['busy']=true;rejects(fn()=>tte_exam_batch_apply($apply,$preview,'csrf'),'Concurrent optimizer');unset($GLOBALS['busy']);
$GLOBALS['fail_save']=true;rejects(fn()=>tte_exam_batch_apply($apply,$preview,'csrf'),'Save failure');unset($GLOBALS['fail_save']);
foreach(['drop','identity','scope','missing_exam','fixed']as$case){$bad=$preview;
    if($case==='drop')array_pop($bad['candidate']['entries']);
    if($case==='identity')$bad['candidate']['entries'][0]['teacher']='Changed';
    if($case==='scope')foreach($bad['candidate']['entries']as&$entry)if($entry['activity_id']==='outside_1')$entry['day']=3;
    if($case==='missing_exam')foreach($bad['candidate']['entries']as&$entry)if($entry['activity_id']==='examB_2')$entry['day']=3;
    unset($entry);
    if($case==='fixed'){$GLOBALS['state']['fixed_lessons']['blocker_1']=['day'=>5,'session'=>'Sáng','period'=>1];}
    rejects(fn()=>tte_exam_batch_apply($apply,$bad,'csrf'),'Tampered '.$case);$GLOBALS['state']=$batchData;
}
foreach(['locked','fixed','busy','room','closed','single','insufficient','outside_teacher']as$case){$fixture=$batchData;$as=$batchAssignments;
    if($case==='locked')$fixture['plans'][0]['entries'][2]['locked']=true;
    if($case==='fixed')$fixture['fixed_lessons']['blocker_1']=['day'=>5,'session'=>'Sáng','period'=>1];
    if($case==='busy'){$key='5|Sáng|1';$fixture['blocked'][hash('sha256','An|'.$key)]=['key'=>$key];}
    if($case==='room'){$fixture['rooms']=[['id'=>'r','name'=>'Shared room']];$fixture['room_assignments']=['examA_1'=>'r','examB_1'=>'r'];}
    if($case==='closed'){$fixture['plans'][0]['manual_mode']=true;$fixture['plans'][0]['manual_open_sessions']=['2|Sáng'];}
    if($case==='single')$fixture['exam_sessions'][0]['period_to']=1;
    if($case==='insufficient')$fixture['exam_sessions'][0]['period_to']=3;
    if($case==='outside_teacher'){$as[3]['teacher']='An';foreach($fixture['plans'][0]['entries']as&$entry)if($entry['activity_id']==='outside_1'){$entry['teacher']='An';$entry['day']=5;}unset($entry);}
    $GLOBALS['state']=$fixture;rejects(fn()=>tte_exam_batch_preview(batchPost($fixture,$as),$fixture,$as,'csrf'),'Constraint '.$case);$GLOBALS['state']=$batchData;
}
// When no exam source cell is vacated, displaced lessons must still find free cells.
$fallback=$batchData;foreach($fallback['plans'][0]['entries']as$i=>$entry)if(str_starts_with($entry['activity_id'],'examA_')){$raw=$entry;foreach(['day','session','period','activity_id']as$key)unset($raw[$key]);$fallback['plans'][0]['unplaced'][]=$raw;unset($fallback['plans'][0]['entries'][$i]);}
$fallback['plans'][0]['entries']=array_values($fallback['plans'][0]['entries']);$fp=tte_exam_batch_preview(batchPost($fallback,$batchAssignments),$fallback,$batchAssignments,'csrf');check(count($fp['candidate']['entries'])===7&&!$fp['candidate']['unplaced'],'Fallback free-slot relocation without overwrite');
$complete=$saved;$noop=tte_exam_batch_preview(batchPost($complete,$batchAssignments),$complete,$batchAssignments,'csrf');check($noop['changes']===[],'Already placed is a no-op');
$data=$batchData;$assignments=$batchAssignments;$plan=$before;$csrf='csrf';$classes=['9A','9B','8A'];$_GET=['exam_batch'=>'1'];$_SESSION=['tte_exam_batch_preview'=>$preview];
ob_start();require __DIR__.'/../includes/timetable_exam_panel.php';$html=ob_get_clean();check(str_contains($html,'examBatchApplyForm')&&str_contains($html,'Áp dụng 6 thay đổi')&&str_contains($html,' open'),'Real panel renders preview, changes and explicit apply');
$_SESSION['tte_exam_batch_preview']['fingerprint']='stale';ob_start();require __DIR__.'/../includes/timetable_exam_panel.php';$html=ob_get_clean();check((bool)preg_match('/class="btn btn-success btn-sm" disabled/',$html),'Stale preview disabled');
$_SESSION['tte_exam_batch_preview']['workspace']='other';ob_start();require __DIR__.'/../includes/timetable_exam_panel.php';$html=ob_get_clean();check(!str_contains($html,'examBatchApplyForm'),'No cross-workspace preview');
check($GLOBALS['locks']===$GLOBALS['unlocks']+1,'Every acquired lock released, busy attempt not unlocked');
echo "PASS batch exams: pure preview, pairs, occupied targets, fallback slots, exact scope/identity/inventory, constraints, atomic save/undo, stale/replay/CSRF/token/TTL, failure and real panel\n";
