<?php
/** Real manual POST handlers and validators, isolated synthetic state only. */
require __DIR__.'/support/timetable_exam_batch_fixture.php';
require_once __DIR__.'/../includes/timetable_slot_validation.php';

function manualFixture():array {
    $assignments=[
        ['id'=>'old-pair','teacher'=>'Cô Văn A','subject'=>'Ngữ văn','class'=>'6B','periods'=>2],
        ['id'=>'good-pair','teacher'=>'Cô Văn B','subject'=>'Ngữ văn','class'=>'6B','periods'=>2],
        ['id'=>'music','teacher'=>'Cô Nhạc','subject'=>'Âm nhạc','class'=>'11B','periods'=>1],
        ['id'=>'geo','teacher'=>'Thầy Địa','subject'=>'Địa lí','class'=>'11B','periods'=>1],
        ['id'=>'outside','teacher'=>'Cô Khác','subject'=>'Tin học','class'=>'11A','periods'=>1]
    ];
    $data=ttb_default();$data['_workspace_id']='manual-fixture';$data['active_plan']='p';
    $data['settings']['max_subject_class_daily']=4;$data['settings']['max_subject_class_session']=4;
    $data['double_lessons']=['old-pair'=>['pairs'=>1],'good-pair'=>['pairs'=>1]];
    $activities=ttb_apply_lesson_rules(ttb_activities($assignments,[]),$data);$entries=[];
    foreach($activities as $a){
        $day=2;$period=4;
        if($a['assignment_id']==='old-pair'){$day=str_ends_with($a['id'],'_1')?2:3;$period=1;}
        if($a['assignment_id']==='good-pair'){$day=4;$period=str_ends_with($a['id'],'_1')?1:2;}
        if($a['assignment_id']==='geo')$day=3;
        if($a['assignment_id']==='outside')$day=5;
        $entries[]=$a+['activity_id'=>$a['id'],'day'=>$day,'session'=>'Sáng','period'=>$period,'locked'=>false,'custom'=>'keep-'.$a['id']];
    }
    $data['plans']=[['id'=>'p','name'=>'Manual regression','entries'=>$entries,'unplaced'=>[],'score'=>9,'errors'=>ttb_validate_entries($entries,$activities,$data),'custom'=>'keep-plan']];
    return [$data,$assignments,$activities];
}
function manualChange(array $entries,string $id,array $patch):array {foreach($entries as &$entry)if($entry['activity_id']===$id)$entry=array_replace($entry,$patch);unset($entry);return $entries;}

if(PHP_SAPI==='cli-server'){
    $fixture=getenv('CDS_MANUAL_EDIT_FIXTURE');if(!$fixture||!is_dir($fixture)){http_response_code(404);exit;}
    session_start();$_SESSION['ttb_csrf']='csrf';
    $saved=json_decode(file_get_contents($fixture.'/state.json'),true,512,JSON_THROW_ON_ERROR);
    $GLOBALS['state']=$saved['data'];$GLOBALS['assignments']=$saved['assignments'];$GLOBALS['writes']=$saved['writes'];
    register_shutdown_function(static function()use($fixture){file_put_contents($fixture.'/state.json',json_encode(['data'=>$GLOBALS['state'],'assignments'=>$GLOBALS['assignments'],'writes'=>$GLOBALS['writes'],'flash'=>$_SESSION['flash']??null],JSON_THROW_ON_ERROR));});
    function cds_user(){return ['role'=>isset($_GET['viewer'])?'viewer':'admin'];}
    function cds_can_feature($feature,$action){return true;}
    function flash($message,$type='success'){$_SESSION['flash']=[$message,$type];}
    $root=dirname(__DIR__);$source=file_get_contents($root.'/tkb_xep.php');
    foreach(["require_once __DIR__.'/chuyenmon/includes/functions.php';","require_once __DIR__.'/chuyenmon/includes/timetable_store.php';","require_once __DIR__.'/includes/timetable_builder.php';"]as $bootstrap){check(substr_count($source,$bootstrap)===1,'Exact bootstrap replacement');$source=str_replace($bootstrap,'',$source);}
    $source=str_replace('__DIR__',var_export($root,true),$source);eval('?>'.$source);exit;
}

