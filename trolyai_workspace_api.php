<?php
declare(strict_types=1);

define('CDS_SKIP_DRIVE_ACTION_REGISTRATION', true);
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/ai_service.php';
require_once __DIR__.'/includes/trolyai_workspace_store.php';
require_once __DIR__.'/includes/trolyai_workspace_skill.php';
require_once __DIR__.'/includes/trolyai_workspace_csv.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function cds_tw_respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$user = current_user();
if (!$user) {
    cds_tw_respond(401, ['ok' => false, 'message' => 'Vui lòng đăng nhập lại CDS.']);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    cds_tw_respond(405, ['ok' => false, 'message' => 'Chỉ hỗ trợ POST.']);
}
$isUpload = str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > ($isUpload ? 1100000 : 256000)) {
    cds_tw_respond(413, ['ok' => false, 'message' => 'Dữ liệu gửi lên quá lớn.']);
}
$request = $isUpload ? $_POST : json_decode((string)file_get_contents('php://input', false, null, 0, 256001), true);
if (!is_array($request)) {
    cds_tw_respond(400, ['ok' => false, 'message' => 'Dữ liệu yêu cầu không hợp lệ.']);
}
$csrf = (string)($_SESSION['trolyai_workspace_csrf'] ?? '');
if ($csrf === '' || !is_string($request['csrf'] ?? null) || !hash_equals($csrf, $request['csrf'])) {
    cds_tw_respond(403, ['ok' => false, 'message' => 'Phiên làm việc không hợp lệ.']);
}
$allowed = false;
foreach (cds_ai_assistants() as $assistant) {
    if (can_perm($assistant['permission'])) {
        $allowed = true;
        break;
    }
}
if (!$allowed || !can_module('trolyai', 'view')) {
    cds_tw_respond(403, ['ok' => false, 'message' => 'Chưa được cấp quyền sử dụng TrolyAI.']);
}
session_write_close();
try {
    $action = is_string($request['action'] ?? null) ? $request['action'] : '';
    if ($action === 'data.preview' && !$isUpload) {
        if (!can_perm('ai.dulieu')) {
            cds_tw_respond(403, ['ok' => false, 'message' => 'Chưa được cấp quyền phân tích dữ liệu CDS.']);
        }
        foreach (['data_from', 'data_to', 'data_source', 'data_class'] as $filter) {
            if (isset($request[$filter]) && !is_string($request[$filter])) {
                throw new InvalidArgumentException('Bộ lọc dữ liệu không hợp lệ.');
            }
        }
        require_once __DIR__.'/includes/ai_school_data.php';
        try {
            $snapshot = cds_ai_school_context($request);
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (Throwable $e) {
            error_log('[CDS TrolyAI data preview] '.$e->getMessage());
            cds_tw_respond(503, ['ok' => false, 'message' => 'Chưa đọc được nguồn dữ liệu CDS theo bộ lọc này.']);
        }
        cds_tw_respond(200, ['ok' => true, 'data' => [
            'retrieved_at' => $snapshot['retrieved_at'],
            'datasets' => $snapshot['datasets'],
        ]]);
    }
    if (str_starts_with($action, 'job.')) {
        if (!in_array($action, ['job.create', 'job.cancel', 'job.delete'], true)) {
            throw new InvalidArgumentException('Tác vụ chạy nền không hợp lệ.');
        }
        if ($action === 'job.create') {
            $job = cds_tw_job_request($request);
            if (!can_perm(cds_ai_assistants()[$job['assistant']]['permission']) || ($user['role'] ?? '') === 'viewer') {
                cds_tw_respond(403, ['ok' => false, 'message' => 'Chưa được cấp quyền cho trợ lý đã chọn.']);
            }
            if (!cds_tw_worker_ready() || empty(cds_ai_settings()['enabled'])) {
                cds_tw_respond(503, ['ok' => false, 'message' => 'Dịch vụ chạy nền hoặc hệ thống AI chưa sẵn sàng.']);
            }
        }
    }
    if ($action === 'document.publish' && !$isUpload) {
        if (($user['role'] ?? '') !== 'admin' || !can_perm('ai.vanban')) {
            cds_tw_respond(403, ['ok' => false, 'message' => 'Chỉ quản trị viên được gửi tài liệu vào Drive dùng chung.']);
        }
        require_once __DIR__.'/includes/drive_google_doc.php';
        $content = cds_tw_text($request['content'] ?? '', 24000, 'Nội dung tài liệu');
        $title = cds_tw_text($request['title'] ?? '', 120, 'Tên tài liệu');
        if ($content === '' || $title === '' || cds_drive_clean_filename_part($title) === '') {
            throw new InvalidArgumentException('Nhập tên và nội dung tài liệu.');
        }
        $html = '<!doctype html><html><meta charset="utf-8"><body><p style="font-family:Times New Roman;font-size:13pt">'
            .nl2br(htmlspecialchars($content, ENT_QUOTES, 'UTF-8')).'</p></body></html>';
        $uploaded = cds_drive_upload_google_doc($html, $title, 'documents', ['source_action' => 'trolyai']);
        if (empty($uploaded['ok'])) {
            cds_tw_respond(502, ['ok' => false, 'message' => 'Không xác nhận được tài liệu trên Drive. Hãy kiểm tra thư mục và cấu hình kết nối trước khi thử lại.']);
        }
        cds_tw_respond(200, ['ok' => true, 'data' => ['document_url' => $uploaded['webViewLink']]]);
    }
    if ($isUpload) {
        if ($action === 'skill.import') {
            $request = cds_tw_read_skill($_FILES['skill'] ?? []);
            $action = 'skill.create';
        } elseif ($action === 'task.import') {
            $request = ['rows' => cds_tw_read_task_csv($_FILES['csv'] ?? [])];
        } else {
            throw new InvalidArgumentException('Tác vụ nhập tệp không hợp lệ.');
        }
    } elseif ($action === 'task.import') {
        throw new InvalidArgumentException('Tác vụ này cần tệp CSV.');
    }
    cds_tw_respond(200, ['ok' => true, 'data' => cds_tw_run($user, $action, $request)]);
} catch (InvalidArgumentException $e) {
    cds_tw_respond(400, ['ok' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[CDS TrolyAI workspace] '.$e->getMessage());
    cds_tw_respond(500, ['ok' => false, 'message' => 'Không truy cập được dữ liệu riêng. Vui lòng liên hệ quản trị.']);
}
