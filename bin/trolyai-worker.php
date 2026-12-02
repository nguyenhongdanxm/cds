<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('CDS_SKIP_DRIVE_ACTION_REGISTRATION', true);
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/trolyai_workspace_store.php';
require_once __DIR__.'/../includes/audit.php';

$directory = DATA_PATH.'/trolyai_workspace';
if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
    fwrite(STDERR, "Không tạo được thư mục TrolyAI.\n");
    exit(1);
}
$workerLock = fopen($directory.'/worker.lock', 'c');
if (!$workerLock) {
    exit(1);
}
try {
    if (!flock($workerLock, LOCK_EX | LOCK_NB)) {
        exit;
    }
    if (!touch($directory.'/worker.ready')) {
        throw new RuntimeException('Không ghi được trạng thái worker.');
    }
    $queue = [];
    foreach (get_users() as $account) {
        try {
            if (!is_file(cds_tw_workspace_path($account))) {
                continue;
            }
            $state = cds_tw_run($account, 'list', []);
            foreach (array_reverse($state['jobs']) as $job) {
                if ($job['status'] === 'queued') {
                    $queue[] = [$account, $job];
                } elseif ($job['status'] === 'running') {
                    // There is a single worker lock, so a prior running record was interrupted.
                    // Keep it visible without making another billable API request.
                    cds_tw_run($account, 'job.finish', [
                        'id' => $job['id'], 'status' => 'error',
                        'answer' => 'Lượt chạy trước bị gián đoạn. Hãy kiểm tra trước khi gửi lại.',
                    ]);
                }
            }
        } catch (Throwable $error) {
            error_log('[CDS TrolyAI worker scan] '.$error->getMessage());
        }
    }

    usort($queue, static fn($first, $second) => strcmp($first[1]['created_at'], $second[1]['created_at']));
    foreach (array_slice($queue, 0, 3) as [$owner, $job]) {
        try {
            cds_tw_run($owner, 'job.claim', ['id' => $job['id']]);
        } catch (InvalidArgumentException) {
            // The user cancelled or removed it while the queue was being loaded.
            continue;
        } catch (Throwable $error) {
            error_log('[CDS TrolyAI worker claim] '.$error->getMessage());
            continue;
        }
        $account = !empty($owner['id']) ? find_user_by_id($owner['id']) : find_user($owner['username'] ?? '');
        try {
            $outcome = cds_tw_job_execute($job, $account,
                static fn($permission, $user) => level_rank(permission_access($permission, $user)) >= level_rank('view'),
                'cds_ai_call');
        } catch (Throwable $error) {
            error_log('[CDS TrolyAI worker run] '.$error->getMessage());
            $outcome = ['status' => 'error', 'answer' => 'Máy chủ không xử lý được lượt chạy này.'];
        }
        try {
            cds_tw_run($owner, 'job.finish', $outcome + ['id' => $job['id']]);
        } catch (InvalidArgumentException) {
            cds_tw_run($owner, 'job.finish', [
                'id' => $job['id'], 'status' => 'error', 'answer' => 'Kho cá nhân không còn đủ dung lượng để lưu kết quả.',
            ]);
            $outcome['status'] = 'error';
        }
        cds_audit_log('ai_background_'.$outcome['status'], 'trolyai', [
            'assistant' => $job['assistant'], 'task' => $job['task'],
        ], $account ?? $owner);
    }
} finally {
    fclose($workerLock);
}
