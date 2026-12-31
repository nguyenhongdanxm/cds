<?php
/** Quản lý nội trú – dữ liệu vận hành (HS từ CSDL). */
require_once __DIR__ . '/csdl_store.php';
require_once __DIR__ . '/database_meals.php';
require_once __DIR__ . '/database_meal_read.php';
require_once __DIR__ . '/noitru_report_stream.php';
require_once __DIR__ . '/noitru_duty_swap_access.php';

/* Toàn bộ mốc báo ăn dùng giờ Việt Nam, không phụ thuộc múi giờ PHP của hosting. */
date_default_timezone_set('Asia/Ho_Chi_Minh');

define('NOITRU_DIR', DATA_PATH . '/noitru');
define('NOITRU_META', NOITRU_DIR . '/meta.json');
define('NOITRU_BOARDERS', NOITRU_DIR . '/boarders_cache.json');
define('NOITRU_EXITS', NOITRU_DIR . '/exits.json');
define('NOITRU_MEALS', NOITRU_DIR . '/meals_daily.json');
define('NOITRU_MEAL_REPORTS', NOITRU_DIR . '/meal_reports.json');
define('NOITRU_ATT', NOITRU_DIR . '/attendance.json');
define('NOITRU_ATT_REPORTS', NOITRU_DIR . '/attendance_reports.json');
define('NOITRU_DUTY', NOITRU_DIR . '/duty.json');
define('NOITRU_DUTY_SETTINGS', NOITRU_DIR . '/duty_settings.json');
define('NOITRU_DUTY_MANAGERS', NOITRU_DIR . '/duty_managers.json');
define('NOITRU_DUTY_GROUPS', NOITRU_DIR . '/duty_groups.json');
define('NOITRU_DUTY_ROSTER', NOITRU_DIR . '/duty_roster.json');
define('NOITRU_DUTY_SWAP_REQUESTS', NOITRU_DIR . '/duty_swap_requests.json');
define('NOITRU_DUTY_REPORTS', NOITRU_DIR . '/duty_reports.json');
define('NOITRU_DUTY_REPORT_SETTINGS', NOITRU_DIR . '/duty_report_settings.json');
define('NOITRU_HEALTH', NOITRU_DIR . '/health.json');
define('NOITRU_MEDICINES', NOITRU_DIR . '/medicines.json');
define('NOITRU_MEDICINE_TX', NOITRU_DIR . '/medicine_transactions.json');
define('NOITRU_MENUS', NOITRU_DIR . '/menus.json');
define('NOITRU_MENU_CONFIG', NOITRU_DIR . '/menu_config.json');
define('NOITRU_RICE', NOITRU_DIR . '/rice.json');

function noitru_ensure_dir() {
    if (!is_dir(NOITRU_DIR)) @mkdir(NOITRU_DIR, 0755, true);
}
function noitru_uid($p = 'nt') { return $p . '_' . bin2hex(random_bytes(4)); }
function noitru_now() { return date('c'); }

function noitru_meta() {
    noitru_ensure_dir();
    return load_json(NOITRU_META, ['last_sync_at' => null, 'last_sync_count' => 0]);
}
function noitru_meta_save(array $m) {
    noitru_ensure_dir();
    save_json(NOITRU_META, $m);
}

function noitru_class_name($classId) {
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (csdl_classes_all() as $c) $map[$c['id'] ?? ''] = $c['name'] ?? '';
    }
    return $map[$classId] ?? '';
}

/** Lấy giá trị đầu tiên có tồn tại để tương thích dữ liệu CSDL cũ/mới. */
function noitru_student_value(array $student, array $keys, $default = '') {
    foreach ($keys as $key) {
        if (array_key_exists($key, $student)) return $student[$key];
    }
    return $default;
}

function noitru_student_bool($value, bool $default = false): bool {
    if ($value === null || $value === '') return $default;
    if (is_bool($value)) return $value;
    if (is_int($value) || is_float($value)) return (int)$value !== 0;
    $text = trim((string)$value);
    if (function_exists('mb_strtolower')) $text = mb_strtolower($text, 'UTF-8');
    else $text = strtolower($text);
    return in_array($text, ['1', 'true', 'yes', 'y', 'on', 'x', 'có', 'co', 'nội trú', 'noi tru'], true);
}

function noitru_student_is_active(array $student): bool {
    // Bản ghi CSDL cũ không có trường active được hiểu là vẫn đang học.
    $value = noitru_student_value($student, ['active', 'is_active', 'dang_hoc'], null);
    return noitru_student_bool($value, $value === null);
}

function noitru_student_is_boarder(array $student): bool {
    return noitru_student_bool(noitru_student_value(
        $student,
        ['boarder', 'is_boarder', 'noi_tru', 'nội_trú'],
        false
    ));
}

function noitru_student_class_name(array $student): string {
    $classId = trim((string)noitru_student_value($student, ['class_id', 'lop_id'], ''));
    $name = $classId !== '' ? noitru_class_name($classId) : '';
    if ($name === '') {
        $name = (string)noitru_student_value($student, ['class_name', 'class', 'lop', 'ten_lop'], '');
    }
    return trim($name);
}

function noitru_student_is_active_on_date(array $student, string $date): bool {
    $admissionDate = trim((string)($student['admission_date'] ?? ''));
    if ($admissionDate !== '' && $date < $admissionDate) return false;
    $departureDate = trim((string)($student['departure_date'] ?? ''));
    if ($departureDate !== '') return $date <= $departureDate;
    return noitru_student_is_active($student);
}

function noitru_boarder_row(array $s): array {
    return [
        'class_history' => $s['class_history'] ?? [],
        'id' => $s['id'] ?? '',
        'code' => $s['code'] ?? '',
        'name' => $s['name'] ?? '',
        'cccd' => $s['cccd'] ?? '',
        'class_id' => noitru_student_value($s, ['class_id', 'lop_id'], ''),
        'class_name' => noitru_student_class_name($s),
        'gender' => noitru_student_value($s, ['gender', 'gioi_tinh', 'sex', 'gt'], ''),
        'dob' => $s['dob'] ?? '',
        'ethnicity' => $s['ethnicity'] ?? '',
        'hometown' => $s['hometown'] ?? '',
        'address' => $s['address'] ?? '',
        'phone' => $s['phone'] ?? '',
        'parent_name' => $s['parent_name'] ?? '',
        'parent_phone' => $s['parent_phone'] ?? '',
        'room_ktx' => noitru_student_value($s, ['room_ktx', 'dorm_room', 'phong_o', 'phong'], ''),
        'meal_group' => noitru_student_value($s, ['meal_group', 'mam_an', 'nhom_an'], ''),
        'admission_date' => $s['admission_date'] ?? '',
        'departure_date' => $s['departure_date'] ?? '',
        'note' => $s['note'] ?? '',
    ];
}

function noitru_boarders_on_date(string $date) {
    $out = [];
    foreach (csdl_students_all($date) as $s) {
        if (!noitru_student_is_boarder($s) || !noitru_student_is_active_on_date($s, $date)) continue;
        $out[] = noitru_boarder_row($s);
    }
    csdl_sort_students($out);
    return $out;
}

/* Sổ Excel tháng giữ học sinh đến hết tháng có ngày chuyển trường/nghỉ học. */
function noitru_boarders_for_month(string $month) {
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
    $out = [];
    foreach (csdl_students_all() as $student) {
        if (!noitru_student_is_boarder($student)) continue;
        $departureDate = trim((string)($student['departure_date'] ?? ''));
        $admissionDate = trim((string)($student['admission_date'] ?? ''));
        if ($admissionDate !== '' && substr($admissionDate, 0, 7) > $month) continue;
        /* Có tên trong toàn bộ sổ của tháng chuyển; từ tháng sau mới loại. */
        if ($departureDate !== '') {
            if (substr($departureDate, 0, 7) < $month) continue;
        } elseif (!noitru_student_is_active($student)) {
            continue;
        }
        $row=noitru_boarder_row($student);
        if(!empty($row['class_history']))foreach(csdl_student_class_period($row,$month.'-01',date('Y-m-t',strtotime($month.'-01'))) as $classRow)$out[]=$classRow;else $out[]=$row;
    }
    csdl_sort_students($out);
    return $out;
}

/** Danh sách có ít nhất một ngày hiệu lực trong kỳ; dùng cho báo cáo chi tiết. */
function noitru_boarders_for_period(string $from, string $to) {
    $out = [];
    foreach (csdl_students_all() as $student) {
        if (!noitru_student_is_boarder($student)) continue;
        $admissionDate = trim((string)($student['admission_date'] ?? ''));
        $departureDate = trim((string)($student['departure_date'] ?? ''));
        if ($admissionDate !== '' && $admissionDate > $to) continue;
        if ($departureDate !== '' && $departureDate < $from) continue;
        if ($admissionDate === '' && $departureDate === '' && !noitru_student_is_active($student)) continue;
        $out[] = noitru_boarder_row($student);
    }
    csdl_sort_students($out);
    return $out;
}

function noitru_boarders_live() {
    $out = [];
    foreach (csdl_students_all() as $s) {
        if (!noitru_student_is_active($s) || !noitru_student_is_boarder($s)) continue;
        $out[] = noitru_boarder_row($s);
    }
    csdl_sort_students($out);
    return $out;
}

function noitru_sync_from_csdl() {
    noitru_ensure_dir();
    $list = noitru_boarders_live();
    save_json(NOITRU_BOARDERS, $list);
    $meta = noitru_meta();
    $meta['last_sync_at'] = noitru_now();
    $meta['last_sync_count'] = count($list);
    noitru_meta_save($meta);
    $sourceTotal = $activeTotal = $notBoarder = 0;
    foreach (csdl_students_all() as $student) {
        $sourceTotal++;
        if (!noitru_student_is_active($student)) continue;
        $activeTotal++;
        if (!noitru_student_is_boarder($student)) $notBoarder++;
    }
    $message = 'Đã đồng bộ ' . count($list) . ' HS nội trú từ CSDL.';
    if ($notBoarder > 0) {
        $message .= ' Có ' . $notBoarder . ' HS đang học chưa được đưa vào vì chưa đánh dấu “Nội trú” trong CSDL.';
    }
    return [
        'ok' => true,
        'count' => count($list),
        'source_total' => $sourceTotal,
        'active_total' => $activeTotal,
        'skipped_not_boarder' => $notBoarder,
        'message' => $message,
    ];
}

/** Thống kê trực tiếp trên danh sách đã áp dụng chia phòng/chia mâm. */
function noitru_boarders_stats(array $boarders): array {
    $male = $female = 0;
    $rooms = $meals = [];
    foreach ($boarders as $student) {
        $gender = trim((string)noitru_student_value($student, ['gender', 'gioi_tinh', 'sex', 'gt'], ''));
        $genderLower = function_exists('mb_strtolower')
            ? mb_strtolower($gender, 'UTF-8')
            : strtolower($gender);
        if (in_array($genderLower, ['nam', 'male', 'm', '1'], true)) $male++;
        elseif (in_array($genderLower, ['nữ', 'nu', 'female', 'f', '0'], true)) $female++;

        $room = trim((string)noitru_student_value($student, ['room_ktx', 'dorm_room', 'phong_o', 'phong'], ''));
        $meal = trim((string)noitru_student_value($student, ['meal_group', 'mam_an', 'nhom_an'], ''));
        if ($room !== '') $rooms[$room] = true;
        if ($meal !== '') $meals[$meal] = true;
    }
    return [
        'total' => count($boarders),
        'male' => $male,
        'female' => $female,
        'rooms' => count($rooms),
        'meals' => count($meals),
    ];
}

