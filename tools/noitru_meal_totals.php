<?php
/* Tính lại số suất, gạo và sổ tháng của mọi tháng bằng mã trong một thư mục. Chỉ đọc; kết quả chỉ có con số.
   php noitru_meal_totals.php THU_MUC_WEB TEP_KET_QUA */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
[$root, $out] = [rtrim($argv[1] ?? '', '/'), $argv[2] ?? ''];
if ($root === '' || $out === '' || !is_file($root . '/includes/noitru_store.php')) { fwrite(STDERR, "Thiếu thư mục hoặc tệp kết quả.\n"); exit(2); }
ini_set('memory_limit', '1024M');
set_time_limit(0);
chdir($root);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = $_SERVER['SCRIPT_NAME'] = '/noitru.php';
require $root . '/includes/auth.php';
require_once $root . '/includes/noitru_store.php';
require_once $root . '/includes/noitru_assignment_store.php';
require_once $root . '/includes/noitru_meal_month_export.php';
if (is_file($root . '/includes/noitru_meal_overview.php')) require_once $root . '/includes/noitru_meal_overview.php';
elseif (preg_match('/^function nt_meal_day_overview\(.*?^}\n/sm', (string)file_get_contents($root . '/noitru.php'), $match)) eval($match[0]);
$bep = is_file($root . '/includes/noitru_bep_xlsx.php');
if ($bep) {
    require_once $root . '/includes/noitru_bep_module.php';
    require_once $root . '/includes/noitru_bep_xlsx.php';
}

$months = [];
foreach (noitru_meal_report_rows(null, '2000-01-01', '2100-12-31') as $report) $months[substr((string)$report['date'], 0, 7)] = true;
ksort($months);
$rice = noitru_rice_data();
$result = ['months' => [], 'rice_balance' => round((float)noitru_rice_balance($rice), 3), 'settings' => array_intersect_key(noitru_meal_settings(), array_flip(['sang_lock_time', 'trua_lock_time', 'toi_lock_time']))];
foreach (array_keys($months) as $month) {
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $usage = noitru_rice_usage_summary($from, $to, $rice);
    $summary = noitru_meals_summary($from, $to);
    $row = ['gao_kg' => $usage['total_kg'], 'luot' => $usage['total_students'], 'gao_ngay' => hash('sha256', json_encode($usage['days'])),
        'tong' => $summary['total'], 'tong_ngay' => hash('sha256', json_encode($summary['days'])), 'tong_lop' => hash('sha256', json_encode($summary['classes'])), 'tong_mam' => hash('sha256', json_encode($summary['groups']))];
    $classes = [];
    foreach (noitru_assignment_apply(noitru_boarders_for_month($month)) as $student) if (($student['class_name'] ?? '') !== '') $classes[$student['class_name']][] = $student;
    uksort($classes, 'csdl_compare_class_names');
    $context = nt_xlsx_month_context($month);
    $register = ['sang' => 0, 'trua' => 0, 'toi' => 0];
    foreach ($classes as $class => $students) for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime($day . ' +1 day'))) foreach ($register as $meal => $unused) {
        if (!empty($context['off'][$day . '|' . $meal]) || !isset($context['reported'][$day . '|' . $class . '|' . $meal])) continue;
        foreach ($students as $student) if (nt_xlsx_student_can_count_on($student, $day) && ($context['maps'][$day][$student['id'] ?? ''][$meal] ?? '') === 'yes') $register[$meal]++;
    }
    $row['so_thang'] = $register;
    $xml = '';
    foreach (['breakfast', 'lunch_dinner'] as $type) {
        $xml .= nt_xlsx_school_summary_xml($classes, $month, $type, 'NH', $context);
        foreach ($classes as $class => $students) $xml .= nt_xlsx_sheet_xml($class, $students, $month, $type, 'NH', '', $context);
    }
    $row['excel'] = hash('sha256', $xml);
    unset($xml);
    $overview = [];
    for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
        foreach (nt_meal_day_overview($day, noitru_assignment_apply(noitru_boarders_on_date($day)))['meals'] as $meal => $info) $overview[] = [$day, $meal, $info['state'], $info['total'], $info['eat'], $info['absent'], $info['groups'], $info['missing']];
    }
    $row['ngay'] = hash('sha256', json_encode($overview));
    if ($bep) {
        $row['bep'] = ['sang' => 0, 'trua' => 0, 'toi' => 0];
        foreach (ntb_xlsx_month_context($month)['reports'] as $days) foreach ($days as $meals) foreach ($meals as $meal => $entry) $row['bep'][$meal] += count($entry['eaters']);
    }
    $result['months'][$month] = $row;
}
if (file_put_contents($out, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) exit(3);
chmod($out, 0600);
echo 'DA_TINH ' . count($months) . " tháng\n";
