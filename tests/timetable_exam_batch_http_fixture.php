<?php
/** Real POST controller + real panel, isolated JSON state and PHP sessions in a temp directory. */
$fixture=getenv('CDS_EXAM_BATCH_FIXTURE');if(!$fixture||!is_dir($fixture)){http_response_code(404);exit;}
require __DIR__.'/support/timetable_exam_batch_fixture.php';
session_start();$_SESSION['ttb_csrf']='csrf';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);$file=$fixture.'/state.json';
if(is_file($file)){$saved=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);$GLOBALS['state']=$saved['data'];$GLOBALS['assignments']=$saved['assignments'];$GLOBALS['writes']=$saved['writes'];}
else{
    [$GLOBALS['state'],$GLOBALS['assignments']]=batchFixture();
    if(getenv('CDS_EXAM_BATCH_MISSING_POOL')==='1'){
        $GLOBALS['state']['plans'][0]['entries']=array_values(array_filter($GLOBALS['state']['plans'][0]['entries'],fn($e)=>!str_starts_with($e['activity_id'],'examA_')));
        $GLOBALS['state']['plans'][0]['unplaced']=[];
    }
    if(getenv('CDS_EXAM_BATCH_PREFIX')==='1'){
        foreach($GLOBALS['assignments']as&$a)$a['id']='v20260909164041_'.$a['id'];unset($a);
        $GLOBALS['state']['plans'][0]['manual_mode']=true;
        $GLOBALS['state']['plans'][0]['manual_open_sessions']=['2|Sáng','5|Sáng'];
    }
    if(getenv('CDS_EXAM_BATCH_LEGACY')==='1'){
        $GLOBALS['state']['plans'][0]['entries'][]=['activity_id'=>'published_legacy-group','subject'=>'HĐTN','teacher'=>'Dũng','classes'=>['7A','7B'],'day'=>3,'session'=>'Sáng','period'=>3,'source_published_week_id'=>'legacy-week'];
        $GLOBALS['state']['plans'][0]['unplaced'][]=['id'=>'old-pending','subject'=>'GDĐP','teacher'=>'Hà','classes'=>['8A'],'custom'=>'unchanged'];
    }
}
register_shutdown_function(static function()use($file){file_put_contents($file,json_encode(['data'=>$GLOBALS['state'],'assignments'=>$GLOBALS['assignments'],'writes'=>$GLOBALS['writes']],JSON_THROW_ON_ERROR));});
function cds_user(){return ['role'=>isset($_GET['viewer'])?'viewer':'admin'];}
function cds_can_feature($feature,$action){return true;}
function flash($message,$type){$_SESSION['flash']=[$message,$type];}
if($path==='/state'){header('Content-Type: application/json');echo json_encode(['data'=>ttb_data(),'writes'=>$GLOBALS['writes'],'post'=>batchPost(ttb_data(),ttb_assignments())]);exit;}
if($path==='/tkb_exam.php'){
    $root=dirname(__DIR__);$page=file_get_contents($root.'/tkb_exam.php');
    foreach(["require_once __DIR__.'/chuyenmon/includes/functions.php';","require_once __DIR__.'/includes/timetable_builder.php';"]as$line){check(substr_count($page,$line)===1,'Exact bootstrap replacement');$page=str_replace($line,'',$page);}
    $page=str_replace('__DIR__',var_export($root,true),$page);eval('?>'.$page);exit;
}
if($path!=='/tkb_editor.php'){http_response_code(404);exit;}
$data=ttb_data();$assignments=ttb_assignments();$plan=$data['plans'][0];$csrf='csrf';$classes=['9A','9B','8A'];
echo '<!doctype html><html lang="vi"><meta charset="utf-8"><title>Exam fixture</title><body>';
if(isset($_SESSION['flash'])){echo '<p>'.e($_SESSION['flash'][0]).'</p>';unset($_SESSION['flash']);}
require __DIR__.'/../includes/timetable_exam_panel.php';echo '</body></html>';