[$data,$assignments,$activities]=manualFixture();$before=$data['plans'][0]['entries'];
$moved=manualChange($before,'music_1',['day'=>6]);
check(count(ttb_validate_entries($before,$activities,$data))===1,'Reproduce existing broken Ngữ văn 6B pair');
check(ttb_manual_edit_errors($data,$activities,$before,$moved)===[],'Unchanged 6B pair does not block valid 11B move');
check($before===$data['plans'][0]['entries']&&!isset($data['plans'][0]['undo_stack']),'Validation never mutates source');
$sameLabel=manualChange($before,'good-pair_2',['day'=>5]);
check((bool)ttb_manual_edit_errors($data,$activities,$before,$sameLabel),'An old pair with the same message cannot hide a newly broken pair');
check((bool)ttb_manual_edit_errors($data,$activities,$before,manualChange($before,'old-pair_1',['period'=>2])),'Moving an already broken pair member still requires repairing that pair');
$fixedPair=manualChange($before,'old-pair_2',['day'=>2,'period'=>2]);
check(ttb_manual_edit_errors($data,$activities,$before,$fixedPair)===[],'Repairing the old pair is allowed');
$withoutStored=$before;foreach($withoutStored as &$entry)unset($entry['pair_id']);unset($entry);
check(ttb_manual_edit_errors($data,$activities,$withoutStored,manualChange($withoutStored,'music_1',['day'=>6]))===[],'Current PCCM pair rules work when entries have no stored pair metadata');
$partial=array_values(array_filter($before,fn($e)=>$e['activity_id']!=='old-pair_2'));
check(ttb_manual_edit_errors($data,$activities,$partial,manualChange($partial,'music_1',['day'=>6]))===[],'Untouched incomplete pair remains a diagnostic instead of a global editing lock');
foreach(['class','teacher','room','fixed','limit','sequence']as $case){
    $d=$data;$a=$activities;$b=$before;$probe=$moved;
    if($case==='class')$probe=manualChange($before,'music_1',['day'=>3]);
    if($case==='teacher'){$b=manualChange($b,'outside_1',['teacher'=>'Cô Nhạc','day'=>6]);$probe=manualChange($b,'music_1',['day'=>6]);}
    if($case==='room'){$d['rooms']=[['id'=>'r','name'=>'Phòng mẫu']];$d['room_assignments']=['music_1'=>'r','outside_1'=>'r'];$probe=manualChange($before,'music_1',['day'=>5]);}
    if($case==='fixed'){foreach($a as &$rule)if($rule['id']==='music_1'){$rule['fixed_day']=2;$rule['fixed_session']='Sáng';$rule['fixed_period']=4;}unset($rule);}
    if($case==='limit'){$d['settings']['max_subject_class_daily']=1;$b=manualChange($before,'geo_1',['subject'=>'Âm nhạc']);$probe=manualChange($b,'music_1',['day'=>3,'period'=>3]);}
    if($case==='sequence'){$d['subject_sequences']=[['id'=>'s','scope'=>'class','value'=>'11B','subjects'=>['Âm nhạc','Địa lí']]];$a=ttb_apply_lesson_rules(ttb_activities($assignments,[]),$d);$b=$before;foreach($b as &$entry)foreach($a as $rule)if($rule['id']===$entry['activity_id'])$entry=array_replace($entry,['sequence_rules'=>$rule['sequence_rules']]);unset($entry);$probe=manualChange($b,'music_1',['day'=>6]);}
    check((bool)ttb_manual_edit_errors($d,$a,$b,$probe),'Retain '.$case.' protection');
}