function noitru_stats() {
    $list = noitru_boarders_live();
    $byClass = $byRoom = $byMeal = [];
    foreach ($list as $s) {
        $cn = $s['class_name'] !== '' ? $s['class_name'] : '(Chưa lớp)';
        $byClass[$cn] = ($byClass[$cn] ?? 0) + 1;
        $rm = trim($s['room_ktx'] ?? '') !== '' ? $s['room_ktx'] : '(Chưa phòng)';
        $byRoom[$rm] = ($byRoom[$rm] ?? 0) + 1;
        $mg = trim($s['meal_group'] ?? '') !== '' ? $s['meal_group'] : '(Chưa nhóm ăn)';
        $byMeal[$mg] = ($byMeal[$mg] ?? 0) + 1;
    }
    uksort($byClass, 'csdl_compare_class_names');
    ksort($byRoom, SORT_NATURAL);
    ksort($byMeal, SORT_NATURAL);
    $meta = noitru_meta();
    return [
        'total' => count($list),
        'by_class' => $byClass,
        'by_room' => $byRoom,
        'by_meal' => $byMeal,
        'last_sync_at' => $meta['last_sync_at'] ?? null,
        'last_sync_count' => (int)($meta['last_sync_count'] ?? 0),
    ];
}

/* —— Exits —— */
function noitru_exits_all() {
    noitru_ensure_dir();
    return load_json(NOITRU_EXITS, []);
}
function noitru_exit_save(array $data) {
    $rows = noitru_exits_all();
    $id = $data['id'] ?? '';
    $found = false;
    foreach ($rows as &$r) {
        if (($r['id'] ?? '') === $id) {
            $r = array_merge($r, $data);
            $r['updated_at'] = noitru_now();
            $found = true;
            break;
        }
    }
    unset($r);
    if (!$found) {
        $id = $id ?: noitru_uid('ex');
        $data['id'] = $id;
        $data['created_at'] = noitru_now();
        $data['status'] = $data['status'] ?? 'pending';
        $rows[] = $data;
    }
    save_json(NOITRU_EXITS, $rows);
    return $id;
}
function noitru_exit_delete($id) {
    save_json(NOITRU_EXITS, array_values(array_filter(noitru_exits_all(), fn($r) => ($r['id'] ?? '') !== $id)));
}
function noitru_student_away_on_date($studentId, $date) {
    foreach (noitru_exits_all() as $r) {
        if (($r['student_id'] ?? '') !== $studentId) continue;
        if (($r['status'] ?? '') !== 'approved') continue;
        $from = substr($r['from_date'] ?? '', 0, 10);
        $to = substr($r['to_date'] ?? $from, 0, 10);
        if ($from && $to && $date >= $from && $date <= $to) return $r;
    }
    return null;
}

/* —— Meals —— */
/** Serialize operational meal writes, including their MySQL mirrors.
 * JSON remains the authoritative write source; no row migration is performed.
 */
function noitru_meal_write(callable $write, $failure = false) {
    if(function_exists('cds_is_viewer')&&cds_is_viewer())return $failure;
    static $depth = 0;
    if ($depth > 0) {
        $result=$write();
        if($result===false&&!empty($GLOBALS['cds_meal_primary_transaction']))$GLOBALS['cds_meal_primary_failed']=true;
        return $result;
    }
    noitru_ensure_dir();
    $handle = @fopen(NOITRU_DIR . '/.meal-write.lock', 'c');
    if (!$handle || !@flock($handle, LOCK_EX)) {
        if (is_resource($handle)) @fclose($handle);
        return $failure;
    }
    $hadForce = array_key_exists('cds_force_json_meal_read', $GLOBALS);
    $previousForce = $GLOBALS['cds_force_json_meal_read'] ?? null;
    $inflight = function_exists('cds_meal_inflight_path') ? cds_meal_inflight_path() : '';
    $markerStarted = false; $finished = false;
    try {
        if(function_exists('cds_meal_primary_enabled')&&cds_meal_primary_enabled()) {
            $depth++;$GLOBALS['noitru_meal_write_active']=true;
            return cds_meal_primary_atomic($write,$failure);
        }
        $GLOBALS['noitru_meal_write_active']=true;
        // Refuse to overwrite either source when an existing file cannot be read.
        foreach (cds_json_rows(NOITRU_MEALS) as $validatedRow) { /* validate without retaining history */ }
        cds_json_fields(NOITRU_MEAL_REPORTS);
        if ($inflight !== '' && cds_meal_shadow_enabled()) {
            if (is_file($inflight) && !cds_meal_pending_mark('interrupted_write')) return $failure;
            if (!cds_json_save($inflight, ['at'=>date('c')])) return $failure;
            $markerStarted = true;
        }
        $GLOBALS['cds_force_json_meal_read'] = true;
        noitru_meal_read_cache_clear();
        $depth++;
        $GLOBALS['noitru_meal_write_active'] = true;
        $result = $write();
        $finished = $result !== false;
        return $result;
    } catch (RuntimeException $e) {
        error_log('[CDS meal write] ' . $e->getMessage());
        return $failure;
    } finally {
        $depth = 0;
        unset($GLOBALS['noitru_meal_write_active']);
        if ($markerStarted && $finished) @unlink($inflight);
        // A failed mirror deliberately sets this flag: preserve its fallback.
        if (!is_array(cds_meal_pending_status()) && ($inflight === '' || !is_file($inflight))) {
            if ($hadForce) $GLOBALS['cds_force_json_meal_read'] = $previousForce;
            else unset($GLOBALS['cds_force_json_meal_read']);
        } else $GLOBALS['cds_force_json_meal_read'] = true;
        noitru_meal_read_cache_clear();
        @flock($handle, LOCK_UN);
        @fclose($handle);
    }
}

