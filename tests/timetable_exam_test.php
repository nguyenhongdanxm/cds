<?php
/** Real validators, synthetic state; no database, provider or production data. */
require __DIR__.'/timetable_editor_ai_test.php';
require __DIR__.'/../includes/timetable_exam_config.php';
$ea=[];foreach(['10A','10B','10C']as$i=>$cn)$ea[]=['id'=>'exam_'.$i,'teacher'=>'Cô An','subject'=>'Toán','class'=>$cn,'periods'=>1];
$ed=ttb_default();$ed['_workspace_id']='exam-test';$ed['active_plan']='ep';
$acts=ttb_apply_lesson_rules(ttb_activities($ea,[]),$ed);$ee=[];foreach($acts as$a)$ee[]=$a+['activity_id'=>$a['id'],'day'=>2,'session'=>'Sáng','period'=>1,'locked'=>false];
$ep=['id'=>'ep','name'=>'Exam fixture','entries'=>$ee,'unplaced'=>[],'score'=>0,'errors'=>[]];$ed['plans']=[$ep];
function examPost($d,$assignments){return ['csrf'=>'csrf','workspace_id'=>$d['_workspace_id'],'plan_id'=>'ep','fingerprint'=>ttb_ai_fingerprint($d,$assignments,$d['plans'][0]),'exam_action'=>'add','exam_subject'=>'Toán','exam_day'=>'2','exam_session'=>'Sáng','exam_from'=>'1','exam_to'=>'2','exam_classes'=>['10A','10B','10C'],'confirm_exam'=>'1'];}
check((bool)ttb_validate_entries($ee,$acts,$ed),'Ordinary timetable rejects concurrent teacher');
$writesBefore=$GLOBALS['writes'];$on=tte_exam_prepare(examPost($ed,$ea),$ed,$ea,'csrf');
check($GLOBALS['writes']===$writesBefore,'Preparing exam configuration never saves');
check($on['plans'][0]['entries']===$ep['entries']&&$on['plans'][0]['unplaced']===$ep['unplaced'],'Enabling does not move or discard lessons');
check(ttb_validate_entries($ee,$acts,$on)===[]&&ttb_ai_collision_details($ee,$on)===[],'Three classes may share subject/time/teacher inside one exact rule');
check(ttb_ai_errors($on,$ea,$on['plans'][0])===[],'AI validator agrees with manual validator');
foreach(['day','session','period','subject','class','disabled']as$case){$probe=$on;$entries=$ee;
 if($case==='day')foreach($entries as&$e)$e['day']=3;
 if($case==='session')foreach($entries as&$e)$e['session']='Chiều';
 if($case==='period')foreach($entries as&$e)$e['period']=3;
 if($case==='subject')$entries[2]['subject']='Văn';
 if($case==='class')$entries[2]['classes']=['11A'];
 if($case==='disabled')$probe['exam_sessions'][0]['enabled']=false;
 unset($e);check((bool)ttb_validate_entries($entries,$acts,$probe),'Teacher collision still rejected outside exact '.$case.' scope');
}
$duplicate=$ee;$duplicate[1]['classes']=['10A'];check((bool)array_filter(ttb_validate_entries($duplicate,$acts,$on),fn($m)=>str_starts_with($m,'Trùng lớp ')),'Exam never permits a class collision');
$room=$on;$room['rooms']=[['id'=>'r','name'=>'Phòng 1']];foreach($ee as$e)$room['room_assignments'][$e['activity_id']]='r';check((bool)ttb_room_conflicts($ee,$room),'Exam never permits a room collision');
$busy=$on;$key='2|Sáng|1';$busy['blocked'][hash('sha256','Cô An|'.$key)]=['key'=>$key];check(ttb_manual_slot_error($busy,$ee[0],2,'Sáng',1)!=='','Declared teacher unavailability still enforced');
$fixed=$acts;$fixed[0]['fixed_day']=3;$fixed[0]['fixed_session']='Sáng';$fixed[0]['fixed_period']=1;check((bool)ttb_validate_entries($ee,$fixed,$on),'Fixed lessons still enforced');
$two=[$ee[0],array_merge($ee[0],['activity_id'=>'second','period'=>2])];check((bool)ttb_subject_constraint_errors($ed,$two)&&!ttb_subject_constraint_errors($on,$two),'Two consecutive exam periods allowed only inside configured period range');
$two[0]['period']=3;$two[1]['period']=4;check((bool)ttb_subject_constraint_errors($on,$two),'Normal repetition limit outside exam period range');
foreach(['csrf'=>'bad','workspace_id'=>'other','plan_id'=>'other','fingerprint'=>'stale','confirm_exam'=>'0','exam_day'=>'9','exam_session'=>'Tối','exam_to'=>'9','exam_subject'=>'Unknown','exam_classes'=>['10A']]as$k=>$v){$bad=examPost($ed,$ea);$bad[$k]=$v;rejects(fn()=>tte_exam_prepare($bad,$ed,$ea,'csrf'),'Exam input '.$k);}
$delete=examPost($on,$ea);$delete['exam_action']='delete';$delete['exam_id']=$on['exam_sessions'][0]['id'];rejects(fn()=>tte_exam_prepare($delete,$on,$ea,'csrf'),'Cannot disable while concurrent lessons still depend on exception');
$partial=$on;$partial['exam_sessions'][0]['classes']=['10A','10B'];$partialDelete=$delete;$partialDelete['fingerprint']=ttb_ai_fingerprint($partial,$ea,$partial['plans'][0]);rejects(fn()=>tte_exam_prepare($partialDelete,$partial,$ea,'csrf'),'Existing third-party collision must not hide dependency on an allowed exam pair');
$spread=$on;foreach($spread['plans'][0]['entries']as$i=>&$e)$e['day']=2+$i;unset($e);$delete['fingerprint']=ttb_ai_fingerprint($spread,$ea,$spread['plans'][0]);$off=tte_exam_prepare($delete,$spread,$ea,'csrf');check(!$off['exam_sessions'],'Can disable once schedule no longer depends on exception');
check(!$ed['exam_sessions'],'Unrelated workspace untouched');
// Actual scheduler can place three fixed exam lessons at the same hour, with subject/class counts unchanged.
$gen=$on;foreach($acts as$a)$gen['fixed_lessons'][$a['id']]=['day'=>2,'session'=>'Sáng','period'=>1];
if(!defined('PCCM_DATA_PATH'))define('PCCM_DATA_PATH',sys_get_temp_dir().'/cds-exam-fixture-no-pccm');
if(!function_exists('load_json')){function load_json($file,$default=[]){return $default;}}
if(!function_exists('pccm_published_source')){function pccm_published_source($dir){return null;}}
$generated=ttb_generate($gen,$ea);check(count($generated['entries'])===3&&!$generated['unplaced']&&!$generated['errors'],'Generator supports simultaneous exam periods');
echo "PASS exams: scoped teacher exception, three-way conflicts, class/room/busy/fixed protection, consecutive periods, input/stale/CSRF, safe disable, no lesson mutation and actual generator\n";
