<?php
require __DIR__.'/support/load_functions.php';
require __DIR__.'/../includes/json_store.php';
load_functions(__DIR__.'/../chuyenmon/includes/lesson_book_sign_validation.php',['lb_sign_required_fields']);
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$dir=sys_get_temp_dir().'/cds-assessment-'.bin2hex(random_bytes(5));mkdir($dir,0700);
define('LB_RECORDS_FILE',$dir.'/records.json');
define('LB_CURRICULUM_FILE',$dir.'/curriculum.json');
function load_json($f,$d=[]){return cds_json_load($f,$d);}
function save_json($f,$r){return cds_json_save($f,$r);}
function cds_lb_read_effective(){return false;}
function cds_lb_shadow_upsert($row){return true;}
function cds_lb_shadow_delete($id){return true;}
function lb_ppct_enrich($row){return cds_lb_enrich($row);}
function lb_slots($week){return [$GLOBALS['slot']];}
function lb_can_edit($row){return !($GLOBALS['deny']??false);}
function lb_locked($week,$row){return false;}
function lb_teacher_name(){return 'GV';}
function lb_program_period_error($slot,$input){return '';}
function lb_program_warning_result($result,$row){return $result;}
function gdp_subject($subject){return false;}
function lb_audit($action,$detail){}
function lb_signature_meta(){return null;}
function lb_ppct_used_periods($class,$subject,$exclude){
    $used=[];
    foreach(lb_rows(LB_RECORDS_FILE) as $row)
        if(($row['slot_id']??'')!==$exclude&&cds_lb_claims_ppct($row)&&$row['class']===$class&&$row['subject']===$subject)$used[(int)$row['ppct_period']]=$row;
    return $used;
}
load_functions(__DIR__.'/../includes/database_lesson_book.php',[
    'cds_lb_records_path','cds_lb_normalize','cds_lb_subject_key','cds_lb_school_year_key',
    'cds_lb_enrich','cds_lb_actual_status','cds_lb_claims_ppct',
    'cds_lb_ppct_curriculum_title','cds_lb_ppct_is_assessment','cds_lb_ppct_sequence_missing','cds_lb_mutate_json'
]);
load_functions(__DIR__.'/../chuyenmon/includes/lesson_book_store.php',[
    'lb_rows','lb_rows_bust','lb_write','lb_save_record','lb_sign_date_error'
]);
function record($period,$overrides=[]){
    return array_merge(['slot_id'=>'p'.$period,'school_year_key'=>'2026','date'=>'2020-01-01',
        'class'=>'10A','grade'=>'10','subject'=>'Toán','period'=>$period,'ppct_period'=>$period,
        'status'=>'taught','signed_at'=>'2020-01-01','updated_at'=>'2020-01-01',
        'lesson_title'=>'Tên nhập tay','actual_teacher'=>'GV'],$overrides);
}
function reset_records($rows=[]){
    cds_json_save(LB_RECORDS_FILE,$rows);lb_rows_bust();
}
function signed_periods(){
    $out=[];foreach(cds_json_load(LB_RECORDS_FILE,[]) as $r)if(cds_lb_claims_ppct($r))$out[]=(int)$r['ppct_period'];sort($out);return $out;
}
try{
    $curriculum=[];
    foreach([1=>'Bài 1',2=>'KIỂM TRA giữa kỳ',3=>'Bài 2',4=>'Bài 3',5=>'Kiểm tra cuối kỳ',6=>'Bài 4',7=>'Kiểm tra thực hành',8=>'Kiểm tra cuối kỳ',9=>'Bài 5'] as $p=>$title)
        $curriculum[]=['subject'=>'Toán','grade'=>'10','period'=>$p,'title'=>$title];
    $curriculum[]=['subject'=>'Toán','grade'=>'10','period'=>2,'title'=>'Bài học riêng','scope_type'=>'class','scope_target'=>'10B'];
    $curriculum[]=['subject'=>'Toán','grade'=>'10','period'=>10,'title'=>'Kiểm tra môn khác','scope_type'=>'class','scope_target'=>'10C'];
    cds_json_save(LB_CURRICULUM_FILE,$curriculum);

    // Exercise the actual curriculum resolver as used by the application when requested.
    if(in_array('--ui-resolver',$argv,true)){
        function lb_curriculum(){return cds_json_load(LB_CURRICULUM_FILE,[]);}
        function lb_norm($v){return cds_lb_normalize($v);}
        function lb_same($a,$b){return cds_lb_normalize($a)===cds_lb_normalize($b);}
        function lb_subject_key($v){return cds_lb_subject_key($v);}
        function lb_subject_match($a,$b){return lb_subject_key($a)===lb_subject_key($b);}
        function lb_same_subject($a,$b){return lb_subject_match($a,$b);}
        function lb_is_gdtc_subject($s){return false;}
        function lb_curriculum_subject_for_class($s,$c){return $s;}
        load_functions(__DIR__.'/../chuyenmon/includes/lesson_book_store.php',['lb_curriculum_index','lb_curriculum_exact_rows','lb_curriculum_for']);
    }
    check(cds_lb_ppct_is_assessment(record(2),2),'Uppercase assessment from PPCT recognized');
    check(!cds_lb_ppct_is_assessment(record(2,['class'=>'10B']),2),'Class curriculum override wins');
    check(!cds_lb_ppct_is_assessment(record(10),10),'Other class assessment cannot grant exception');
    check(cds_lb_ppct_sequence_missing(record(3),[1=>true])===0,'Skip an unsigned assessment');
    check(cds_lb_ppct_sequence_missing(record(2),[])===0,'Assessment can sign before ordinary lessons');
    check(cds_lb_ppct_sequence_missing(record(4),[1=>true,2=>true])===3,'Missing ordinary predecessor still blocks');
    check(cds_lb_ppct_sequence_missing(record(4),[3=>true])===1,'Later signature cannot conceal earlier ordinary gap');
    check(cds_lb_ppct_sequence_missing(record(9),[1=>true,3=>true,4=>true,6=>true])===0,'Consecutive assessment gaps are allowed');
    check(cds_lb_ppct_sequence_missing(record(10,['lesson_title'=>'Kiểm tra giả']),[1=>true,3=>true,4=>true,6=>true])===9,'Edited title cannot bypass ordinary period');
    check(cds_lb_ppct_sequence_missing(record(11),[1=>true,3=>true,4=>true,6=>true,9=>true])===10,'Missing curriculum is never an assessment');

    foreach(['write','mutate'] as $path){
        reset_records();
        $save=static function($row)use($path){return $path==='write'?lb_write(LB_RECORDS_FILE,[$row]):!empty(cds_lb_mutate_json('upsert',$row['slot_id'],$row)['ok']);};
        foreach([1,3,4,6] as $p)check($save(record($p)),$path.': sign ordinary lessons across assessment gaps '.$p);
        check(signed_periods()===[1,3,4,6],$path.': skipped assessments remain unsigned');
        check($save(record(5))&&$save(record(2)),$path.': late assessments sign in reverse order');
        $before=cds_json_load(LB_RECORDS_FILE,[]);
        check(!$save(record(2,['slot_id'=>'duplicate'])),$path.': duplicate assessment rejected');
        check(cds_json_load(LB_RECORDS_FILE,[])===$before,$path.': duplicate leaves signatures unchanged');
        reset_records([record(2)]);
        check(!$save(record(3)),$path.': early assessment does not unlock a missing ordinary lesson');
        check($save(record(5)),$path.': assessment itself need not wait');
        reset_records([record(1,['class'=>'10B']),record(1,['slot_id'=>'old-year','school_year_key'=>'2025']),record(1,['slot_id'=>'other-subject','subject'=>'Văn'])]);
        check(!$save(record(3)),$path.': another class/year/subject cannot satisfy sequence');
        reset_records([record(1,['signed_at'=>''])]);
        check(!$save(record(3)),$path.': draft does not satisfy sequence');
    }
    // Exercise the real save-and-sign entry's validation, not just its storage guard.
    foreach(['taught','substitute','makeup','online'] as $status){
        reset_records([record(1)]);
        $GLOBALS['slot']=record(3,['signed_at'=>'']);
        $input=['slot_id'=>'p3','ppct_period'=>3,'lesson_title'=>'Bài thực tế','status'=>$status,'rating'=>'Tốt','teacher_comment'=>'Đạt','actual_periods'=>1];
        check(lb_save_record([],$input,true)['ok'],'Real save-and-sign skips assessment for '.$status);
        check(signed_periods()===[1,3],'Only explicitly signed lessons count');
        reset_records();$GLOBALS['slot']=record(2,['signed_at'=>'']);$input['slot_id']='p2';$input['ppct_period']=2;
        check(lb_save_record([],$input,true)['ok'],'Real assessment signs independently for '.$status);
        $GLOBALS['slot']=record(3,['signed_at'=>'']);$input['slot_id']='p3';$input['ppct_period']=3;$input['lesson_title']='Kiểm tra nhập tay';
        check(!lb_save_record([],$input,true)['ok'],'Hand-entered title cannot bypass real save');
    }
    reset_records([record(1)]);$GLOBALS['slot']=record(3,['signed_at'=>'','date'=>'2999-01-01']);
    $input=['slot_id'=>'p3','ppct_period'=>3,'lesson_title'=>'Bài 2','status'=>'taught','rating'=>'Tốt','teacher_comment'=>'Đạt','actual_periods'=>1];
    check(!lb_save_record([],$input,true)['ok'],'Future date remains protected');
    $GLOBALS['slot']['date']='2020-01-01';$GLOBALS['deny']=true;
    check(!lb_save_record([],$input,true)['ok'],'Ownership remains protected');
    echo "PASS assessment PPCT: independent/late tests, ordinary order, multiple gaps, trusted curriculum, class/year/subject scope, draft/duplicate/date/ownership guards; ".(in_array('--ui-resolver',$argv,true)?'UI resolver':'store resolver')."\n";
}finally{
    foreach(glob($dir.'/*') as $file)unlink($file);
    rmdir($dir);
}
