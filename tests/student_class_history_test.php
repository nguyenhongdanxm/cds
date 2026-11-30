<?php
require __DIR__.'/../includes/student_class_history.php';
require __DIR__.'/support/load_functions.php';
function check($ok,$m){if(!$ok)throw new RuntimeException($m);}
function rejects(callable $fn){try{$fn();}catch(RuntimeException $e){return;}throw new RuntimeException('Expected rejection');}
$base=['id'=>'s1','name'=>'Học sinh thử','class_id'=>'a','class_name'=>'6A','admission_date'=>'2026-08-01','boarder'=>true,'active'=>true];
$b=['id'=>'b','name'=>'6B','active'=>true];$c=['id'=>'c','name'=>'6C','active'=>true];
$student=csdl_student_class_plan($base,$b,'2026-11-15','Theo quyết định','admin');
check(csdl_student_class_on($student,'2026-11-14')['class_id']==='a','Day before transfer');
check(csdl_student_class_on($student,'2026-11-15')['class_id']==='b','Effective date inclusive');
check(csdl_student_class_on($student,'2026-12-01')['id']==='s1','Student ID unchanged');
$student=csdl_student_class_plan($student,$c,'2099-12-01','Lịch tương lai','admin');
check(csdl_student_class_on($student,'2099-11-30')['class_id']==='b','Scheduled move not applied early');
check(csdl_student_class_on($student,'2099-12-01')['class_id']==='c','Future date applies automatically');
check(count(csdl_student_class_period($student,'2026-11-01','2026-11-30'))===2,'Month spans both classes');
check(count(csdl_student_class_period($student,'2026-12-01','2026-12-31'))===1,'Later month single class');
foreach(['2026-02-30','bad','1999-01-01']as$date)rejects(fn()=>csdl_student_class_plan($base,$b,$date));
rejects(fn()=>csdl_student_class_plan($base,$b,'2026-07-31'));
rejects(fn()=>csdl_student_class_plan($student,$b,'2026-11-15'));
rejects(fn()=>csdl_student_class_plan($base,['id'=>'b','active'=>false],'2026-11-15'));
rejects(fn()=>csdl_student_class_plan($base,['id'=>'a','active'=>true],'2026-11-15'));
$cancelled=csdl_student_class_cancel_future($student,'admin');
check(count($cancelled['class_history'])===1,'Cancel removes only last pending transfer');
check(csdl_student_class_on($cancelled,'2099-12-01')['class_id']==='b','Cancelled transfer never takes effect');
check(count($cancelled['class_history_cancellations'])===1,'Cancellation is audited');
check($cancelled['class_history_cancellations'][0]['to_id']==='c','Cancellation audit retains destination');
rejects(fn()=>csdl_student_class_cancel_future($cancelled,'admin'));
check(csdl_student_class_on($base,'2020-01-01')===$base,'Legacy records untouched');
$GLOBALS['records']=[$base];$GLOBALS['classes']=['a'=>['id'=>'a','name'=>'6A','active'=>true],'b'=>$b,'c'=>$c];
define('CSDL_STUDENTS','fixture');
function csdl_student_normalize_identifiers($s){return $s;}
function csdl_students_all($date=''){return array_map(fn($s)=>csdl_student_class_on($s,$date?:csdl_class_today()),$GLOBALS['records']);}
function csdl_class_find($id){return $GLOBALS['classes'][$id]??null;}
function current_user(){return ['username'=>'admin'];}
function csdl_now(){return date('c');}
function csdl_uid($p){return 'new-id';}
function cds_core_sql_primary_save($e,$id,$rows,$path){if(empty($GLOBALS['sql']))return false;$GLOBALS['records']=$rows;return true;}
function save_json($path,$rows){if(!empty($GLOBALS['fail']))return false;$GLOBALS['records']=$rows;return true;}
function cds_shadow_refresh_core($e,$id){}
load_functions(__DIR__.'/../includes/csdl_store.php',['csdl_student_save','csdl_student_cancel_scheduled_move']);
foreach([false,true]as$sql){$GLOBALS['sql']=$sql;$GLOBALS['records']=[$base];$version=csdl_class_version($base);$id=csdl_student_save(['id'=>'s1','class_id'=>'b','_class_version'=>$version,'_class_effective_date'=>'2026-11-15','_class_reason'=>'Kiểm thử']);check($id==='s1'&&count($GLOBALS['records'])===1,'Save preserves one identity');check(count($GLOBALS['records'][0]['class_history'])===1,'Timeline saved in JSON/SQL payload');check(!isset($GLOBALS['records'][0]['_class_version']),'Internal fields not persisted');rejects(fn()=>csdl_student_save(['id'=>'s1','class_id'=>'c','_class_version'=>$version,'_class_effective_date'=>'2026-11-16']));$before=$GLOBALS['records'];csdl_student_save(['id'=>'s1','phone'=>'123']);check($GLOBALS['records'][0]['class_history']===$before[0]['class_history'],'Ordinary edits preserve history');}
// Persist a future booking and cancel it without changing student ID or meal status.
foreach([false,true] as $sql){
    $GLOBALS['sql']=$sql;
    $GLOBALS['records']=[$base];
    csdl_student_save(['id'=>'s1','class_id'=>'b','_class_version'=>csdl_class_version($base),'_class_effective_date'=>'2099-01-01']);
    $before=$GLOBALS['records'][0];
    check(count($before['class_history'])===1,'Future booking persisted');
    rejects(fn()=>csdl_student_cancel_scheduled_move('s1','outdated-version'));
    check(csdl_student_cancel_scheduled_move('s1',csdl_class_version($before)),'Cancel persisted');
    $after=$GLOBALS['records'][0];
    check($after['id']==='s1'&&$after['class_id']==='a','Cancel keeps current class and stable ID');
    check(empty($after['class_history'])&&count($after['class_history_cancellations'])===1,'Cancelled plan audit persisted');
}
$GLOBALS['sql']=false;$GLOBALS['fail']=true;rejects(fn()=>csdl_student_save(['id'=>'s1','phone'=>'456']));unset($GLOBALS['fail']);
// Actual meal routines: an already-submitted new-class report includes transferred pupils;
// old-class snapshots cannot count the same pupil after the effective date.
function noitru_meals_for_date($date){return ['s1'=>['sang'=>'yes','trua'=>'yes','toi'=>'yes']];}
function noitru_student_is_active_on_date($s,$d){return true;}
load_functions(__DIR__.'/../includes/noitru_store.php',['noitru_meal_effective_student_context','noitru_meal_report_effective_counts']);
$GLOBALS['noitru_meal_effective_student_context']=['students'=>['s1'=>$student],'classes'=>['6B'=>['s1']],'transfers'=>['s1'=>$student]];
$old=['class_name'=>'6A','student_ids'=>['s1'],'student_snapshot'=>[$base],'student_count'=>1];$new=['class_name'=>'6B','student_ids'=>[],'student_count'=>0];
check(noitru_meal_report_effective_counts($old,'2026-11-14','sang')['eat']===1,'Old report before transfer retained');
check(noitru_meal_report_effective_counts($old,'2026-11-15','sang')['eat']===0,'Old snapshot excluded from effective date');
check(noitru_meal_report_effective_counts($new,'2026-11-15','sang')['eat']===1,'Existing destination report counts transferred ID');
require __DIR__.'/../includes/noitru_meal_month_export.php';
$oldRow=csdl_student_class_on($student,'2026-11-01');$newRow=csdl_student_class_on($student,'2026-11-30');
check(nt_xlsx_student_can_count_on($oldRow,'2026-11-14')&&!nt_xlsx_student_can_count_on($oldRow,'2026-11-15'),'Old-class month cells stop at boundary');
check(!nt_xlsx_student_can_count_on($newRow,'2026-11-14')&&nt_xlsx_student_can_count_on($newRow,'2026-11-15'),'New-class month cells start at boundary');
define('BASE_URL','/');function e($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}function csdl_io_parse_date($s){return $s;}
$_SESSION=['teacher_signature_csrf'=>'test-token'];$editing=$student;$classes=array_values($GLOBALS['classes']);ob_start();require __DIR__.'/../includes/csdl_modal_student.php';$html=ob_get_clean();check(str_contains($html,'name="class_effective_date"')&&str_contains($html,'name="class_version"')&&str_contains($html,'name="student_csrf"'),'Transfer form contains effective date, stale-edit and CSRF guards');check(str_contains($html,'2099-12-01')&&str_contains($html,'Lịch sử / lịch chuyển lớp'),'Scheduled timeline visible in editor');
check(str_contains($html,'cancelPendingClassTransfer')&&str_contains($html,'student_class_cancel'),'Editor offers cancellation of future transfer');
echo "PASS effective class transfers: dates, future moves, legacy rows, stable ID, JSON/SQL payload, stale edits, failed save, old/new report snapshots and split month cells\n";