function noitru_meal_read_cache_clear($date = null) {
    unset($GLOBALS['noitru_meals_all_cache'], $GLOBALS['noitru_meal_reports_cache'], $GLOBALS['noitru_meal_meta_cache']);
    if ($date === null) unset($GLOBALS['noitru_meals_date_cache']);
    else unset($GLOBALS['noitru_meals_date_cache'][(string)$date]);
}
function noitru_meals_all() {
    noitru_ensure_dir();
    if (isset($GLOBALS['noitru_meals_all_cache'])) return $GLOBALS['noitru_meals_all_cache'];
    if (cds_meal_sql_read_effective()) {
        try { return $GLOBALS['noitru_meals_all_cache'] = cds_meal_sql_daily_all(); }
        catch (Throwable $e) { cds_meal_sql_fallback('daily_all', $e); }
    }
    return $GLOBALS['noitru_meals_all_cache'] = load_json(NOITRU_MEALS, []);
}
function noitru_meal_target_key($date, $class, $meal) {
    return trim((string)$date) . '|' . trim((string)$class) . '|' . trim((string)$meal);
}
function noitru_meal_deleted_targets() {
    $rows = load_json(NOITRU_DIR . '/meal_history_deleted_targets.json', []);
    return is_array($rows) ? array_fill_keys(array_map('strval', $rows), true) : [];
}
function noitru_meal_deleted_targets_save(array $keys) {
    return noitru_meal_write(static function () use ($keys) {
        return noitru_meal_deleted_targets_save_unlocked($keys);
    }, false);
}
function noitru_meal_deleted_targets_save_unlocked(array $keys) {
    return save_json(NOITRU_DIR . '/meal_history_deleted_targets.json', array_keys($keys));
}
function noitru_meal_reports_data() {
    $data = noitru_meal_report_meta();
    $data['reports'] = iterator_to_array(noitru_meal_report_rows(), false);
    return $data;
}
function noitru_meal_reports_save(array $data) {
    return noitru_meal_write(static function () use ($data) {
        return noitru_meal_reports_save_unlocked($data);
    }, false);
}
function noitru_meal_reports_save_unlocked(array $data) {
    noitru_ensure_dir();
    $data['reports'] = array_values($data['reports'] ?? []);
    $data['states'] = array_values($data['states'] ?? []);
    $data['settings'] = $data['settings'] ?? [];
    if (!save_json(NOITRU_MEAL_REPORTS, $data)) return false;
    noitru_meal_read_cache_clear();
    if (!cds_meal_shadow_reports_data($data)) cds_meal_shadow_notify_failure();
    return true;
}
function noitru_meal_settings() {
    return noitru_meal_report_meta()['settings'];
}
/** Mặc định giữ nguyên: bữa sáng khóa từ hôm trước, bữa trưa và tối khóa trong ngày ăn. */
function noitru_meal_lock_day(array $settings, string $meal): string {
    $day = $settings[$meal . '_lock_day'] ?? null;
    if (in_array($day, ['same', 'previous'], true)) return $day;
    return $meal === 'sang' ? 'previous' : 'same';
}
function noitru_meal_settings_save(array $settings) {
    return noitru_meal_write(static function () use ($settings) {
        return noitru_meal_settings_save_unlocked($settings);
    }, false);
}
function noitru_meal_settings_save_unlocked(array $settings) {
    $data = noitru_meal_report_meta();
    foreach (['sang','trua','toi'] as $meal) {
        $value = trim($settings[$meal . '_lock_time'] ?? '');
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value)) $data['settings'][$meal . '_lock_time'] = $value;
        $day = $settings[$meal . '_lock_day'] ?? null;
        if (in_array($day, ['same', 'previous'], true)) $data['settings'][$meal . '_lock_day'] = $day;
    }
    return noitru_meal_reports_mutate(null, $data);
}
function noitru_meal_report_for($date, $class, $meal) {
    foreach (noitru_meal_report_rows($date) as $row) {
        if (($row['date'] ?? '') === $date && ($row['class_name'] ?? '') === $class && ($row['meal'] ?? '') === $meal) return $row;
    }
    return null;
}
function noitru_meal_report_upsert(array $row) {
    return noitru_meal_write(static function () use ($row) {
        return noitru_meal_report_upsert_unlocked($row);
    }, false);
}
function noitru_meal_report_upsert_unlocked(array $row) {
    return noitru_meal_report_upsert_many([$row]);
}
function noitru_meal_report_snapshot(array $row): array {
    if (empty($row['student_snapshot']) && !empty($row['date']) && !empty($row['class_name'])) {
        $snapshot = [];
        foreach (noitru_boarders_on_date((string)$row['date']) as $student) {
            if (($student['class_name'] ?? '') !== ($row['class_name'] ?? '')) continue;
            $snapshot[] = [
                'id'=>(string)($student['id'] ?? ''), 'name'=>(string)($student['name'] ?? ''),
                'class_name'=>(string)($student['class_name'] ?? ''),
                'meal_group'=>(string)($student['meal_group'] ?? ''),
                'admission_date'=>(string)($student['admission_date'] ?? ''),
                'departure_date'=>(string)($student['departure_date'] ?? ''),
            ];
        }
        $row['student_snapshot'] = $snapshot;
        $row['student_ids'] = array_values(array_filter(array_map(fn($student) => $student['id'], $snapshot)));
    }
    return $row;
}
function noitru_meal_state($date, $meal) {
    $saved = null;
    foreach (noitru_meal_report_meta()['states'] ?? [] as $row) {
        if (($row['date'] ?? '') === $date && ($row['meal'] ?? '') === $meal) { $saved = $row; break; }
    }
    if ($saved && in_array($saved['status'] ?? '', ['locked','off'], true)) return $saved;
    if ($saved && ($saved['status'] ?? '') === 'open_override') return array_merge($saved, ['status'=>'open']);

    $settings = noitru_meal_settings();
    $lockTime = $settings[$meal . '_lock_time'] ?? '23:59';
    $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
    $mealDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$date, $timezone);
    if (!$mealDate || !in_array($meal, ['sang','trua','toi'], true) || !preg_match('/^(?:[01]\\d|2[0-3]):[0-5]\\d$/', (string)$lockTime)) {
        return ['date'=>$date, 'meal'=>$meal, 'status'=>'open', 'deadline'=>''];
    }
    $lockDate = noitru_meal_lock_day($settings, $meal) === 'previous' ? $mealDate->modify('-1 day') : $mealDate;
    [$hour,$minute] = array_map('intval', explode(':', (string)$lockTime));
    $deadline = $lockDate->setTime($hour, $minute, 0);
    $now = new DateTimeImmutable('now', $timezone);
    if ($now >= $deadline) {
        return ['date'=>$date, 'meal'=>$meal, 'status'=>'locked', 'auto_locked'=>true, 'deadline'=>$deadline->format(DATE_ATOM), 'timezone'=>'Asia/Ho_Chi_Minh'];
    }
    return ['date'=>$date, 'meal'=>$meal, 'status'=>'open', 'deadline'=>$deadline->format(DATE_ATOM), 'timezone'=>'Asia/Ho_Chi_Minh'];
}
function noitru_meal_state_set($date, $meal, $status, $by = '') {
    return noitru_meal_write(static function () use ($date, $meal, $status, $by) {
        return noitru_meal_state_set_unlocked($date, $meal, $status, $by);
    }, false);
}
function noitru_meal_state_set_unlocked($date, $meal, $status, $by = '') {
    if (!in_array($status, ['open','locked','off'], true)) $status = 'open';
    if ($status === 'open') $status = 'open_override';
    $data = noitru_meal_report_meta();
    $found = false;
    foreach ($data['states'] as &$row) {
        if (($row['date'] ?? '') === $date && ($row['meal'] ?? '') === $meal) {
            $row = array_merge($row, ['status'=>$status, 'by'=>$by, 'updated_at'=>noitru_now()]);
            $found = true;
            break;
        }
    }
    unset($row);
    if (!$found) $data['states'][] = ['date'=>$date, 'meal'=>$meal, 'status'=>$status, 'by'=>$by, 'updated_at'=>noitru_now()];
    return noitru_meal_reports_mutate(null, $data);
}
function noitru_meal_reports_for_date($date) {
    return iterator_to_array(noitru_meal_report_rows($date), false);
}
function noitru_meals_for_date($date) {
    if (isset($GLOBALS['noitru_meals_date_cache'][(string)$date])) return $GLOBALS['noitru_meals_date_cache'][(string)$date];
    $out = [];
    $rows = null;
    if (cds_meal_sql_read_effective()) {
        try { $rows = cds_meal_sql_daily_for_date($date); }
        catch (Throwable $e) { cds_meal_sql_fallback('daily_date', $e); }
    }
    if (!is_array($rows)) $rows = cds_json_rows(NOITRU_MEALS);
    foreach ($rows as $m) {
        if (($m['date'] ?? '') === $date) $out[$m['student_id'] ?? ''] = $m;
    }
    $GLOBALS['noitru_meals_date_cache'][(string)$date] = $out;
    if (count($GLOBALS['noitru_meals_date_cache']) > 40) array_shift($GLOBALS['noitru_meals_date_cache']);
    return $out;
}
function noitru_meals_for_range($from, $to) {
    if (cds_meal_sql_read_effective()) {
        try { return cds_meal_sql_daily_for_range($from, $to); }
        catch (Throwable $e) { cds_meal_sql_fallback('daily_range', $e); }
    }
    $out = [];
    foreach (cds_json_rows(NOITRU_MEALS) as $row) {
        $date = (string)($row['date'] ?? '');
        if ($date >= $from && $date <= $to) $out[] = $row;
    }
    return $out;
}
/** Publish daily flags and class reports together; primary history joins the same transaction. */
function noitru_meal_submission_save(array $daily,array $reports): bool {
    return noitru_meal_write(static function()use($daily,$reports){
        if(!noitru_meal_upsert_many($daily,true)||!noitru_meal_report_upsert_many($reports))return false;
        if(function_exists('cds_meal_primary_enabled')&&cds_meal_primary_enabled()&&isset($GLOBALS['nt_meal_history_pending_context'])&&function_exists('nt_meal_history_append_from_change')){
            $GLOBALS['nt_meal_history_handled']=true;
            nt_meal_history_append_from_change($GLOBALS['nt_meal_history_pending_context']);
        }
        return true;
    },false);
}
function noitru_meal_upsert(array $row) {
    return noitru_meal_write(static function () use ($row) {
        return noitru_meal_upsert_unlocked($row);
    }, false);
}
/** Replace selected source positions, then append, without retaining unrelated history. */
function noitru_meals_replace_rows(array $changes, array $append = []): bool {
    if(function_exists('cds_meal_primary_enabled')&&cds_meal_primary_enabled())return cds_meal_primary_patch($changes,$append);
    $rows = (static function () use ($changes, $append) {
        foreach (cds_json_rows(NOITRU_MEALS) as $index => $row) yield $changes[$index] ?? $row;
        foreach ($append as $row) yield $row;
    })();
    return cds_json_rows_save(NOITRU_MEALS, $rows);
}
function noitru_meal_upsert_unlocked(array $row) {
    return noitru_meal_upsert_many_unlocked([$row]);
}
/** Preserve sequential upsert results, but publish one JSON replacement per batch. */
function noitru_meal_upsert_many(array $updates, bool $defaultMissingMeals = false): bool {
    return noitru_meal_write(static function () use ($updates, $defaultMissingMeals) {
        return noitru_meal_upsert_many_unlocked($updates, $defaultMissingMeals);
    }, false);
}
function noitru_meal_upsert_many_unlocked(array $updates, bool $defaultMissingMeals = false): bool {
    if (!$updates) return true;
    $needed = [];
    foreach ($updates as $row) $needed[serialize([$row['date'] ?? '', $row['student_id'] ?? ''])] = true;
    $positions = []; $current = [];
    $candidates=function_exists('cds_meal_primary_enabled')&&cds_meal_primary_enabled()?cds_meal_primary_candidates($updates):cds_json_rows(NOITRU_MEALS);
    foreach ($candidates as $index => $row) {
        $key = serialize([$row['date'] ?? '', $row['student_id'] ?? '']);
        if (isset($needed[$key]) && !isset($positions[$key])) { $positions[$key] = $index; $current[$key] = $row; }
    }
    $changed = []; $newOrder = [];
    foreach ($updates as $input) {
        $key = serialize([$input['date'] ?? '', $input['student_id'] ?? '']);
        $existing = $current[$key] ?? null;
        if ($existing !== null && !empty($existing['locked']) && empty($input['force'])) return false;
        $defaults = $defaultMissingMeals ? ['sang'=>'yes','trua'=>'yes','toi'=>'yes'] : [];
        if ($existing !== null) {
            $next = array_merge($defaults, $existing, $input, ['updated_at'=>noitru_now()]);
        } else {
            $next = array_merge($defaults, $input);
            $next['id'] = $input['id'] ?? noitru_uid('ml'); $next['created_at'] = noitru_now();
            $newOrder[] = $key;
        }
        unset($next['force']); $current[$key] = $next; $changed[$key] = $next;
    }
    $replacements = []; $append = [];
    foreach ($changed as $key => $row) if (isset($positions[$key])) $replacements[$positions[$key]] = $row;
    foreach ($newOrder as $key) $append[] = $changed[$key];
    if (!noitru_meals_replace_rows($replacements, $append)) return false;
    noitru_meal_read_cache_clear();
    foreach ($changed as $row) if (!cds_meal_shadow_daily_row($row)) { cds_meal_shadow_notify_failure(); break; }
    return true;
}
function noitru_meals_generate_day($date) {
    return noitru_meal_write(static function () use ($date) {
        return noitru_meals_generate_day_unlocked($date);
    }, 0);
}
function noitru_meals_generate_day_unlocked($date) {
    $n = 0;
    $rows = [];
    $candidates=function_exists('cds_meal_primary_enabled')&&cds_meal_primary_enabled()?cds_meal_primary_rows('daily',$date,$date):cds_json_rows(NOITRU_MEALS);
    foreach ($candidates as $index => $saved) {
        if (($saved['date'] ?? '') === $date) $rows[$index] = $saved;
    }
    $sourcePositions = array_fill_keys(array_keys($rows), true);
    $positions = [];
    foreach ($rows as $index => $saved) {
        if (($saved['date'] ?? '') === $date) $positions[(string)($saved['student_id'] ?? '')] = $index;
    }
    foreach (noitru_boarders_on_date($date) as $s) {
        $sid = (string)($s['id'] ?? '');
        $index = $positions[$sid] ?? null;
        if ($index !== null && !empty($rows[$index]['locked'])) continue;
        $away = noitru_student_away_on_date($s['id'], $date);
        $val = $away ? 'no' : 'yes';
        $next = [
            'date' => $date,
            'student_id' => $sid,
            'sang' => $val,
            'trua' => $val,
            'toi' => $val,
            'source' => $away ? 'auto_exit' : 'auto',
            'locked' => false,
            'note' => $away ? ('Theo phiếu: ' . ($away['reason'] ?? '')) : '',
        ];
        if ($index !== null) {
            $rows[$index] = array_merge($rows[$index], $next, ['updated_at'=>noitru_now()]);
        } else {
            $next['id'] = noitru_uid('ml');
            $next['created_at'] = noitru_now();
            $rows[] = $next;
            $positions[$sid] = array_key_last($rows);
        }
        $n++;
    }
    if (!noitru_meals_replace_rows(array_intersect_key($rows, $sourcePositions), array_values(array_diff_key($rows, $sourcePositions)))) return 0;
    noitru_meal_read_cache_clear($date);
    if (!cds_meal_shadow_daily_rows($rows, $date)) cds_meal_shadow_notify_failure();
    return $n;
}
function noitru_meals_lock_day($date, $lock = true) {
    return noitru_meal_write(static function () use ($date, $lock) {
        return noitru_meals_lock_day_unlocked($date, $lock);
    }, false);
}
function noitru_meals_lock_day_unlocked($date, $lock = true) {
    if(function_exists('cds_meal_primary_enabled')&&cds_meal_primary_enabled()) {
        $changes=[];foreach(cds_meal_primary_rows('daily',$date,$date)as $position=>$row){$row['locked']=$lock;$changes[$position]=$row;}
        return cds_meal_primary_patch($changes,[]);
    }
    $dayRows = [];
    $rows = (static function () use ($date, $lock, &$dayRows) {
        foreach (cds_json_rows(NOITRU_MEALS) as $row) {
            if (($row['date'] ?? '') === $date) { $row['locked'] = $lock; $dayRows[] = $row; }
            yield $row;
        }
    })();
    if (!cds_json_rows_save(NOITRU_MEALS, $rows)) return false;
    noitru_meal_read_cache_clear($date);
    if (!cds_meal_shadow_daily_rows($dayRows, $date)) cds_meal_shadow_notify_failure();
    return true;
}
function noitru_meals_count_day($date) {
    $c = ['sang' => 0, 'trua' => 0, 'toi' => 0, 'students' => 0];
    foreach (noitru_meals_for_date($date) as $m) {
        $c['students']++;
        foreach (['sang', 'trua', 'toi'] as $b) {
            if (($m[$b] ?? '') === 'yes') $c[$b]++;
        }
    }
    foreach (['sang','trua','toi'] as $meal) {
        if ((noitru_meal_state($date, $meal)['status'] ?? 'open') === 'off') $c[$meal] = 0;
    }
    return $c;
}

/**
 * Ngữ cảnh dùng chung để đối chiếu một phiếu báo ăn với hồ sơ học sinh.
 * Giữ trong bộ nhớ của request để các báo cáo tháng không phải đọc CSDL lặp lại.
 */
function noitru_meal_effective_student_context(): array {
    if (isset($GLOBALS['noitru_meal_effective_student_context'])) {
        return $GLOBALS['noitru_meal_effective_student_context'];
    }
    $context = ['students'=>[], 'classes'=>[], 'transfers'=>[]];
    foreach (csdl_students_all() as $sourceStudent) {
        $student = noitru_boarder_row($sourceStudent);
        $studentId = (string)($student['id'] ?? '');
        if ($studentId === '') continue;
        $context['students'][$studentId] = $student;
        if (!noitru_student_is_boarder($sourceStudent)) continue;
        if(!empty($student['class_history']))$context['transfers'][$studentId]=$student;
        $class = trim((string)($student['class_name'] ?? '')) ?: '(Chưa lớp)';
        $context['classes'][$class][] = $studentId;
    }
    return $GLOBALS['noitru_meal_effective_student_context'] = $context;
}

