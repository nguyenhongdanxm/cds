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
    if($case==='room'){$fixture['rooms']=[['id'=>'r','name'=>'Shared room']];$fixture['room_assignments']=['examA_1'=>'r','examA_2'=>'r','examB_1'=>'r','examB_2'=>'r'];}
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

// Imported/unmatched activity IDs are legitimate in older drafts (see ttb_plan_from_published).
// An unrelated one must never veto the whole batch, and must never be rewritten or rebound.
$legacy=$batchData;
$imported=['activity_id'=>'published_'.str_repeat('a',64),'subject'=>'HĐTN','teacher'=>'Dũng','classes'=>['7A','7B'],'day'=>3,'session'=>'Sáng','period'=>3,'locked'=>false,'source_published_week_id'=>'old-week','custom'=>['keep'=>'exact']];
$sameClass=['activity_id'=>'old-gdp-id','subject'=>'GDĐP','teacher'=>'Hà','classes'=>['9A'],'day'=>6,'session'=>'Sáng','period'=>3,'locked'=>false];
$oldPending=['id'=>'old-unplaced-id','subject'=>'Sinh học','teacher'=>'Lan','classes'=>['8A'],'custom'=>'keep-pending'];
$legacy['plans'][0]['entries'][]=$imported;$legacy['plans'][0]['entries'][]=$sameClass;$legacy['plans'][0]['unplaced'][]=$oldPending;
$GLOBALS['state']=$legacy;$GLOBALS['assignments']=$batchAssignments;$legacyBefore=$legacy;$legacyWrites=$GLOBALS['writes'];
$legacyPost=batchPost($legacy,$batchAssignments);$legacyPreview=tte_exam_batch_preview($legacyPost,$legacy,$batchAssignments,'csrf');
check($GLOBALS['state']===$legacyBefore&&$GLOBALS['writes']===$legacyWrites,'Legacy preview never writes');
check(count($legacyPreview['preserved'])===3&&count($legacyPreview['changes'])===6,'Imported, same-class unrelated and pending rows do not block preview');
$legacyMap=array_column($legacyPreview['candidate']['entries'],null,'activity_id');
check($legacyMap[$imported['activity_id']]===$imported&&$legacyMap['old-gdp-id']===$sameClass&&$legacyPreview['candidate']['unplaced']===[$oldPending],'Every unmatched row remains byte-for-byte unchanged');
$legacyApply=$legacyPost+['preview_token'=>$legacyPreview['token']];
// Even an otherwise valid move within selected classes is forbidden for an unmatched identity.
$tampered=$legacyPreview;foreach($tampered['candidate']['entries']as&$entry)if($entry['activity_id']==='old-gdp-id')$entry['day']=7;unset($entry);
rejects(fn()=>tte_exam_batch_apply($legacyApply,$tampered,'csrf'),'Apply cannot move unmatched same-class row');
$tampered=$legacyPreview;$raw=$oldPending;$raw['activity_id']=$raw['id'];$raw['day']=7;$raw['session']='Chiều';$raw['period']=1;$tampered['candidate']['entries'][]=$raw;$tampered['candidate']['unplaced']=[];
rejects(fn()=>tte_exam_batch_apply($legacyApply,$tampered,'csrf'),'Apply cannot place an unmatched pending row');
tte_exam_batch_apply($legacyApply,$legacyPreview,'csrf');check($GLOBALS['writes']===$legacyWrites+1,'Legacy batch still has exactly one save');
$legacySaved=$GLOBALS['state']['plans'][0];ttb_plan_undo($legacySaved);foreach(['entries','unplaced','score','errors']as$key)check($legacySaved[$key]===$legacyBefore['plans'][0][$key],'Legacy undo restores exact '.$key);
$GLOBALS['state']=$legacy;
foreach(['target','teacher','room','same_id_changed_teacher']as$case){$probe=$legacy;$as=$batchAssignments;
    if($case==='target'){$probe['plans'][0]['entries'][6]['day']=5;$probe['plans'][0]['entries'][6]['period']=1;}
    if($case==='teacher'){$probe['plans'][0]['entries'][5]['day']=5;$probe['plans'][0]['entries'][5]['period']=1;$probe['plans'][0]['entries'][5]['teacher']='An';}
    if($case==='room'){$probe['plans'][0]['entries'][5]['day']=5;$probe['plans'][0]['entries'][5]['period']=1;$probe['rooms']=[['id'=>'r','name'=>'Legacy room']];$probe['room_assignments']=[$imported['activity_id']=>'r','examA_1'=>'r','examA_2'=>'r'];}
    if($case==='same_id_changed_teacher')$as[0]['teacher']='New teacher';
    try{tte_exam_batch_preview(batchPost($probe,$as),$probe,$as,'csrf');throw new LogicException('Expected legacy conflict: '.$case);}catch(RuntimeException $e){
        if($case==='target')check(str_contains($e->getMessage(),'GDĐP')&&str_contains($e->getMessage(),'9A')&&str_contains($e->getMessage(),'tiết 1'),'Target failure identifies the actual lesson and position');
        if($case==='same_id_changed_teacher')check(str_contains($e->getMessage(),'9A')&&str_contains($e->getMessage(),'phân công hiện tại'),'Never guess a new teacher for an old ID');
    }
    check($GLOBALS['state']===$legacy,'Legacy conflict never writes');
}
$data=$legacy;$assignments=$batchAssignments;$plan=$legacy['plans'][0];$_SESSION=['tte_exam_batch_preview'=>$legacyPreview];
$_SESSION['tte_exam_batch_preview']['preserved'][0]='<script>untrusted</script>';
ob_start();require __DIR__.'/../includes/timetable_exam_panel.php';$html=ob_get_clean();
check(str_contains($html,'Giữ nguyên 3 tiết')&&str_contains($html,'&lt;script&gt;untrusted')&&!str_contains($html,'<script>untrusted'),'Preserved lesson notice is explicit and escaped');
echo "PASS legacy batch: unrelated imported/GDĐP/pending rows preserved, one save/undo, unresolved target diagnosis, teacher/room collisions, changed identity and tampered candidate rejected\n";


