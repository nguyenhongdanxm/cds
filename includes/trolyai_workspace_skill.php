<?php

/**
 * Import only one instruction document. Paths, scripts and archives inside the
 * archive are never extracted or executed.
 */
function cds_tw_read_skill(array $file): array
{
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
        || !is_string($file['name'] ?? null) || !is_int($file['size'] ?? null)
        || $file['size'] < 1 || $file['size'] > 1048576) {
        throw new InvalidArgumentException('Chọn tệp kỹ năng dung lượng tối đa 1 MB.');
    }
    $name = strtolower(basename($file['name']));
    $path = $file['tmp_name'];
    if ($name === 'skill.md') {
        $body = file_get_contents($path, false, null, 0, 24001);
    } elseif (str_ends_with($name, '.zip')) {
        $body = cds_tw_read_skill_zip($path);
    } else {
        throw new InvalidArgumentException('Chọn tệp SKILL.md hoặc gói ZIP.');
    }
    if (!is_string($body) || strlen($body) > 24000) {
        throw new InvalidArgumentException('Không đọc được hướng dẫn hoặc hướng dẫn quá dài.');
    }
    $body = preg_replace('/^\xEF\xBB\xBF/', '', $body);
    $title = preg_match('/^#[ \t]+([^\r\n]+)/m', $body, $match) ? $match[1] : 'Kỹ năng nhập từ tệp';
    return cds_tw_content_fields(['title' => $title, 'content' => $body], 6000);
}

function cds_tw_read_skill_zip(string $path): string
{
    if (!class_exists(ZipArchive::class)) {
        throw new InvalidArgumentException('Máy chủ cần bật PHP Zip. Có thể nhập SKILL.md trực tiếp.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::RDONLY) !== true) {
        throw new InvalidArgumentException('Gói ZIP không hợp lệ.');
    }
    try {
        if ($zip->numFiles > 100) {
            throw new InvalidArgumentException('Gói ZIP có quá nhiều mục.');
        }
        $selected = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            if (!$entry || !preg_match('~^(?:[\p{L}\p{N}_ .-]+/)*SKILL\.md$~iuD', $entry['name'])
                || preg_match('~(?:^|/)\.{1,2}/~', $entry['name'])
                || str_starts_with($entry['name'], '__MACOSX/')) {
                continue;
            }
            if ($selected !== null) {
                throw new InvalidArgumentException('Gói ZIP phải có đúng một tệp SKILL.md.');
            }
            if ($entry['size'] > 24000) {
                throw new InvalidArgumentException('Hướng dẫn kỹ năng quá dài.');
            }
            $selected = $i;
        }
        $body = $selected === null ? false : $zip->getFromIndex($selected, 24001);
        if ($body === false) {
            throw new InvalidArgumentException('Gói ZIP cần chứa tệp SKILL.md đọc được.');
        }
        return $body;
    } finally {
        $zip->close();
    }
}
