<?php

/** Import the Workspace CSV schema, as exported by Vietnamese Excel as UTF-8. */
function cds_tw_read_task_csv(array $file): array
{
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
        || !is_string($file['name'] ?? null) || !str_ends_with(strtolower($file['name']), '.csv')
        || !is_int($file['size'] ?? null) || $file['size'] < 1 || $file['size'] > 262144) {
        throw new InvalidArgumentException('Chọn tệp CSV UTF-8 tối đa 256 KB.');
    }
    $handle = fopen($file['tmp_name'], 'rb');
    if (!$handle) {
        throw new InvalidArgumentException('Không đọc được tệp CSV.');
    }
    try {
        $head = (string)fgets($handle);
        $separator = str_contains($head, ';') ? ';' : ',';
        rewind($handle);
        $headers = fgetcsv($handle, 0, $separator, '"', '');
        if (!$headers) {
            throw new InvalidArgumentException('Tệp CSV chưa có tên cột.');
        }
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
        $headers = array_map(static fn($header) => mb_strtolower(trim((string)$header), 'UTF-8'), $headers);
        $fields = [
            'tên công việc' => 'title', 'số văn bản' => 'reference_number',
            'hạn xử lý' => 'due_date', 'chi tiết' => 'details',
        ];
        if (count($headers) !== count(array_unique($headers)) || !in_array('tên công việc', $headers, true)
            || array_diff($headers, array_keys($fields))) {
            throw new InvalidArgumentException('CSV cần cột Tên công việc. Các cột tùy chọn gồm Số văn bản, Hạn xử lý, Chi tiết.');
        }
        $tasks = [];
        $line = 1;
        while (($row = fgetcsv($handle, 0, $separator, '"', '')) !== false) {
            $line++;
            if ($row === [null]) {
                continue;
            }
            if (count($tasks) >= 100 || count($row) !== count($headers)) {
                throw new InvalidArgumentException('Kiểm tra số cột ở dòng '.$line.'. Mỗi tệp tối đa 100 công việc.');
            }
            $task = [];
            foreach ($headers as $index => $header) {
                $task[$fields[$header]] = $row[$index] ?? '';
            }
            if (preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~D', trim($task['due_date'] ?? ''), $date)) {
                $task['due_date'] = sprintf('%04d-%02d-%02d', $date[3], $date[2], $date[1]);
            }
            try {
                $tasks[] = cds_tw_task_fields($task);
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException('Dòng '.$line.'. '.$e->getMessage());
            }
        }
        if (!$tasks) {
            throw new InvalidArgumentException('Tệp chưa có công việc.');
        }
        return $tasks;
    } finally {
        fclose($handle);
    }
}
