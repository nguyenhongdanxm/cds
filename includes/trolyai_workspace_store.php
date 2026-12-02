<?php
/** Personal workspace storage. School source records are accessed by the existing CDS APIs. */

require_once __DIR__.'/trolyai_workspace_jobs.php';

const CDS_TW_MAX_BYTES = 1048576;

function cds_tw_empty(): array
{
    return ['version' => 1, 'tasks' => [], 'notes' => [], 'history' => [], 'skills' => [], 'jobs' => []];
}

function cds_tw_text($value, int $limit, string $label): string
{
    if (!is_string($value) || !preg_match('//u', $value) || str_contains($value, "\0")) {
        throw new InvalidArgumentException($label.' không hợp lệ.');
    }
    $value = trim($value);
    if (mb_strlen($value, 'UTF-8') > $limit) {
        throw new InvalidArgumentException($label.' quá dài.');
    }
    return $value;
}

function cds_tw_date($value): string
{
    $date = cds_tw_text($value, 10, 'Hạn xử lý');
    if ($date !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
        || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]))) {
        throw new InvalidArgumentException('Hạn xử lý không hợp lệ.');
    }
    return $date;
}

function cds_tw_task_fields(array $data): array
{
    $title = cds_tw_text($data['title'] ?? '', 180, 'Tên công việc');
    $status = $data['status'] ?? 'open';
    $priority = $data['priority'] ?? 'normal';
    if ($title === '' || !in_array($status, ['open', 'done'], true)
        || !in_array($priority, ['normal', 'high'], true)) {
        throw new InvalidArgumentException('Kiểm tra tên, trạng thái và ưu tiên của công việc.');
    }
    return [
        'title' => $title,
        'status' => $status,
        'priority' => $priority,
        'due_date' => cds_tw_date($data['due_date'] ?? ''),
        'reference_number' => cds_tw_text($data['reference_number'] ?? '', 90, 'Số văn bản'),
        'details' => cds_tw_text($data['details'] ?? '', 6000, 'Chi tiết công việc'),
    ];
}

function cds_tw_content_fields(array $data, int $limit): array
{
    $title = cds_tw_text($data['title'] ?? '', 180, 'Tiêu đề');
    $content = cds_tw_text($data['content'] ?? '', $limit, 'Nội dung');
    if ($title === '' || $content === '') {
        throw new InvalidArgumentException('Nhập tiêu đề và nội dung.');
    }
    return ['title' => $title, 'content' => $content];
}