$dir=sys_get_temp_dir().'/manual-edit-'.bin2hex(random_bytes(6));mkdir($dir);
$stateFile=$dir.'/state.json';
$reset=static function($d)use($stateFile,$assignments){file_put_contents($stateFile,json_encode(['data'=>$d,'assignments'=>$assignments,'writes'=>0]));};
$read=static fn()=>json_decode(file_get_contents($stateFile),true,512,JSON_THROW_ON_ERROR);
$reset($data);
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);check((bool)$socket,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
$env=getenv();$env['CDS_MANUAL_EDIT_FIXTURE']=$dir;
$server=proc_open([PHP_BINARY,'-d','display_errors=1','-d','opcache.enable_cli=0','-d','opcache.jit_buffer_size=0','-S',$address,__FILE__],[0=>['pipe','r'],1=>['file',$dir.'/server.log','a'],2=>['file',$dir.'/server.log','a']],$pipes,dirname(__DIR__),$env);check(is_resource($server),'Start synthetic server');fclose($pipes[0]);
$post=static function(array $fields,string $query='')use($address){
    $body=file_get_contents('http://'.$address.'/tkb_xep.php'.$query,false,stream_context_create(['http'=>['method'=>'POST','ignore_errors'=>true,'follow_location'=>0,'timeout'=>5,'header'=>"Content-Type: application/x-www-form-urlencoded\r\n",'content'=>http_build_query($fields+['csrf'=>'csrf','plan_id'=>'p','return_tab'=>'plan','return_mode'=>'class','return_class'=>'11B'])]]));
    check(!preg_match('/Fatal error|Warning:|Parse error/',$body),'No HTTP runtime error: '.$body);
    return $http_response_header;
};
try{
    $ready=false;for($i=0;$i<100;$i++){$probe=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($probe){fclose($probe);$ready=true;break;}usleep(20000);}check($ready,'Server ready');
    $post(['action'=>'move','activity_id'=>'music_1','day'=>6,'session'=>'Sáng','period'=>4]);$saved=$read();$plan=$saved['data']['plans'][0];
    check($saved['writes']===1&&$saved['flash'][1]==='success','Real move handler accepts unrelated broken pair');
    check($plan['entries']===manualChange($before,'music_1',['day'=>6,'locked'=>true]),'Only moved lesson changes; all 6B rows and metadata preserved');
    check($plan['errors']===$data['plans'][0]['errors']&&count($plan['undo_stack'])===1,'Keep full diagnostic and exactly one undo checkpoint');
    $post(['action'=>'undo']);$saved=$read();check($saved['writes']===2&&$saved['data']['plans'][0]['entries']===$before,'Real undo restores exact entries');
    $reset($data);$post(['action'=>'swap','activity_id'=>'music_1','target_id'=>'geo_1']);$saved=$read();
    $expected=manualChange(manualChange($before,'music_1',['day'=>3,'locked'=>true]),'geo_1',['day'=>2,'locked'=>true]);
    check($saved['writes']===1&&$saved['data']['plans'][0]['entries']===$expected,'Real swap changes only the two selected lessons');
    check($saved['data']['plans'][0]['errors']===$data['plans'][0]['errors'],'Swap retains preexisting pair diagnostic');
    foreach(['new-pair','old-pair','class','teacher','room','fixed','busy','closed','csrf','viewer']as $case){
        $d=$data;$fields=['action'=>'move','activity_id'=>'music_1','day'=>6,'session'=>'Sáng','period'=>4];$query='';
        if($case==='new-pair')$fields=['action'=>'move','activity_id'=>'good-pair_2','day'=>5,'session'=>'Sáng','period'=>2];
        if($case==='old-pair')$fields=['action'=>'move','activity_id'=>'old-pair_1','day'=>2,'session'=>'Sáng','period'=>2];
        if($case==='class')$fields['day']=3;
        if($case==='teacher')$d['plans'][0]['entries']=manualChange($before,'outside_1',['teacher'=>'Cô Nhạc','day'=>6]);
        if($case==='room'){$fields['day']=5;$d['rooms']=[['id'=>'r','name'=>'Phòng mẫu']];$d['room_assignments']=['music_1'=>'r','outside_1'=>'r'];}
        if($case==='fixed')$d['fixed_lessons']['music_1']=['day'=>2,'session'=>'Sáng','period'=>4];
        if($case==='busy'){$key='6|Sáng|4';$d['blocked'][hash('sha256','Cô Nhạc|'.$key)]=['key'=>$key];}
        if($case==='closed'){$d['plans'][0]['manual_mode']=true;$d['plans'][0]['manual_open_sessions']=['2|Sáng','3|Sáng','4|Sáng','5|Sáng'];}
        if($case==='csrf')$fields['csrf']='bad';
        if($case==='viewer')$query='?viewer=1';
        $reset($d);$post($fields,$query);$saved=$read();
        check($saved['writes']===0&&$saved['data']===$d,'Rejected '.$case.' leaves whole draft, warnings, inventory and undo unchanged');
    }
    $log=file_get_contents($dir.'/server.log');check(!preg_match('/PHP (Warning|Fatal|Notice|Deprecated)|Parse error/',$log),'Clean PHP log: '.$log);
    echo "PASS manual move/swap: unchanged broken 6B pair does not block 11B, exact pair identity, same-label new violations rejected, current pair rules, full diagnostics and undo preserved; real POST rejects pair/class/teacher/room/fixed/busy/closed/CSRF/viewer violations.\n";
}finally{proc_terminate($server);proc_close($server);foreach(glob($dir.'/*')as $file)unlink($file);rmdir($dir);}
