<?php
require_once __DIR__ . '/database.php';

function noitru_finance_calculation_modes(): array {
    return [
        'per_meal'=>'Theo đơn giá từng bữa ăn',
        'per_day'=>'Theo số ngày có ăn',
        'actual'=>'Nhập số tiền thực chi',
    ];
}

function noitru_finance_amount($value, string $label): int {
    if (!is_string($value) || !preg_match('/^[0-9]{1,9}$/D', trim($value))) {
        throw new InvalidArgumentException($label . ' phải là số nguyên đồng từ 0 đến 999.999.999.');
    }
    return (int)trim($value);
}

function noitru_finance_rule_validate(array $input): array {
    $group = $input['roster_group'] ?? '';
    $mode = $input['calculation_mode'] ?? '';
    $date = $input['effective_on'] ?? '';
    $basis = is_string($input['legal_reference'] ?? null) ? trim($input['legal_reference']) : '';
    if (!in_array($group, ['nt','bt'], true) || !is_string($mode) || !isset(noitru_finance_calculation_modes()[$mode])) {
        throw new InvalidArgumentException('Chọn nhóm học sinh và cách tính tiền ăn.');
    }
    if (!is_string($date) || !csdl_class_date($date)) throw new InvalidArgumentException('Ngày bắt đầu áp dụng chưa hợp lệ.');
    if ($basis === '' || mb_strlen($basis, 'UTF-8') > 180) throw new InvalidArgumentException('Nhập căn cứ áp dụng, tối đa 180 ký tự.');
    $rule = [
        'roster_group'=>$group, 'effective_on'=>$date, 'legal_reference'=>$basis, 'calculation_mode'=>$mode,
        'monthly_support_vnd'=>noitru_finance_amount($input['monthly_support_vnd'] ?? null, 'Mức hỗ trợ tháng'),
    ];
    foreach (['breakfast_vnd'=>'Đơn giá bữa sáng','lunch_vnd'=>'Đơn giá bữa trưa','dinner_vnd'=>'Đơn giá bữa tối'] as $key => $label) {
        $rule[$key] = $mode === 'per_meal' ? noitru_finance_amount($input[$key] ?? null, $label) : null;
    }
    $rule['daily_vnd'] = $mode === 'per_day' ? noitru_finance_amount($input['daily_vnd'] ?? null, 'Đơn giá ngày ăn') : null;
    return $rule;
}

function noitru_finance_rule_token(): string {
    $_SESSION['nt_meal_finance_token'] ??= bin2hex(random_bytes(24));
    return $_SESSION['nt_meal_finance_token'];
}

function noitru_finance_rule_save(array $input, string $actor): void {
    $token = $input['finance_token'] ?? null;
    if (!is_string($token) || !hash_equals(noitru_finance_rule_token(), $token)) {
        throw new InvalidArgumentException('Phiên lưu đã hết hạn. Tải lại phần cài đặt và thử lại.');
    }
    $rule = noitru_finance_rule_validate($input);
    $stmt = cds_db()->prepare(
        'INSERT INTO cds_noitru_meal_finance_rules
         (roster_group,effective_on,legal_reference,calculation_mode,monthly_support_vnd,
          breakfast_vnd,lunch_vnd,dinner_vnd,daily_vnd,created_by,request_token)
         VALUES (:roster_group,:effective_on,:legal_reference,:calculation_mode,:monthly_support_vnd,
                 :breakfast_vnd,:lunch_vnd,:dinner_vnd,:daily_vnd,:created_by,:request_token)
         ON DUPLICATE KEY UPDATE id=id'
    );
    $stmt->execute($rule + ['created_by'=>mb_substr($actor, 0, 191, 'UTF-8'), 'request_token'=>$token]);
    unset($_SESSION['nt_meal_finance_token']);
}

function noitru_finance_rule_on(string $group, string $date): ?array {
    $stmt = cds_db()->prepare(
        'SELECT * FROM cds_noitru_meal_finance_rules
         WHERE roster_group=? AND effective_on<=?
         ORDER BY effective_on DESC,id DESC LIMIT 1'
    );
    $stmt->execute([$group,$date]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function noitru_finance_rule_history(): array {
    return cds_db()->query(
        'SELECT id,roster_group,effective_on,legal_reference,calculation_mode,monthly_support_vnd,
                breakfast_vnd,lunch_vnd,dinner_vnd,daily_vnd,created_by
         FROM cds_noitru_meal_finance_rules ORDER BY effective_on DESC,id DESC LIMIT 50'
    )->fetchAll(PDO::FETCH_ASSOC);
}
