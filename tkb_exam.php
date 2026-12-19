<?php
/** Explicit exam-rule changes for a draft workspace only. Never publishes or rearranges lessons. */
require_once __DIR__.'/chuyenmon/includes/functions.php';
require_once __DIR__.'/includes/timetable_builder.php';
require_once __DIR__.'/includes/timetable_exam_config.php';
$user=cds_user()??[];
if(!$user){header('Location: /login.php?next=/tkb_editor.php');exit;}
if(($user['role']??'')==='viewer'||(!(($user['role']??'')==='admin')&&!cds_can_feature('cm.tkb','edit'))){http_response_code(403);exit('Bạn chưa được cấp quyền cấu hình kiểm tra.');}
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: /tkb_editor.php',true,303);exit;}
$workspace=(string)($_POST['workspace_id']??'');$locked=false;
try{
    $csrf=(string)($_SESSION['ttb_csrf']??'');
    if($csrf===''||!hash_equals($csrf,(string)($_POST['csrf']??'')))throw new RuntimeException('Phiên làm việc không hợp lệ.');
    $locked=ttb_optimizer_lock($workspace);if(!$locked)throw new RuntimeException('Tuần này đang được xử lý ở cửa sổ khác.');
    $data=ttb_data();$assignments=ttb_assignments();
    $copy=tte_exam_prepare($_POST,$data,$assignments,$csrf);
    if(!ttb_save($copy))throw new RuntimeException('Không lưu được cấu hình kiểm tra. Hãy tải lại để kiểm tra.');
    flash('Đã lưu cấu hình kiểm tra đồng loạt của phiên bản tuần. Vị trí các tiết giữ nguyên.','success');
}catch(Throwable $e){flash($e->getMessage(),'danger');}
finally{if($locked)ttb_optimizer_unlock($workspace);}
header('Location: /tkb_editor.php',true,303);exit;
