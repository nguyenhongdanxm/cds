<?php
/** Real validators and explanation panel; synthetic, memory-only records. */
require __DIR__.'/support/timetable_exam_batch_fixture.php';
require __DIR__.'/../includes/timetable_editor_diagnostics.php';
[$data,$assignments]=batchFixture();$plan=$data['plans'][0];
$activities=ttb_apply_lesson_rules(ttb_activities($assignments,[]),$data);
$plan['entries'][1]['day']=3;
$pairMessage='Hai tiết bắt buộc liền nhau đã bị tách: Ngữ văn 9A';
$plan['errors']=[$pairMessage,'Cảnh báo cũ <script>alert(1)</script>'];
$before=serialize([$data,$plan,$activities]);$writes=$GLOBALS['writes'];
$model=tte_diagnostic_model($data,$plan,$activities);
check(count($model['issues'])===1&&$model['issues'][0]['kind']==='pair','Live pair counted once');
check(count($model['issues'][0]['lessons'])===2&&$model['issues'][0]['classes']===['9A'],'Both actual pair members and class identified');
check(str_contains($model['issues'][0]['advice'],'cùng ngày'),'Specific pair repair advice');
check($model['cached']===['Cảnh báo cũ <script>alert(1)</script>'],'Old warnings separated without deleting stored data');
check($before===serialize([$data,$plan,$activities])&&$writes===$GLOBALS['writes'],'Diagnosis is pure and cannot change timetable');
$probe=$plan;$probe['entries'][1]['day']=2;$clean=tte_diagnostic_model($data,$probe,$activities);
check($clean['issues']===[]&&count($clean['cached'])===2,'Repaired pair is no longer a live error even if stored warnings remain');
// Incomplete pair has a readable label, includes its unplaced partner, and never exposes hash IDs as the title.
$partial=$plan;$pending=array_shift($partial['entries']);unset($pending['day'],$pending['session'],$pending['period']);$partial['unplaced'][]=$pending;
$m=tte_diagnostic_model($data,$partial,$activities);$pairs=array_values(array_filter($m['issues'],fn($r)=>$r['kind']==='pair'));
check(count($pairs)===1&&count($pairs[0]['lessons'])===2&&!str_contains($pairs[0]['message'],'dbl_'),'Incomplete pair resolves readable members, including unplaced');
foreach(['class','teacher','room','fixed','busy','window','closed','sequence','limit']as $case){
    $d=ttb_default();$d['settings']['max_subject_class_daily']=4;$d['settings']['max_subject_class_session']=4;
    $a=[['id'=>'a','teacher'=>'An','subject'=>'Toán','class'=>'6A','periods'=>1],['id'=>'b','teacher'=>'Bình','subject'=>'Văn','class'=>'6B','periods'=>1]];
    $rows=[];$acts=ttb_apply_lesson_rules(ttb_activities($a,[]),$d);foreach($acts as $i=>$act)$rows[]=$act+['activity_id'=>$act['id'],'day'=>2,'session'=>'Sáng','period'=>$i+1];
    $expected=$case;
    if($case==='class'){$rows[1]['classes']=['6A'];$rows[1]['period']=1;}
    if($case==='teacher'){$rows[1]['teacher']='An';$rows[1]['period']=1;}
    if($case==='room'){$d['rooms']=[['id'=>'r','name'=>'Phòng 1']];$d['room_assignments']=['a_1'=>'r','b_1'=>'r'];$rows[1]['period']=1;}
    if($case==='fixed'){$d['fixed_lessons']['a_1']=['day'=>3,'session'=>'Sáng','period'=>4];$acts=ttb_apply_lesson_rules(ttb_activities($a,[]),$d);}
    if($case==='busy'){$key='2|Sáng|1';$d['blocked'][hash('sha256','An|'.$key)]=['key'=>$key];}
    if($case==='window'){$rows[0]['allowed_session']='Chiều';$expected='subject';}
    if($case==='sequence'){$a[1]['class']='6A';$d['subject_sequences']=[['id'=>'s','scope'=>'school','subjects'=>['Văn','Toán']]];$acts=ttb_apply_lesson_rules(ttb_activities($a,[]),$d);foreach($rows as &$row)foreach($acts as $act)if($row['activity_id']===$act['id'])$row['sequence_rules']=$act['sequence_rules'];unset($row);$rows[1]['classes']=['6A'];}
    if($case==='limit'){$d['settings']['max_subject_class_session']=1;$rows[1]['subject']='Toán';$rows[1]['classes']=['6A'];$expected='subject';}
    $p=['entries'=>$rows,'unplaced'=>[],'errors'=>[]];if($case==='closed'){$p['manual_mode']=true;$p['manual_open_sessions']=['3|Sáng'];$expected='busy';}
    $m=tte_diagnostic_model($d,$p,$acts);$found=array_values(array_filter($m['issues'],fn($r)=>$r['kind']===$expected));
    check((bool)$found&&count($found[0]['lessons'])>=1&&$found[0]['advice']!==''&&$found[0]['panel']!=='','Explain '.$case.' with lessons and actionable configuration link');
    if(in_array($case,['class','teacher','room'],true))check(str_contains($found[0]['message'],'Thứ 2 · Sáng · Tiết 1')&&!str_contains($found[0]['message'],'|Sáng|'),'Readable time in '.$case.' title');
}
// The real rendered panel escapes student/school-controlled text and contains only navigation controls.
$editorDiagnostics=$model;$mode='class';$class='9A';$teacher='An';$diag=['missing_class'=>[],'missing_subject'=>[],'missing_teacher'=>[],'bottlenecks'=>[]];
ob_start();require __DIR__.'/../includes/timetable_editor_diagnostics_panel.php';$html=ob_get_clean();
check(str_contains($html,'diagnosticsTitle')&&str_contains($html,'Gợi ý xử lý')&&str_contains($html,'class=9A'),'Render details, guidance and exact class navigation');
check(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'Escape cached messages');
check(str_contains($html,'/chuyenmon/tkb_lesson_constraints.php?panel=double'),'Pair guidance opens the real pair settings page');
check(!str_contains($html,'<form')&&!str_contains($html,'type="submit"'),'Read-only panel has no implicit Apply');
echo "PASS diagnostics: fresh live counts, cached warnings separate, readable pair members, pending partners, class/teacher/room/fixed/busy/window/closed/sequence/limit details, safe links, escaping and zero writes.\n";
