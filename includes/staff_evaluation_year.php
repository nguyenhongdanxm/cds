<?php
declare(strict_types=1);
/* Xếp loại chất lượng viên chức hằng năm (Nghị định 233/2026/NĐ-CP, Điều 12–15).
   Điểm chỉ xác định mức cao nhất có thể đạt; quyết định luôn thuộc người có thẩm quyền. */
require_once __DIR__ . '/staff_evaluation.php';

function se_levels(): array
{
    return ['xuatsac' => 'Hoàn thành xuất sắc nhiệm vụ', 'tot' => 'Hoàn thành tốt nhiệm vụ', 'hoanthanh' => 'Hoàn thành nhiệm vụ', 'khong' => 'Không hoàn thành nhiệm vụ'];
}
function se_level_label(string $level): string { return $level === 'none' ? 'Không xếp loại' : (se_levels()[$level] ?? '—'); }
function se_level_rank(string $level): int { return ['khong' => 1, 'hoanthanh' => 2, 'tot' => 3, 'xuatsac' => 4][$level] ?? 0; }
function se_year_flags(): array
{
    return [
        'suythoai' => 'Có kết luận suy thoái về tư tưởng, đạo đức, lối sống hoặc vi phạm những điều đảng viên không được làm',
        'kyluat' => 'Bị kỷ luật từ khiển trách trở lên trong năm vì vi phạm liên quan đến thực hiện nhiệm vụ',
        'thamnhung' => 'Đơn vị trực tiếp phụ trách liên quan tham ô, tham nhũng, lãng phí và bị xử lý (viên chức quản lý)',
    ];
}
function se_year_key(string $key): string
{
    if (!preg_match('/^20\d{2}$/D', $key)) throw new RuntimeException('Năm đánh giá không hợp lệ.');
    return $key;
}
function se_year_of(array $config, string $month): string
{
    return (string)((int)substr($month, 0, 4) - ((int)substr($month, 5, 2) < se_options($config)['year_start'] ? 1 : 0));
}
function se_year_period(array $config, string $key): array
{
    $from = se_year_key($key) . sprintf('-%02d', se_options($config)['year_start']);
    return [$from, se_next_month($from, 11)];
}
function se_year_label(array $config, string $key): string
{
    return se_options($config)['year_start'] === 1 ? 'Năm ' . $key : 'Năm ' . $key . '–' . ((int)$key + 1);
}
/** Năm dương lịch và năm học lưu riêng, để đổi cách tính năm không đụng kết quả đã ban hành. */
function se_year_path(array $config, string $key): string
{
    $start = se_options($config)['year_start'];
    return DATA_PATH . '/staff_evaluation/year-' . se_year_key($key) . ($start === 1 ? '' : sprintf('-%02d', $start)) . '.json';
}
function se_year_defaults(array $config, string $key): array
{
    [$from, $to] = se_year_period($config, $key);
    // Nghị định có hiệu lực từ 01/7/2026: không tính các tháng trước đó là thiếu.
    if ($from < '2026-07' && $to >= '2026-07') $from = '2026-07';
    return ['from' => $from, 'to' => $to, 'unit_rating' => '', 'unit_basis' => '', 'cap' => 20, 'meetings' => [], 'records' => [], 'published' => null, 'log' => []];
}
function se_year_store(array $config, string $key): array
{
    $store = load_json(se_year_path($config, $key), []);
    return array_replace(se_year_defaults($config, $key), is_array($store) ? $store : []);
}
function se_year_record(array $store, string $id): array
{
    return array_replace(['rev' => 0, 'self' => '', 'self_note' => '', 'year_strengths' => '', 'year_limits' => '', 'year_common' => '', 'year_tasks' => '', 'propose' => '', 'propose_note' => '',
        'final' => '', 'final_note' => '', 'points' => null, 'used' => [], 'flags' => [], 'flag_note' => '', 'worked' => null, 'party_note' => '', 'meeting_note' => '', 'external_decision' => '', 'history' => []], $store['records'][$id] ?? []);
}
/** Đọc mỗi tệp kỳ một lần; trả về [mã nhân sự => [tháng => hồ sơ]]. */
function se_year_months(string $from, string $to): array
{
    $out = [];
    for ($month = $from, $last = se_period_end($to, 'quarter'); $month <= $last; $month = se_next_month($month)) {
        foreach (load_json(se_path($month), ['records' => []])['records'] ?? [] as $id => $record) $out[(string)$id][$month] = $record;
    }
    return $out;
}
/** Hợp đồng lao động chỉ thuộc diện khi người đứng đầu đã quyết định áp dụng. */
function se_year_in_scope(array $assignment): bool
{
    return ($assignment['employment'] ?? '') !== 'hopdong' || trim((string)($assignment['contract_basis'] ?? '')) !== '';
}
/** Mức cao nhất theo điểm và điều kiện. */
function se_year_suggest(array $points, array $row): array
{
    if (array_filter($row['flags'] ?? [])) return ['khong', 'Thuộc trường hợp không hoàn thành nhiệm vụ theo khoản 4 Điều 12.'];
    $worked = $row['worked'] ?? 12 - count($points['exempt']);
    if ($worked < 6 && !$points['sick']) return ['none', 'Làm việc trong năm chưa đủ 6 tháng.'];
    if ($points['total'] === null) return ['', 'Chưa có kỳ nào được duyệt.'];
    $total = $points['total'];
    $level = $total >= 90 ? 'xuatsac' : ($total >= 70 ? 'tot' : ($total >= 50 ? 'hoanthanh' : 'khong'));
    return [$level, $points['missing'] ? 'Còn thiếu ' . count($points['missing']) . ' tháng.' : ''];
}
/** Tỷ lệ xuất sắc trên số “Hoàn thành tốt”, tính cho toàn trường và từng nhóm nhiệm vụ tương đồng. */
function se_year_caps(array $store, array $config, array $staff): array
{
    $rows = [];
    foreach ($staff as $person) {
        $id = (string)$person['id'];
        $a = se_assignment($config, $id);
        $level = se_year_record($store, $id)['final'];
        if (!empty($a['external']) || ($a['employment'] ?? '') === 'hopdong' || !in_array($level, ['xuatsac', 'tot'], true)) continue;
        foreach (['Toàn trường', 'Nhóm: ' . se_profile_meta($config['template'], $a['profile'])['group']] as $group) {
            $rows[$group] ??= ['xuatsac' => 0, 'tot' => 0];
            $rows[$group][$level]++;
        }
    }
    foreach ($rows as &$row) {
        $row['max'] = (int)floor($row['tot'] * (int)$store['cap'] / 100 + 1e-9);
        $row['ok'] = $row['xuatsac'] <= $row['max'];
    }
    return $rows;
}
function se_year_is_officer(array $config, array $user, array $staff): bool
{
    if (se_readonly($user) || se_uid($user) === '') return false;
    foreach ($staff as $person) {
        $a = se_assignment($config, (string)$person['id']);
        if (empty($a['external']) && $a['approver'] === se_uid($user)) return true;
    }
    return false;
}
function se_year_check_level(string $level, string $note, array $points, array $row, array $assignment, array $store, string $name): void
{
    if ($level !== 'none' && !isset(se_levels()[$level])) throw new RuntimeException('Mức xếp loại không hợp lệ.');
    if (!empty($assignment['external'])) {
        // Kết quả do cấp trên quyết định; ở đây chỉ giữ ràng buộc với mức của trường.
        if ($store['unit_rating'] !== '' && se_level_rank($level) > se_level_rank($store['unit_rating'])) throw new RuntimeException($name . ': người đứng đầu không được xếp cao hơn mức của trường.');
        return;
    }
    [$suggest, $why] = se_year_suggest($points, $row);
    if ($suggest === '' && $level === 'none' && $note !== '') return;
    if ($suggest === '') throw new RuntimeException($name . ': ' . $why);
    if ($suggest === 'none' && $level !== 'none') throw new RuntimeException($name . ': ' . $why . ' Không xếp loại.');
    if (se_level_rank($level) > se_level_rank($suggest) && $suggest !== 'none') throw new RuntimeException($name . ': điểm và điều kiện chỉ cho phép tối đa “' . se_level_label($suggest) . '”.');
    if ($level !== $suggest && $note === '') throw new RuntimeException($name . ': xếp thấp hơn mức theo điểm cần ghi lý do.');
    if ($points['missing'] && $level !== 'none' && $note === '') throw new RuntimeException($name . ': còn thiếu tháng ' . implode(', ', $points['missing']) . '; cần ghi lý do hoặc duyệt đủ kỳ.');
}
/** Những việc còn thiếu trước khi ban hành kết quả. */
function se_year_publish_issues(array $store, array $config, array $staff, array $points): array
{
    $issues = [];
    if (empty(se_version($config, min($store['to'], date('Y-m')))['active'])) $issues[] = 'Chưa có quy chế theo Nghị định 233 được kích hoạt.';
    if ($store['unit_rating'] === '') $issues[] = 'Chưa nhập mức xếp loại của trường; viên chức chỉ được xếp loại sau khi trường đã xếp loại.';
    if (!$store['meetings']) $issues[] = 'Chưa có biên bản họp nhận xét, đánh giá.';
    $open = $changed = $party = [];
    foreach ($staff as $person) {
        $id = (string)$person['id'];
        $a = se_assignment($config, $id);
        if (!empty($a['external']) || !se_year_in_scope($a)) continue;
        $row = se_year_record($store, $id);
        if ($row['final'] === '') { $open[] = $person['name']; continue; }
        if ($row['used'] != ($points[$id]['used'] ?? [])) $changed[] = $person['name'];
        if (se_profile_meta($config['template'], $a['profile'])['manager'] && $row['final'] !== 'none' && $row['party_note'] === '') $party[] = $person['name'];
    }
    $names = static fn (array $list): string => implode(', ', array_slice($list, 0, 5)) . (count($list) > 5 ? ' và ' . (count($list) - 5) . ' người khác' : '');
    if ($open) $issues[] = 'Chưa quyết định mức: ' . $names($open) . '.';
    if ($changed) $issues[] = 'Điểm kỳ đã đổi sau khi quyết định, cần lưu lại quyết định: ' . $names($changed) . '.';
    if ($party) $issues[] = 'Viên chức quản lý chưa có ý kiến cấp ủy: ' . $names($party) . '.';
    foreach (se_year_caps($store, $config, $staff) as $group => $row) if (!$row['ok']) $issues[] = $group . ': ' . $row['xuatsac'] . ' người xuất sắc, tối đa ' . $row['max'] . ' (' . $store['cap'] . '% của ' . $row['tot'] . ' người hoàn thành tốt).';
    return $issues;
}
/** Mọi thay đổi của hồ sơ năm đi qua đây. */
function se_year_transition(array $store, array $config, array $user, string $action, array $input, array $staff, array $points): array
{
    if (se_readonly($user) || se_uid($user) === '') throw new RuntimeException('Tài khoản chỉ xem không được cập nhật.');
    $people = [];
    foreach ($staff as $person) $people[(string)$person['id']] = $person;
    $officer = se_year_is_officer($config, $user, $staff);
    $published = !empty($store['published']);
    $log = static function (string $id, array $before, array $after, string $reason) use (&$store, $user, $action): void {
        $changes = [];
        foreach ($after as $key => $value) if (!in_array($key, ['history', 'rev'], true) && ($before[$key] ?? null) !== $value) $changes[$key] = $before[$key] ?? null;
        $after['rev']++;
        $after['history'][] = ['at' => date('c'), 'user_id' => se_uid($user), 'name' => se_text($user['name'] ?? '', 200), 'action' => $action, 'reason' => $reason, 'before' => $changes];
        $store['records'][$id] = $after;
    };
    $open = static function (string $id, mixed $rev) use (&$store, $people, $config): array {
        if (!isset($people[$id])) throw new RuntimeException('Nhân sự không tồn tại.');
        $row = se_year_record($store, $id);
        if ((string)$rev !== (string)$row['rev']) throw new RuntimeException('Hồ sơ năm của ' . $people[$id]['name'] . ' vừa được người khác cập nhật. Hãy tải lại.');
        return [$row, se_assignment($config, $id), (string)$people[$id]['name']];
    };
    if ($published && $action !== 'year_revise') throw new RuntimeException('Kết quả năm đã ban hành. Chỉ sửa bằng quyết định thay thế.');

    if ($action === 'year_setup') {
        if (!$officer && !se_admin($user)) throw new RuntimeException('Chỉ người có thẩm quyền xếp loại hoặc quản trị được thiết lập năm.');
        [$min, $max] = se_year_period($config, (string)$input['year']);
        $from = se_month(se_text($input['from'] ?? '', 7));
        $to = se_month(se_text($input['to'] ?? '', 7));
        if ($from > $to || $from < $min || $to > $max) throw new RuntimeException('Khoảng đánh giá phải nằm trong ' . $min . ' đến ' . $max . '.');
        $rating = se_text($input['unit_rating'] ?? '', 20);
        if ($rating !== '' && !isset(se_levels()[$rating])) throw new RuntimeException('Mức của trường không hợp lệ.');
        $basis = se_text($input['unit_basis'] ?? '', 500);
        if ($rating !== '' && $basis === '') throw new RuntimeException('Cần số/ngày văn bản xếp loại trường.');
        $cap = (int)($input['cap'] ?? 20);
        if ($cap < 0 || $cap > 25 || ($cap > 20 && $rating !== 'xuatsac')) throw new RuntimeException('Tỷ lệ tối đa 20%; chỉ trường được công nhận hoàn thành xuất sắc mới có thể nâng, không quá 25%.');
        $next = ['from' => $from, 'to' => $to, 'unit_rating' => $rating, 'unit_basis' => $basis, 'cap' => $cap];
        $store['log'][] = ['at' => date('c'), 'user_id' => se_uid($user), 'action' => $action, 'before' => array_intersect_key($store, $next), 'after' => $next];
        return array_replace($store, $next);
    }
    if ($action === 'year_meeting') {
        if (!$officer && !se_admin($user)) throw new RuntimeException('Chỉ người có thẩm quyền xếp loại hoặc quản trị được ghi biên bản.');
        $meeting = ['id' => bin2hex(random_bytes(6)), 'date' => se_date(se_text($input['date'] ?? '', 10)), 'scope' => se_text($input['scope'] ?? '', 300), 'minutes' => se_text($input['minutes'] ?? '', 12000), 'url' => se_url($input['url'] ?? ''), 'by' => se_uid($user), 'at' => date('c')];
        if ($meeting['date'] > date('Y-m-d')) throw new RuntimeException('Ngày họp không được sau hôm nay.');
        if ($meeting['scope'] === '' || $meeting['minutes'] === '') throw new RuntimeException('Cần thành phần họp và nội dung chính của biên bản.');
        $store['meetings'][] = $meeting;
        return $store;
    }
    if ($action === 'year_self') {
        $id = se_text($input['staff_id'] ?? '', 100);
        [$row, $a] = $open($id, $input['rev'] ?? '');
        if (!se_own($a, $user)) throw new RuntimeException('Chỉ cá nhân được tự xếp loại.');
        if ($row['final'] !== '') throw new RuntimeException('Hồ sơ đã có quyết định xếp loại.');
        $before = $row;
        $row['self'] = se_text($input['self'] ?? '', 20);
        if (!isset(se_levels()[$row['self']])) throw new RuntimeException('Chọn một trong bốn mức tự xếp loại.');
        foreach (['self_note' => 4000, 'year_common' => 6000, 'year_tasks' => 6000, 'year_strengths' => 4000, 'year_limits' => 4000] as $key => $limit) $row[$key] = se_text($input[$key] ?? '', $limit);
        $log($id, $before, $row, '');
        return $store;
    }
    if ($action === 'year_info') {
        $id = se_text($input['staff_id'] ?? '', 100);
        [$row, $a, $name] = $open($id, $input['rev'] ?? '');
        if (se_own($a, $user) || !(in_array(se_uid($user), [$a['reviewer'], $a['approver']], true) || se_admin($user))) throw new RuntimeException('Chỉ người phụ trách hoặc quản trị cập nhật điều kiện xếp loại.');
        $before = $row;
        $worked = se_text($input['worked'] ?? '', 5);
        if ($worked !== '' && (!is_numeric($worked) || (float)$worked < 0 || (float)$worked > 12)) throw new RuntimeException('Số tháng làm việc phải từ 0 đến 12.');
        $row['worked'] = $worked === '' ? null : (float)$worked;
        $row['flags'] = array_values(array_intersect(array_keys(se_year_flags()), array_keys(array_filter(is_array($input['flags'] ?? null) ? $input['flags'] : []))));
        $row['flag_note'] = se_text($input['flag_note'] ?? '', 2000);
        if ($row['flags'] && $row['flag_note'] === '') throw new RuntimeException('Cần số/ngày kết luận hoặc quyết định kỷ luật.');
        if (in_array('thamnhung', $row['flags'], true) && !se_profile_meta($config['template'], $a['profile'])['manager']) throw new RuntimeException('Điều kiện về đơn vị phụ trách chỉ áp dụng cho viên chức quản lý.');
        $row['party_note'] = se_text($input['party_note'] ?? '', 4000);
        $row['meeting_note'] = se_text($input['meeting_note'] ?? '', 4000);
        if ($row['final'] !== '' && ($row['worked'] !== $before['worked'] || $row['flags'] !== $before['flags'])) { $row['final'] = ''; $row['final_note'] = ''; $row['points'] = null; $row['used'] = []; }
        $log($id, $before, $row, '');
        return $store;
    }
    if ($action === 'year_board') {
        if (empty($input['complete'])) throw new RuntimeException('Bảng chưa gửi đủ; hãy lọc theo tổ rồi lưu lại.');
        $count = 0;
        $errors = [];
        foreach (is_array($input['rows'] ?? null) ? $input['rows'] : [] as $id => $post) {
            $id = (string)$id;
            if (!is_array($post) || !isset($people[$id])) continue;
            $row = se_year_record($store, $id);
            $a = se_assignment($config, $id);
            $next = $row;
            $p = $points[$id] ?? se_year_points([], $store['from'], $store['to']);
            if (isset($post['propose']) && $a['reviewer'] === se_uid($user) && !se_own($a, $user)) {
                $next['propose'] = se_text($post['propose'], 20);
                $next['propose_note'] = se_text($post['propose_note'] ?? '', 2000);
            }
            if (isset($post['final']) && !se_own($a, $user) && ($a['approver'] === se_uid($user) || (!empty($a['external']) && se_admin($user)))) {
                $next['final'] = se_text($post['final'], 20);
                $next['final_note'] = se_text($post['final_note'] ?? '', 2000);
                if (!empty($a['external'])) $next['external_decision'] = $next['final'] === '' ? '' : $next['final_note'];
                $next['points'] = $next['final'] === '' ? null : $p['total'];
                $next['used'] = $next['final'] === '' ? [] : $p['used'];
            }
            if ($next == $row) continue;
            if ((string)($post['rev'] ?? '') !== (string)$row['rev']) throw new RuntimeException('Hồ sơ năm của ' . $people[$id]['name'] . ' vừa được người khác cập nhật. Hãy tải lại.');
            if (!se_year_in_scope($a)) throw new RuntimeException($people[$id]['name'] . ': hợp đồng lao động chưa có căn cứ áp dụng.');
            try {
            if ($next['propose'] !== '' && $next['propose'] !== $row['propose']) se_year_check_level($next['propose'], $next['propose_note'], $p, $next, $a, $store, $people[$id]['name']);
            if ($next['final'] !== '') {
                if (!empty($a['external']) && $next['final_note'] === '') throw new RuntimeException($people[$id]['name'] . ': cần số/ngày văn bản của cấp có thẩm quyền.');
                se_year_check_level($next['final'], $next['final_note'], $p, $next, $a, $store, $people[$id]['name']);
            }
            } catch (RuntimeException $e) { $errors[] = $e->getMessage(); continue; }
            $log($id, $row, $next, '');
            $count++;
        }
        // Lưu trọn bảng hoặc không lưu gì, và báo hết lỗi trong một lần.
        if ($errors) throw new RuntimeException('Chưa lưu. ' . implode(' ', array_slice($errors, 0, 8)) . (count($errors) > 8 ? ' Và ' . (count($errors) - 8) . ' lỗi khác.' : ''));
        if (!$count) throw new RuntimeException('Chưa có dòng nào thay đổi.');
        return $store;
    }
    if ($action === 'year_publish') {
        if (!$officer) throw new RuntimeException('Chỉ người có thẩm quyền xếp loại được ban hành kết quả.');
        $issues = se_year_publish_issues($store, $config, $staff, $points);
        if ($issues) throw new RuntimeException('Chưa thể ban hành. ' . implode(' ', $issues));
        $decision = se_text($input['decision'] ?? '', 500);
        if ($decision === '') throw new RuntimeException('Cần số quyết định hoặc thông báo kết quả.');
        $store['published'] = ['decision' => $decision, 'date' => se_date(se_text($input['date'] ?? '', 10)), 'by' => se_uid($user), 'name' => se_text($user['name'] ?? '', 200), 'at' => date('c')];
        return $store;
    }
    if ($action === 'year_revise') {
        // Khoản 4 Điều 15: sai sót sau xếp loại được thay bằng quyết định mới, giữ bản cũ.
        $id = se_text($input['staff_id'] ?? '', 100);
        [$row, $a, $name] = $open($id, $input['rev'] ?? '');
        if (!$published) throw new RuntimeException('Kết quả chưa ban hành; sửa trực tiếp trên bảng xếp loại.');
        if (se_own($a, $user) || !($a['approver'] === se_uid($user) || (!empty($a['external']) && se_admin($user)))) throw new RuntimeException('Chỉ người có thẩm quyền được thay quyết định.');
        $before = $row;
        $decision = se_text($input['decision'] ?? '', 500);
        $reason = se_text($input['reason'] ?? '', 2000);
        if ($decision === '' || $reason === '') throw new RuntimeException('Cần số quyết định thay thế và lý do.');
        $row['flags'] = array_values(array_intersect(array_keys(se_year_flags()), array_keys(array_filter(is_array($input['flags'] ?? null) ? $input['flags'] : []))));
        if ($row['flags']) $row['flag_note'] = $reason;
        $row['final'] = se_text($input['final'] ?? '', 20);
        $row['final_note'] = $reason;
        $row['revised_decision'] = $decision;
        $p = $points[$id] ?? se_year_points([], $store['from'], $store['to']);
        $row['points'] = $p['total'];
        $row['used'] = $p['used'];
        se_year_check_level($row['final'], $reason, $p, $row, $a, $store, $name);
        $log($id, $before, $row, $reason);
        if (se_level_rank($row['final']) > se_level_rank($before['final'])) foreach (se_year_caps($store, $config, $staff) as $group => $cap) if (!$cap['ok']) throw new RuntimeException($group . ' vượt tỷ lệ xuất sắc cho phép.');
        return $store;
    }
    throw new RuntimeException('Thao tác không hợp lệ.');
}