/**
 * Số suất hiệu lực của một phiếu báo ăn, là nguồn chung cho Tổng hợp, Gạo và Excel.
 * Ngày nhập học được tính; ngày chuyển trường vẫn được tính, từ ngày kế tiếp thì loại.
 */
function noitru_meal_report_effective_counts(array $report, string $date, string $meal, array $mealMap = null): array {
    $mealMap = $mealMap ?? noitru_meals_for_date($date);
    $context = noitru_meal_effective_student_context();
    $snapshotMap = [];
    foreach ((array)($report['student_snapshot'] ?? []) as $snapshot) {
        $studentId = (string)($snapshot['id'] ?? '');
        if ($studentId !== '') $snapshotMap[$studentId] = $snapshot;
    }

    $candidateIds = array_values(array_filter(array_map('strval', (array)($report['student_ids'] ?? []))));
    if (!$candidateIds) $candidateIds = array_keys($snapshotMap);
    if (!$candidateIds) {
        $class = trim((string)($report['class_name'] ?? '')) ?: '(Chưa lớp)';
        $candidateIds = $context['classes'][$class] ?? [];
    }

    foreach(($context['transfers']??[]) as $sid=>$member)if(csdl_student_in_class_on($member,(string)($report['class_name']??''),$date))$candidateIds[]=$sid;

    /* Phiếu rất cũ không còn danh sách chi tiết: giữ số chốt làm phương án an toàn. */
    if (!$candidateIds) {
        $total = max(0, (int)($report['student_count'] ?? 0));
        $eat = max(0, min($total, (int)($report['eat_count'] ?? 0)));
        return ['total'=>$total, 'eat'=>$eat, 'absent'=>max(0, $total - $eat)];
    }

    $total = 0;
    $eat = 0;
    foreach (array_unique($candidateIds) as $studentId) {
        $student = $context['students'][$studentId] ?? ($snapshotMap[$studentId] ?? []);
        if (!$student || !noitru_student_is_active_on_date($student, $date)) continue;
        if(!empty($student['class_history'])&&!csdl_student_in_class_on($student,(string)($report['class_name']??''),$date))continue;
        $total++;
        /* Excel tháng chỉ tích suất khi trạng thái chính xác là "yes". */
        if (($mealMap[$studentId][$meal] ?? '') === 'yes') $eat++;
    }
    return ['total'=>$total, 'eat'=>$eat, 'absent'=>max(0, $total - $eat)];
}

function noitru_meals_summary($from, $to) {
    $students = [];
    foreach (csdl_students_all() as $sourceStudent) {
        if (!noitru_student_is_boarder($sourceStudent)) continue;
        $student = noitru_boarder_row($sourceStudent);
        $students[$student['id']] = $student;
    }
    $reported = [];
    foreach (noitru_meal_report_rows(null,(string)$from,(string)$to) as $report) {
        $reported[(string)($report['date'] ?? '') . '|' . (string)($report['class_name'] ?? '') . '|' . (string)($report['meal'] ?? '')] = true;
    }
    $out = ['classes'=>[], 'groups'=>[], 'days'=>[], 'total'=>['sang'=>0,'trua'=>0,'toi'=>0]];
    $mealStates = [];
    foreach (noitru_meal_daily_rows_range((string)$from,(string)$to) as $m) {
        $date = $m['date'] ?? '';
        if ($date < $from || $date > $to) continue;
        $student = $students[$m['student_id'] ?? ''] ?? [];
        if (!$student || !noitru_student_is_active_on_date($student, $date)) continue;
        if(!empty($student['class_history']))$student=csdl_student_class_on($student,$date);
        $class = trim($student['class_name'] ?? '') ?: '(Chưa lớp)';
        $group = trim($student['meal_group'] ?? '') ?: '(Chưa mâm)';
        foreach (['sang','trua','toi'] as $meal) {
            /* Trạng thái nghỉ của toàn bữa luôn ưu tiên hơn dữ liệu báo ăn từng học sinh. */
            $stateKey = $date . '|' . $meal;
            if (!array_key_exists($stateKey, $mealStates)) $mealStates[$stateKey] = noitru_meal_state($date, $meal)['status'] ?? 'open';
            if ($mealStates[$stateKey] === 'off') continue;
            /* Không có phiếu báo của lớp/bữa thì không được mặc định là có ăn. */
            if (empty($reported[$date . '|' . $class . '|' . $meal])) continue;
            if (($m[$meal] ?? '') !== 'yes') continue;
            $out['total'][$meal]++;
            $out['days'][$date][$meal] = ($out['days'][$date][$meal] ?? 0) + 1;
            $out['classes'][$class][$meal] = ($out['classes'][$class][$meal] ?? 0) + 1;
            $out['groups'][$group][$meal] = ($out['groups'][$group][$meal] ?? 0) + 1;
        }
    }
    ksort($out['days']); uksort($out['classes'], 'csdl_compare_class_names'); ksort($out['groups'], SORT_NATURAL);
    return $out;
}

/** Read-only index for effective_counts: it tests only the exact string "yes".
 * Keep scalar flags rather than every historical row; last duplicate still wins.
 */
function noitru_meal_status_index(string $from, string $to): array {
    $index = [];
    foreach (noitru_meal_daily_rows_range((string)$from,(string)$to) as $row) {
        $date = (string)($row['date'] ?? '');
        $studentId = (string)($row['student_id'] ?? '');
        if ($date < $from || $date > $to || $studentId === '') continue;
        $flags = 0;
        foreach (['sang'=>1, 'trua'=>2, 'toi'=>4] as $meal=>$bit) if (($row[$meal] ?? '') === 'yes') $flags |= $bit;
        $index[$date][$studentId] = $flags;
    }
    return $index;
}
function noitru_meal_status_day(array $index, string $date): array {
    $out = [];
    foreach ($index[$date] ?? [] as $id=>$flags) {
        foreach (['sang'=>1, 'trua'=>2, 'toi'=>4] as $meal=>$bit) $out[$id][$meal] = ($flags & $bit) ? 'yes' : 'no';
    }
    return $out;
}

function noitru_meal_period_summary($from, $to, array $students) {
    $classes = [];
    foreach ($students as $student) {
        $class = trim((string)($student['class_name'] ?? '')) ?: '(Chưa lớp)';
        if(!empty($student['class_history']))foreach(csdl_student_class_period($student,(string)$from,(string)$to)as$dated)$classes[$dated['class_name']][]=$dated;else $classes[$class][]=$student;
    }
    ksort($classes, SORT_NATURAL);

    $reports = [];
    $statusIndex = noitru_meal_status_index((string)$from, (string)$to);
    $dayMaps = [];
    foreach (noitru_meal_report_rows(null,(string)$from,(string)$to) as $report) {
        $date = (string)($report['date'] ?? '');
        $class = trim((string)($report['class_name'] ?? '')) ?: '(Chưa lớp)';
        $meal = (string)($report['meal'] ?? '');
        if ($date >= $from && $date <= $to && isset($classes[$class]) && in_array($meal, ['sang', 'trua', 'toi'], true)) {
            $state = noitru_meal_state($date, $meal)['status'] ?? 'open';
            if (!isset($dayMaps[$date])) {
                $dayMaps[$date] = $statusIndex === null ? noitru_meals_for_date($date) : noitru_meal_status_day($statusIndex, $date);
                if (count($dayMaps) > 7) array_shift($dayMaps);
            }
            $counts = $state === 'off' ? ['eat'=>0] : noitru_meal_report_effective_counts($report, $date, $meal, $dayMaps[$date]);
            $reports[$date][$meal][$class] = $counts['eat'];
        }
    }

    $out = [
        'days' => [],
        'total' => ['sang'=>0, 'trua'=>0, 'toi'=>0, 'reported'=>0, 'missing'=>0],
    ];
    for ($date = $from; $date <= $to; $date = date('Y-m-d', strtotime($date . ' +1 day'))) {
        $day = ['sang'=>0, 'trua'=>0, 'toi'=>0, 'reported'=>0, 'missing'=>0, 'states'=>[]];
        foreach (['sang', 'trua', 'toi'] as $meal) {
            $state = noitru_meal_state($date, $meal)['status'] ?? 'open';
            $reportedClasses = $reports[$date][$meal] ?? [];
            $day['reported'] += count($reportedClasses);
            $day['missing'] += count($classes) - count($reportedClasses);
            $day['states'][$meal] = $state;
            if ($state === 'off') continue;

            foreach ($reportedClasses as $class => $_) {
                $day[$meal] += (int)$reportedClasses[$class];
            }
            $out['total'][$meal] += $day[$meal];
        }
        $out['total']['reported'] += $day['reported'];
        $out['total']['missing'] += $day['missing'];
        $out['days'][$date] = $day;
    }
    return $out;
}

function noitru_rice_data() {
    noitru_ensure_dir();
    return load_json(NOITRU_RICE, [
        'settings'=>['sang_grams'=>0,'trua_grams'=>180,'toi_grams'=>180],
        'transactions'=>[],
    ]);
}
function noitru_rice_save(array $data) {
    noitru_ensure_dir();
    save_json(NOITRU_RICE, $data);
}
function noitru_rice_balance(array $data = null) {
    $data = $data ?? noitru_rice_data();
    $balance = 0.0;
    foreach ($data['transactions'] ?? [] as $row) {
        $qty = (float)($row['kg'] ?? 0);
        $balance += ($row['type'] ?? '') === 'in' ? $qty : -$qty;
    }
    $auto = noitru_rice_usage_summary('0000-01-01', '9999-12-31', $data);
    $balance -= (float)($auto['total_kg'] ?? 0);
    return round($balance, 3);
}
function noitru_rice_usage_summary($from, $to, array $riceData = null) {
    $riceData = $riceData ?? noitru_rice_data();
    $settings = array_merge(['sang_grams'=>0,'trua_grams'=>180,'toi_grams'=>180], $riceData['settings'] ?? []);
    $reports = noitru_meal_report_rows(null,(string)$from,(string)$to);
    $stateCache = [];
    $mealDayCache = [];
    $statusIndex = noitru_meal_status_index((string)$from, (string)$to);
    $out = [
        'days'=>[],
        'meals'=>[
            'sang'=>['students'=>0,'kg'=>0.0],
            'trua'=>['students'=>0,'kg'=>0.0],
            'toi'=>['students'=>0,'kg'=>0.0],
        ],
        'total_students'=>0,
        'total_kg'=>0.0,
    ];
    foreach ($reports as $report) {
        $date = $report['date'] ?? '';
        $meal = $report['meal'] ?? '';
        if ($date < $from || $date > $to || !isset($out['meals'][$meal])) continue;
        $stateKey = $date . '|' . $meal;
        if (!isset($stateCache[$stateKey])) $stateCache[$stateKey] = noitru_meal_state($date, $meal)['status'] ?? 'open';
        if ($stateCache[$stateKey] !== 'locked') continue;
        if (!isset($mealDayCache[$date])) {
            if (count($mealDayCache) >= 7) array_shift($mealDayCache);
            $mealDayCache[$date] = $statusIndex === null ? noitru_meals_for_date($date) : noitru_meal_status_day($statusIndex, $date);
        }
        $counts = noitru_meal_report_effective_counts($report, $date, $meal, $mealDayCache[$date]);
        $students = $counts['eat'];
        $kg = round($students * (float)($settings[$meal . '_grams'] ?? 0) / 1000, 3);
        if (!isset($out['days'][$date])) {
            $out['days'][$date] = [
                'sang'=>['students'=>0,'kg'=>0.0],
                'trua'=>['students'=>0,'kg'=>0.0],
                'toi'=>['students'=>0,'kg'=>0.0],
                'students'=>0,
                'kg'=>0.0,
            ];
        }
        $out['days'][$date][$meal]['students'] += $students;
        $out['days'][$date][$meal]['kg'] = round($out['days'][$date][$meal]['kg'] + $kg, 3);
        $out['days'][$date]['students'] += $students;
        $out['days'][$date]['kg'] = round($out['days'][$date]['kg'] + $kg, 3);
        $out['meals'][$meal]['students'] += $students;
        $out['meals'][$meal]['kg'] = round($out['meals'][$meal]['kg'] + $kg, 3);
        $out['total_students'] += $students;
        $out['total_kg'] = round($out['total_kg'] + $kg, 3);
    }
    ksort($out['days']);
    return $out;
}

