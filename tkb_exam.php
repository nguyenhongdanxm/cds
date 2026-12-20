<?php
/** Exam configuration and explicit batch placement in the active draft only. */
require_once __DIR__.'/chuyenmon/includes/functions.php';
require_once __DIR__.'/includes/timetable_builder.php';
require_once __DIR__.'/includes/timetable_exam_config.php';
require_once __DIR__.'/includes/timetable_exam_batch.php';
$user=cds_user()??[];
if(!$user){header('Location: /login.php?next=/tkb_editor.php');exit;}
if(($user['role']??'')==='viewer'||(!(($user['role']??'')==='admin')&&!cds_can_feature('cm.tkb','edit'))){http_response_code(403);exit('Bạn chưa được cấp quyền cấu hình kiểm tra.');}
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: /tkb_editor.php',true,303);exit;}
$workspace=(string)($_POST['workspace_id']??'');$locked=false;
try{
    $csrf=(string)($_SESSION['ttb_csrf']??'');
    if($csrf===''||!hash_equals($csrf,(string)($_POST['csrf']??'')))throw new RuntimeException('Phiên làm việc không hợp lệ.');
    $action=(string)($_POST['exam_action']??'');
    if($action==='batch_preview'){
        unset($_SESSION['tte_exam_batch_preview']);
        $_SESSION['tte_exam_batch_preview']=tte_exam_batch_preview($_POST,ttb_data(),ttb_assignments(),$csrf);
        flash('Đã tạo bản xem trước. Xem các tiết thay đổi rồi bấm Áp dụng để lưu vào TKB.','info');
    }elseif($action==='batch_apply'){
        tte_exam_batch_apply($_POST,(array)($_SESSION['tte_exam_batch_preview']??[]),$csrf);
        unset($_SESSION['tte_exam_batch_preview']);
        flash('Đã xếp kiểm tra đồng loạt vào phương án đang mở. Có thể dùng Hoàn tác để khôi phục.','success');
    }else{
        $locked=ttb_optimizer_lock($workspace);if(!$locked)throw new RuntimeException('Tuần này đang được xử lý ở cửa sổ khác.');
        $data=ttb_data();$assignments=ttb_assignments();
        $copy=tte_exam_prepare($_POST,$data,$assignments,$csrf);
        if(!ttb_save($copy))throw new RuntimeException('Không lưu được cấu hình kiểm tra. Hãy tải lại để kiểm tra.');
        unset($_SESSION['tte_exam_batch_preview']);
        flash('Đã lưu cấu hình kiểm tra đồng loạt của phiên bản tuần. Bấm Xếp đồng loạt vào TKB để xem trước cách xếp.','success');
    }
}catch(Throwable $e){flash($e->getMessage(),'danger');}
finally{if($locked)ttb_optimizer_unlock($workspace);}
header('Location: /tkb_editor.php?exam_batch=1',true,303);exit;
