<?php
require_once __DIR__ . '/noitru_meal_finance.php';
require_once __DIR__ . '/noitru_bep_xlsx.php';

function nt_settlement_month($month): string {
    if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) || !csdl_class_date($month . '-01')) {
        throw new InvalidArgumentException('Tháng quyết toán chưa hợp lệ.');
    }
    return $month;
}

/** Each line contains a CSDL identifier, optional monthly support and optional actual meal cost. */
function nt_settlement_eligible($input): array {
    if (!is_string($input) || strlen($input) > 250000) throw new InvalidArgumentException('Danh sách học sinh không hợp lệ.');
    $students = [];
    foreach (preg_split('/\R/u', trim($input)) ?: [] as $n => $line) {
        if (trim($line) === '') continue;
        $fields = array_map('trim', explode(str_contains($line, "\t") ? "\t" : ';', $line));
        [$id, $support, $actual] = array_pad($fields, 3, '');
        if ($id === '' || count($fields) > 3 || isset($students[$id])) {
            throw new InvalidArgumentException('Mã học sinh thiếu, trùng hoặc sai cấu trúc tại dòng '.($n+1).'.');
        }
        $students[$id] = [
            'support'=>$support === '' ? null : noitru_finance_amount($support, 'Mức hỗ trợ dòng '.($n+1)),
            'actual'=>$actual === '' ? null : noitru_finance_amount($actual, 'Tiền ăn thực chi dòng '.($n+1)),
        ];
    }
    if (!$students) throw new InvalidArgumentException('Cần nhập danh sách học sinh hưởng hỗ trợ.');
    return $students;
}

function nt_settlement_school_totals(array $rows): array {
    $totals = [];
    foreach ($rows as $row) {
        $class = $row['class'];
        $totals[$class] ??= ['students'=>0, 'support'=>0, 'cost'=>0, 'balance'=>0];
        $totals[$class]['students']++;
        foreach (['support','cost','balance'] as $key) $totals[$class][$key] += $row[$key];
    }
    uksort($totals, 'csdl_compare_class_names');
    return $totals;
}

function nt_settlement_meal_hash(array $context): string {
    return hash('sha256', json_encode(cds_meal_canonicalize([
        'reports'=>$context['reports'],
        'states'=>$context['states'],
    ]), JSON_THROW_ON_ERROR));
}

