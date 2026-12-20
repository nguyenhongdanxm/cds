<?php
/** Synthetic in-memory fixture only. No application bootstrap or school storage. */
require_once __DIR__.'/load_functions.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function tkb_subject_canonical($s){return $s;}
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function ttb_data(){return $GLOBALS['state'];}
function ttb_assignments(){return $GLOBALS['assignments'];}
function ttb_save($data){if(!empty($GLOBALS['fail_save']))return false;$GLOBALS['state']=$data;$GLOBALS['writes']++;return true;}
function ttb_optimizer_lock($id){$GLOBALS['locks']++;return empty($GLOBALS['busy']);}
function ttb_optimizer_unlock($id){$GLOBALS['unlocks']++;}
$builder=__DIR__.'/../../includes/timetable_builder.php';preg_match_all('/^function (ttb_\w+)\(/m',file_get_contents($builder),$matches);
load_functions($builder,array_values(array_diff($matches[1],['ttb_data','ttb_assignments','ttb_save'])));
require_once __DIR__.'/../../includes/program_assignment.php';
require_once __DIR__.'/../../includes/timetable_exam_batch.php';
function batchFixture():array{
    $assignments=[
        ['id'=>'examA','teacher'=>'An','subject'=>'Ngữ văn','class'=>'9A','periods'=>2],
        ['id'=>'examB','teacher'=>'An','subject'=>'Ngữ văn','class'=>'9B','periods'=>2],
        ['id'=>'blocker','teacher'=>'Bình','subject'=>'Toán','class'=>'9A','periods'=>2],
        ['id'=>'outside','teacher'=>'Chi','subject'=>'Tin học','class'=>'8A','periods'=>1]
    ];
    $data=ttb_default();$data['_workspace_id']='batch-fixture';$data['active_plan']='p';$data['settings']['max_subject_class_session']=2;
    $data['double_lessons']=['examA'=>['pairs'=>1],'examB'=>['pairs'=>1],'blocker'=>['pairs'=>1]];
    $rule=['enabled'=>true,'subject'=>'Ngữ văn','day'=>5,'session'=>'Sáng','period_from'=>1,'period_to'=>2,'classes'=>['9A','9B']];$rule['id']=hash('sha256',json_encode($rule));$data['exam_sessions']=[$rule];
    $activities=ttb_apply_lesson_rules(ttb_activities($assignments,[]),$data);$entries=[];$unplaced=[];
    foreach($activities as$a){
        if($a['assignment_id']==='examB'){$unplaced[]=$a;continue;}
        $entries[]=array_merge($a,['activity_id'=>$a['id'],'day'=>$a['assignment_id']==='blocker'?5:2,'session'=>'Sáng','period'=>(int)substr($a['id'],-1),'locked'=>false,'custom'=>'keep-'.$a['id']]);
    }
    $data['plans']=[['id'=>'p','name'=>'Synthetic batch','entries'=>$entries,'unplaced'=>$unplaced,'score'=>17,'errors'=>[],'custom'=>'keep-plan']];
    return [$data,$assignments];
}
function batchPost(array $data,array $assignments):array{return ['csrf'=>'csrf','workspace_id'=>$data['_workspace_id'],'plan_id'=>'p','fingerprint'=>ttb_ai_fingerprint($data,$assignments,$data['plans'][0]),'exam_id'=>$data['exam_sessions'][0]['id'],'exam_action'=>'batch_preview'];}
$GLOBALS['writes']=0;$GLOBALS['locks']=0;$GLOBALS['unlocks']=0;
