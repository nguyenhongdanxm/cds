<?php

require_once __DIR__.'/ai_service.php';
require_once __DIR__.'/ai_document_templates.php';

function cds_tw_worker_ready(): bool
{
    $path = DATA_PATH.'/trolyai_workspace/worker.ready';
    clearstatcache(true, $path);
    $time = is_file($path) ? filemtime($path) : false;
    return $time !== false && $time >= time() - 600;
}

/** Only drafting and question tasks from the existing CDS assistant catalog. */
function cds_tw_job_request(array $request): array
{
    $assistant = cds_tw_text($request['assistant'] ?? '', 40, 'Trợ lý');
    $task = cds_tw_text($request['task'] ?? '', 40, 'Nhiệm vụ');
    $catalog = cds_ai_assistants();
    if (!in_array($assistant, ['vanban', 'phaply', 'dayhoc'], true)
        || !isset($catalog[$assistant]['tasks'][$task])) {
        throw new InvalidArgumentException('Trợ lý hoặc nhiệm vụ chưa hỗ trợ chạy nền.');
    }
    $prompt = cds_tw_text($request['input'] ?? '', 12000, 'Yêu cầu');
    $reference = cds_tw_text($request['reference'] ?? '', 18000, 'Nội dung tham chiếu');
    $template = $assistant === 'vanban' ? cds_tw_text($request['template_id'] ?? '', 160, 'Mẫu') : '';
    $provider = cds_tw_text($request['provider'] ?? '', 40, 'Nhà cung cấp');
    if ($prompt === '' || ($provider !== '' && !isset(cds_ai_provider_catalog()[$provider]))) {
        throw new InvalidArgumentException('Kiểm tra yêu cầu và nhà cung cấp AI.');
    }
    if (mb_strlen($prompt.$reference, 'UTF-8') > (int)cds_ai_settings()['max_input_chars']) {
        throw new InvalidArgumentException('Nội dung vượt giới hạn của trợ lý AI.');
    }
    return [
        'assistant' => $assistant, 'task' => $task, 'prompt' => $prompt,
        'reference' => $reference, 'template_id' => $template, 'provider' => $provider,
    ];
}

function cds_tw_job_change(array $jobs, string $action, array $request): array
{
    $time = gmdate('c');
    if ($action === 'job.create') {
        if (count($jobs) >= 20) {
            throw new InvalidArgumentException('Đã lưu 20 lượt chạy nền. Hãy xóa kết quả cũ.');
        }
        if (count(array_filter($jobs, static fn($job) => in_array($job['status'], ['queued', 'running'], true))) >= 4) {
            throw new InvalidArgumentException('Mỗi tài khoản được giữ tối đa 4 lượt chạy nền đang chờ hoặc đang chạy.');
        }
        $job = cds_tw_job_request($request);
        array_unshift($jobs, $job + [
            'id' => bin2hex(random_bytes(12)), 'status' => 'queued', 'created_at' => $time, 'updated_at' => $time,
        ]);
        return $jobs;
    }

    $id = cds_tw_text($request['id'] ?? '', 80, 'Mã lượt chạy');
    foreach ($jobs as $i => &$job) {
        if (($job['id'] ?? null) !== $id) {
            continue;
        }
        $before = $job['status'];
        if ($action === 'job.delete' && !in_array($before, ['queued', 'running'], true)) {
            array_splice($jobs, $i, 1);
            return $jobs;
        }
        $after = match ($action) {
            'job.cancel' => $before === 'queued' ? 'cancelled' : '',
            'job.claim' => $before === 'queued' ? 'running' : '',
            'job.finish' => $before === 'running' ? ($request['status'] ?? '') : '',
            default => '',
        };
        if (!in_array($after, ['cancelled', 'running', 'done', 'error'], true)
            || ($action === 'job.finish' && !in_array($after, ['done', 'error'], true))) {
            throw new InvalidArgumentException('Lượt chạy vừa đổi trạng thái. Hãy tải lại danh sách.');
        }
        if ($action === 'job.finish') {
            $answer = cds_tw_text($request['answer'] ?? '', 24000, 'Kết quả');
            if ($answer === '') {
                throw new InvalidArgumentException('Lượt chạy thiếu kết quả.');
            }
            $job['answer'] = $answer;
        }
        $job['status'] = $after;
        $job['updated_at'] = $time;
        return $jobs;
    }
    throw new InvalidArgumentException('Không tìm thấy lượt chạy.');
}

/** Run with the permission of the account as it exists at execution time. */
function cds_tw_job_execute(array $job, ?array $account, callable $hasPermission, callable $call): array
{
    $assistant = $job['assistant'];
    $permission = cds_ai_assistants()[$assistant]['permission'] ?? '';
    if (!$account || empty($account['active']) || ($account['role'] ?? '') === 'viewer'
        || $permission === '' || !$hasPermission($permission, $account)) {
        return ['status' => 'error', 'answer' => 'Tài khoản hoặc quyền trợ lý không còn hiệu lực.'];
    }

    $reference = $job['reference'];
    $templateId = $job['template_id'];
    if ($templateId !== '') {
        $template = cds_ai_template_context($templateId);
        if ($template === '') {
            return ['status' => 'error', 'answer' => 'Không còn mẫu văn bản đã chọn.'];
        }
        $reference .= "\n\n".$template;
    }
    if ($assistant === 'vanban') {
        $reference .= "\n\n".cds_ai_document_profile_context();
    }
    $response = $call($assistant, $job['task'], $job['prompt'], $reference, $job['provider']);
    $answer = trim((string)($response['content'] ?? ''));
    if (empty($response['ok']) || $answer === '') {
        return ['status' => 'error', 'answer' => 'AI không trả được kết quả. Kiểm tra cấu hình mô hình hoặc thử lại.'];
    }
    if (!preg_match('//u', $answer) || mb_strlen($answer, 'UTF-8') > 24000) {
        return ['status' => 'error', 'answer' => 'Kết quả vượt giới hạn lưu. Hãy chia yêu cầu thành các phần ngắn hơn.'];
    }
    return ['status' => 'done', 'answer' => $answer];
}
