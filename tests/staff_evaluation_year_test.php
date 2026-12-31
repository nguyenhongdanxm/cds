<?php
declare(strict_types=1);
/* Chạy: php tests/staff_evaluation_year_test.php — chỉ dùng dữ liệu giả trong bộ nhớ. */
define('DATA_PATH', sys_get_temp_dir() . '/se-test-' . getmypid());
function load_json($file, $default) { return is_file($file) ? json_decode((string)file_get_contents($file), true) : $default; }
function te_teacher_team($s) { return $s['team'] ?? 'Tổ 1'; }
require __DIR__ . '/../includes/staff_evaluation_year.php';
$n = 0;
function ok(bool $c, string $m): void { global $n; $n++; if (!$c) { fwrite(STDERR, "SAI: $m\n"); exit(1); } }
function fails(callable $f, string $part, string $m): void { try { $f(); } catch (RuntimeException $e) { $text = $e->getMessage() . ($e instanceof SeValidationException ? json_encode($e->issues, JSON_UNESCAPED_UNICODE) : ''); ok(str_contains($text, $part), "$m: $text"); return; } ok(false, "$m: không báo lỗi"); }
$admin = ['id' => 'ad', 'role' => 'admin', 'name' => 'Admin']; $rv = ['id' => 'rv', 'role' => 'user', 'name' => 'TT']; $ap = ['id' => 'ap', 'role' => 'user', 'name' => 'HT'];
$staff = []; $config = se_defaults();
for ($i = 1; $i <= 12; $i++) { $staff[] = ['id' => "s$i", 'code' => "G$i", 'name' => "Người $i", 'active' => true]; $config['assignments']["s$i"] = ['user_id' => "u$i", 'reviewer' => 'rv', 'approver' => 'ap', 'profile' => 'regular', 'employment' => 'vienchuc', 'position' => '', 'external' => false]; }
$config['template'] = array_replace($config['template'], ['active' => true, 'id' => 'v1', 'number' => 1, 'decision' => 'QĐ1', 'effective' => '2026-07-01']); $config['versions'] = [$config['template']];
$full = fn (float $k) => ['A1' => 10 * $k, 'A2' => 15 * $k, 'A3' => 5 * $k, 'B1' => 25 * $k, 'B2' => 30 * $k, 'B3' => 15 * $k];
$locked = function (string $id, string $month, float $k, string $cycle = 'month') use ($staff, $config, $full) { $c = $config; $c['options'] = ['cycle' => $cycle]; $r = se_blank($staff[(int)substr($id, 1) - 1], $month, $c); $r['approved_scores'] = $full($k); $r['status'] = 'locked'; $r['revision'] = 3; return $r; };
$u1 = ['id' => 'u1', 'role' => 'user', 'name' => 'Người 1'];
// quyền xem
$blank = se_blank($staff[0], '2026-12', $config); $viewer = ['id' => 'x', 'role' => 'viewer'];
ok(!se_can_read($blank, $viewer, $config), 'chỉ xem bị chặn mặc định'); $c2 = $config; $c2['options']['viewer_read'] = true; ok(se_can_read($blank, $viewer, $c2), 'mở được bằng tùy chọn'); ok(!se_can_read($blank, ['id' => 'u2', 'role' => 'user'], $config), 'đồng nghiệp không xem');
// gửi
$in = ['form_schema' => '2', 'scores' => $full(1), 'common_summary' => 'a', 'task_summary' => 'b', 'strengths' => 'c', 'limits' => 'd'];
$go = fn ($r, $u, $a, $i = [], $s = [], $c = null) => se_transition($r, $u, $a, $i + ['revision' => $r['revision']], $s, $c ?? $config);
$no = $blank; $no['assignment']['reviewer'] = ''; fails(fn () => $go($no, $u1, 'submit', $in), 'Chưa phân công', 'thiếu người thẩm định');
fails(fn () => $go(se_blank($staff[0], '2099-01', $config), $u1, 'submit', $in), 'Chưa đến kỳ', 'tháng tương lai');
$s = $go($blank, $u1, 'submit', $in); ok($s['status'] === 'submitted', 'gửi được'); $short = $config; $short['options']['short_form'] = true; ok($go($blank, $u1, 'submit', ['strengths' => '', 'limits' => '', 'common_summary' => ''] + $in, [], $short)['status'] === 'submitted', 'phiếu gọn');
$x = $go($s, $rv, 'review', ['scores' => $full(.9), 'reason' => 'ok']); $x = $go($x, $ap, 'approve', ['scores' => $full(.9), 'reason' => 'ok']); ok($x['status'] === 'locked' && se_total($x['approved_scores'], $x['criteria']) === 90.0, 'duyệt');
ok(!isset($x['history'][1]['form_before']), 'lịch sử gọn'); $re = $go($x, $ap, 'reopen', ['reason' => 'sửa']); ok(!isset($re['closed_versions'][0]['history']) && isset($re['closed_versions'][0]['approved_scores']['A1']), 'bản chốt cũ còn điểm');
// cấp ngoài
$e = $blank; $e['assignment']['external'] = true; $e['assignment']['reviewer'] = ''; $e = $go($e, $u1, 'submit', $in); fails(fn () => $go($e, $ap, 'approve', ['scores' => $full(1), 'reason' => 'x']), 'thẩm quyền', 'không duyệt nội bộ'); fails(fn () => $go($e, $admin, 'external_result', ['scores' => $full(1)]), 'văn bản', 'cần văn bản'); $e = $go($e, $admin, 'external_result', ['scores' => $full(.8), 'decision' => 'QĐ Sở']); ok($e['status'] === 'locked', 'cấp ngoài khóa được'); fails(fn () => $go($blank, $admin, 'external_result', ['scores' => $full(1), 'decision' => 'x']), 'Chỉ người', 'không dùng cho hồ sơ nội bộ');
// đổi người phụ trách, giữ điểm; đổi cấu hình giữ điểm khi tiêu chí không đổi
$c3 = $config; $c3['assignments']['s1']['reviewer'] = 'r2'; $m = $go($s, $admin, 'reassign', ['reason' => 'đổi'], [], $c3); ok($m['assignment']['reviewer'] === 'r2' && $m['self_scores'] === $s['self_scores'] && $m['status'] === 'submitted', 'đổi người');
$d = $go($blank, $u1, 'save_self', $in); ok($go($d, $admin, 'apply_config', ['reason' => 'x'], [], $c3)['self_scores'] === $d['self_scores'], 'giữ điểm'); $c4 = $config; $c4['versions'][0]['profiles']['regular'][0]['max'] = 9; ok($go($d, $admin, 'apply_config', ['reason' => 'x'], [], $c4)['self_scores'] === [], 'đổi tiêu chí thì chấm lại');
// nhiệm vụ gợi ý điểm
$t = $go($blank, $rv, 'task_add', ['title' => 'a', 'product' => 'b', 'quality' => 'c', 'due' => '2026-12-10', 'weight' => 3]); $tid = array_key_first($t['tasks']); $t = $go($t, $u1, 'task_result', ['task_id' => $tid, 'result' => 'x', 'completed' => '2026-12-09']); $t = $go($t, $rv, 'task_accept', ['task_id' => $tid, 'reason' => 'ok', 'accept_result' => 1, 'quality_pct' => 80]); $t = $go($t, $rv, 'task_add', ['title' => 'a2', 'product' => 'b', 'quality' => 'c', 'due' => '2026-12-20', 'weight' => 1]); ok(se_task_suggestions($t) === ['B1' => 18.75, 'B2' => 24.0, 'B3' => 11.25], 'gợi ý điểm');
// chép kỳ trước
$cp = $go($blank, $u1, 'copy_previous', [], $s); ok($cp['task_summary'] === 'b' && $cp['self_scores'] === [], 'chép nội dung, không chép điểm');
// quý
ok(se_period_end('2026-10', 'quarter') === '2026-12' && se_period_label('2026-12', 'quarter') === 'Quý IV/2026' && se_period_months('2026-02', 'quarter') === ['2026-01', '2026-02', '2026-03'], 'quý');
$q = se_year_points(['2026-09' => $locked('s1', '2026-09', .9, 'quarter'), '2026-10' => $locked('s1', '2026-10', .6), '2026-11' => $locked('s1', '2026-11', .6), '2026-12' => $locked('s1', '2026-12', .6)], '2026-07', '2026-12'); ok($q['total'] === 75.0 && $q['covered'] === 6 && !$q['missing'], 'quý lẫn tháng');
$ex = $blank; $ex['status'] = 'exempt'; $ex['exempt_type'] = 'thaisan'; $q = se_year_points(['2026-11' => $locked('s1', '2026-11', .9), '2026-12' => $ex], '2026-10', '2026-12'); ok($q['total'] === 90.0 && $q['missing'] === ['2026-10'] && $q['sick'], 'nghỉ thai sản');
// mức
$P = fn ($t, $o = []) => $o + ['A' => 1, 'B' => 1, 'total' => $t, 'covered' => 6, 'missing' => [], 'exempt' => [], 'sick' => false, 'used' => ['2026-12' => 3]]; $row = se_year_record(['records' => []], 's1');
foreach ([[100, 'xuatsac'], [90, 'xuatsac'], [89.99, 'tot'], [70, 'tot'], [69.99, 'hoanthanh'], [50, 'hoanthanh'], [49.99, 'khong']] as [$v, $l]) ok(se_year_suggest($P($v), $row)[0] === $l, "mức $v");
ok(se_year_suggest($P(95), ['worked' => 5.0] + $row)[0] === 'none', 'dưới 6 tháng'); ok(se_year_suggest($P(95, ['sick' => true]), ['worked' => 5.0] + $row)[0] === 'xuatsac', 'thai sản vẫn xếp'); ok(se_year_suggest($P(95), ['flags' => ['kyluat']] + $row)[0] === 'khong', 'kỷ luật');
// năm học
$sy = $config; $sy['options']['year_start'] = 8; ok(se_year_period($sy, '2026') === ['2026-08', '2027-07'] && se_year_of($sy, '2027-05') === '2026' && se_year_defaults($config, '2026')['from'] === '2026-07', 'năm học');
ok(count(se_year_summary([], '2026-08', '2027-05')['missing']) === 10, 'tổng hợp qua năm');
// quy trình năm: s1..s10 tốt, s11, s12 đủ điểm xuất sắc + 1
$pts = []; for ($i = 1; $i <= 12; $i++) $pts["s$i"] = $P($i > 9 ? 95 : 80); $Y = array_replace(se_year_defaults($config, '2026'), []);
$do = fn ($st, $u, $a, $i) => se_year_transition($st, $config, $u, $a, $i, $staff, $pts);
$rows = fn ($map, $st, $note = '') => ['complete' => 1, 'rows' => array_map(fn ($id, $l) => $id, [], []) + array_combine(array_keys($map), array_map(fn ($id, $l) => ['rev' => se_year_record($st, $id)['rev'], 'final' => $l, 'final_note' => $note], array_keys($map), $map))];
fails(fn () => $do($Y, $ap, 'year_board', $rows(['s1' => 'xuatsac'], $Y, 'x')), 'chỉ cho phép tối đa', 'không nâng quá điểm'); fails(fn () => $do($Y, $ap, 'year_board', $rows(['s12' => 'tot'], $Y)), 'cần ghi lý do', 'hạ cần lý do'); fails(fn () => $do($Y, $rv, 'year_board', $rows(['s1' => 'tot'], $Y)), 'Chưa có dòng', 'người thẩm định không quyết định'); fails(fn () => $do($Y, $u1, 'year_board', $rows(['s1' => 'tot'], $Y)), 'Chưa có dòng', 'không tự quyết định');
$map = []; for ($i = 1; $i <= 12; $i++) $map["s$i"] = $i > 9 ? 'xuatsac' : 'tot'; $Z = $do($Y, $ap, 'year_board', $rows($map, $Y)); $cap = se_year_caps($Z, $config, $staff); ok($cap['Toàn trường'] === ['xuatsac' => 3, 'tot' => 9, 'max' => 1, 'ok' => false], 'tính tỷ lệ');
fails(fn () => $do($Z, $ap, 'year_publish', ['decision' => 'x', 'date' => '2026-12-31']), 'tối đa 1', 'chặn vượt tỷ lệ'); fails(fn () => $do($Y, $admin, 'year_publish', []), 'Chỉ người', 'admin không ban hành');
fails(fn () => $do($Z, $ap, 'year_board', $rows(['s1' => 'hoanthanh'], $Y, 'x')), 'vừa được', 'bản cũ');
$Z = $do($Z, $ap, 'year_board', $rows(['s10' => 'tot', 's11' => 'tot'], $Z, 'Theo tỷ lệ')); fails(fn () => $do($Z, $admin, 'year_setup', ['year' => '2026', 'from' => '2026-07', 'to' => '2026-12', 'unit_rating' => 'tot', 'unit_basis' => 'QĐ', 'cap' => 25]), 'Tỷ lệ', 'cap 25 cần xuất sắc'); fails(fn () => $do($Z, $admin, 'year_setup', ['year' => '2026', 'from' => '2025-07', 'to' => '2026-12']), 'nằm trong', 'khoảng sai');
$Z = $do($Z, $admin, 'year_setup', ['year' => '2026', 'from' => '2026-07', 'to' => '2026-12', 'unit_rating' => 'tot', 'unit_basis' => 'QĐ', 'cap' => 20]); $Z = $do($Z, $admin, 'year_meeting', ['date' => '2026-12-01', 'scope' => 'HĐSP', 'minutes' => 'Nội dung']);
$old = $pts; $pts['s1']['used'] = ['2026-12' => 9]; $do2 = fn ($st, $p) => se_year_transition($st, $config, $ap, 'year_publish', ['decision' => 'TB1', 'date' => '2026-12-31'], $staff, $p); fails(fn () => $do2($Z, $pts), 'Điểm kỳ đã đổi', 'điểm đổi sau quyết định'); $pts = $old;
$Z = $do2($Z, $pts); ok($Z['published']['decision'] === 'TB1', 'ban hành'); fails(fn () => $do($Z, $ap, 'year_board', $rows(['s1' => 'hoanthanh'], $Z, 'x')), 'đã ban hành', 'khóa sau ban hành');
$Z1 = $do($Z, $ap, 'year_revise', ['staff_id' => 's10', 'rev' => se_year_record($Z, 's10')['rev'], 'final' => 'xuatsac', 'decision' => 'QĐ2', 'reason' => 'x']); fails(fn () => $do($Z1, $ap, 'year_revise', ['staff_id' => 's11', 'rev' => se_year_record($Z, 's11')['rev'], 'final' => 'xuatsac', 'decision' => 'QĐ2', 'reason' => 'x']), 'vượt tỷ lệ', 'thay quyết định vẫn giữ tỷ lệ'); $Z = $do($Z, $ap, 'year_revise', ['staff_id' => 's1', 'rev' => se_year_record($Z, 's1')['rev'], 'final' => 'khong', 'flags' => ['kyluat' => 1], 'decision' => 'QĐ3', 'reason' => 'Kỷ luật']); ok($Z['records']['s1']['final'] === 'khong' && end($Z['records']['s1']['history'])['before']['final'] === 'tot', 'thay quyết định giữ bản cũ');
// cấu hình tiêu chí
$post = ['revision' => 0, 'config_complete' => 1, 'decision' => 'Q', 'effective' => '2026-07-01', 'activate' => 1, 'criteria' => ['regular' => []]]; foreach ($config['template']['profiles']['regular'] as $c) $post['criteria']['regular'][] = $c; $post['criteria']['regular'][3]['max'] = 20; $post['criteria']['regular'][] = ['id' => '', 'group' => 'B', 'name' => 'Chủ nhiệm', 'max' => 5, 'guide' => 'g']; $post['new_profile_name'] = 'Chủ nhiệm';
$K = se_configure($config, $admin, $post); ok(array_column($K['template']['profiles']['regular'], 'id') === ['A1', 'A2', 'A3', 'B1', 'B2', 'B3', 'B4'] && count($K['template']['profiles']) === 3, 'thêm tiêu chí, mẫu'); $post['criteria']['regular'][3]['max'] = 25; fails(fn () => se_configure($config, $admin, $post), '70', 'tổng sai');
$users = [['id' => 'rv'], ['id' => 'ap'], ['id' => 'zz']]; for ($i = 1; $i <= 12; $i++) $users[] = ['id' => "u$i"]; $K = se_assign_team($config, $admin, ['revision' => 0, 'config_complete' => 1, 'team' => '*', 'reviewer' => 'u3'], $staff, $users); ok($K['assignments']['s3']['reviewer'] === 'rv' && $K['assignments']['s4']['reviewer'] === 'u3', 'phân công nhanh bỏ qua chính mình'); ok(count(end($K['assignment_history'])['after']) === 11, 'chỉ ghi dòng đổi');
echo "OK $n kiểm tra\n";
