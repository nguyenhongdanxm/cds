<?php

function nt_menu_import_token(): string {
    return $_SESSION['nt_menu_import_token'] ??= bin2hex(random_bytes(24));
}

function nt_menu_import_xml(ZipArchive $zip, string $name): ?DOMDocument {
    $stat = $zip->statName($name);
    if ($stat === false) return null;
    if ($stat['size'] > 4000000) throw new InvalidArgumentException('Bảng Excel vượt kích thước cho phép.');
    $xml = $zip->getFromName($name, 4000001);
    if ($xml === false || stripos($xml, '<!DOCTYPE') !== false) {
        throw new InvalidArgumentException('Cấu trúc Excel không hợp lệ.');
    }
    $doc = new DOMDocument();
    if (!@$doc->loadXML($xml, LIBXML_NONET) || $doc->doctype !== null) {
        throw new InvalidArgumentException('Không đọc được cấu trúc Excel.');
    }
    return $doc;
}

function nt_menu_import_cell_text(DOMElement $node): string {
    $parts = [];
    foreach ($node->getElementsByTagName('t') as $text) {
        if ($text->parentNode->localName !== 'rPh') $parts[] = $text->textContent;
    }
    return implode('', $parts);
}

function nt_menu_import_xlsx(string $path, string $rowLimitMessage = 'Chỉ nhập một tuần trên bảng tính đầu tiên.', bool $preserveRowNumbers = false): array {
    if (!class_exists('ZipArchive') || !class_exists('DOMDocument')) {
        throw new RuntimeException('Máy chủ chưa bật PHP Zip và DOM. Có thể dùng tệp CSV UTF-8.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::RDONLY) !== true) throw new InvalidArgumentException('Không mở được tệp .xlsx.');
    try {
        $workbook = nt_menu_import_xml($zip, 'xl/workbook.xml');
        $relations = nt_menu_import_xml($zip, 'xl/_rels/workbook.xml.rels');
        $sheet = $workbook?->getElementsByTagName('sheet')->item(0);
        $relationId = $sheet?->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
        $sheetPath = '';
        foreach ($relations?->getElementsByTagName('Relationship') ?? [] as $relation) {
            if ($relationId && $relation->getAttribute('Id') === $relationId
                && str_ends_with($relation->getAttribute('Type'), '/worksheet')) {
                $target = $relation->getAttribute('Target');
                $sheetPath = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
                break;
            }
        }
        if (!preg_match('~^xl/worksheets/[^/]+\.xml$~D', $sheetPath)
            || !($table = nt_menu_import_xml($zip, $sheetPath))) {
            throw new InvalidArgumentException('Không tìm thấy bảng tính đầu tiên trong tệp Excel.');
        }
        $dictionary = [];
        $shared = nt_menu_import_xml($zip, 'xl/sharedStrings.xml');
        foreach ($shared?->getElementsByTagName('si') ?? [] as $entry) {
            $dictionary[] = nt_menu_import_cell_text($entry);
        }
        $sheetRows = $table->getElementsByTagName('row');
        if ($sheetRows->length > 120) throw new InvalidArgumentException($rowLimitMessage);
        $rows = [];
        foreach ($sheetRows as $row) {
            $values = [];
            foreach ($row->getElementsByTagName('c') as $cell) {
                if (!preg_match('/^([A-Z]{1,2})[1-9][0-9]*$/D', $cell->getAttribute('r'), $match)) continue;
                $column = 0;
                foreach (str_split($match[1]) as $letter) $column = $column * 26 + ord($letter) - 64;
                if ($column > 60) continue;
                if ($cell->getElementsByTagName('f')->length) {
                    throw new InvalidArgumentException('Ô ' . $cell->getAttribute('r') . ' chứa công thức. Hãy dán dưới dạng giá trị.');
                }
                $raw = $cell->getElementsByTagName('v')->item(0)?->textContent ?? '';
                $values[$column - 1] = match ($cell->getAttribute('t')) {
                    's' => $dictionary[(int)$raw] ?? '',
                    'inlineStr' => nt_menu_import_cell_text($cell),
                    default => $raw,
                };
            }
            if ($preserveRowNumbers) {
                $number = (int)$row->getAttribute('r');
                if ($number < 1 || $number > 1048576) throw new InvalidArgumentException('Số dòng Excel không hợp lệ.');
                $rows[$number] = $values;
            } else {
                $rows[] = $values;
            }
        }
        return $rows;
    } finally {
        $zip->close();
    }
}

function nt_menu_import_csv(string $path): array {
    $sample = file_get_contents($path, false, null, 0, 4096);
    if (!is_string($sample)) throw new InvalidArgumentException('Không đọc được tệp CSV.');
    $first = strtok($sample, "\r\n") ?: '';
    $delimiter = count(str_getcsv($first, ';', '"', '')) >= count(str_getcsv($first, ',', '"', '')) ? ';' : ',';
    $handle = fopen($path, 'rb');
    if ($handle === false) throw new InvalidArgumentException('Không mở được tệp CSV.');
    try {
        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $rows[] = $row;
            if (count($rows) > 120) throw new InvalidArgumentException('Chỉ nhập một tuần trong mỗi tệp CSV.');
        }
        return $rows;
    } finally {
        fclose($handle);
    }
}

function nt_menu_import_label(string $value): string {
    $value = preg_replace('/^\xEF\xBB\xBF/', '', $value);
    $clean = preg_replace('/\s+/u', ' ', (string)$value);
    if ($clean === null) throw new InvalidArgumentException('Hãy lưu tệp dưới dạng UTF-8.');
    return mb_strtolower(trim($clean), 'UTF-8');
}

function nt_menu_import_parse(array $rows): array {
    $labels = ['thứ'=>'day', 'sáng'=>'sang', 'trưa'=>'trua', 'tối'=>'toi', 'ghi chú'=>'note'];
    $days = ['thứ 2'=>'mon', 'thứ 3'=>'tue', 'thứ 4'=>'wed', 'thứ 5'=>'thu', 'thứ 6'=>'fri',
        'thứ 7'=>'sat', 'cn'=>'sun', 'chủ nhật'=>'sun', 'thứ hai'=>'mon', 'thứ ba'=>'tue',
        'thứ tư'=>'wed', 'thứ năm'=>'thu', 'thứ sáu'=>'fri', 'thứ bảy'=>'sat'];
    $columns = [];
    $plan = [];
    foreach ($rows as $row) {
        if (!$columns) {
            $candidate = [];
            foreach ($row as $index=>$cell) {
                $key = $labels[nt_menu_import_label((string)$cell)] ?? null;
                if ($key !== null) $candidate[$key] = $index;
            }
            if (isset($candidate['day'], $candidate['sang'], $candidate['trua'], $candidate['toi'])) $columns = $candidate;
            continue;
        }
        $label = nt_menu_import_label((string)($row[$columns['day']] ?? ''));
        if ($label === '' || in_array($label,['cán bộ tiếp phẩm','thủ trưởng đơn vị'],true)) continue;
        $day = $days[$label] ?? null;
        if ($day === null) throw new InvalidArgumentException('Cột Thứ có giá trị không hợp lệ. Dùng Thứ 2 đến Thứ 7 hoặc Chủ nhật.');
        if (isset($plan[$day])) throw new InvalidArgumentException('Một thứ xuất hiện nhiều lần trong tệp thực đơn.');
        $plan[$day] = [];
        foreach (['sang','trua','toi','note'] as $key) {
            $value = isset($columns[$key]) ? trim((string)($row[$columns[$key]] ?? '')) : '';
            if ($value === '') continue;
            if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > 2000) {
                throw new InvalidArgumentException('Nội dung ô thực đơn dài quá 2.000 ký tự hoặc không đúng UTF-8.');
            }
            $plan[$day][$key] = $key === 'note' ? $value : implode(', ',array_values(array_filter(
                array_map('trim', preg_split('/[\r\n;,]+/u', $value)), static fn($dish)=>$dish !== '')));
            if ($plan[$day][$key] === '') unset($plan[$day][$key]);
        }
    }
    if (!$columns) throw new InvalidArgumentException('Thiếu tiêu đề Thứ, Sáng, Trưa, Tối. Hãy dùng Mẫu 06 hoặc CSV cùng cấu trúc.');
    if (!array_filter($plan)) throw new InvalidArgumentException('Tệp chưa có món ăn hoặc ghi chú hợp lệ.');
    return array_filter($plan);
}

function nt_menu_import_upload(array $file): array {
    $path = $file['tmp_name'] ?? '';
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new InvalidArgumentException('Chưa chọn được tệp Excel hoặc CSV hợp lệ.');
    }
    if (filesize($path) > 2000000) throw new InvalidArgumentException('Tệp thực đơn tối đa 2 MB.');
    return nt_menu_import_parse(match (strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION))) {
        'xlsx' => nt_menu_import_xlsx($path),
        'csv' => nt_menu_import_csv($path),
        default => throw new InvalidArgumentException('Chỉ hỗ trợ tệp .xlsx hoặc .csv.'),
    });
}

function nt_menu_import_fields(array $menu, array $plan): array {
    $meals = $menu['meals'] ?? [];
    $notes = $menu['notes'] ?? [];
    foreach ($plan as $day=>$items) {
        foreach ($items as $key=>$value) {
            if ($key === 'note') $notes[$day] = $value;
            else $meals[$day][$key] = $value;
        }
    }
    return ['meals'=>$meals, 'notes'=>$notes];
}