function cds_tw_apply(array $state, string $action, array $request): array
{
    $collections = [
        'task' => ['tasks', 150, 'công việc'],
        'note' => ['notes', 100, 'ghi chú'],
        'history' => ['history', 15, 'kết quả đã lưu'],
        'skill' => ['skills', 30, 'kỹ năng'],
    ];
    $state += cds_tw_empty();
    foreach ($collections as [$collection]) {
        $state[$collection] = array_values(array_filter((array)$state[$collection], 'is_array'));
    }
    // New fields are optional in records created before this version of the Workspace.
    foreach ($state['tasks'] as &$task) {
        $task += ['priority' => 'normal', 'due_date' => '', 'reference_number' => '', 'details' => ''];
    }
    unset($task);
    $state['jobs'] = array_values(array_filter((array)$state['jobs'], 'is_array'));
    if ($action === 'list') {
        return $state;
    }

    if (str_starts_with($action, 'job.')) {
        $state['jobs'] = cds_tw_job_change($state['jobs'], $action, $request);
        return $state;
    }
    if ($action === 'task.import') {
        $rows = $request['rows'] ?? null;
        if (!is_array($rows) || count($rows) > 100) {
            throw new InvalidArgumentException('Danh sách nhập không hợp lệ.');
        }
        // Skip duplicate records on retries, using the original document number when available.
        $key = static function (array $row): string {
            $number = trim((string)($row['reference_number'] ?? ''));
            $value = $number !== '' ? 'number:'.$number : 'task:'.($row['title'] ?? '').'|'.($row['due_date'] ?? '');
            return mb_strtolower($value, 'UTF-8');
        };
        $seen = array_fill_keys(array_map($key, $state['tasks']), true);
        foreach ($rows as $row) {
            $fields = cds_tw_task_fields($row);
            $identity = $key($fields);
            if (!isset($seen[$identity])) {
                if (count($state['tasks']) >= $collections['task'][1]) {
                    throw new InvalidArgumentException('Sau khi nhập sẽ vượt giới hạn 150 công việc.');
                }
                $now = gmdate('c');
                array_unshift($state['tasks'], $fields + [
                    'id' => bin2hex(random_bytes(12)), 'created_at' => $now, 'updated_at' => $now,
                ]);
                $seen[$identity] = true;
            }
        }
        return $state;
    }

    [$type, $operation] = array_pad(explode('.', $action, 2), 2, '');
    if (!isset($collections[$type]) || !in_array($operation, ['create', 'update', 'delete'], true)
        || ($type === 'history' && $operation === 'update')) {
        throw new InvalidArgumentException('Tác vụ không được hỗ trợ.');
    }
    [$collection, $capacity, $label] = $collections[$type];
    $rows = &$state[$collection];
    $now = gmdate('c');
    if ($operation === 'create') {
        $record = ['id' => bin2hex(random_bytes(12)), 'created_at' => $now];
        if ($type !== 'history' && count($rows) >= $capacity) {
            throw new InvalidArgumentException('Đã đạt giới hạn '.$capacity.' '.$label.'.');
        }
    } else {
        $id = cds_tw_text($request['id'] ?? '', 80, 'Mã mục');
        $index = null;
        foreach ($rows as $position => $row) {
            if ($id !== '' && ($row['id'] ?? null) === $id) {
                $index = $position;
                break;
            }
        }
        if ($index === null) {
            throw new InvalidArgumentException('Không tìm thấy '.$label.'.');
        }
        if ($operation === 'delete') {
            array_splice($rows, $index, 1);
            return $state;
        }
        $record = $rows[$index];
    }

    $fields = $request + $record;
    switch ($type) {
        case 'task':
            $record = array_replace($record, cds_tw_task_fields($fields));
            break;
        case 'note':
        case 'skill':
            $record = array_replace($record, cds_tw_content_fields($fields, $type === 'note' ? 12000 : 6000));
            break;
        case 'history':
            $prompt = cds_tw_text($request['prompt'] ?? '', 12000, 'Yêu cầu');
            $answer = cds_tw_text($request['answer'] ?? '', 24000, 'Kết quả');
            if ($answer === '') {
                throw new InvalidArgumentException('Thiếu kết quả hội thoại.');
            }
            $record += [
                'prompt' => $prompt,
                'answer' => $answer,
                'assistant' => cds_tw_text($request['assistant'] ?? '', 40, 'Trợ lý'),
                'task' => cds_tw_text($request['task'] ?? '', 40, 'Tác vụ'),
                'template_id' => cds_tw_text($request['template_id'] ?? '', 160, 'Mẫu'),
            ];
            break;
    }
    $record['updated_at'] = $now;
    if ($operation === 'create') {
        array_unshift($rows, $record);
        $rows = array_slice($rows, 0, $capacity);
    } else {
        $rows[$index] = $record;
    }
    return $state;
}

function cds_tw_run(array $user, string $action, array $request): array
{
    $path = cds_tw_workspace_path($user);
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Không tạo được kho riêng.');
    }
    $lock = @fopen($path.'.lock', 'c');
    if (!$lock) {
        throw new RuntimeException('Không mở được khóa dữ liệu.');
    }

    $tmp = null;
    try {
        if (!flock($lock, $action === 'list' ? LOCK_SH : LOCK_EX)) {
            throw new RuntimeException('Không khóa được kho dữ liệu.');
        }
        clearstatcache(true, $path);
        $raw = is_file($path) ? file_get_contents($path, false, null, 0, CDS_TW_MAX_BYTES + 1) : '';
        if ($raw === false || strlen($raw) > CDS_TW_MAX_BYTES) {
            throw new RuntimeException('Không đọc được kho dữ liệu.');
        }
        $state = $raw === '' ? cds_tw_empty() : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($state)) {
            throw new RuntimeException('Kho dữ liệu không hợp lệ.');
        }
        $state = cds_tw_apply($state, $action, $request);
        if ($action !== 'list') {
            $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (strlen($json) > CDS_TW_MAX_BYTES) {
                throw new InvalidArgumentException('Kho dữ liệu đầy. Hãy xóa mục cũ trước khi lưu.');
            }
            $tmp = tempnam($dir, '.tw-');
            if ($tmp === false || !chmod($tmp, 0600) || file_put_contents($tmp, $json) !== strlen($json)
                || !rename($tmp, $path)) {
                throw new RuntimeException('Không ghi được kho dữ liệu.');
            }
            $tmp = null;
        }
        return $state;
    } finally {
        if (is_string($tmp)) {
            @unlink($tmp);
        }
        fclose($lock);
    }
}

function cds_tw_workspace_path(array $user): string
{
    $identity = trim((string)($user['id'] ?? ''));
    if ($identity === '') {
        $identity = trim((string)($user['username'] ?? ''));
    }
    if ($identity === '' || !defined('DATA_PATH')) {
        throw new RuntimeException('Không xác định được kho của tài khoản CDS.');
    }
    return DATA_PATH.'/trolyai_workspace/'.hash('sha256', 'cds-trolyai-v1:'.$identity).'.json';
}
