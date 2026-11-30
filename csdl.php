<?php
require_once 'includes/auth.php';
require_once 'includes/csdl_store.php';
require_once 'includes/csdl_sync.php'; // API cho module khác kéo 1 chiều từ CSDL
require_once 'includes/csdl_import_teachers.php';
require_once 'includes/csdl_io.php';
require_once 'includes/csdl_student_photo.php';
require_once 'includes/staff_card_store.php';
require_once 'includes/teacher_signatures.php';
require_login();
$user = current_user();
$requestedTab = $_GET['tab'] ?? '';
$tab = $requestedTab !== '' ? $requestedTab : 'overview';
$allowed = ['overview', 'statistics', 'teachers', 'classes', 'students', 'years'];
if (!in_array($tab, $allowed, true)) $tab = 'overview';
$tabPermissions = [
    'overview' => 'csdl.overview', 'statistics' => 'csdl.statistics', 'teachers' => 'csdl.teachers',
    'classes' => 'csdl.classes', 'students' => 'csdl.students', 'years' => 'csdl.year',
];
if ($requestedTab === '' && !can_perm($tabPermissions[$tab])) {
    foreach ($tabPermissions as $candidateTab => $candidatePermission) {
        if (can_perm($candidatePermission)) { $tab = $candidateTab; break; }
    }
}
require_perm($tabPermissions[$tab]);
if(empty($_SESSION['teacher_signature_csrf']))$_SESSION['teacher_signature_csrf']=bin2hex(random_bytes(24));
if($tab==='teachers'&&$_SERVER['REQUEST_METHOD']==='GET'&&can_perm_level('csdl.teachers','edit')){$signatureMigration=cds_ts_migrate_legacy();if(!$signatureMigration['ok'])flash('Không lưu được kết quả đồng bộ chữ ký. Vui lòng kiểm tra quyền ghi dữ liệu.','warning');}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $editActions = ['teacher_save'=>'csdl.teachers','class_save'=>'csdl.classes'];
    $deleteActions = ['teacher_delete'=>'csdl.teachers','class_delete'=>'csdl.classes','student_delete'=>'csdl.students','student_deactivate'=>'csdl.students'];
    $yearActions = ['year_set_current','year_save','year_week_save'];
    if ($action === 'student_photo_zip_import') require_perm_level('csdl.students', 'edit');
    if (isset($editActions[$action])) require_perm_level($editActions[$action], 'edit');
    if($action==='student_save'&&!can_perm_level('csdl.students','edit')&&!can_perm_level('csdl.students.homeroom_edit','edit')){http_response_code(403);exit('Tài khoản chưa được cấp quyền sửa hồ sơ học sinh.');}
    if (isset($deleteActions[$action])) require_perm_level($deleteActions[$action], 'delete');
    if ($action === 'io_import') {
        $entityPermission = ['teachers'=>'csdl.teachers','classes'=>'csdl.classes','students'=>'csdl.students'][$_POST['entity'] ?? ''] ?? '';
        require_perm_level($entityPermission, 'edit');
    }
    if ($action === 'bulk_delete') {
        $entityPermission = ['teachers'=>'csdl.teachers','classes'=>'csdl.classes','students'=>'csdl.students'][$_POST['entity'] ?? ''] ?? '';
        require_perm_level($entityPermission, 'delete');
    }
    if (in_array($action, $yearActions, true)) require_perm_level('csdl.year', 'edit');
    if ($action === 'year_delete') require_perm_level('csdl.year', 'delete');
    if ($action === 'student_save') {
        $studentId=trim((string)($_POST['id']??''));$currentStudent=$studentId!==''?csdl_student_find($studentId):null;
        if(!can_perm_level('csdl.students','edit')){
            if(!$currentStudent){flash('Quyền GVCN chỉ cho phép sửa học sinh hiện có trong lớp chủ nhiệm.','danger');header('Location: '.BASE_URL.'csdl.php?tab=students');exit;}
            $currentClass=csdl_class_find((string)($currentStudent['class_id']??''));
            if(!$currentClass||!can_class((string)($currentClass['name']??''))){flash('Bạn không có quyền sửa học sinh ngoài lớp chủ nhiệm.','danger');header('Location: '.BASE_URL.'csdl.php?tab=students');exit;}
        }
        if($currentStudent){$sourceClass=csdl_class_find((string)($currentStudent['class_id']??''));if(!$sourceClass||!can_class($sourceClass['name']??'')){http_response_code(403);exit('Không có quyền chuyển học sinh lớp nguồn.');}}
        $targetClass = csdl_class_find(trim($_POST['class_id'] ?? ''));
        if (!$targetClass || !can_class($targetClass['name'] ?? '')) {
            flash('Bạn không có quyền sửa học sinh ngoài lớp được giao.', 'danger');
            header('Location: ' . BASE_URL . 'csdl.php?tab=students'); exit;
        }
    }
    if ($action === 'student_delete' || $action === 'student_deactivate') {
        $targetStudent = csdl_student_find(trim($_POST['id'] ?? ''));
        $targetClass = $targetStudent ? csdl_class_find($targetStudent['class_id'] ?? '') : null;
        if (!$targetClass || !can_class($targetClass['name'] ?? '')) {
            flash('Bạn không có quyền xóa học sinh ngoài lớp được giao.', 'danger');
            header('Location: ' . BASE_URL . 'csdl.php?tab=students'); exit;
        }
    }

    if ($action === 'bulk_delete') {
        require __DIR__ . '/includes/csdl_post_extra.php';
    }

    if ($action === 'student_photo_zip_import') {
        $classId=trim((string)($_POST['class_id']??''));$upload=$_FILES['photo_zip']??null;
        if(!$upload||($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||empty($upload['tmp_name'])||!is_uploaded_file($upload['tmp_name']))$result=['ok'=>false,'message'=>'Chưa chọn được tệp ZIP hợp lệ.'];
        elseif(strtolower((string)pathinfo((string)($upload['name']??''),PATHINFO_EXTENSION))!=='zip')$result=['ok'=>false,'message'=>'Chỉ chấp nhận tệp .zip.'];
        else $result=csdl_student_photo_import_zip((string)$upload['tmp_name'],$classId);
        flash((string)($result['message']??'Không nhập được ảnh.'),!empty($result['ok'])?(empty($result['warnings'])?'success':'warning'):'danger');
        header('Location: '.BASE_URL.'csdl.php?tab=students&class='.urlencode($classId));exit;
    }

    if ($action === 'io_import') {
        $entity = $_POST['entity'] ?? '';
        if (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name'])) {
            flash('Chưa chọn file CSV.', 'danger');
        } else {
            $tmp = $_FILES['csv']['tmp_name'];
            $r = cds_shadow_batch_run(function () use ($entity, $tmp) {
                if ($entity === 'teachers') return csdl_io_import_teachers($tmp);
                if ($entity === 'classes') return csdl_io_import_classes($tmp);
                if ($entity === 'students') return csdl_io_import_students($tmp);
                return ['ok' => false, 'message' => 'Entity không hợp lệ'];
            });
            $flashType = empty($r['ok'])
                ? 'danger'
                : ((isset($r['shadow_sync_ok']) && !$r['shadow_sync_ok']) ? 'warning' : 'success');
            flash($r['message'], $flashType);
        }
        $back = in_array($entity, ['teachers','classes','students'], true) ? $entity : 'overview';
        header('Location: ' . BASE_URL . 'csdl.php?tab=' . $back);
        exit;
    }

    if ($action === 'teacher_save') {
        $hasSignatureChange=!empty($_POST['legacy_signature_key'])||!empty($_POST['remove_teacher_signature'])||(isset($_FILES['teacher_signature'])&&($_FILES['teacher_signature']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE);
        if($hasSignatureChange&&!hash_equals($_SESSION['teacher_signature_csrf'],(string)($_POST['signature_csrf']??''))){http_response_code(403);exit('Phiên làm việc chữ ký không hợp lệ.');}
        $group = trim($_POST['to_chuyen_mon'] ?? '');
        $teacherId = csdl_teacher_save([
            'id' => trim($_POST['id'] ?? ''),
            'name' => trim($_POST['name'] ?? ''),
            'code' => trim($_POST['code'] ?? ''),
            'cccd' => trim($_POST['cccd'] ?? ''),
            'specialty' => trim($_POST['specialty'] ?? ''),
            'to_chuyen_mon' => $group,
            'pccm_group' => $group,
            'kiem_nhiem' => csdl_parse_kiem_nhiem_text($_POST['kiem_nhiem_text'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'email' => trim($_POST['email'] ?? ''),
            'dob' => trim($_POST['dob'] ?? ''),
            'gender' => trim($_POST['gender'] ?? ''),
            'ethnicity' => trim($_POST['ethnicity'] ?? ''),
            'hometown' => trim($_POST['hometown'] ?? ''),
            'address' => trim($_POST['address'] ?? ''),
            'chuc_vu' => trim($_POST['chuc_vu'] ?? ''),
            'teaching_level' => trim($_POST['teaching_level'] ?? ''),
            'join_date' => trim($_POST['join_date'] ?? ''),
            'bac' => trim($_POST['bac'] ?? ''),
            'hang' => trim($_POST['hang'] ?? ''),
            'cap_luong' => trim($_POST['cap_luong'] ?? ''),
            'he_so' => trim($_POST['he_so'] ?? ''),
            'he_so_from' => trim($_POST['he_so_from'] ?? ''),
            'role_flags' => [
                'is_probation' => !empty($_POST['is_probation']),
                'is_principal' => !empty($_POST['is_principal']),
                'is_vice' => !empty($_POST['is_vice']),
            ],
            'note' => trim($_POST['note'] ?? ''),
            'active' => !empty($_POST['active']),
        ]);
        $photoMessage='';$photoOk=true;
        if(!empty($_POST['remove_teacher_photo'])){staff_card_delete_photo($teacherId);$photoMessage=' Đã xóa ảnh thẻ cũ.';}
        if(isset($_FILES['teacher_photo'])&&(int)($_FILES['teacher_photo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
            $photoResult=staff_card_upload_photo($teacherId,$_FILES['teacher_photo'],(string)($user['id']??$user['username']??''));
            $photoOk=!empty($photoResult['ok']);$photoMessage=' '.(string)($photoResult['message']??'');
        }
        if(isset($_FILES['teacher_signature'])&&($_FILES['teacher_signature']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
            $signatureResult=cds_ts_upload($teacherId,$_FILES['teacher_signature'],$user);$photoMessage.=' '.$signatureResult['message'];$photoOk=$photoOk&&!empty($signatureResult['ok']);
        }elseif(!empty($_POST['legacy_signature_key'])){$signatureResult=cds_ts_link_legacy($teacherId,(string)$_POST['legacy_signature_key'],$user);$photoMessage.=' '.$signatureResult['message'];$photoOk=$photoOk&&!empty($signatureResult['ok']);}elseif(!empty($_POST['remove_teacher_signature'])){$signatureRemoved=cds_ts_remove($teacherId,$user);$photoMessage.=$signatureRemoved?' Đã gỡ chữ ký dùng cho lần ký mới.':' Không gỡ được chữ ký.';$photoOk=$photoOk&&$signatureRemoved;}
        flash('Đã lưu giáo viên.'.$photoMessage,$photoOk?'success':'warning');
        header('Location: ' . BASE_URL . 'csdl.php?tab=teachers');
        exit;
    }
    if ($action === 'teacher_delete') {
        csdl_teacher_delete(trim($_POST['id'] ?? ''));
        flash('Đã xóa giáo viên.', 'warning');
        header('Location: ' . BASE_URL . 'csdl.php?tab=teachers');
        exit;
    }

    if ($action === 'class_save') {
        $grade = (int)($_POST['grade'] ?? 0);
        csdl_class_save([
            'id' => trim($_POST['id'] ?? ''),
            'name' => trim($_POST['name'] ?? ''),
            'grade' => $grade,
            'level' => $grade <= 9 ? 'THCS' : 'THPT',
            'homeroom_teacher_id' => trim($_POST['homeroom_teacher_id'] ?? ''),
            'room' => trim($_POST['room'] ?? ''),
            'capacity' => trim($_POST['capacity'] ?? ''),
            'note' => trim($_POST['note'] ?? ''),
            'active' => !empty($_POST['active']),
        ]);
        flash('Đã lưu lớp.');
        header('Location: ' . BASE_URL . 'csdl.php?tab=classes');
        exit;
    }
    if ($action === 'class_delete') {
        csdl_class_delete(trim($_POST['id'] ?? ''));
        flash('Đã xóa lớp.', 'warning');
        header('Location: ' . BASE_URL . 'csdl.php?tab=classes');
        exit;
    }

    if ($action === 'student_class_cancel') {
        if(!can_perm_level('csdl.students','edit')&&!can_perm_level('csdl.students.homeroom_edit','edit')){
            http_response_code(403);exit('Không có quyền hủy lịch chuyển lớp.');
        }
        if(!hash_equals((string)($_SESSION['teacher_signature_csrf']??''),(string)($_POST['student_csrf']??''))){
            http_response_code(403);exit('Phiên sửa học sinh đã hết. Hãy tải lại trang.');
        }
        $studentId=trim((string)($_POST['id']??''));
        $student=csdl_student_find($studentId);
        $history=$student['class_history']??[];
        $last=$history?end($history):null;
        $source=$student?csdl_class_find((string)($student['class_id']??'')):null;
        $destination=$last?csdl_class_find((string)($last['to_id']??'')):null;
        if(!$student||!$source||!$destination||!can_class((string)($source['name']??''))||!can_class((string)($destination['name']??''))){
            http_response_code(403);exit('Không có quyền đối với lớp nguồn hoặc lớp đến.');
        }
        try{
            csdl_student_cancel_scheduled_move($studentId,(string)($_POST['class_version']??''));
            flash('Đã hủy lịch chuyển lớp chưa có hiệu lực. Lịch sử hủy được lưu trong hồ sơ.','success');
        }catch(RuntimeException $ex){flash($ex->getMessage(),'danger');}
        header('Location: '.BASE_URL.'csdl.php?tab=students&edit='.rawurlencode($studentId));exit;
    }

    if ($action === 'student_save') {
        if(!hash_equals((string)($_SESSION['teacher_signature_csrf']??''),(string)($_POST['student_csrf']??''))){http_response_code(403);exit('Phiên sửa học sinh đã hết. Hãy tải lại trang.');}
        $studentId = trim($_POST['id'] ?? '');
        $currentStudent = $studentId !== '' ? csdl_student_find($studentId) : null;
        $studentActive = !empty($_POST['active']);
        try{$savedStudentId=csdl_student_save([
            '_class_version'=>(string)($_POST['class_version']??''),
            '_class_effective_date'=>(string)($_POST['class_effective_date']??''),
            '_class_reason'=>(string)($_POST['class_reason']??''),
            'id' => $studentId,
            'name' => trim($_POST['name'] ?? ''),
            'code' => trim($_POST['code'] ?? ''),
            'cccd' => trim($_POST['cccd'] ?? ''),
            'health_insurance_number' => trim((string)($_POST['health_insurance_number'] ?? ($currentStudent['health_insurance_number'] ?? ''))),
            'class_id' => trim($_POST['class_id'] ?? ''),
            'gender' => trim($_POST['gender'] ?? ''),
            'dob' => trim($_POST['dob'] ?? ''),
            'ethnicity' => trim($_POST['ethnicity'] ?? ''),
            'hometown' => trim($_POST['hometown'] ?? ''),
            'address' => trim($_POST['address'] ?? ''),
            'boarder' => !empty($_POST['boarder']),
            'room_ktx' => trim($_POST['room_ktx'] ?? ''),
            'meal_group' => trim($_POST['meal_group'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'parent_name' => trim($_POST['parent_name'] ?? ''),
            'parent_phone' => trim($_POST['parent_phone'] ?? ''),
            'note' => trim($_POST['note'] ?? ''),
            'active' => $studentActive,
            'admission_date' => trim($_POST['admission_date'] ?? (string)($currentStudent['admission_date'] ?? '')),
            'departure_date' => $studentActive ? '' : (string)($currentStudent['departure_date'] ?? ''),
            'departure_type' => $studentActive ? '' : (string)($currentStudent['departure_type'] ?? ''),
            'departure_reason' => $studentActive ? '' : (string)($currentStudent['departure_reason'] ?? ''),
        ]);
        }catch(RuntimeException $ex){flash($ex->getMessage(),'danger');header('Location: '.BASE_URL.'csdl.php?tab=students&edit='.rawurlencode($studentId));exit;}
        $photoMessage='';$photoType='success';
        if(!empty($_POST['remove_student_photo'])){csdl_student_photo_remove($savedStudentId);csdl_student_save(['id'=>$savedStudentId,'photo'=>'','photo_drive_id'=>'','photo_updated_at'=>date('c')]);$photoMessage=' Đã xóa ảnh thẻ.';}
        if(isset($_FILES['student_photo'])&&($_FILES['student_photo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){$photoResult=csdl_student_photo_save_upload($savedStudentId,$_FILES['student_photo']);if(!empty($photoResult['ok'])&&!empty($photoResult['changed'])){csdl_student_save(['id'=>$savedStudentId,'photo'=>(string)$photoResult['path'],'photo_drive_id'=>(string)($photoResult['drive_file_id']??''),'photo_updated_at'=>date('c')]);$photoMessage=' Đã thay ảnh và đồng bộ sang MySQL, Google Drive.';}else{$photoMessage=' Thông tin đã lưu nhưng ảnh chưa thay đổi: '.($photoResult['message']??'lỗi không xác định');$photoType='warning';}}
        flash('Đã lưu học sinh.'.$photoMessage,$photoType);
        header('Location: ' . BASE_URL . 'csdl.php?tab=students');
        exit;
    }
    if ($action === 'student_deactivate') {
        $id = trim($_POST['id'] ?? '');
        $date = trim($_POST['departure_date'] ?? '');
        $type = trim($_POST['departure_type'] ?? 'Nghỉ học');
        $reason = trim($_POST['departure_reason'] ?? '');
        if (csdl_student_deactivate($id, $date, $type, $reason)) {
            flash('Đã ghi nhận ' . $type . ' từ ngày ' . csdl_io_fmt_date($date) . '. Hồ sơ và dữ liệu lịch sử vẫn được giữ nguyên.', 'success');
        } else {
            flash('Không tìm thấy học sinh cần cập nhật.', 'danger');
        }
        header('Location: ' . BASE_URL . 'csdl.php?tab=students');
        exit;
    }
    if ($action === 'student_delete') {
        csdl_student_delete(trim($_POST['id'] ?? ''));
        flash('Đã chuyển thao tác xóa thành nghỉ học từ hôm nay; dữ liệu lịch sử vẫn được giữ.', 'warning');
        header('Location: ' . BASE_URL . 'csdl.php?tab=students');
        exit;
    }

    if ($action === 'year_set_current') {
        csdl_year_set_current(trim($_POST['id'] ?? ''));
        flash('Đã đặt năm học hiện hành.');
        header('Location: ' . BASE_URL . 'csdl.php?tab=years');
        exit;
    }
    if ($action === 'year_delete') {
        csdl_year_delete(trim($_POST['id'] ?? ''));
        flash('Đã xóa năm học.', 'warning');
        header('Location: ' . BASE_URL . 'csdl.php?tab=years');
        exit;
    }
    if ($action === 'year_week_save') {
        $result = csdl_year_week_adjust(
            trim($_POST['year_id'] ?? ''),
            (int)($_POST['week_number'] ?? 0),
            trim($_POST['week_start'] ?? '')
        );
        flash($result['message'], !empty($result['ok']) ? 'success' : 'danger');
        header('Location: ' . BASE_URL . 'csdl.php?tab=years&weeks=' . urlencode(trim($_POST['year_id'] ?? '')));
        exit;
    }
    if ($action === 'year_save') {
        $id = trim($_POST['id'] ?? '');
        $saved = csdl_year_save([
            'id' => $id,
            'label' => trim($_POST['label'] ?? ''),
            'start' => trim($_POST['start'] ?? ''),
            'end' => trim($_POST['end'] ?? ''),
            'is_current' => !empty($_POST['is_current']),
        ]);
        if (!empty($_POST['is_current'])) {
            $nid = $id ?: $saved;
            if ($nid) csdl_year_set_current($nid);
        }
        flash('Đã lưu năm học.');
        header('Location: ' . BASE_URL . 'csdl.php?tab=years');
        exit;
    }
}

$stats = csdl_stats();
$teachers = csdl_teachers_all();
$classes = csdl_classes_all();
$students = csdl_students_all();
$allowedClassNames = allowed_classes();
if ($allowedClassNames !== null) {
    $allowedClassIds = [];
    foreach ($classes as $classRow) {
        if (in_array((string)($classRow['name'] ?? ''), $allowedClassNames, true)) {
            $allowedClassIds[] = (string)($classRow['id'] ?? '');
        }
    }
    $classes = array_values(array_filter($classes, fn($row) => in_array((string)($row['id'] ?? ''), $allowedClassIds, true)));
    $students = array_values(array_filter($students, fn($row) => in_array((string)($row['class_id'] ?? ''), $allowedClassIds, true)));
}
$years = csdl_years_all();
$edit_id = $_GET['edit'] ?? '';
$canCsdlEdit = can_edit_perm($tabPermissions[$tab]);
$canStudentHomeroomEdit=$tab==='students'&&can_perm_level('csdl.students.homeroom_edit','edit');
$canStudentRecordEdit=$tab==='students'&&($canCsdlEdit||$canStudentHomeroomEdit);
$canCsdlExport = can_perm('csdl.export');
$canYearEdit = can_edit_perm('csdl.year');
$canEditCurrent = $tab === 'years' ? $canYearEdit : $canCsdlEdit;
$canCsdlDelete = can_delete_perm($tabPermissions[$tab]);
$canYearDelete = can_delete_perm('csdl.year');
$canDeleteCurrent = $tab === 'years' ? $canYearDelete : $canCsdlDelete;
$canStudentView = can_perm('csdl.students');
$canTeacherView = can_perm('csdl.teachers');

function teacher_name_by_id($id, $teachers) {
    foreach ($teachers as $t) {
        if (($t['id'] ?? '') === $id) return $t['name'] ?? '';
    }
    return '—';
}
function class_name_by_id($id, $classes) {
    foreach ($classes as $c) {
        if (($c['id'] ?? '') === $id) return $c['name'] ?? '';
    }
    return '—';
}
function kn_text_from($editing) {
    $kn_text = '';
    if ($editing && !empty($editing['kiem_nhiem']) && is_array($editing['kiem_nhiem'])) {
        foreach ($editing['kiem_nhiem'] as $a) {
            $role = trim($a['role'] ?? '');
            if ($role === '') continue;
            $cls = trim($a['class'] ?? '');
            $per = $a['periods'] ?? null;
            if ($cls !== '' && $per !== null && $per !== '') $kn_text .= $role . '|' . $cls . '|' . $per . "\n";
            elseif ($cls !== '') $kn_text .= $role . ' (' . $cls . ")\n";
            else $kn_text .= $role . "\n";
        }
    }
    return rtrim($kn_text);
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cơ sở dữ liệu dùng chung – CDS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--primary:#1F4E79}
body{background:#f0f4f8}
.navbar{background:var(--primary)!important}
.stat{background:#fff;border-radius:12px;padding:1.1rem;box-shadow:0 2px 12px rgba(0,0,0,.06);text-align:center}
.stat .n{font-size:1.6rem;font-weight:800;color:var(--primary)}
.nav-pills .nav-link{border-radius:999px;font-weight:600;color:#334}
.nav-pills .nav-link.active{background:var(--primary)}
.card-soft{background:#fff;border:none;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.06)}
.table thead th{font-size:.72rem;text-transform:uppercase;letter-spacing:.02em;color:#667;white-space:nowrap;background:#eef3f8}
.badge-kn{font-size:.7rem;font-weight:600;background:#e8f0fe;color:#1a56a8;margin:.1rem;display:inline-block}
.table-full td{font-size:.85rem;vertical-align:middle}
.modal-xl .modal-body{max-height:70vh;overflow-y:auto}
.form-label.small{font-weight:600;color:#445}
.stat-filter{display:flex;flex-wrap:wrap;gap:.65rem;align-items:end}
.stat-filter>div{min-width:190px;flex:1}
.stat-kpi{height:100%;padding:1rem;border:1px solid #e3eaf2;border-radius:16px;background:linear-gradient(145deg,#fff,#f7fafc)}
.stat-kpi .stat-kpi-icon{width:2.4rem;height:2.4rem;border-radius:12px;display:grid;place-items:center;background:#e8f1fb;color:var(--primary);font-size:1.15rem}
.stat-kpi strong{display:block;font-size:1.65rem;line-height:1.15;margin-top:.65rem;color:#172033}
.stat-kpi small{color:#66758a}
.stat-section-title{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.75rem}
.stat-section-title h5{margin:0;font-size:1rem}
.stat-bar{height:.45rem;min-width:90px;background:#e7edf4;border-radius:999px;overflow:hidden}
.stat-bar>span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,#2584d8,#19a974)}
.stat-table td,.stat-table th{vertical-align:middle}
.stat-table .stat-label{min-width:130px;font-weight:650}
.stat-note{font-size:.78rem;color:#68778c}
@media(max-width:575.98px){
  .container-fluid{padding-left:.65rem!important;padding-right:.65rem!important}
  .nav-pills{flex-wrap:nowrap!important;overflow-x:auto;padding-bottom:.25rem}
  .nav-pills .nav-link{white-space:nowrap;font-size:.86rem;padding:.52rem .75rem}
  .stat-kpi{padding:.8rem;border-radius:13px}.stat-kpi strong{font-size:1.35rem}
  .stat-filter>div{min-width:100%}.card-soft .card-body{padding:.9rem}
  .stat-table{font-size:.82rem}.stat-table .stat-label{min-width:105px}
}
<?php if (!$canEditCurrent): ?>
form[method="post"]:not(.student-readonly-form):not(.student-record-form):not(.teacher-readonly-form),button[data-bs-toggle="modal"],.row-chk{display:none!important}
<?php endif; ?>
</style>
</head>
<body>
<?php require_once __DIR__.'/includes/module_switcher.php'; ?>
<nav class="navbar navbar-dark mb-4">
  <div class="container-fluid px-3 px-lg-4">
    <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>csdl.php"><i class="bi bi-database"></i> Cơ sở dữ liệu</a>
    <div class="d-flex gap-2">
      <a href="<?= BASE_URL ?>" class="btn btn-outline-light btn-sm">Hệ sinh thái</a>
      <a href="<?= BASE_URL ?>admin.php" class="btn btn-outline-light btn-sm">Quản trị</a>
      <a href="<?= BASE_URL ?>logout.php" class="btn btn-warning btn-sm text-dark">Thoát</a>
    </div>
  </div>
</nav>

<div class="container-fluid px-3 px-lg-4 pb-5">
  <?php show_flash(); ?>

  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
      <h3 class="mb-0">Cơ sở dữ liệu dùng chung</h3>
      <div class="text-muted small">Nguồn chuẩn hệ sinh thái — module khác đồng bộ <strong>một chiều từ đây</strong></div>
    </div>
    <div class="text-muted small">Năm học: <strong><?= e($stats['year']) ?></strong></div>
  </div>

  <ul class="nav nav-pills gap-1 mb-4 flex-wrap">
    <?php if (can_perm('csdl.overview')): ?><li class="nav-item"><a class="nav-link <?= $tab==='overview'?'active':'' ?>" href="?tab=overview"><i class="bi bi-grid"></i> Tổng quan</a></li><?php endif; ?>
    <?php if (can_perm('csdl.statistics')): ?><li class="nav-item"><a class="nav-link <?= $tab==='statistics'?'active':'' ?>" href="?tab=statistics"><i class="bi bi-bar-chart-line"></i> Thống kê GV & HS</a></li><?php endif; ?>
    <?php if (can_perm('csdl.teachers')): ?><li class="nav-item"><a class="nav-link <?= $tab==='teachers'?'active':'' ?>" href="?tab=teachers"><i class="bi bi-people"></i> Giáo viên</a></li><?php endif; ?>
    <?php if (can_perm('csdl.classes')): ?><li class="nav-item"><a class="nav-link <?= $tab==='classes'?'active':'' ?>" href="?tab=classes"><i class="bi bi-building"></i> Lớp / khối</a></li><?php endif; ?>
    <?php if (can_perm('csdl.students')): ?><li class="nav-item"><a class="nav-link <?= $tab==='students'?'active':'' ?>" href="?tab=students"><i class="bi bi-mortarboard"></i> Học sinh</a></li><?php endif; ?>
    <?php if (can_perm('csdl.year')): ?><li class="nav-item"><a class="nav-link <?= $tab==='years'?'active':'' ?>" href="?tab=years"><i class="bi bi-calendar3"></i> Năm học</a></li><?php endif; ?>
  </ul>

<?php if ($tab === 'overview'): ?>
  <?php include __DIR__ . '/includes/csdl_tab_overview.php'; ?>

<?php elseif ($tab === 'statistics'): ?>
  <?php include __DIR__ . '/includes/csdl_tab_statistics.php'; ?>

<?php elseif ($tab === 'teachers'): ?>
  <?php
    $editing = null;
    if ($edit_id) {
      foreach ($teachers as $t) if (($t['id'] ?? '') === $edit_id) { $editing = $t; break; }
    }
    $teacherPrevId='';$teacherNextId='';$teacherPosition=0;
    foreach($teachers as$teacherIndex=>$teacherRow)if((string)($teacherRow['id']??'')===(string)$edit_id){$teacherPosition=$teacherIndex+1;if($teacherIndex>0)$teacherPrevId=(string)($teachers[$teacherIndex-1]['id']??'');if($teacherIndex+1<count($teachers))$teacherNextId=(string)($teachers[$teacherIndex+1]['id']??'');break;}
    $teacherViewUrl=fn(string$id):string=>'?'.http_build_query(['tab'=>'teachers','edit'=>$id]);
    $kn_text = kn_text_from($editing);
    $io_entity = 'teachers';
    include __DIR__ . '/includes/csdl_io_panel.php';
    $bulk_entity = 'teachers';
    include __DIR__ . '/includes/csdl_bulk_bar.php';
  ?>
  <div class="d-flex justify-content-between align-items-center mb-2 gap-2 flex-wrap">
    <h5 class="mb-0">Bảng giáo viên (<?= count($teachers) ?>)</h5>
    <div class="d-flex gap-2">
      <a class="btn btn-success btn-sm" href="<?= BASE_URL ?>csdl_staff_cards.php"><i class="bi bi-person-badge"></i> Tạo & in thẻ CBGV</a>
      <?php if ($canCsdlEdit): ?><button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTeacher" onclick="resetTeacherForm()">
        <i class="bi bi-plus-lg"></i> Thêm giáo viên
      </button><?php endif; ?>
    </div>
  </div>
  <div class="card card-soft"><div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-full table-sm align-middle mb-0">
        <thead>
          <tr>
            <th style="width:2rem"></th>
            <th>STT</th><th>Mã</th><th>Họ tên</th><th>CCCD</th><th>GT</th><th>Ngày sinh</th>
            <th>SĐT</th><th>Chuyên môn</th><th>Tổ</th><th>Kiêm nhiệm</th><th>TT</th><th></th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$teachers): ?>
          <tr><td colspan="13" class="text-muted text-center py-4">Chưa có — nhập CSV hoặc thêm mới.</td></tr>
        <?php else: foreach ($teachers as $i => $t):
          $kn = csdl_format_kiem_nhiem($t['kiem_nhiem'] ?? []);
          $to = $t['to_chuyen_mon'] ?? $t['pccm_group'] ?? '';
        ?>
          <tr class="<?= empty($t['active'])?'table-secondary':'' ?>">
            <td><?php if ($canCsdlExport || $canCsdlDelete): ?><input type="checkbox" class="form-check-input row-chk row-chk-teachers" value="<?= e($t['id']) ?>"><?php endif; ?></td>
            <td><?= $i+1 ?></td>
            <td class="small"><?= e($t['code'] ?? '') ?></td>
            <td><strong><?php if($canTeacherView):?><a class="text-decoration-none" href="<?=$teacherViewUrl((string)$t['id'])?>" title="<?=$canCsdlEdit?'Xem, sửa hồ sơ và ảnh thẻ':'Xem hồ sơ giáo viên'?>"><?=e($t['name']??'')?></a><?php else:?><?=e($t['name']??'')?><?php endif;?></strong></td>
            <td class="small"><?= e($t['cccd'] ?? '') ?></td>
            <td><?= e($t['gender'] ?? '') ?></td>
            <td class="small"><?= e(csdl_io_fmt_date(csdl_io_parse_date($t['dob'] ?? ''))) ?></td>
            <td class="small"><?= e($t['phone'] ?? '') ?></td>
            <td class="small"><?= e($t['specialty'] ?? '') ?></td>
            <td class="small"><?= e($to) ?></td>
            <td class="small"><?php if ($kn): foreach (explode('; ', $kn) as $p): if($p==='')continue; ?><span class="badge badge-kn"><?= e($p) ?></span><?php endforeach; else: ?>—<?php endif; ?></td>
            <td><?= !empty($t['active']) ? '<span class="badge bg-success">Có</span>' : '<span class="badge bg-secondary">Nghỉ</span>' ?></td>
            <td class="text-nowrap">
              <?php if ($canCsdlEdit): ?><a class="btn btn-sm btn-outline-primary" href="?tab=teachers&edit=<?= urlencode($t['id']) ?>" title="Sửa"><i class="bi bi-pencil"></i></a><?php endif; ?>
              <?php if ($canCsdlDelete): ?><form method="post" class="d-inline" onsubmit="return confirm('Xóa giáo viên này?')">
                <input type="hidden" name="action" value="teacher_delete">
                <input type="hidden" name="id" value="<?= e($t['id']) ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button>
              </form><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div></div>
  <?php if ($canCsdlEdit || ($canTeacherView && $editing)) {$teacherReadOnly=!$canCsdlEdit;include __DIR__ . '/includes/csdl_modal_teacher.php';} ?>

<?php elseif ($tab === 'classes'): ?>
  <?php
    $editing = null;
    if ($edit_id) { foreach ($classes as $c) if (($c['id'] ?? '') === $edit_id) { $editing = $c; break; } }
    $classQuery = trim((string)($_GET['q'] ?? ''));
    $classGrade = trim((string)($_GET['grade'] ?? ''));
    if ($classQuery !== '') {
        $classNeedle = csdl_text_sort_key($classQuery);
        $classes = array_values(array_filter($classes, fn($row) => strpos(csdl_text_sort_key(implode(' ', [
            $row['name'] ?? '', $row['grade'] ?? '', $row['level'] ?? '', $row['room'] ?? '',
        ])), $classNeedle) !== false));
    }
    if ($classGrade !== '') {
        $classes = array_values(array_filter($classes, fn($row) => (string)($row['grade'] ?? '') === $classGrade));
    }
    csdl_sort_classes($classes);
    $io_entity = 'classes';
    include __DIR__ . '/includes/csdl_io_panel.php';
    $bulk_entity = 'classes';
    include __DIR__ . '/includes/csdl_bulk_bar.php';
  ?>
  <div class="d-flex justify-content-between align-items-center mb-2">
    <h5 class="mb-0">Bảng lớp (<?= count($classes) ?>)</h5>
    <?php if ($canCsdlEdit): ?><button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalClass" onclick="document.getElementById('c_id').value='';document.getElementById('modalClassTitle').textContent='Thêm lớp'">
      <i class="bi bi-plus-lg"></i> Thêm lớp
    </button><?php endif; ?>
  </div>
  <form method="get" class="card card-soft mb-3"><div class="card-body py-2"><div class="row g-2 align-items-end">
    <input type="hidden" name="tab" value="classes">
    <div class="col-md-6"><label class="form-label small mb-0">Tìm lớp</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($classQuery) ?>" placeholder="Tên lớp, cấp, phòng…"></div>
    <div class="col-md-3"><label class="form-label small mb-0">Khối</label><select name="grade" class="form-select form-select-sm"><option value="">Tất cả khối</option><?php foreach (range(6,12) as $grade): ?><option value="<?= $grade ?>" <?= $classGrade===(string)$grade?'selected':'' ?>>Khối <?= $grade ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-primary flex-fill"><i class="bi bi-filter"></i> Lọc</button><a class="btn btn-sm btn-outline-secondary" href="?tab=classes">Đặt lại</a></div>
  </div></div></form>
  <div class="card card-soft"><div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-full table-sm align-middle mb-0">
        <thead><tr><th></th><th>STT</th><th>Lớp</th><th>Khối</th><th>Cấp</th><th>GVCN</th><th>Phòng</th><th>Định mức</th><th>TT</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($classes as $i => $c): ?>
          <tr class="<?= empty($c['active'])?'table-secondary':'' ?>">
            <td><?php if ($canCsdlExport || $canCsdlDelete): ?><input type="checkbox" class="form-check-input row-chk row-chk-classes" value="<?= e($c['id']) ?>"><?php endif; ?></td>
            <td><?= $i+1 ?></td>
            <td><strong><?= e($c['name'] ?? '') ?></strong></td>
            <td><?= e((string)($c['grade'] ?? '')) ?></td>
            <td><span class="badge <?= ($c['level']??'')==='THPT'?'bg-primary':'bg-success' ?>"><?= e($c['level'] ?? '') ?></span></td>
            <td class="small"><?= e(teacher_name_by_id($c['homeroom_teacher_id'] ?? '', $teachers)) ?></td>
            <td><?= e($c['room'] ?? '') ?></td>
            <td><?= e((string)($c['capacity'] ?? '')) ?></td>
            <td><?= !empty($c['active']) ? '<span class="badge bg-success">Có</span>' : '<span class="badge bg-secondary">Ẩn</span>' ?></td>
            <td class="text-nowrap">
              <?php if ($canCsdlEdit): ?><a class="btn btn-sm btn-outline-primary" href="?tab=classes&edit=<?= urlencode($c['id']) ?>"><i class="bi bi-pencil"></i></a><?php endif; ?>
              <?php if ($canCsdlDelete): ?><form method="post" class="d-inline" onsubmit="return confirm('Xóa lớp?')">
                <input type="hidden" name="action" value="class_delete">
                <input type="hidden" name="id" value="<?= e($c['id']) ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button>
              </form><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div></div>
  <?php if ($canCsdlEdit) include __DIR__ . '/includes/csdl_modal_class.php'; ?>

<?php elseif ($tab === 'students'): ?>
  <?php
    $editing = null;
    if ($canStudentView && $edit_id) { foreach ($students as $s) if (($s['id'] ?? '') === $edit_id) { $editing = $s; break; } }
    $studentQuery = trim((string)($_GET['q'] ?? ''));
    $studentClass = trim((string)($_GET['class'] ?? ''));
    $studentStatus = trim((string)($_GET['status'] ?? ''));
    $studentClassMap = [];
    foreach ($classes as $classRow) $studentClassMap[(string)($classRow['id'] ?? '')] = (string)($classRow['name'] ?? '');
    if ($studentQuery !== '') {
        $studentNeedle = csdl_text_sort_key($studentQuery);
        $students = array_values(array_filter($students, function($row) use ($studentNeedle, $studentClassMap) {
            $text = implode(' ', [$row['name'] ?? '', $row['code'] ?? '', $row['cccd'] ?? '', $row['phone'] ?? '',
                $row['parent_name'] ?? '', $studentClassMap[(string)($row['class_id'] ?? '')] ?? '']);
            return strpos(csdl_text_sort_key($text), $studentNeedle) !== false;
        }));
    }
    if ($studentClass !== '') $students = array_values(array_filter($students, fn($row) => (string)($row['class_id'] ?? '') === $studentClass));
    if ($studentStatus === 'active') $students = array_values(array_filter($students, fn($row) => !empty($row['active'])));
    elseif ($studentStatus === 'inactive') $students = array_values(array_filter($students, fn($row) => empty($row['active'])));
    elseif ($studentStatus === 'boarder') $students = array_values(array_filter($students, fn($row) => !empty($row['boarder'])));
    csdl_sort_students($students, $studentClassMap);
    $studentPrevId='';$studentNextId='';$studentPosition=0;
    foreach($students as$studentIndex=>$studentRow)if((string)($studentRow['id']??'')===(string)$edit_id){$studentPosition=$studentIndex+1;if($studentIndex>0)$studentPrevId=(string)($students[$studentIndex-1]['id']??'');if($studentIndex+1<count($students))$studentNextId=(string)($students[$studentIndex+1]['id']??'');break;}
    $studentNavParams=['tab'=>'students'];if($studentQuery!=='')$studentNavParams['q']=$studentQuery;if($studentClass!=='')$studentNavParams['class']=$studentClass;if($studentStatus!=='')$studentNavParams['status']=$studentStatus;
    $studentViewUrl=function(string$id)use($studentNavParams):string{return'?'.http_build_query(array_merge($studentNavParams,['edit'=>$id]));};
    $io_entity = 'students';
    include __DIR__ . '/includes/csdl_io_panel.php';
    $bulk_entity = 'students';
    include __DIR__ . '/includes/csdl_bulk_bar.php';
  ?>
  <div class="d-flex justify-content-between align-items-center mb-2">
    <h5 class="mb-0">Bảng học sinh (<?= count($students) ?>)</h5>
    <?php if ($canCsdlEdit): ?><button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalStudent" onclick="resetStudentForm()">
      <i class="bi bi-plus-lg"></i> Thêm học sinh
    </button><?php endif; ?>
  </div>
  <form method="get" class="card card-soft mb-3"><div class="card-body py-2"><div class="row g-2 align-items-end">
    <input type="hidden" name="tab" value="students">
    <div class="col-lg-4"><label class="form-label small mb-0">Tìm học sinh</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($studentQuery) ?>" placeholder="Tên, mã, CCCD, phụ huynh…"></div>
    <div class="col-lg-3"><label class="form-label small mb-0">Lớp</label><select name="class" class="form-select form-select-sm"><option value="">Tất cả lớp</option><?php foreach ($classes as $classRow): ?><option value="<?= e($classRow['id']??'') ?>" <?= $studentClass===(string)($classRow['id']??'')?'selected':'' ?>><?= e($classRow['name']??'') ?></option><?php endforeach; ?></select></div>
    <div class="col-lg-2"><label class="form-label small mb-0">Trạng thái</label><select name="status" class="form-select form-select-sm"><option value="">Tất cả</option><option value="active" <?= $studentStatus==='active'?'selected':'' ?>>Đang học</option><option value="inactive" <?= $studentStatus==='inactive'?'selected':'' ?>>Đã nghỉ</option><option value="boarder" <?= $studentStatus==='boarder'?'selected':'' ?>>Nội trú</option></select></div>
    <div class="col-lg-3 d-flex gap-2"><button class="btn btn-sm btn-primary flex-fill"><i class="bi bi-filter"></i> Lọc</button><a class="btn btn-sm btn-outline-secondary" href="?tab=students">Đặt lại</a></div>
  </div></div></form>
  <div class="card card-soft"><div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-full table-sm align-middle mb-0">
        <thead>
          <tr>
            <th></th><th>STT</th><th>Mã</th><th>Họ tên</th><th>CCCD</th><th>Lớp</th><th>GT</th><th>Ngày sinh</th>
            <th>SĐT</th><th>PH</th><th>Nội trú</th><th>P.KTX</th><th>TT</th><th></th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$students): ?>
          <tr><td colspan="14" class="text-muted text-center py-4">Chưa có — tải mẫu CSV hoặc thêm mới.</td></tr>
        <?php else: foreach ($students as $i => $s): ?>
          <tr class="<?= empty($s['active'])?'table-secondary':'' ?>">
            <td><?php if ($canCsdlExport || $canCsdlDelete): ?><input type="checkbox" class="form-check-input row-chk row-chk-students" value="<?= e($s['id']) ?>"><?php endif; ?></td>
            <td><?= $i+1 ?></td>
            <td class="small"><?= e($s['code'] ?? '') ?></td>
            <td><strong><?php if($canStudentView):?><a class="text-decoration-none" href="<?=$studentViewUrl((string)$s['id'])?>" title="<?=$canStudentRecordEdit?'Xem, sửa hồ sơ và ảnh học sinh':'Xem hồ sơ học sinh'?>"><?=e($s['name']??'')?></a><?php else:?><?=e($s['name']??'')?><?php endif;?></strong></td>
            <td class="small"><?= e($s['cccd'] ?? '') ?></td>
            <td><?= e(class_name_by_id($s['class_id'] ?? '', $classes)) ?></td>
            <td><?= e($s['gender'] ?? '') ?></td>
            <td class="small"><?= e(csdl_io_fmt_date(csdl_io_parse_date($s['dob'] ?? ''))) ?></td>
            <td class="small"><?= e($s['phone'] ?? '') ?></td>
            <td class="small"><?= e($s['parent_name'] ?? '') ?></td>
            <td><?= !empty($s['boarder']) ? '<span class="badge bg-info">Có</span>' : '' ?></td>
            <td class="small"><?= e($s['room_ktx'] ?? '') ?></td>
            <td><?php if(!empty($s['active'])):?><span class="badge bg-success">Học</span><?php if(!empty($s['departure_date'])):?><small class="d-block text-warning-emphasis">đến <?=e(csdl_io_fmt_date($s['departure_date']))?></small><?php endif;?><?php else:?><span class="badge bg-secondary"><?=e($s['departure_type']??'Nghỉ học')?></span><?php if(!empty($s['departure_date'])):?><small class="d-block text-muted">từ <?=e(csdl_io_fmt_date($s['departure_date']))?></small><?php endif;?><?php endif;?></td>
            <td class="text-nowrap">
              <?php if ($canStudentRecordEdit): ?><a class="btn btn-sm btn-outline-primary" href="?tab=students&edit=<?= urlencode($s['id']) ?>" title="Sửa thông tin và ảnh học sinh"><i class="bi bi-pencil"></i></a><?php endif; ?>
              <?php if ($canCsdlDelete && !empty($s['active'])): ?><button type="button" class="btn btn-sm btn-outline-warning student-departure-btn" data-bs-toggle="modal" data-bs-target="#modalStudentDeparture" data-id="<?=e($s['id'])?>" data-name="<?=e($s['name']??'')?>"><i class="bi bi-person-dash"></i></button><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div></div>
  <?php if ($canCsdlDelete): ?>
  <div class="modal fade" id="modalStudentDeparture" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="post">
    <input type="hidden" name="action" value="student_deactivate"><input type="hidden" name="id" id="departureStudentId">
    <div class="modal-header"><h5 class="modal-title">Nghỉ học / chuyển trường</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><div class="alert alert-info py-2">Hồ sơ học sinh và toàn bộ dữ liệu điểm danh, báo ăn, y tế trước đây vẫn được giữ.</div>
      <div class="mb-3"><label class="form-label">Học sinh</label><input id="departureStudentName" class="form-control" readonly></div>
      <div class="row g-3"><div class="col-sm-6"><label class="form-label">Ngày hiệu lực *</label><input type="date" name="departure_date" class="form-control" value="<?=date('Y-m-d')?>" required></div>
      <div class="col-sm-6"><label class="form-label">Hình thức *</label><select name="departure_type" class="form-select" required><option>Chuyển trường</option><option>Nghỉ học</option><option>Thôi học</option><option>Hoàn thành chương trình</option><option>Khác</option></select></div></div>
      <div class="mt-3"><label class="form-label">Lý do/Ghi chú</label><textarea name="departure_reason" class="form-control" rows="3"></textarea></div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><button class="btn btn-warning" type="submit"><i class="bi bi-person-dash"></i> Xác nhận</button></div>
  </form></div></div></div>
  <?php endif; ?>
    <?php if ($canStudentRecordEdit || ($canStudentView && $editing)) {$studentReadOnly=!$canStudentRecordEdit;include __DIR__ . '/includes/csdl_modal_student.php';} ?>

<?php elseif ($tab === 'years'): ?>
  <?php include __DIR__ . '/includes/csdl_tab_years.php'; ?>

<?php endif; ?>

</div>
<script>window.CSDL_BASE = <?= json_encode(BASE_URL) ?>;</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>assets/csdl-bulk.js"></script>
<script>
function resetTeacherForm(){
  var f=document.querySelector('#modalTeacher form');
  if(!f)return;
  f.reset();
  var id=document.getElementById('t_id'); if(id) id.value='';
  var t=document.getElementById('modalTeacherTitle'); if(t) t.textContent='Thêm giáo viên';
  var a=document.getElementById('tact'); if(a) a.checked=true;
  var photo=document.getElementById('teacherPhotoPreview');if(photo){photo.removeAttribute('src');photo.style.display='none';}
  var photoInput=document.getElementById('teacherPhotoInput');if(photoInput)photoInput.value='';
  var sigPreview=document.getElementById('teacherSignaturePreview');if(sigPreview)sigPreview.remove();
  document.querySelectorAll('[name=remove_teacher_signature]').forEach(function(el){el.checked=false;el.closest('label').remove()});
  var sigInput=document.querySelector('[name=teacher_signature]');if(sigInput)sigInput.value='';
  var legacySelect=document.querySelector('[name=legacy_signature_key]');if(legacySelect){legacySelect.value='';legacySelect.disabled=true;}
  var legacyPreview=document.getElementById('teacherLegacySignaturePreview');if(legacyPreview)legacyPreview.hidden=true;
}
document.querySelectorAll('.student-departure-btn').forEach(function(button){
  button.addEventListener('click',function(){
    var id=document.getElementById('departureStudentId'),name=document.getElementById('departureStudentName');
    if(id)id.value=button.dataset.id||'';
    if(name)name.value=button.dataset.name||'';
  });
});
function resetStudentForm(){
  var f=document.querySelector('#modalStudent form');
  if(!f)return;
  f.reset();
  var id=document.getElementById('s_id'); if(id) id.value='';
  var t=document.getElementById('modalStudentTitle'); if(t) t.textContent='Thêm học sinh';
  var a=document.getElementById('sact'); if(a) a.checked=true;
  var photo=document.getElementById('studentPhotoPreview');if(photo){photo.removeAttribute('src');photo.style.visibility='hidden';}
}
<?php if ($tab === 'students' && !empty($editing)): ?>
function openStudentEditModal(){
  var modalElement=document.getElementById('modalStudent');
  if(!modalElement||!window.bootstrap||!bootstrap.Modal)return false;
  bootstrap.Modal.getOrCreateInstance(modalElement).show();
  return true;
}
function openStudentEditModalWhenReady(){
  if(openStudentEditModal())return;
  window.setTimeout(openStudentEditModal,0);
}
if(document.readyState==='loading'){
  document.addEventListener('DOMContentLoaded',openStudentEditModalWhenReady,{once:true});
}else{
  openStudentEditModalWhenReady();
}
<?php endif; ?>
</script>
</body>
</html>