// Select already grouped activities once for all member classes, without splitting or cloning them.
$grouped=$batchData;$grouped['groups']=[['id'=>'exam-group','assignment_ids'=>['examA','examB'],'teacher'=>'An','subject'=>'Ngữ văn','periods'=>2]];
$groupActivities=ttb_apply_lesson_rules(ttb_activities($batchAssignments,$grouped['groups']),$grouped);
$grouped['plans'][0]['entries']=array_values(array_filter($batchData['plans'][0]['entries'],fn($e)=>!str_starts_with($e['activity_id'],'examA_')));$grouped['plans'][0]['unplaced']=[];
foreach($groupActivities as$a)if(($a['group_id']??'')==='exam-group')$grouped['plans'][0]['entries'][]=array_merge($a,['activity_id'=>$a['id'],'day'=>2,'session'=>'Sáng','period'=>(int)substr($a['id'],-1),'locked'=>false]);
$GLOBALS['state']=$grouped;$gp=tte_exam_batch_preview(batchPost($grouped,$batchAssignments),$grouped,$batchAssignments,'csrf');
check(count($gp['candidate']['entries'])===5&&!$gp['candidate']['unplaced'],'Grouped exam activities placed once, no duplication or loss');
check(ttb_ai_errors($grouped,$batchAssignments,$gp['candidate'])===[],'Actual validators accept grouped exams and displaced other lessons');
$gm=array_column($gp['candidate']['entries'],null,'activity_id');foreach([1,2]as$p)check($gm['exam-group_'.$p]['classes']===['9A','9B']&&$gm['exam-group_'.$p]['day']===5,'Group membership and exact exam time preserved');
$groupPost=batchPost($grouped,$batchAssignments)+['preview_token'=>$gp['token']];$groupWrites=$GLOBALS['writes'];tte_exam_batch_apply($groupPost,$gp,'csrf');
check($GLOBALS['writes']===$groupWrites+1,'Grouped exam applies once');$undo=$GLOBALS['state']['plans'][0];ttb_plan_undo($undo);check($undo['entries']===$grouped['plans'][0]['entries'],'Grouped undo restores exact original entries');
$partialGroup=$grouped;$partialGroup['exam_sessions'][0]['classes']=['9A','8A'];
try{tte_exam_batch_preview(batchPost($partialGroup,$batchAssignments),$partialGroup,$batchAssignments,'csrf');throw new LogicException('Expected partial group rejection');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'Tiết ghép có lớp ngoài phạm vi')&&str_contains($e->getMessage(),'9A+9B'),'Partial group diagnosis names all required classes');}