/* —— Attendance —— */
function noitru_att_all() {
    noitru_ensure_dir();
    return load_json(NOITRU_ATT, []);
}
function noitru_att_for($date, $shift) {
    $out = [];
    foreach (noitru_att_all() as $a) {
        if (($a['date'] ?? '') === $date && ($a['shift'] ?? '') === $shift)
            $out[$a['student_id'] ?? ''] = $a;
    }
    return $out;
}
function noitru_att_upsert(array $row) {
    $rows = noitru_att_all();
    $date = $row['date'] ?? '';
    $shift = $row['shift'] ?? '';
    $sid = $row['student_id'] ?? '';
    $found = false;
    foreach ($rows as &$a) {
        if (($a['date'] ?? '') === $date && ($a['shift'] ?? '') === $shift && ($a['student_id'] ?? '') === $sid) {
            $a = array_merge($a, $row);
            $a['updated_at'] = noitru_now();
            $found = true;
            break;
        }
    }
    unset($a);
    if (!$found) {
        $row['id'] = noitru_uid('at');
        $row['created_at'] = noitru_now();
        $rows[] = $row;
    }
    save_json(NOITRU_ATT, $rows);
}
function noitru_att_reports_all() {
    noitru_ensure_dir();
    return load_json(NOITRU_ATT_REPORTS, []);
}

/**
 * Các lần điểm danh đã chốt gần nhất theo đúng thứ tự buổi được cấu hình.
 * Không suy đoán bằng tên/mã ca cố định vì quản trị có thể đổi hoặc thêm buổi.
 */
function noitru_att_recent_reports($limit = 3, $studentIds = null, $scopeTotal = null, $untilDate = null) {
    require_once __DIR__ . '/noitru_att_shifts.php';
    $limit = max(1, (int)$limit);
    $untilDate = $untilDate ?: date('Y-m-d');
    $shiftMeta = [];
    foreach (noitru_att_shifts_all() as $shift) {
        $id = (string)($shift['id'] ?? '');
        if ($id === '') continue;
        $shiftMeta[$id] = [
            'label'=>(string)($shift['label'] ?? $id),
            'sort'=>(int)($shift['sort'] ?? 0),
        ];
    }
    $shiftMeta['dot_xuat'] = $shiftMeta['dot_xuat'] ?? ['label'=>'Điểm danh đột xuất','sort'=>999];

    $allReports = noitru_att_reports_all();
    if (!$allReports && $scopeTotal !== null && (int)$scopeTotal > 0 && noitru_att_all()) {
        noitru_att_ensure_legacy_reports((int)$scopeTotal);
        $allReports = noitru_att_reports_all();
    }
    $reports = array_values(array_filter($allReports, static function ($row) use ($untilDate) {
        $date = (string)($row['date'] ?? '');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $date <= $untilDate && trim((string)($row['shift'] ?? '')) !== '';
    }));
    usort($reports, static function ($a, $b) use ($shiftMeta) {
        $dateCompare = strcmp((string)($b['date'] ?? ''), (string)($a['date'] ?? ''));
        if ($dateCompare !== 0) return $dateCompare;
        $aShift = (string)($a['shift'] ?? '');
        $bShift = (string)($b['shift'] ?? '');
        $sortCompare = ($shiftMeta[$bShift]['sort'] ?? 0) <=> ($shiftMeta[$aShift]['sort'] ?? 0);
        if ($sortCompare !== 0) return $sortCompare;
        return strcmp((string)($b['updated_at'] ?? $b['created_at'] ?? ''), (string)($a['updated_at'] ?? $a['created_at'] ?? ''));
    });

    $studentMap = is_array($studentIds) ? array_fill_keys(array_map('strval', $studentIds), true) : null;
    $scopeTotal = $scopeTotal === null ? null : max(0, (int)$scopeTotal);
    $exceptions = $studentMap === null ? [] : noitru_att_all();
    $out = [];
    $seen = [];
    foreach ($reports as $report) {
        $date = (string)$report['date'];
        $shift = (string)$report['shift'];
        $key = $date . '|' . $shift;
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $counts = ['present'=>0,'absent'=>0,'late'=>0,'excused'=>0];
        if ($studentMap === null) {
            foreach ($counts as $status => $_) $counts[$status] = max(0, (int)($report[$status] ?? 0));
            $total = max(0, (int)($report['total'] ?? array_sum($counts)));
            $present = $counts['present'] + $counts['late'];
        } else {
            foreach ($exceptions as $row) {
                if (($row['date'] ?? '') !== $date || ($row['shift'] ?? '') !== $shift) continue;
                if (!isset($studentMap[(string)($row['student_id'] ?? '')])) continue;
                $status = (string)($row['status'] ?? 'present');
                if (isset($counts[$status])) $counts[$status]++;
            }
            $total = $scopeTotal ?? count($studentMap);
            $present = max(0, $total - $counts['absent'] - $counts['excused']);
            $counts['present'] = max(0, $present - $counts['late']);
        }
        $out[] = [
            'date'=>$date,
            'shift'=>$shift,
            'shift_label'=>$shiftMeta[$shift]['label'] ?? $shift,
            'present'=>$present,
            'absent'=>$counts['absent'],
            'excused'=>$counts['excused'],
            'late'=>$counts['late'],
            'total'=>$total,
            'by'=>trim((string)($report['by'] ?? $report['saved_by'] ?? '')),
            'saved_by'=>trim((string)($report['saved_by'] ?? '')),
            'updated_at'=>(string)($report['updated_at'] ?? $report['created_at'] ?? ''),
        ];
        if (count($out) >= $limit) break;
    }
    return $out;
}
function noitru_att_report_for($date, $shift) {
    foreach (noitru_att_reports_all() as $report) {
        if (($report['date'] ?? '') === $date && ($report['shift'] ?? '') === $shift) return $report;
    }
    return null;
}
function noitru_att_ensure_legacy_reports($schoolTotal) {
    $schoolTotal=max(0,(int)$schoolTotal);if($schoolTotal===0)return 0;
    $reports=noitru_att_reports_all();$known=[];foreach($reports as $report)$known[($report['date']??'').'|'.($report['shift']??'')]=true;
    $groups=[];foreach(noitru_att_all() as $row){$date=(string)($row['date']??'');$shift=(string)($row['shift']??'');if($date===''||$shift==='')continue;$key=$date.'|'.$shift;if(isset($known[$key]))continue;if(!isset($groups[$key]))$groups[$key]=['date'=>$date,'shift'=>$shift,'present'=>0,'absent'=>0,'late'=>0,'excused'=>0,'by'=>$row['by']??'','saved_by'=>$row['saved_by']??'','created_at'=>$row['created_at']??noitru_now()];$status=$row['status']??'present';if(isset($groups[$key][$status]))$groups[$key][$status]++;}
    $added=0;foreach($groups as $group){$nonPresent=(int)$group['absent']+(int)$group['late']+(int)$group['excused'];$group['present']=max((int)$group['present'],$schoolTotal-$nonPresent);$group['total']=$group['present']+$nonPresent;$group['id']=noitru_uid('atr');$group['updated_at']=noitru_now();$reports[]=$group;$added++;}
    if($added)save_json(NOITRU_ATT_REPORTS,$reports);return $added;
}
function noitru_att_save_report($date, $shift, array $records, array $meta = []) {
    $date = trim((string)$date); $shift = trim((string)$shift);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $shift === '') return false;
    noitru_ensure_dir();$lock=fopen(NOITRU_DIR.'/.attendance.lock','c');if($lock===false||!flock($lock,LOCK_EX)){if(is_resource($lock))fclose($lock);return false;}
    $now = noitru_now(); $counts = ['present'=>0,'absent'=>0,'late'=>0,'excused'=>0];
    $exceptions = [];
    foreach ($records as $record) {
        $sid = trim((string)($record['student_id'] ?? ''));
        $status = (string)($record['status'] ?? 'present');
        if ($sid === '' || !isset($counts[$status])) continue;
        $counts[$status]++;
        if ($status === 'present') continue;
        $record['date']=$date; $record['shift']=$shift; $record['student_id']=$sid;
        $record['id']=$record['id']??noitru_uid('at'); $record['updated_at']=$now;
        $record['created_at']=$record['created_at']??$now; $exceptions[]=$record;
    }
    $rows = array_values(array_filter(noitru_att_all(), fn($row) => ($row['date']??'') !== $date || ($row['shift']??'') !== $shift));
    $savedAttendance=save_json(NOITRU_ATT, array_merge($rows, $exceptions));
    $reports = noitru_att_reports_all(); $found = false;
    foreach ($reports as &$report) {
        if (($report['date']??'') !== $date || ($report['shift']??'') !== $shift) continue;
        $createdAt=$report['created_at']??$now;
        $report=array_merge($report,$meta,$counts,['date'=>$date,'shift'=>$shift,'total'=>array_sum($counts),'created_at'=>$createdAt,'updated_at'=>$now]);
        $found=true; break;
    }
    unset($report);
    if (!$found) $reports[]=array_merge($meta,$counts,['id'=>noitru_uid('atr'),'date'=>$date,'shift'=>$shift,'total'=>array_sum($counts),'created_at'=>$now,'updated_at'=>$now]);
    $savedReport=save_json(NOITRU_ATT_REPORTS, $reports);
    flock($lock,LOCK_UN);fclose($lock);
    return $savedAttendance&&$savedReport;
}
function noitru_att_delete(array $dates, $shift = null) {
    $dates = array_values(array_unique(array_filter(array_map('trim', $dates), function ($date) {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date);
    })));
    if (!$dates) return 0;

    $dateMap = array_fill_keys($dates, true);
    $shift = $shift !== null ? trim((string)$shift) : null;
    $rows = noitru_att_all();
    $kept = [];
    $deleted = 0;
    foreach ($rows as $row) {
        $matchesDate = isset($dateMap[$row['date'] ?? '']);
        $matchesShift = $shift === null || $shift === '' || ($row['shift'] ?? '') === $shift;
        if ($matchesDate && $matchesShift) {
            $deleted++;
            continue;
        }
        $kept[] = $row;
    }
    if ($deleted > 0) save_json(NOITRU_ATT, $kept);
    $reports=noitru_att_reports_all();$keptReports=[];$deletedReports=0;
    foreach($reports as $report){$matchesDate=isset($dateMap[$report['date']??'']);$matchesShift=$shift===null||$shift===''||($report['shift']??'')===$shift;if($matchesDate&&$matchesShift){$deletedReports++;continue;}$keptReports[]=$report;}
    if($deletedReports>0)save_json(NOITRU_ATT_REPORTS,$keptReports);
    return max($deleted,$deletedReports);
}

/** Chuẩn hóa giới tính dùng cho các quy tắc phân công trực. */
function noitru_gender_is_male($gender) {
    $value = function_exists('mb_strtolower')
        ? mb_strtolower(trim((string)$gender), 'UTF-8')
        : strtolower(trim((string)$gender));
    return in_array($value, ['nam','male','m','1'], true);
}

