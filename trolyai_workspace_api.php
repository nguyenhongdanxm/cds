<?php
declare(strict_types=1);
define('CDS_SKIP_DRIVE_ACTION_REGISTRATION', true);
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/ai_service.php';
require_once __DIR__.'/includes/trolyai_workspace_store.php';
require_login();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
if($_SERVER['REQUEST_METHOD']!=='POST'){
    http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Chỉ hỗ trợ POST.'],JSON_UNESCAPED_UNICODE);exit;
}
$request=json_decode((string)file_get_contents('php://input'),true);
if(!is_array($request)){
    http_response_code(400);echo json_encode(['ok'=>false,'message'=>'Dữ liệu JSON không hợp lệ.'],JSON_UNESCAPED_UNICODE);exit;
}
$csrf=(string)($_SESSION['trolyai_workspace_csrf']??'');
if($csrf===''||!is_string($request['csrf']??null)||!hash_equals($csrf,$request['csrf'])){
    http_response_code(403);echo json_encode(['ok'=>false,'message'=>'Phiên làm việc không hợp lệ.'],JSON_UNESCAPED_UNICODE);exit;
}
$catalog=cds_ai_assistants();$allowed=false;
foreach($catalog as $assistant){
    if(can_perm($assistant['permission'])){$allowed=true;break;}
}
if(!$allowed){
    http_response_code(403);echo json_encode(['ok'=>false,'message'=>'Chưa được cấp quyền sử dụng TrolyAI.'],JSON_UNESCAPED_UNICODE);exit;
}
try{
    $action=is_string($request['action']??null)?$request['action']:'';
    $data=cds_tw_run((array)current_user(),$action,$request);
    echo json_encode(['ok'=>true,'data'=>$data],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(InvalidArgumentException $e){
    http_response_code(400);echo json_encode(['ok'=>false,'message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);
}catch(Throwable $e){
    error_log('[CDS TrolyAI workspace] '.$e->getMessage());
    http_response_code(500);echo json_encode(['ok'=>false,'message'=>'Không lưu được dữ liệu. Vui lòng liên hệ quản trị.'],JSON_UNESCAPED_UNICODE);
}