// Pair order is not a chronology constraint: the production validator accepts either orientation.
$reverse=$batchData;foreach($reverse['plans'][0]['entries']as&$entry){
 if(str_starts_with($entry['activity_id'],'examA_')){$entry['day']=5;$entry['period']=3-$entry['period'];$reverse['fixed_lessons'][$entry['activity_id']]=['day'=>5,'session'=>'Sáng','period'=>$entry['period']];}
 if(str_starts_with($entry['activity_id'],'blocker_'))$entry['day']=3;
}unset($entry);
$GLOBALS['state']=$reverse;$rp=tte_exam_batch_preview(batchPost($reverse,$batchAssignments),$reverse,$batchAssignments,'csrf');$rm=array_column($rp['candidate']['entries'],null,'activity_id');
check($rm['examA_1']['period']===2&&$rm['examA_2']['period']===1&&count($rp['changes'])===2,'Reversed fixed pair stays exactly in place while other class is scheduled');
check(ttb_ai_errors($reverse,$batchAssignments,$rp['candidate'])===[],'Reversed pair obeys actual adjacency/fixed validators');
$reverseComplete=$reverse;$reverseComplete['plans'][0]=$rp['candidate'];$reverseComplete['fixed_lessons']=[];
$reverseNoop=tte_exam_batch_preview(batchPost($reverseComplete,$batchAssignments),$reverseComplete,$batchAssignments,'csrf');check($reverseNoop['changes']===[],'Already correct reversed pair stays a no-op without a fixed rule');
$roomFlexible=$batchData;$roomFlexible['rooms']=[['id'=>'r','name'=>'Shared room']];$roomFlexible['room_assignments']=['examA_1'=>'r','examB_1'=>'r'];
$roomPreview=tte_exam_batch_preview(batchPost($roomFlexible,$batchAssignments),$roomFlexible,$batchAssignments,'csrf');$roomMap=array_column($roomPreview['candidate']['entries'],null,'activity_id');
check($roomMap['examA_1']['period']!==$roomMap['examB_1']['period']&&ttb_ai_errors($roomFlexible,$batchAssignments,$roomPreview['candidate'])===[],'Alternative pair orientation can avoid a real room conflict while keeping all constraints');

// Report the real rejecting rule instead of saying every failure is a shortage of independent lessons.
foreach(['session','range','teacher_busy','class_busy','school_closed','locked_exam','fixed_exam','manual_closed','period_count']as$case){$probe=$batchData;$expected='';
 if($case==='session'){$probe['exam_sessions'][0]['session']='Chiều';$probe['subject_rules']['Ngữ văn']=['session'=>'Sáng'];$expected='chỉ cho buổi Sáng';}
 if($case==='range'){$probe['subject_rules']['Ngữ văn']=['period_from'=>3,'period_to'=>4];$expected='Khoảng tiết của môn: 3–4';}
 if($case==='teacher_busy'){$key='5|Sáng|1';$probe['blocked'][hash('sha256','An|'.$key)]=['key'=>$key];$expected='giáo viên bận đã lưu: An';}
 if($case==='class_busy'){$key='5|Sáng|1';$probe['class_blocked'][hash('sha256','9A|'.$key)]=['key'=>$key];$expected='lớp bận đã lưu: 9A';}
 if($case==='school_closed'){$probe['scope_blocks']=[['key'=>'5|Sáng|1','scope'=>'school','value'=>'']];$expected='toàn trường';}
 if($case==='locked_exam'){$probe['plans'][0]['entries'][0]['locked']=true;$expected='Tiết đã khóa tại Thứ 2';}
 if($case==='fixed_exam'){$probe['fixed_lessons']['examA_1']=['day'=>2,'session'=>'Sáng','period'=>1];$expected='Vị trí khai báo: Thứ 2';}
 if($case==='manual_closed'){$probe['plans'][0]['manual_mode']=true;$probe['plans'][0]['manual_open_sessions']=['2|Sáng'];$expected='không học trong phương án thủ công';}
 if($case==='period_count'){$probe['exam_sessions'][0]['period_to']=3;$expected='Có 2 tiết phù hợp';}
 $stateBefore=$GLOBALS['state'];$writesBefore=$GLOBALS['writes'];
 try{tte_exam_batch_preview(batchPost($probe,$batchAssignments),$probe,$batchAssignments,'csrf');throw new LogicException('Expected exact rule rejection '.$case);}catch(RuntimeException $e){check(str_contains($e->getMessage(),'Lớp 9A')&&str_contains($e->getMessage(),$expected),'Exact diagnosis '.$case.': '.$e->getMessage());}
 check($GLOBALS['state']===$stateBefore&&$GLOBALS['writes']===$writesBefore,'Rule rejection never writes '.$case);
}
echo "PASS exam selection: grouped activities once per member class, no split/clone, grouped apply/undo, reversed fixed pairs and exact rule diagnostics\n";

