<?php
/* Hồ sơ bữa ăn chỉ thêm bảng mới, mặc định khóa giờ báo ăn không đổi, chưa mở thì chỉ quản trị thấy. */
$_SERVER['REQUEST_METHOD'] = 'GET';
$root = dirname(__DIR__);
require $root . '/includes/noitru_store.php';
require $root . '/includes/noitru_bep_module.php';
require $root . '/includes/release_manifest.php';
$count = 0;
$check = static function (bool $ok, string $message) use (&$count): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } $count++; };
$check(noitru_meal_lock_day([], 'sang') === 'previous' && noitru_meal_lock_day([], 'trua') === 'same' && noitru_meal_lock_day([], 'toi') === 'same', 'Ngày khóa mặc định phải như cũ');
$check(noitru_meal_lock_day(['sang_lock_day' => 'rác'], 'sang') === 'previous', 'Giá trị lạ dùng mặc định');
$check(noitru_meal_lock_day(['sang_lock_day' => 'same'], 'sang') === 'same', 'Có thể chọn trong ngày');
$tables = [];
$schema = ntb_schema();
array_walk_recursive($schema, static function ($sql) use (&$tables, $check): void {
    if (!is_string($sql) || !preg_match('/^\s*(CREATE|ALTER|DROP|TRUNCATE|DELETE|UPDATE|RENAME|INSERT)\b/i', $sql, $verb)) return;
    $check(in_array(strtoupper($verb[1]), ['CREATE', 'INSERT'], true), 'Chỉ được tạo bảng mới');
    if (strtoupper($verb[1]) === 'CREATE') {
        $check(preg_match('/^\s*CREATE TABLE IF NOT EXISTS\s+`?(\w+)/i', $sql, $match) === 1, 'Lệnh tạo phải có IF NOT EXISTS');
        $tables[] = $match[1];
    } else $check(preg_match('/INTO\s+`?cds_noitru_/i', $sql) === 1, 'Chỉ khởi tạo dòng trong bảng mới');
});
$check(count(array_unique($tables)) === 10, 'Đủ 10 bảng mới');
foreach ($tables as $table) $check(str_starts_with($table, 'cds_noitru_') && !str_starts_with($table, 'cds_meal'), 'Không đụng bảng báo ăn: ' . $table);
$manifest = array_flip(cds_release_manifest($root));
$check(isset($manifest['noitru_bep.php'], $manifest['includes/noitru_bep_module.php'], $manifest['assets/noitru-food-input.js']), 'Tệp mới có trong gói triển khai');
$check(ntb_mode() === 'admin', 'Mặc định chỉ quản trị');
echo "PASS noitru bep: $count checks\n";