function nt_settlement_build(string $month, string $date, array $eligible): array {
    $first = $month . '-01';
    $last = date('Y-m-t', strtotime($first));
    if (!csdl_class_date($date) || $date > $last) throw new InvalidArgumentException('Ngày xác định mức tháng phải từ cuối kỳ trở về trước.');
    $context = ntb_xlsx_month_context($month);
    $meals = [];
    foreach ($context['reports'] as $classReports) {
        foreach ($classReports as $day=>$dayReports) {
            foreach ($dayReports as $meal=>$report) {
                if ($report['legacy'] > 0) throw new InvalidArgumentException('Ngày '.$day.' có phiếu cũ chỉ còn tổng suất. Cần bổ sung chi tiết trước khi quyết toán.');
                if ($context['states'][$day][$meal] !== 'locked' && $report['eaters']) {
                    throw new InvalidArgumentException('Còn bữa chưa chốt ngày '.$day.'. Hãy chốt báo ăn hoặc chọn đúng tháng.');
                }
                foreach ($report['eaters'] as $id=>$group) {
                    if (!isset($eligible[$id])) continue;
                    if (isset($meals[$id][$day][$meal])) throw new InvalidArgumentException('Học sinh mã '.$id.' có hai phiếu cho cùng bữa ngày '.$day.'.');
                    $meals[$id][$day][$meal] = $group;
                }
            }
        }
    }
    $available = [];
    foreach (csdl_students_all() as $student) {
        $id = (string)($student['id'] ?? '');
        if (isset($eligible[$id])) $available[$id] = $student;
    }
    $policies = [];
    $getRule = static function (string $group, string $on) use (&$policies): array {
        if (!isset($policies[$group][$on])) {
            $rule = noitru_finance_rule_on($group,$on);
            if (!$rule) throw new InvalidArgumentException('Thiếu mức tiền ăn cho nhóm '.strtoupper($group).' áp dụng ngày '.$on.'.');
            $policies[$group][$on] = $rule;
        }
        return $policies[$group][$on];
    };
    $references = [];
    $rows = [];
    $mealFields = ['sang'=>'breakfast_vnd','trua'=>'lunch_vnd','toi'=>'dinner_vnd'];
    foreach ($eligible as $id=>$override) {
        $student = $available[$id] ?? null;
        if (!$student) throw new InvalidArgumentException('Không tìm thấy mã học sinh '.$id.' trong CSDL.');
        $admission = (string)($student['admission_date'] ?? '');
        $departure = (string)($student['departure_date'] ?? '');
        if (($admission !== '' && $admission > $last) || ($departure !== '' && $departure < $first)) {
            throw new InvalidArgumentException('Học sinh mã '.$id.' không thuộc kỳ đã chọn.');
        }
        $classDate = $departure !== '' && $departure < $last ? $departure : $last;
        $profile = noitru_boarder_row(csdl_student_class_on($student, $classDate));
        $class = trim((string)$profile['class_name']);
        if ($class === '') throw new InvalidArgumentException('Chưa có lớp cho học sinh mã '.$id.' trong kỳ.');
        if (!noitru_student_is_boarder($student)) throw new InvalidArgumentException('Học sinh mã '.$id.' không thuộc diện nội trú trong CSDL.');
        $supportGroup = 'nt';
        $basisOn = max($date, $admission);
        $studentMeals = $meals[$id] ?? [];
        ksort($studentMeals);
        foreach ($studentMeals as $mealDay=>$dayMeals) {
            if ($mealDay < $basisOn) continue;
            $firstGroup = reset($dayMeals);
            if (in_array($firstGroup, ['nt','bt'], true)) $supportGroup = $firstGroup;
            break;
        }
        $supportRule = $getRule($supportGroup, $basisOn);
        $ruleIds = [(int)$supportRule['id']=>true];
        $references[$supportRule['legal_reference']] = true;
        $counts = ['sang'=>0,'trua'=>0,'toi'=>0];
        $cost = 0;
        foreach ($studentMeals as $day=>$dayMeals) {
            foreach ($dayMeals as $meal=>$group) $counts[$meal]++;
            if ($override['actual'] !== null) continue;
            $groups = array_unique(array_values($dayMeals));
            if (count($groups) !== 1 || !in_array($groups[0], ['nt','bt'], true)) {
                throw new InvalidArgumentException('Không xác định được nhóm theo ngày cho mã '.$id.' ngày '.$day.'.');
            }
            $rule = $getRule($groups[0], $day);
            $ruleIds[(int)$rule['id']] = true;
            $references[$rule['legal_reference']] = true;
            if ($rule['calculation_mode'] === 'actual') {
                throw new InvalidArgumentException('Nhập tiền thực chi của mã '.$id.' theo mức đang áp dụng.');
            }
            if ($rule['calculation_mode'] === 'per_day') {
                $cost += (int)$rule['daily_vnd'];
            } else {
                foreach (array_keys($dayMeals) as $meal) $cost += (int)$rule[$mealFields[$meal]];
            }
        }
        $support = $override['support'] ?? (int)$supportRule['monthly_support_vnd'];
        $cost = $override['actual'] ?? $cost;
        $rows[] = [
            'id'=>(string)$id, 'name'=>$profile['name'], 'class'=>$class, 'support'=>$support,
            'meals'=>$counts, 'cost'=>$cost, 'balance'=>$support - $cost, 'rule_ids'=>array_keys($ruleIds),
        ];
    }
    usort($rows, static fn($left,$right) => csdl_compare_class_names($left['class'],$right['class']) ?: strnatcasecmp($left['name'],$right['name']));
    return [
        'month'=>$month, 'support_on'=>$date, 'school'=>cds_form_school_name(), 'place'=>cds_form_place(),
        'school_year'=>defined('SCHOOL_YEAR') ? SCHOOL_YEAR : '', 'rows'=>$rows,
        'totals'=>nt_settlement_school_totals($rows), 'references'=>array_keys($references),
        'meal_hash'=>nt_settlement_meal_hash($context),
    ];
}

function nt_settlement_version(string $month, ?int $version = null): ?array {
    $db = cds_db();
    $stmt = $db->prepare('SELECT id,payload,created_by,created_at FROM cds_noitru_meal_settlements WHERE period_month=?'
        . ($version === null ? ' ORDER BY id DESC LIMIT 1' : ' AND id=?'));
    $stmt->execute($version === null ? [$month] : [$month,$version]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    $row['data'] = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
    unset($row['payload']);
    return $row;
}

function nt_settlement_token(): string {
    $_SESSION['nt_settlement_token'] ??= bin2hex(random_bytes(24));
    return $_SESSION['nt_settlement_token'];
}

function nt_settlement_close(array $input, string $actor): void {
    $month = nt_settlement_month($input['month'] ?? '');
    $token = $input['token'] ?? '';
    $date = $input['support_on'] ?? '';
    if (!is_string($token) || !hash_equals(nt_settlement_token(), $token) || !is_string($date)
        || ($input['confirmed'] ?? '') !== '1') {
        throw new InvalidArgumentException('Cần xác nhận đã đối chiếu danh sách và báo ăn trước khi chốt.');
    }
    $eligible = nt_settlement_eligible($input['eligible'] ?? '');
    $db = cds_db();
    if (!cds_meal_primary_enabled()) throw new InvalidArgumentException('Cần chuyển báo ăn sang nguồn chính MySQL trước khi chốt quyết toán.');
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->beginTransaction();
    try {
        $snapshot = nt_settlement_build($month,$date,$eligible);
        $stmt = $db->prepare('INSERT INTO cds_noitru_meal_settlements (period_month,payload,created_by,request_token)
            VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=id');
        $stmt->execute([$month,json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),mb_substr($actor,0,191,'UTF-8'),$token]);
        $db->commit();
        unset($_SESSION['nt_settlement_token']);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