// Reproduce the live manual-plan case with anonymized data: the same assignment gains a vYYYYMMDDHHMMSS_ prefix.
if(!defined('PCCM_DATA_PATH'))define('PCCM_DATA_PATH',sys_get_temp_dir().'/cds-manual-exam-no-school-data');
if(!function_exists('load_json')){function load_json($file,$default=[]){return $default;}}
if(!function_exists('pccm_published_source')){function pccm_published_source($dir){return null;}}
if(!function_exists('gdp_load')){function gdp_load($dir,$version){return [];}}
$versionPrefix='v20260909164041_';$publishedAssignments=$batchAssignments;foreach($publishedAssignments as&$a)$a['id']=$versionPrefix.$a['id'];unset($a);
$manual=$batchData;$manual['plans']=[ttb_manual_plan($manual,$batchAssignments,'Synthetic older manual plan',['2|Sáng','5|Sáng'])];$manual['plans'][0]['id']='p';
foreach($manual['plans'][0]['unplaced']as$i=>$entry)if($entry['assignment_id']==='examA'){$manual['plans'][0]['entries'][]=array_merge($entry,['activity_id'=>$entry['id'],'day'=>2,'session'=>'Sáng','period'=>$entry['pair_order'],'locked'=>false]);unset($manual['plans'][0]['unplaced'][$i]);}
$manual['plans'][0]['unplaced']=array_values($manual['plans'][0]['unplaced']);$GLOBALS['state']=$manual;$GLOBALS['assignments']=$publishedAssignments;
$manualCopy=$manual;$manualWrites=$GLOBALS['writes'];$manualPost=batchPost($manual,$publishedAssignments);$mp=tte_exam_batch_preview($manualPost,$manual,$publishedAssignments,'csrf');
$mc=tte_exam_batch_context($manual,$publishedAssignments,$manual['plans'][0]);
check(count($mc['aliases'])===7&&!$mp['preserved']&&count($mp['changes'])===4,'All current activities resolve solely through exact version lineage and ordinal');
check($GLOBALS['state']===$manualCopy&&$GLOBALS['writes']===$manualWrites,'Published-prefix preview does not save');
check(tte_exam_batch_errors($manual,$publishedAssignments,$mp['candidate'])===[],'Real validator sees the current inventory and projected pair rules');
$mma=array_column($mp['candidate']['entries'],null,'activity_id');foreach(['examA','examB']as$assignment)foreach([1,2]as$ordinal){$e=$mma[$assignment.'_'.$ordinal];check($e['id']===$assignment.'_'.$ordinal&&$e['assignment_id']===$assignment&&$e['teacher']==='An'&&$e['day']===5,'Stored activity/assignment IDs and teacher stay unchanged');}
$manualApply=$manualPost+['preview_token'=>$mp['token']];tte_exam_batch_apply($manualApply,$mp,'csrf');check($GLOBALS['writes']===$manualWrites+1,'Prefix-aware apply saves once');
$manualSaved=$GLOBALS['state'];check($manualSaved['double_lessons']===$manual['double_lessons']&&$manualSaved['fixed_lessons']===$manual['fixed_lessons']&&$manualSaved['exam_sessions']===$manual['exam_sessions'],'Constraint projection never persists rewritten keys');
$manualUndo=$manualSaved['plans'][0];ttb_plan_undo($manualUndo);foreach(['entries','unplaced','score','errors']as$key)check($manualUndo[$key]===$manual['plans'][0][$key],'Prefix-aware undo restores exact '.$key);
$GLOBALS['state']=$manual;
$closedManual=$manual;$closedManual['plans'][0]['manual_open_sessions']=['2|Sáng'];
try{tte_exam_batch_preview(batchPost($closedManual,$publishedAssignments),$closedManual,$publishedAssignments,'csrf');throw new LogicException('Expected closed exam session');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'Thứ 5')&&str_contains($e->getMessage(),'không học trong phương án thủ công')&&!str_contains($e->getMessage(),'chưa đủ tiết kiểm tra khớp'),'After ID reconciliation the real closed-session cause is reported');}
foreach(['teacher','class','ordinal','unrelated_base','ambiguous_versions','already_claimed']as$case){$probe=$manual;$as=$publishedAssignments;
 if($case==='teacher')$as[0]['teacher']='Another teacher';
 if($case==='class')$as[0]['class']='9C';
 if($case==='ordinal'){$probe['plans'][0]['entries'][0]['activity_id']='examA_99';$probe['plans'][0]['entries'][0]['id']='examA_99';}
 if($case==='unrelated_base'){$probe['plans'][0]['entries'][0]['activity_id']='unrelated_1';$probe['plans'][0]['entries'][0]['id']='unrelated_1';$probe['plans'][0]['entries'][0]['assignment_id']='unrelated';}
 if($case==='ambiguous_versions'){$extra=$as[0];$extra['id']='v20261001000000_examA';$as[]=$extra;}
 if($case==='already_claimed'){$duplicate=$probe['plans'][0]['entries'][0];$duplicate['activity_id']=$versionPrefix.'examA_1';$duplicate['id']=$duplicate['activity_id'];$duplicate['assignment_id']=$versionPrefix.'examA';$probe['plans'][0]['entries'][]=$duplicate;}
 $ctx=tte_exam_batch_context($probe,$as,$probe['plans'][0]);$sourceId=$case==='ordinal'?'examA_99':($case==='unrelated_base'?'unrelated_1':'examA_1');
 check(!isset($ctx['activities'][$sourceId]),'Do not guess an alias for '.$case);
}
foreach(['fixed_current','fixed_legacy','room_current','room_legacy']as$case){$probe=$manual;
 if(str_starts_with($case,'fixed')){$id=$case==='fixed_current'?$versionPrefix.'examA_1':'examA_1';$probe['fixed_lessons'][$id]=['day'=>2,'session'=>'Sáng','period'=>1];}
 else{$probe['rooms']=[['id'=>'r','name'=>'One room']];foreach(['examA_1','examA_2','examB_1','examB_2']as$id)$probe['room_assignments'][($case==='room_current'?$versionPrefix:'').$id]='r';}
 rejects(fn()=>tte_exam_batch_preview(batchPost($probe,$publishedAssignments),$probe,$publishedAssignments,'csrf'),'Projected constraints '.$case);
}
$badPrefixPreview=$mp;foreach($badPrefixPreview['candidate']['entries']as&$entry)if($entry['activity_id']==='examB_2')$entry['period']=3;unset($entry);
rejects(fn()=>tte_exam_batch_apply($manualApply,$badPrefixPreview,'csrf'),'Apply revalidates projected pair rules');
foreach(['legacy','current']as$namespace){$probe=$manual;$as=$publishedAssignments;
 if($namespace==='legacy')$probe['period_overrides']['examA']=['periods'=>0];else $as[0]['periods']=0;
 $ctx=tte_exam_batch_context($probe,$as,$probe['plans'][0]);check(!isset($ctx['activities']['examA_1'])&&!isset($ctx['activities']['examA_2']),'Zero weekly load blocks aliases in '.$namespace.' namespace');
 rejects(fn()=>tte_exam_batch_preview(batchPost($probe,$as),$probe,$as,'csrf'),'Zero weekly load '.$namespace);
}
echo "PASS manual published-prefix exams: exact lineage/ordinal/teacher/class, real manual-plan factory, untouched original IDs/settings, current inventory/pairs/fixed/rooms, closed-session diagnosis, atomic apply/undo, ambiguity and tamper guards\n";
$data=$closedManual;$assignments=$publishedAssignments;$plan=$closedManual['plans'][0];$_SESSION=[];$csrf='csrf';$classes=['9A','9B','8A'];
ob_start();require __DIR__.'/../includes/timetable_exam_panel.php';$html=ob_get_clean();check(str_contains($html,'Buổi Sáng thứ 5 đang đặt')&&str_contains($html,'Không học')&&str_contains($html,'không tự mở buổi'),'Closed manual exam session is explained on its card before submission');

