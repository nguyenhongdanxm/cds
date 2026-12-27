<?php
/** Render the real editor presentation with synthetic memory-only data. All POSTs are rejected. */
$fixture=getenv('CDS_WORKBENCH_FIXTURE');
if(!$fixture||!is_dir($fixture)){http_response_code(404);exit;}
$root=dirname(__DIR__);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit('Read-only fixture');}
if($path==='/state'){header('Content-Type: application/json');echo json_encode(['sha256'=>hash_file('sha256',$fixture.'/state.json')]);exit;}
$assetPaths=[
 '/assets/timetable-constraints-bulk.js'=>$root.'/assets/timetable-constraints-bulk.js',
 '/assets/timetable-publish-review.js'=>$root.'/assets/timetable-publish-review.js',
 '/assets/timetable-workbench.css'=>$root.'/assets/timetable-workbench.css',
 '/assets/timetable-workbench.js'=>$root.'/assets/timetable-workbench.js',
 '/assets/timetable-editor-controls.js'=>$root.'/assets/timetable-editor-controls.js',
 '/assets/timetable-editor-ai.js'=>$root.'/assets/timetable-editor-ai.js',
 '/assets/timetable-warnings.css'=>$root.'/assets/timetable-warnings.css',
 '/vendor/bootstrap.css'=>$root.'/node_modules/bootstrap/dist/css/bootstrap.min.css',
 '/vendor/bootstrap.js'=>$root.'/node_modules/bootstrap/dist/js/bootstrap.bundle.min.js',
 '/vendor/icons.css'=>$root.'/node_modules/bootstrap-icons/font/bootstrap-icons.css',
 '/vendor/fonts/bootstrap-icons.woff2'=>$root.'/node_modules/bootstrap-icons/font/fonts/bootstrap-icons.woff2',
 '/vendor/fonts/bootstrap-icons.woff'=>$root.'/node_modules/bootstrap-icons/font/fonts/bootstrap-icons.woff'
];
if(isset($assetPaths[$path])){
 $type=str_ends_with($path,'.css')?'text/css':(str_ends_with($path,'.js')?'application/javascript':'font/woff2');
 header('Content-Type: '.$type);readfile($assetPaths[$path]);exit;
}
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
require_once __DIR__.'/support/load_functions.php';
load_functions($root.'/chuyenmon/includes/functions.php',['show_flash']);
function ttb_slot_key($day,$session,$period){return $day.'|'.$session.'|'.$period;}
function ttb_apply_lesson_rules($activities,$data){return $activities;}
function ttb_activities($assignments,$groups){return [];}
function tlc_bulk_items($data){return [];}