/* —— Duty —— */
function noitru_duty_all() {
    noitru_ensure_dir();
    return load_json(NOITRU_DUTY, []);
}
function noitru_duty_save(array $data) {
    $rows = noitru_duty_all();
    $id = $data['id'] ?? '';
    $found = false;
    foreach ($rows as &$r) {
        if (($r['id'] ?? '') === $id) {
            $r = array_merge($r, $data);
            $found = true;
            break;
        }
    }
    unset($r);
    if (!$found) {
        $id = noitru_uid('du');
        $data['id'] = $id;
        $data['created_at'] = noitru_now();
        $rows[] = $data;
    }
    save_json(NOITRU_DUTY, $rows);
    return $id;
}
/**
 * Thay toàn bộ lựa chọn trong ma trận của một tháng cho danh sách trực hiện tại.
 * Các lượt của người đã rời danh sách trực và các tháng khác được giữ nguyên.
 */
function noitru_duty_replace_roster_month($month, array $selectedByTeacher, array $rosterMap, $by = '') {
    if (!preg_match('/^\\d{4}-\\d{2}$/', (string)$month)) return false;
    noitru_ensure_dir();
    $lock = fopen(NOITRU_DIR . '/.duty.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        return false;
    }
    try {
        $rows = noitru_duty_all();
        $existing = [];
        $kept = [];
        foreach ($rows as $row) {
            $date = (string)($row['date'] ?? '');
            $teacherId = (string)($row['teacher_id'] ?? '');
            if (str_starts_with($date, $month . '-') && isset($rosterMap[$teacherId])) {
                $existing[$teacherId . '|' . $date] = $row;
                continue;
            }
            $kept[] = $row;
        }
        foreach ($selectedByTeacher as $teacherId => $dates) {
            $teacherId = (string)$teacherId;
            if (!isset($rosterMap[$teacherId]) || !is_array($dates)) continue;
            foreach (array_values(array_unique(array_map('strval', $dates))) as $date) {
                if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date) || !str_starts_with($date, $month . '-')) continue;
                $key = $teacherId . '|' . $date;
                $row = $existing[$key] ?? [
                    'id'=>noitru_uid('du'),
                    'created_at'=>noitru_now(),
                    'note'=>'',
                ];
                $row['date'] = $date;
                $row['shift'] = 'ngay';
                $row['teacher_id'] = $teacherId;
                $row['teacher_name'] = (string)$rosterMap[$teacherId];
                $row['updated_by'] = (string)$by;
                $row['updated_at'] = noitru_now();
                $kept[] = $row;
            }
        }
        return save_json(NOITRU_DUTY, array_values($kept));
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
function noitru_duty_delete($id) {
    save_json(NOITRU_DUTY, array_values(array_filter(noitru_duty_all(), fn($r) => ($r['id'] ?? '') !== $id)));
}
function noitru_duty_swap_requests_all(): array {
    noitru_ensure_dir();
    $rows = load_json(NOITRU_DUTY_SWAP_REQUESTS, []);
    usort($rows, fn($a,$b) => strcmp((string)($b['created_at']??''), (string)($a['created_at']??'')));
    return $rows;
}
function noitru_duty_swap_request_create(string $requesterId, string $requesterName, string $sourceDutyId, string $targetDutyId, string $reason=''): array {
    if ($requesterId==='' || $sourceDutyId==='' || $targetDutyId==='' || $sourceDutyId===$targetDutyId) return [false,'Thông tin đổi lịch chưa hợp lệ.'];
    $source=$target=null;
    foreach(noitru_duty_all() as $row){if(($row['id']??'')===$sourceDutyId)$source=$row;if(($row['id']??'')===$targetDutyId)$target=$row;}
    if(!$source || !$target || (string)($source['teacher_id']??'')!==$requesterId) return [false,'Không tìm thấy lịch trực của giáo viên đăng ký.'];
    if(($source['date']??'')===($target['date']??'')) return [false,'Hai lịch trực phải thuộc hai ngày khác nhau.'];
    if(($source['date']??'')<date('Y-m-d') || ($target['date']??'')<date('Y-m-d')) return [false,'Chỉ được đăng ký đổi lịch chưa diễn ra.'];
    if((string)($target['teacher_id']??'')===$requesterId) return [false,'Hãy chọn lịch của giáo viên khác.'];
    $rows=noitru_duty_swap_requests_all();
    foreach($rows as $row)if(($row['status']??'')==='pending' && (($row['source_duty_id']??'')===$sourceDutyId || ($row['target_duty_id']??'')===$targetDutyId)) return [false,'Một trong hai lịch trực đang có yêu cầu chờ duyệt.'];
    $rows[]=['id'=>noitru_uid('dsrc'),'requester_id'=>$requesterId,'requester_name'=>$requesterName,'source_duty_id'=>$sourceDutyId,'source_date'=>$source['date']??'','source_teacher_id'=>$source['teacher_id']??'','source_teacher_name'=>$source['teacher_name']??'','target_duty_id'=>$targetDutyId,'target_date'=>$target['date']??'','target_teacher_id'=>$target['teacher_id']??'','target_teacher_name'=>$target['teacher_name']??'','reason'=>trim($reason),'status'=>'pending','created_at'=>noitru_now()];
    return [save_json(NOITRU_DUTY_SWAP_REQUESTS,$rows),'Đã gửi yêu cầu đổi lịch trực để chờ duyệt.'];
}
function noitru_duty_swap_request_decide(string $id, string $decision, string $by, string $note=''): array {
    if(!in_array($decision,['approved','rejected'],true)) return [false,'Quyết định không hợp lệ.'];
    noitru_ensure_dir();$lock=fopen(NOITRU_DIR.'/.duty.lock','c');if($lock===false||!flock($lock,LOCK_EX)){if(is_resource($lock))fclose($lock);return [false,'Lịch trực đang được cập nhật, vui lòng thử lại.'];}
    try{
        $requests=noitru_duty_swap_requests_all();$requestIndex=null;
        foreach($requests as $i=>$request)if(($request['id']??'')===$id){$requestIndex=$i;break;}
        if($requestIndex===null || ($requests[$requestIndex]['status']??'')!=='pending') return [false,'Yêu cầu không còn ở trạng thái chờ duyệt.'];
        if(!noitru_duty_swap_can_decide($requests[$requestIndex])) return [false,'Bạn không được phân công quản lý trực của ngày nguồn hoặc ngày đích của yêu cầu này.'];
        if($decision==='approved'){
            $duties=noitru_duty_all();$sourceIndex=$targetIndex=null;
            foreach($duties as $i=>$row){if(($row['id']??'')===($requests[$requestIndex]['source_duty_id']??''))$sourceIndex=$i;if(($row['id']??'')===($requests[$requestIndex]['target_duty_id']??''))$targetIndex=$i;}
            if($sourceIndex===null||$targetIndex===null) return [false,'Lịch trực gốc đã thay đổi hoặc bị xóa.'];
            if(($duties[$sourceIndex]['date']??'')!==($requests[$requestIndex]['source_date']??'')||($duties[$targetIndex]['date']??'')!==($requests[$requestIndex]['target_date']??'')||($duties[$sourceIndex]['teacher_id']??'')!==($requests[$requestIndex]['source_teacher_id']??'')||($duties[$targetIndex]['teacher_id']??'')!==($requests[$requestIndex]['target_teacher_id']??'')) return [false,'Lịch trực đã thay đổi; không thể duyệt yêu cầu cũ.'];
            foreach($duties as $i=>$row){if($i===$sourceIndex||$i===$targetIndex)continue;if((($row['date']??'')===($duties[$sourceIndex]['date']??'')&&($row['teacher_id']??'')===($duties[$targetIndex]['teacher_id']??''))||(($row['date']??'')===($duties[$targetIndex]['date']??'')&&($row['teacher_id']??'')===($duties[$sourceIndex]['teacher_id']??'')))return [false,'Không thể duyệt vì một giáo viên đã có lịch trực trong ngày sau khi đổi.'];}
            [$duties[$sourceIndex]['teacher_id'],$duties[$targetIndex]['teacher_id']]=[$duties[$targetIndex]['teacher_id'],$duties[$sourceIndex]['teacher_id']];
            [$duties[$sourceIndex]['teacher_name'],$duties[$targetIndex]['teacher_name']]=[$duties[$targetIndex]['teacher_name'],$duties[$sourceIndex]['teacher_name']];
            $duties[$sourceIndex]['note']='Đổi lịch đã duyệt: '.($requests[$requestIndex]['requester_name']??'');$duties[$targetIndex]['note']=$duties[$sourceIndex]['note'];
            $duties[$sourceIndex]['updated_at']=$duties[$targetIndex]['updated_at']=noitru_now();
            if(!save_json(NOITRU_DUTY,$duties)) return [false,'Không cập nhật được lịch trực.'];
        }
        $requests[$requestIndex]['status']=$decision;$requests[$requestIndex]['decision_by']=$by;$requests[$requestIndex]['decision_note']=trim($note);$requests[$requestIndex]['decided_at']=noitru_now();
        return [save_json(NOITRU_DUTY_SWAP_REQUESTS,$requests),$decision==='approved'?'Đã duyệt và cập nhật lịch trực.':'Đã từ chối yêu cầu đổi lịch.'];
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}

function noitru_duty_swap_request_delete(string $id): array {
    if ($id==='') return [false,'Yêu cầu đổi lịch không hợp lệ.'];
    noitru_ensure_dir();$lock=fopen(NOITRU_DIR.'/.duty.lock','c');
    if($lock===false||!flock($lock,LOCK_EX)){if(is_resource($lock))fclose($lock);return [false,'Dữ liệu đổi lịch đang được cập nhật, vui lòng thử lại.'];}
    try{
        $requests=noitru_duty_swap_requests_all();
        $kept=array_values(array_filter($requests,fn($request)=>(string)($request['id']??'')!==$id));
        if(count($kept)===count($requests)) return [false,'Không tìm thấy yêu cầu đổi lịch.'];
        return [save_json(NOITRU_DUTY_SWAP_REQUESTS,$kept),'Đã xóa yêu cầu đổi lịch trực.'];
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}

/* —— Biên bản trực nội trú hằng ngày —— */
function noitru_duty_reports_all() {
    noitru_ensure_dir();
    return load_json(NOITRU_DUTY_REPORTS, []);
}
function noitru_duty_report_for_date($date) {
    foreach (noitru_duty_reports_all() as $row) {
        if (($row['date'] ?? '') === $date) return $row;
    }
    return null;
}
function noitru_duty_report_lock_settings(): array {
    noitru_ensure_dir();
    return array_merge([
        'auto_lock_enabled' => false,
        'auto_lock_after_days' => 1,
        'lock_time' => '06:00',
    ], load_json(NOITRU_DUTY_REPORT_SETTINGS, []));
}
function noitru_duty_report_lock_settings_save(array $data): bool {
    noitru_ensure_dir();
    $settings = [
        'auto_lock_enabled' => !empty($data['auto_lock_enabled']),
        'auto_lock_after_days' => max(1, min(30, (int)($data['auto_lock_after_days'] ?? 1))),
        'lock_time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($data['lock_time'] ?? ''))
            ? (string)$data['lock_time'] : '06:00',
        'updated_by' => trim((string)($data['updated_by'] ?? '')),
        'updated_at' => noitru_now(),
    ];
    return save_json(NOITRU_DUTY_REPORT_SETTINGS, $settings);
}
function noitru_duty_report_lock_status(string $date, ?array $report = null): array {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return ['locked'=>false, 'source'=>'invalid', 'locked_at'=>null];
    $report = $report ?? noitru_duty_report_for_date($date) ?? [];
    $override = (string)($report['lock_override'] ?? '');
    if ($override === 'locked') return ['locked'=>true, 'source'=>'manual', 'locked_at'=>$report['locked_at'] ?? null];
    if ($override === 'unlocked') return ['locked'=>false, 'source'=>'manual', 'locked_at'=>null];
    $settings = noitru_duty_report_lock_settings();
    if (empty($settings['auto_lock_enabled'])) return ['locked'=>false, 'source'=>'open', 'locked_at'=>null];
    $days = max(1, (int)($settings['auto_lock_after_days'] ?? 1));
    $time = (string)($settings['lock_time'] ?? '06:00');
    $lockAt = strtotime($date . ' +' . $days . ' days ' . $time);
    return ['locked'=>time() >= $lockAt, 'source'=>'automatic', 'locked_at'=>date('c', $lockAt)];
}
function noitru_duty_report_set_lock(string $date, bool $locked, string $by = ''): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return false;
    $rows = noitru_duty_reports_all();
    $found = false;
    foreach ($rows as $index => $row) {
        if (($row['date'] ?? '') !== $date) continue;
        $rows[$index]['lock_override'] = $locked ? 'locked' : 'unlocked';
        $rows[$index]['locked_at'] = $locked ? noitru_now() : null;
        $rows[$index]['locked_by'] = trim($by);
        $found = true;
        break;
    }
    if (!$found) $rows[] = [
        'id'=>noitru_uid('bbtruc'), 'date'=>$date, 'lock_override'=>$locked?'locked':'unlocked',
        'locked_at'=>$locked?noitru_now():null, 'locked_by'=>trim($by), 'created_at'=>noitru_now(),
    ];
    usort($rows, fn($a,$b) => strcmp((string)($b['date']??''), (string)($a['date']??'')));
    return save_json(NOITRU_DUTY_REPORTS, $rows);
}
function noitru_duty_report_save(array $data) {
    $rows = noitru_duty_reports_all();
    $date = trim((string)($data['date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return false;
    $clean = ['date'=>$date];
    foreach (['location','shift_label','discipline','hygiene','safety','health','incidents','assessment','handover'] as $key) {
        $clean[$key] = trim((string)($data[$key] ?? ''));
    }
    $clean['updated_by'] = trim((string)($data['updated_by'] ?? ''));
    $clean['updated_at'] = noitru_now();
    $found = false;
    foreach ($rows as $index=>$row) {
        if (($row['date'] ?? '') !== $date) continue;
        $clean['created_at'] = $row['created_at'] ?? noitru_now();
        $rows[$index] = array_merge($row, $clean);
        $found = true;
        break;
    }
    if (!$found) {
        $clean['id'] = noitru_uid('bbtruc');
        $clean['created_at'] = noitru_now();
        $rows[] = $clean;
    }
    usort($rows, fn($a,$b) => strcmp((string)($b['date']??''), (string)($a['date']??'')));
    return save_json(NOITRU_DUTY_REPORTS, $rows);
}
function noitru_duty_for_month($month) {
    $rows = array_values(array_filter(noitru_duty_all(), fn($row) =>
        str_starts_with((string)($row['date'] ?? ''), $month . '-')
    ));
    usort($rows, static function ($a, $b) {
        $dateCompare = strcmp((string)($a['date'] ?? ''), (string)($b['date'] ?? ''));
        return $dateCompare !== 0 ? $dateCompare : csdl_compare_person_names(
            $a['teacher_name'] ?? '',
            $b['teacher_name'] ?? ''
        );
    });
    return $rows;
}
function noitru_duty_delete_month($month) {
    $rows = noitru_duty_all();
    $kept = array_values(array_filter($rows, fn($row) =>
        !str_starts_with((string)($row['date'] ?? ''), $month . '-')
    ));
    $deleted = count($rows) - count($kept);
    if ($deleted > 0) save_json(NOITRU_DUTY, $kept);
    return $deleted;
}
function noitru_duty_settings() {
    noitru_ensure_dir();
    return array_merge([
        'people_per_day' => 3,
        'max_per_month' => 4,
        'max_male_per_day' => 0,
        'start_time' => '06:00',
        'end_time' => '06:00',
    ], load_json(NOITRU_DUTY_SETTINGS, []));
}
function noitru_duty_settings_save(array $data) {
    $settings = noitru_duty_settings();
    $settings['people_per_day'] = max(1, min(20, (int)($data['people_per_day'] ?? 3)));
    $settings['max_per_month'] = max(1, min(31, (int)($data['max_per_month'] ?? 4)));
    // 0 = không giới hạn; số dương là tối đa nam trong một ca/ngày.
    $settings['max_male_per_day'] = max(0, min(20, (int)($data['max_male_per_day'] ?? 0)));
    foreach (['start_time','end_time'] as $key) {
        $value = trim((string)($data[$key] ?? $settings[$key]));
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value)) $settings[$key] = $value;
    }
    save_json(NOITRU_DUTY_SETTINGS, $settings);
    return $settings;
}
function noitru_duty_managers_all() {
    noitru_ensure_dir();
    return load_json(NOITRU_DUTY_MANAGERS, []);
}
function noitru_duty_manager_for_date($date) {
    foreach (noitru_duty_managers_all() as $row) {
        if (($row['date'] ?? '') === $date) return $row;
    }
    return null;
}
function noitru_duty_manager_save($date, array $teacherIds, array $teacherMap, $note = '') {
    $rows = noitru_duty_managers_all();
    $teacherIds = array_values(array_unique(array_filter($teacherIds, fn($id) => isset($teacherMap[$id]))));
    $record = [
        'date' => $date,
        'teacher_ids' => $teacherIds,
        'teacher_names' => array_values(array_map(fn($id) => $teacherMap[$id], $teacherIds)),
        'note' => trim((string)$note),
        'updated_at' => noitru_now(),
    ];
    $found = false;
    foreach ($rows as $i=>$row) {
        if (($row['date'] ?? '') !== $date) continue;
        if ($teacherIds || $record['note'] !== '') $rows[$i] = $record;
        else unset($rows[$i]);
        $found = true;
        break;
    }
    if (!$found && ($teacherIds || $record['note'] !== '')) $rows[] = $record;
    save_json(NOITRU_DUTY_MANAGERS, array_values($rows));
}
function noitru_duty_groups_all() {
    noitru_ensure_dir();
    return load_json(NOITRU_DUTY_GROUPS, []);
}
function noitru_duty_group_save($name, array $teacherIds, array $teacherMap) {
    $name = trim((string)$name);
    if ($name === '') throw new InvalidArgumentException('Tên nhóm trực không được để trống.');
    $teacherIds = array_values(array_unique(array_filter($teacherIds, fn($id) => isset($teacherMap[$id]))));
    $rows = noitru_duty_groups_all();
    $rows[] = [
        'id' => noitru_uid('dg'),
        'name' => $name,
        'teacher_ids' => $teacherIds,
        'teacher_names' => array_values(array_map(fn($id) => $teacherMap[$id], $teacherIds)),
        'created_at' => noitru_now(),
    ];
    save_json(NOITRU_DUTY_GROUPS, $rows);
}
function noitru_duty_group_delete($id) {
    save_json(NOITRU_DUTY_GROUPS, array_values(array_filter(noitru_duty_groups_all(), fn($row) => ($row['id'] ?? '') !== $id)));
}
function noitru_duty_roster_all(array $teacherMap = []) {
    noitru_ensure_dir();
    if (!is_file(NOITRU_DUTY_ROSTER)) {
        $rows = [];
        foreach ($teacherMap as $teacherId=>$teacherName) {
            $rows[] = ['teacher_id'=>$teacherId, 'teacher_name'=>$teacherName, 'max_per_month'=>0, 'note'=>''];
        }
        return $rows;
    }
    $rows = load_json(NOITRU_DUTY_ROSTER, []);
    $out = [];
    foreach ($rows as $row) {
        $teacherId = (string)($row['teacher_id'] ?? '');
        if ($teacherId === '' || ($teacherMap && !isset($teacherMap[$teacherId]))) continue;
        $row['teacher_name'] = $teacherMap[$teacherId] ?? ($row['teacher_name'] ?? '');
        $row['max_per_month'] = max(0, (int)($row['max_per_month'] ?? 0));
        $row['note'] = trim((string)($row['note'] ?? ''));
        $out[] = $row;
    }
    usort($out, fn($a,$b) => csdl_compare_person_names((string)($a['teacher_name'] ?? ''), (string)($b['teacher_name'] ?? '')));
    return $out;
}
function noitru_duty_roster_save($teacherId, array $teacherMap, $maxPerMonth = 0, $note = '') {
    $teacherId = trim((string)$teacherId);
    if (!isset($teacherMap[$teacherId])) throw new InvalidArgumentException('Giáo viên không hợp lệ.');
    $rows = noitru_duty_roster_all($teacherMap);
    $record = [
        'teacher_id'=>$teacherId,
        'teacher_name'=>$teacherMap[$teacherId],
        'max_per_month'=>max(0, min(31, (int)$maxPerMonth)),
        'note'=>trim((string)$note),
        'updated_at'=>noitru_now(),
    ];
    $found = false;
    foreach ($rows as $i=>$row) {
        if (($row['teacher_id'] ?? '') !== $teacherId) continue;
        $rows[$i] = array_merge($row, $record);
        $found = true;
        break;
    }
    if (!$found) $rows[] = $record;
    save_json(NOITRU_DUTY_ROSTER, array_values($rows));
}
function noitru_duty_roster_delete($teacherId, array $teacherMap = []) {
    $rows = noitru_duty_roster_all($teacherMap);
    save_json(NOITRU_DUTY_ROSTER, array_values(array_filter($rows, fn($row) => ($row['teacher_id'] ?? '') !== $teacherId)));
}

/* —— Health —— */
function noitru_health_all() {
    noitru_ensure_dir();
    return load_json(NOITRU_HEALTH, []);
}
function noitru_health_for_range(string $from, string $to): array {
    require_once __DIR__ . '/database_health.php';
    if (cds_health_read_effective()) {
        try { return cds_health_sql_range($from, $to); }
        catch (Throwable $e) { error_log('[CDS health SQL read fallback] ' . $e->getMessage()); }
    }
    return array_values(array_filter(noitru_health_all(), static fn($row) =>
        ($row['date'] ?? '') >= $from && ($row['date'] ?? '') <= $to));
}
function noitru_health_save(array $data) {
    require_once __DIR__ . '/database_health.php';
    $lock = cds_health_file_lock();
    try {
    $wasPending = cds_health_pending();
    cds_health_pending_mark();
    $rows = noitru_health_all();
    $id = $data['id'] ?? '';
    $found = false;
    foreach ($rows as &$r) {
        if (($r['id'] ?? '') === $id) {
            $r = array_merge($r, $data);
            $r['updated_at'] = noitru_now();
            $found = true;
            break;
        }
    }
    unset($r);
    if (!$found) {
        $id = noitru_uid('he');
        $data['id'] = $id;
        $data['created_at'] = noitru_now();
        $rows[] = $data;
    }
    if (!save_json(NOITRU_HEALTH, $rows)) throw new RuntimeException('Không lưu được hồ sơ y tế JSON.');
    $saved = null;
    foreach ($rows as $row) if (($row['id'] ?? '') === $id) { $saved = $row; break; }
    cds_health_shadow_row($saved, (string)$id, $wasPending);
    return $id;
    } finally { cds_health_file_unlock($lock); }
}
function noitru_health_delete($id) {
    require_once __DIR__ . '/database_health.php';
    $lock = cds_health_file_lock();
    try {
        $wasPending = cds_health_pending();
        cds_health_pending_mark();
        if (!save_json(NOITRU_HEALTH, array_values(array_filter(noitru_health_all(), fn($r) => ($r['id'] ?? '') !== $id)))) {
            throw new RuntimeException('Không lưu được hồ sơ y tế JSON.');
        }
        cds_health_shadow_row(null, (string)$id, $wasPending);
    } finally { cds_health_file_unlock($lock); }
}

function noitru_medicines_all() {
    noitru_ensure_dir();
    $rows = load_json(NOITRU_MEDICINES, []);
    return array_values(array_filter($rows, fn($row) => !isset($row['active']) || !empty($row['active'])));
}
function noitru_medicines_save_all(array $rows) {
    noitru_ensure_dir();
    if (!save_json(NOITRU_MEDICINES, array_values($rows))) throw new RuntimeException('Không lưu được kho thuốc.');
}
function noitru_medicine_find($id) {
    foreach (noitru_medicines_all() as $row) if (($row['id'] ?? '') === $id) return $row;
    return null;
}
function noitru_medicine_save(array $data) {
    $rows = load_json(NOITRU_MEDICINES, []);
    $id = trim($data['id'] ?? '');
    $found = false;
    foreach ($rows as &$row) {
        if (($row['id'] ?? '') !== $id || $id === '') continue;
        $row = array_merge($row, $data, ['updated_at'=>noitru_now()]);
        $found = true;
        break;
    }
    unset($row);
    if (!$found) {
        $data['id'] = $id ?: noitru_uid('med');
        $data['active'] = true;
        $data['created_at'] = noitru_now();
        $rows[] = $data;
    }
    noitru_medicines_save_all($rows);
    return $data['id'] ?? $id;
}
function noitru_medicine_adjust($id, $delta, $type, $note = '', $by = '') {
    $rows = load_json(NOITRU_MEDICINES, []);
    $changed = null;
    foreach ($rows as &$row) {
        if (($row['id'] ?? '') !== $id || empty($row['active'])) continue;
        $before = max(0, (int)($row['quantity'] ?? 0));
        $after = max(0, $before + (int)$delta);
        if ((int)$delta < 0 && $after !== $before + (int)$delta) throw new RuntimeException('Số lượng thuốc trong kho không đủ.');
        $row['quantity'] = $after;
        $row['updated_at'] = noitru_now();
        $changed = ['before'=>$before, 'after'=>$after, 'medicine'=>$row];
        break;
    }
    unset($row);
    if (!$changed) throw new RuntimeException('Không tìm thấy thuốc trong kho.');
    noitru_medicines_save_all($rows);
    $tx = load_json(NOITRU_MEDICINE_TX, []);
    $tx[] = ['id'=>noitru_uid('mtx'),'medicine_id'=>$id,'type'=>$type,'quantity'=>abs((int)$delta),'before'=>$changed['before'],'after'=>$changed['after'],'note'=>$note,'by'=>$by,'created_at'=>noitru_now()];
    if (!save_json(NOITRU_MEDICINE_TX, $tx)) throw new RuntimeException('Không lưu được giao dịch thuốc.');
    return $changed['medicine'];
}
function noitru_medicine_delete($id) {
    $rows = load_json(NOITRU_MEDICINES, []);
    foreach ($rows as &$row) if (($row['id'] ?? '') === $id) { $row['active'] = false; $row['updated_at'] = noitru_now(); }
    unset($row);
    noitru_medicines_save_all($rows);
}
function noitru_medicine_transactions($medicineId = '') {
    noitru_ensure_dir();
    $rows = load_json(NOITRU_MEDICINE_TX, []);
    if ($medicineId !== '') $rows = array_values(array_filter($rows, fn($row) => ($row['medicine_id'] ?? '') === $medicineId));
    usort($rows, fn($a,$b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));
    return $rows;
}
/** Tổng hợp kho một lượt; không sắp xếp từng giao dịch khi chỉ cần số lượng. */
function noitru_medicine_totals(): array {
    noitru_ensure_dir();
    $totals = [];
    foreach (load_json(NOITRU_MEDICINE_TX, []) as $tx) {
        $id = (string)($tx['medicine_id'] ?? '');
        $type=(string)($tx['type']??'');
        if(!in_array($type,['issue','initial','restock','correction_return'],true))continue;
        $key=in_array($type,['issue','correction_return'],true)?'issued':'imported';
        $totals[$id][$key]=($totals[$id][$key]??0)+($type==='correction_return'?-1:1)*(int)($tx['quantity']??0);
    }
    return $totals;
}

/* —— Menus —— */
function noitru_menus_all() {
    noitru_ensure_dir();
    return load_json(NOITRU_MENUS, []);
}
function noitru_menu_for_week($weekStart) {
    foreach (noitru_menus_all() as $m) {
        if (($m['week_start'] ?? '') === $weekStart) return $m;
    }
    return null;
}
function noitru_menu_save(array $data) {
    $rows = noitru_menus_all();
    $ws = $data['week_start'] ?? '';
    $found = false;
    foreach ($rows as &$m) {
        if (($m['week_start'] ?? '') === $ws) {
            $m = array_merge($m, $data);
            $m['updated_at'] = noitru_now();
            $found = true;
            break;
        }
    }
    unset($m);
    if (!$found) {
        $data['id'] = noitru_uid('mn');
        $data['created_at'] = noitru_now();
        $rows[] = $data;
    }
    save_json(NOITRU_MENUS, $rows);
}

function noitru_menu_config() {
    noitru_ensure_dir();
    $data = load_json(NOITRU_MENU_CONFIG, ['dishes'=>[], 'template'=>[]]);
    $data['dishes'] = array_values($data['dishes'] ?? []);
    $data['template'] = $data['template'] ?? [];
    return $data;
}
function noitru_menu_config_save(array $data) {
    noitru_ensure_dir();
    $data['dishes'] = array_values($data['dishes'] ?? []);
    $data['template'] = $data['template'] ?? [];
    save_json(NOITRU_MENU_CONFIG, $data);
}
function noitru_menu_dish_add($name, $category) {
    $name = trim(preg_replace('/\s+/u', ' ', $name));
    $allowed = ['breakfast','meat','vegetable'];
    if ($name === '' || !in_array($category, $allowed, true)) return false;
    $data = noitru_menu_config();
    foreach ($data['dishes'] as $dish) if (mb_strtolower($dish['name'] ?? '') === mb_strtolower($name)) return false;
    $data['dishes'][] = ['id'=>noitru_uid('dish'), 'name'=>$name, 'category'=>$category, 'created_at'=>noitru_now()];
    noitru_menu_config_save($data);
    return true;
}
function noitru_menu_dish_delete($id) {
    $data = noitru_menu_config();
    $data['dishes'] = array_values(array_filter($data['dishes'], fn($dish)=>($dish['id']??'')!==$id));
    noitru_menu_config_save($data);
}
function noitru_menu_template_save(array $template) {
    $data = noitru_menu_config();
    $data['template'] = $template;
    noitru_menu_config_save($data);
}

function noitru_stats_full($from, $to) {
    $mealSum = ['sang' => 0, 'trua' => 0, 'toi' => 0, 'days' => []];
    foreach (noitru_meal_daily_rows_range((string)$from,(string)$to) as $m) {
        $d = $m['date'] ?? '';
        if ($d < $from || $d > $to) continue;
        if (!isset($mealSum['days'][$d])) $mealSum['days'][$d] = ['sang' => 0, 'trua' => 0, 'toi' => 0];
        foreach (['sang', 'trua', 'toi'] as $b) {
            if (in_array($m[$b] ?? '', ['yes', 'sick', 'guest'], true)) {
                $mealSum[$b]++;
                $mealSum['days'][$d][$b]++;
            }
        }
    }
    ksort($mealSum['days']);
    $attSum = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
    $attendanceReports=noitru_att_reports_all();$attendanceReportKeys=[];
    foreach ($attendanceReports as $a) {
        $d = $a['date'] ?? '';
        if ($d < $from || $d > $to) continue;
        $attendanceReportKeys[$d.'|'.($a['shift']??'')]=true;
        foreach($attSum as $st=>$_)$attSum[$st]+=(int)($a[$st]??0);
    }
    foreach(noitru_att_all() as $a){$d=$a['date']??'';if($d<$from||$d>$to||isset($attendanceReportKeys[$d.'|'.($a['shift']??'')]))continue;$st=$a['status']??'present';if(isset($attSum[$st]))$attSum[$st]++;}
    $exitSum = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
    foreach (noitru_exits_all() as $e) {
        $d = substr($e['from_date'] ?? '', 0, 10);
        if ($d && ($d < $from || $d > $to)) continue;
        $st = $e['status'] ?? 'pending';
        if (isset($exitSum[$st])) $exitSum[$st]++;
    }
    $healthN = 0;
    $healthTypes = ['medicine'=>0,'first_aid'=>0,'hospital'=>0,'family_pickup'=>0,'other'=>0];
    foreach (noitru_health_all() as $h) {
        $d = substr($h['date'] ?? '', 0, 10);
        if ($d >= $from && $d <= $to) {
            $healthN++;
            $type = $h['type'] ?? 'other';
            if (!isset($healthTypes[$type])) $type = 'other';
            $healthTypes[$type]++;
        }
    }
    $dutyN = 0;
    foreach (noitru_duty_all() as $duty) {
        $date = substr($duty['date'] ?? '', 0, 10);
        if ($date >= $from && $date <= $to) $dutyN++;
    }
    $riceUsage = noitru_rice_usage_summary($from, $to, noitru_rice_data());
    $medicineIssued = 0;
    foreach (noitru_medicine_transactions() as $transaction) {
        $date = substr($transaction['created_at'] ?? '', 0, 10);
        if ($date >= $from && $date <= $to && ($transaction['type'] ?? '') === 'issue') $medicineIssued += (int)($transaction['quantity'] ?? 0);
    }
    $daily = [];
    for ($cursor=$from; $cursor<=$to; $cursor=date('Y-m-d', strtotime($cursor.' +1 day'))) {
        $daily[$cursor] = ['meals'=>['sang'=>0,'trua'=>0,'toi'=>0], 'attendance'=>['present'=>0,'absent'=>0,'late'=>0,'excused'=>0], 'exits'=>0, 'health'=>0, 'duty'=>0, 'rice_kg'=>0.0];
    }
    foreach ($mealSum['days'] as $date=>$counts) if (isset($daily[$date])) $daily[$date]['meals'] = array_merge($daily[$date]['meals'], $counts);
    foreach ($attendanceReports as $row) { $date=$row['date']??'';if(!isset($daily[$date]))continue;foreach($daily[$date]['attendance'] as $status=>$_)$daily[$date]['attendance'][$status]+=(int)($row[$status]??0); }
    foreach(noitru_att_all() as $row){$date=$row['date']??'';if(isset($attendanceReportKeys[$date.'|'.($row['shift']??'')]))continue;$status=$row['status']??'present';if(isset($daily[$date]['attendance'][$status]))$daily[$date]['attendance'][$status]++;}
    foreach (noitru_exits_all() as $row) { $date=substr($row['from_date']??'',0,10); if(isset($daily[$date])) $daily[$date]['exits']++; }
    foreach (noitru_health_all() as $row) { $date=substr($row['date']??'',0,10); if(isset($daily[$date])) $daily[$date]['health']++; }
    foreach (noitru_duty_all() as $row) { $date=substr($row['date']??'',0,10); if(isset($daily[$date])) $daily[$date]['duty']++; }
    foreach ($riceUsage['days'] ?? [] as $date=>$row) if(isset($daily[$date])) $daily[$date]['rice_kg']=(float)($row['kg']??0);
    $classes = [];
    foreach (noitru_boarders_live() as $student) { $class=trim($student['class_name']??'') ?: '(Chưa lớp)'; $classes[$class]=($classes[$class]??0)+1; }
    uksort($classes, 'csdl_compare_class_names');
    return [
        'from' => $from, 'to' => $to,
        'boarders' => count(noitru_boarders_live()),
        'meals' => $mealSum,
        'attendance' => $attSum,
        'exits' => $exitSum,
        'health' => $healthN,
        'health_types'=>$healthTypes,
        'duty'=>$dutyN,
        'rice'=>$riceUsage,
        'medicine_issued'=>$medicineIssued,
        'daily'=>$daily,
        'classes'=>$classes,
    ];
}