// Increasing a weekly load does not recreate an old plan's pool: complete only the exact missing exam deficit.
$emptyPool=$batchData;$emptyPool['plans'][0]['entries']=array_values(array_filter($emptyPool['plans'][0]['entries'],fn($e)=>!str_starts_with($e['activity_id'],'examA_')));$emptyPool['plans'][0]['unplaced']=[];
$GLOBALS['state']=$emptyPool;$GLOBALS['assignments']=$batchAssignments;$poolOriginal=$emptyPool;$poolWrites=$GLOBALS['writes'];
$poolPost=batchPost($emptyPool,$batchAssignments);$poolPreview=tte_exam_batch_preview($poolPost,$emptyPool,$batchAssignments,'csrf');
check($GLOBALS['state']===$poolOriginal&&$GLOBALS['writes']===$poolWrites,'Completing the pool during preview never saves');
check(count($poolPreview['added'])===4&&count($poolPreview['changes'])===6&&count($poolPreview['candidate']['entries'])===7&&!$poolPreview['candidate']['unplaced'],'Four missing current exam activities are placed; occupied pair relocated');
check($poolPreview['fingerprint']===$poolPost['fingerprint']&&$poolPreview['unplaced_before']===0,'Preview binds to original stored plan, not the virtual completed pool');
$poolApply=$poolPost+['preview_token'=>$poolPreview['token']];tte_exam_batch_apply($poolApply,$poolPreview,'csrf');$poolSaved=$GLOBALS['state'];
check($GLOBALS['writes']===$poolWrites+1&&count($poolSaved['plans'][0]['undo_stack'])===1,'Completing and placing saves once with one undo');
check($poolSaved['period_overrides']===$emptyPool['period_overrides']&&$poolSaved['groups']===$emptyPool['groups'],'Weekly load and grouping configuration unchanged');
$poolUndo=$poolSaved['plans'][0];ttb_plan_undo($poolUndo);foreach(['entries','unplaced','score','errors']as$key)check($poolUndo[$key]===$emptyPool['plans'][0][$key],'Undo removes newly introduced pool rows and restores exact '.$key);
$poolNoop=tte_exam_batch_preview(batchPost($poolSaved,$batchAssignments),$poolSaved,$batchAssignments,'csrf');check(!$poolNoop['added']&&!$poolNoop['changes'],'Repeated preview adds no duplicate activities');
rejects(fn()=>tte_exam_batch_apply($poolApply,$poolPreview,'csrf'),'Completed pool apply replay');$GLOBALS['state']=$emptyPool;
foreach(['invent','teacher','retain_pending','drop_existing']as$case){$bad=$poolPreview;
 if($case==='invent'){$extra=$bad['candidate']['entries'][0];$extra['activity_id']='invented_1';$extra['id']='invented_1';$bad['candidate']['entries'][]=$extra;}
 if($case==='teacher')foreach($bad['candidate']['entries']as&$entry)if($entry['activity_id']==='examA_1')$entry['teacher']='Unauthorized';
 unset($entry);
 if($case==='retain_pending'){$bad['candidate']['entries']=array_values(array_filter($bad['candidate']['entries'],fn($e)=>$e['activity_id']!=='examA_1'));$bad['candidate']['unplaced'][]=array_values(array_filter($poolPreview['added'],fn($a)=>$a['id']==='examA_1'))[0];}
 if($case==='drop_existing')$bad['candidate']['entries']=array_values(array_filter($bad['candidate']['entries'],fn($e)=>$e['activity_id']!=='outside_1'));
 rejects(fn()=>tte_exam_batch_apply($poolApply,$bad,'csrf'),'Completed pool tamper '.$case);
}
$partialPool=$emptyPool;$partialPool['plans'][0]['entries'][]=$batchData['plans'][0]['entries'][0];
$partialPreview=tte_exam_batch_preview(batchPost($partialPool,$batchAssignments),$partialPool,$batchAssignments,'csrf');check(count($partialPreview['added'])===3&&count($partialPreview['candidate']['entries'])===7,'Completes only the missing partner and missing other-class pair');
$scopeAssignments=$batchAssignments;$scopeAssignments[]=['id'=>'outsideExam','teacher'=>'Dũng','subject'=>'Ngữ văn','class'=>'8A','periods'=>2];
$scopePreview=tte_exam_batch_preview(batchPost($emptyPool,$scopeAssignments),$emptyPool,$scopeAssignments,'csrf');check(count($scopePreview['added'])===4&&!array_filter($scopePreview['added'],fn($a)=>in_array('8A',$a['classes'],true)),'Never populates another class or unrelated weekly inventory');
foreach(['zero','one','busy','fixed']as$case){$probe=$emptyPool;$as=$batchAssignments;
 if($case==='zero')$as[0]['periods']=0;
 if($case==='one')$as[0]['periods']=1;
 if($case==='busy'){$key='5|Sáng|1';$probe['blocked'][hash('sha256','An|'.$key)]=['key'=>$key];}
 if($case==='fixed')$probe['fixed_lessons']['examA_1']=['day'=>2,'session'=>'Sáng','period'=>1];
 rejects(fn()=>tte_exam_batch_preview(batchPost($probe,$as),$probe,$as,'csrf'),'Missing pool still respects '.$case);
}
// New activities must also inherit constraints stored under the pre-publication assignment namespace.
$prefixedPool=$emptyPool;$prefixedPool['period_overrides']=['examA'=>['periods'=>0],$versionPrefix.'examA'=>['periods'=>2]];
$prefixedPreview=tte_exam_batch_preview(batchPost($prefixedPool,$publishedAssignments),$prefixedPool,$publishedAssignments,'csrf');check(count($prefixedPreview['added'])===4&&tte_exam_batch_errors($prefixedPool,$publishedAssignments,$prefixedPreview['candidate'])===[],'Explicit current weekly increase wins over stale legacy zero and pair rules are projected for new activities');
foreach(['fixed','room']as$case){$probe=$prefixedPool;
 if($case==='fixed')$probe['fixed_lessons']['examA_1']=['day'=>2,'session'=>'Sáng','period'=>1];
 else{$probe['rooms']=[['id'=>'r','name'=>'Shared legacy room']];foreach(['examA_1','examA_2','examB_1','examB_2']as$id)$probe['room_assignments'][$id]='r';}
 rejects(fn()=>tte_exam_batch_preview(batchPost($probe,$publishedAssignments),$probe,$publishedAssignments,'csrf'),'New current IDs keep legacy '.$case.' rules');
}
$legacyCapPool=$emptyPool;$legacyCapPool['period_overrides']['examA']=['periods'=>0];rejects(fn()=>tte_exam_batch_preview(batchPost($legacyCapPool,$publishedAssignments),$legacyCapPool,$publishedAssignments,'csrf'),'No implicit increase past legacy zero without a current override');
$data=$emptyPool;$assignments=$batchAssignments;$plan=$emptyPool['plans'][0];$_SESSION=['tte_exam_batch_preview'=>$poolPreview];
ob_start();require __DIR__.'/../includes/timetable_exam_panel.php';$html=ob_get_clean();check(str_contains($html,'4 tiết còn thiếu')&&str_contains($html,'Chỉ thêm khi bấm Áp dụng'),'UI explicitly discloses inventory additions before save');
echo "PASS weekly-load pool completion: missing/partial pairs, exact selected scope and current caps, legacy rules, immutable preview, original fingerprint, disclosed additions, atomic apply/undo, no duplicate/replay and tamper/constraint guards\n";