function ttb_class_grade($v){preg_match('/\d+/',$v,$m);return $m[0]??'';}
function ttb_subject_double_gaps($entries,$classes){return [];}
function ttb_subject_limits($data,$subject){return ['daily'=>2,'session'=>1];}
function tkb_weeks(){return [];}
function ttb_ai_fingerprint($data,$assignments,$plan){return 'synthetic-fingerprint';}
$user=['role'=>'admin','name'=>'Giáo viên mẫu'];$csrf='synthetic-csrf';
$mode=(string)($_GET['mode']??'class');if(!in_array($mode,['class','teacher','classes','teachers','unplaced','diagnostics'],true))$mode='class';
$classes=['6A','6B','7A','7B','8A','8B','9A','9B','10A','10B','11A','11B','12A','12B'];
$teachers=['Nguyễn An','Trần Bình','Lê Chi','Hoàng Dũng','Phạm Hà','Vũ Lan'];
$class=(string)($_GET['class']??'6A');$teacher=(string)($_GET['teacher']??$teachers[0]);
$subjects=['Toán','Ngữ văn','Tiếng Anh','Lịch sử','Địa lí','Sinh học','Vật lí','Hóa học','Tin học','GDĐP','HĐTN','Thể dục'];
$entries=[];$classStats=[];$assignments=[];
foreach($classes as$ci=>$cn){
 $classStats[$cn]=['total'=>30,'placed'=>30,'missing'=>0];
 for($d=2;$d<=7;$d++)for($p=1;$p<=5;$p++){
  $subject=$subjects[($d*3+$p+$ci)%count($subjects)];$tn=$teachers[($d+$p+$ci)%count($teachers)];
  $assignments[]=['id'=>$cn.'-'.$d.'-'.$p,'class'=>$cn,'teacher'=>$tn,'subject'=>$subject,'periods'=>1];
  $entries[]=['id'=>$cn.'-'.$d.'-'.$p,'activity_id'=>$cn.'-'.$d.'-'.$p,'day'=>$d,'session'=>'Sáng','period'=>$p,'subject'=>$subject,'classes'=>[$cn],'teacher'=>$tn,'locked'=>$p===1&&$d===2,'fixed_day'=>0,'fixed_session'=>'','fixed_period'=>0];
 }
}
$entries[1]['fixed_day']=2;$entries[1]['fixed_session']='Sáng';$entries[1]['fixed_period']=2;
$unplaced=[['id'=>'missing-1','activity_id'=>'missing-1','subject'=>'Toán','classes'=>['6A'],'teacher'=>'Nguyễn An','fixed_day'=>0],['id'=>'missing-2','activity_id'=>'missing-2','subject'=>'Tiếng Anh','classes'=>['7A'],'teacher'=>'Vũ Lan','fixed_day'=>0]];
$classStats['6A']['total']=31;$classStats['6A']['missing']=1;$classStats['7A']['total']=31;$classStats['7A']['missing']=1;
$data=['_workspace_id'=>'synthetic','_workspace'=>['name'=>'Tuần 16 · Bản làm việc','week_key'=>'16'],'settings'=>['days'=>[2,3,4,5,6,7],'morning_periods'=>5,'afternoon_periods'=>4],'groups'=>[],'blocked'=>[],'class_blocked'=>[],'scope_blocks'=>[],'special_slots'=>[],'subject_limit_exceptions'=>[]];
$plan=['id'=>'synthetic-plan','name'=>'TKB tuần 16','entries'=>$entries,'unplaced'=>$unplaced,'errors'=>[],'score'=>420,'undo_stack'=>[]];
if(isset($_GET['empty'])){$plan=null;$entries=[];}
$diag=['total'=>422,'placed'=>420,'unplaced'=>2,'free_class_slots'=>336,'empty_classes'=>[],'missing_class'=>['6A'=>1,'7A'=>1],'missing_subject'=>['Toán'=>1,'Tiếng Anh'=>1],'missing_teacher'=>['Nguyễn An'=>1,'Vũ Lan'=>1],'bottlenecks'=>['Cần đối chiếu ô trống'=>2]];
$manualMode=false;$manualOpenSessions=[];$manualPool=[];$activityRules=[];$replacementPool=[];$quickUnplaced=$unplaced;$quickGrades=['6','7','8','9','10','11','12'];$classTeachers=$teachers;
$constraintErrors=[];$duplicateRows=[];$gapRows=[];$gdpEditorRows=[];$gdpEditorWarnings=[];$gdpEditorError='';
if(isset($_GET['exam'])){
 $entries=array_values(array_filter($entries,fn($e)=>in_array($e['classes'][0],['6A','6B'],true)));
 foreach($entries as&$entry){
  if($entry['activity_id']==='6B-2-1'){$entry['day']=7;$entry['session']='Chiều';$entry['period']=4;}
  if(in_array($entry['activity_id'],['6A-2-1','6B-2-2'],true)){$entry['subject']='Hóa học';$entry['teacher']='Hoàng Dũng';$entry['locked']=false;}
 }unset($entry);
 $plan['entries']=$entries;
 $data['exam_sessions']=[['id'=>str_repeat('a',64),'enabled'=>true,'subject'=>'Hóa học','day'=>2,'session'=>'Sáng','period_from'=>1,'period_to'=>2,'classes'=>['6A','6B']]];
}
// Load actual diagnostic validators while retaining the fixture's existing presentation stubs.
$builder=$root.'/includes/timetable_builder.php';preg_match_all('/^function (ttb_\\w+)\\(/m',file_get_contents($builder),$diagnosticFunctions);
load_functions($builder,array_values(array_diff($diagnosticFunctions[1],get_defined_functions()['user'])));
if(isset($_GET['issues'])){
    $entries=[
        ['id'=>'pair-a','activity_id'=>'pair-a','pair_id'=>'pair-6B','subject'=>'Ngữ văn','classes'=>['6B'],'teacher'=>'Cô Văn','day'=>2,'session'=>'Sáng','period'=>1,'locked'=>false],
        ['id'=>'pair-b','activity_id'=>'pair-b','pair_id'=>'pair-6B','subject'=>'Ngữ văn','classes'=>['6B'],'teacher'=>'Cô Văn','day'=>3,'session'=>'Sáng','period'=>1,'locked'=>false],
        ['id'=>'music-a','activity_id'=>'music-a','subject'=>'Âm nhạc','classes'=>['11B'],'teacher'=>'Cô Nhạc','day'=>4,'session'=>'Sáng','period'=>4,'locked'=>false],
        ['id'=>'music-b','activity_id'=>'music-b','subject'=>'Âm nhạc','classes'=>['11A'],'teacher'=>'Cô Nhạc','day'=>4,'session'=>'Sáng','period'=>4,'locked'=>false]
    ];
    $plan['entries']=$entries;$plan['errors']=['Cảnh báo lưu cũ <script>mau</script>'];
    $diag['placed']=4;$diag['total']=6;$data['settings']['max_subject_class_daily']=4;$data['settings']['max_subject_class_session']=4;
}
$_SESSION=[];
if(isset($_GET['exam_batch'])){
 $_SESSION['tte_exam_batch_preview']=['workspace'=>'synthetic','plan_id'=>'synthetic-plan','fingerprint'=>isset($_GET['stale'])?'stale':'synthetic-fingerprint','created_at'=>time(),'token'=>'synthetic-batch-token','class_count'=>2,'exam_count'=>4,'unplaced_before'=>2,'unplaced_after'=>0,'preserved'=>['HĐTN · 7A+7B · Giáo viên mẫu · Thứ 3 · Sáng · tiết 3','GDĐP · 9A · Giáo viên mẫu · Chưa xếp'],'changes'=>[
  ['lesson'=>'Hóa học · 6A · Hoàng Dũng','from'=>'Thứ 3 · Sáng · tiết 1','to'=>'Thứ 2 · Sáng · tiết 1'],
  ['lesson'=>'Hóa học · 6B · Hoàng Dũng','from'=>'Chưa xếp','to'=>'Thứ 2 · Sáng · tiết 1'],
  ['lesson'=>'Ngữ văn · 6B · Giáo viên kiểm tra giao diện tên dài','from'=>'Thứ 2 · Sáng · tiết 1','to'=>'Thứ 3 · Sáng · tiết 1']
 ]];
}
if(isset($_GET['notice'])){
 $noticeType=in_array($_GET['notice'],['danger','warning','success','info'],true)?$_GET['notice']:'info';
 $noticeMessages=['danger'=>'Không thể thêm tiết: cặp tiết liền nhau chưa đủ. Chi tiết: dbl_'.str_repeat('31e406ce2fafd7dcd07a0d49d1f4a43e',5),'warning'=>'Cảnh báo: hãy kiểm tra tuần, buổi và lớp trước khi công bố.','success'=>'Đã lưu cấu hình kiểm tra đồng loạt.','info'=>'Thông tin: thay đổi chỉ được áp dụng sau khi xác nhận.'];
 $_SESSION['flash']=['type'=>$noticeType,'message'=>$noticeMessages[$noticeType]];
}
if($path==='/tkb_constraints.php'){
 $workspaceId='synthetic';$panel=(string)($_GET['panel']??'summary');
 $days=[2,3,4,5,6,7];$grades=['6','7','8','9','10','11','12'];
 $type='teacher';$target=$teachers[0];$scope='school';$scopeValue='';$scopeValues=[''];$busyKeys=[];$scopeKeys=[];
 $s=$data['settings']+['max_teacher_daily'=>5,'max_teacher_days'=>5,'max_teacher_consecutive'=>4,'max_teacher_gaps'=>1,'max_subject_class_daily'=>2,'max_subject_class_session'=>1,'max_class_daily'=>9,'attempts'=>10,'run_seconds'=>10];
 $data+=['fixed_lessons'=>[],'double_lessons'=>[],'subject_rules'=>[],'rooms'=>[],'room_assignments'=>[]];
 $source=file_get_contents($root.'/tkb_constraints.php');$view=substr($source,strpos($source,'function ttc_day_label('));
}elseif($path==='/tkb_publish.php'){
 $weeks=[['key'=>'16','label'=>'Tuần 16','start'=>'2026-12-14']];$published=[];
 $selectedKey='16';$selectedWeek=$weeks[0];$valid=false;$hasExisting=true;$reviewError='';
 $review=['token'=>'synthetic-review-token','rows'=>[['class'=>'6A','ppct_period'=>16,'day'=>2,'session'=>'Sáng','period'=>1,'expected'=>'Nguyễn An','actual'=>'Trần Bình','key'=>'synthetic-gdp']]];
 $source=file_get_contents($root.'/tkb_publish.php');$view=substr($source,strpos($source,'?><!doctype html>'));
}elseif($path==='/tkb_xep.php'){
 define('BASE_URL','/chuyenmon/');$tab='versions';$workspaceId='synthetic';$workspaceMeta=$data['_workspace'];
 $workspaces=[['id'=>'synthetic','name'=>'Tuần 16 · Bản làm việc','week_key'=>'16']];
 $data['enabled']=true;$data['plans']=$plan?[$plan]:[];$data['active_plan']=$plan['id']??'';$activePlan=$plan;
 $source=file_get_contents($root.'/tkb_xep.php');$view=substr($source,strpos($source,'?><!doctype html>'));
}else{
 $source=file_get_contents($root.'/tkb_editor.php');$view=substr($source,strpos($source,'function tke_rows('));
}
$view=str_replace("require __DIR__.'/includes/","require '".$root.'/includes/',$view);
$view=str_replace([
 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css',
 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js',
 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css'
],['/vendor/bootstrap.css','/vendor/bootstrap.js','/vendor/icons.css'],$view);
eval($view);
