<?php
declare(strict_types=1);
/* Hồ sơ & kho bữa ăn: công tắc, quyền và bảng dữ liệu riêng.
   Phần này chỉ thêm bảng mới và chỉ đọc số suất từ báo ăn đang vận hành. */
require_once __DIR__ . '/database.php';

function ntb_state_file(): string { return DATA_PATH . '/noitru/bep_module.json'; }
/** admin: chỉ quản trị dùng thử (mặc định); on: mở cho người có quyền Bữa ăn, Gạo, Thực đơn, Y tế sẵn có. */
/** Năm học hiện hành trong danh mục CSDL; chưa có thì dùng cài đặt chung. */
function ntb_school_year(): string
{
    $label = function_exists('csdl_year_current') ? trim((string)(csdl_year_current()['label'] ?? '')) : '';
    return $label !== '' ? $label : (defined('SCHOOL_YEAR') ? (string)SCHOOL_YEAR : '');
}
function ntb_mode(): string
{
    return (load_json(ntb_state_file(), [])['mode'] ?? '') === 'on' ? 'on' : 'admin';
}
function ntb_is_admin(): bool { return (string)(current_user()['role'] ?? '') === 'admin'; }
function ntb_available(): bool
{
    if (!function_exists('current_user')) return false;
    return ntb_is_admin() || (ntb_mode() === 'on' && allowed_classes() === null && (string)(current_user()['role'] ?? '') !== 'viewer');
}
function ntb_mode_save(string $mode, string $actor): void
{
    if (!in_array($mode, ['admin', 'on'], true)) throw new InvalidArgumentException('Chế độ không hợp lệ.');
    $saved = cds_json_update(ntb_state_file(), static function (array $data) use ($mode, $actor): array {
        $data['log'][] = ['at' => date('c'), 'by' => $actor, 'from' => $data['mode'] ?? 'admin', 'to' => $mode];
        $data['log'] = array_slice($data['log'], -50);
        $data['mode'] = $mode;
        return $data;
    }, []);
    if ($saved === false) throw new RuntimeException('Chưa lưu được chế độ.');
}
function ntb_token(): string { return $_SESSION['ntb_token'] ??= bin2hex(random_bytes(24)); }

/** Mã trùng với bản nâng cấp của PVS để không tạo lại khi hai nhánh mã hợp nhất. */
function ntb_schema(): array
{
    return [
        '20261214_021_noitru_meal_finance' => [
            'description' => 'Phiên bản mức hỗ trợ và cách tính tiền ăn theo ngày hiệu lực',
            'statements' => [
                "CREATE TABLE IF NOT EXISTS cds_noitru_meal_finance_rules (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    roster_group VARCHAR(2) NOT NULL,
                    effective_on DATE NOT NULL,
                    legal_reference VARCHAR(180) NOT NULL,
                    calculation_mode VARCHAR(16) NOT NULL,
                    monthly_support_vnd BIGINT UNSIGNED NOT NULL,
                    breakfast_vnd BIGINT UNSIGNED NULL,
                    lunch_vnd BIGINT UNSIGNED NULL,
                    dinner_vnd BIGINT UNSIGNED NULL,
                    daily_vnd BIGINT UNSIGNED NULL,
                    created_by VARCHAR(191) NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    request_token CHAR(48) NOT NULL,
                    UNIQUE KEY uq_meal_finance_request (request_token),
                    KEY idx_meal_finance_effective (roster_group,effective_on,id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            ],
        ],
        '20261214_023_noitru_meal_settlements' => [
            'description' => 'Các phiên bản chốt quyết toán tiền ăn theo tháng',
            'statements' => [
                "CREATE TABLE IF NOT EXISTS cds_noitru_meal_settlements (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    period_month CHAR(7) NOT NULL,
                    payload LONGTEXT NOT NULL,
                    created_by VARCHAR(191) NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    request_token CHAR(48) NOT NULL,
                    UNIQUE KEY uq_meal_settlement_request (request_token),
                    KEY idx_meal_settlement_month (period_month,id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            ],
        ],
        '20261214_024_noitru_food_ledger' => [
            'description' => 'Chứng từ mua hàng, nhập xuất thực phẩm và theo dõi hỗ trợ',
            'statements' => [
                "CREATE TABLE IF NOT EXISTS cds_noitru_food_document (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    kind VARCHAR(16) NOT NULL,
                    document_date DATE NOT NULL,
                    document_no VARCHAR(64) NOT NULL,
                    source_id BIGINT UNSIGNED NULL,
                    party VARCHAR(191) NOT NULL,
                    contact_address VARCHAR(255) NOT NULL DEFAULT '',
                    meal VARCHAR(4) NOT NULL DEFAULT '',
                    purpose VARCHAR(255) NOT NULL DEFAULT '',
                    actor VARCHAR(191) NOT NULL,
                    request_token CHAR(48) NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_food_request (request_token),
                    UNIQUE KEY uq_food_doc_no (kind,document_no),
                    KEY idx_food_date (document_date,kind,id),
                    KEY idx_food_source (source_id),
                    FOREIGN KEY (source_id) REFERENCES cds_noitru_food_document(id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS cds_noitru_food_line (
                    document_id BIGINT UNSIGNED NOT NULL,
                    line_no INT UNSIGNED NOT NULL,
                    item VARCHAR(160) NOT NULL,
                    unit VARCHAR(32) NOT NULL,
                    quantity_milli BIGINT UNSIGNED NOT NULL,
                    unit_price_vnd BIGINT UNSIGNED NOT NULL,
                    total_vnd BIGINT UNSIGNED NOT NULL,
                    PRIMARY KEY (document_id,line_no),
                    KEY idx_food_item (item,unit),
                    FOREIGN KEY (document_id) REFERENCES cds_noitru_food_document(id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS cds_noitru_food_write_lock (
                    id TINYINT UNSIGNED NOT NULL PRIMARY KEY
                ) ENGINE=InnoDB",
                "INSERT IGNORE INTO cds_noitru_food_write_lock (id) VALUES (1)"
            ],
        ],
        '20261214_025_noitru_dossier_archives' => [
            'description' => 'Bộ hồ sơ bữa ăn đã xuất theo phiên bản quyết toán',
            'statements' => [
                "CREATE TABLE IF NOT EXISTS cds_noitru_dossier_archive (
                    settlement_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                    archive LONGBLOB NOT NULL,
                    created_by VARCHAR(191) NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (settlement_id) REFERENCES cds_noitru_meal_settlements(id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            ],
        ],

        '20261214_026_noitru_food_suppliers' => [
            'description' => 'Danh mục nhà cung cấp và liên kết chứng từ mua hàng',
            'statements' => [
                "CREATE TABLE IF NOT EXISTS cds_noitru_food_supplier (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(191) NOT NULL,
                    address VARCHAR(255) NOT NULL DEFAULT '',
                    phone VARCHAR(50) NOT NULL DEFAULT '',
                    tax_code VARCHAR(32) NOT NULL DEFAULT '',
                    active TINYINT UNSIGNED NOT NULL DEFAULT 1,
                    UNIQUE KEY uq_food_supplier_identity (name,address)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS cds_noitru_food_document_supplier (
                    document_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                    supplier_id BIGINT UNSIGNED NOT NULL,
                    KEY idx_food_document_supplier (supplier_id,document_id),
                    FOREIGN KEY (document_id) REFERENCES cds_noitru_food_document(id),
                    FOREIGN KEY (supplier_id) REFERENCES cds_noitru_food_supplier(id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            ],
        ],

        '20261215_027_noitru_food_input' => [
            'description' => 'Thông tin chi tiết bảng kê mua hàng và phiếu kho',
            'statements' => [
                "CREATE TABLE IF NOT EXISTS cds_noitru_food_input (
                    document_id BIGINT UNSIGNED NOT NULL,
                    line_no INT UNSIGNED NOT NULL,
                    supplier_id BIGINT UNSIGNED NULL,
                    details TEXT NOT NULL,
                    PRIMARY KEY (document_id,line_no),
                    KEY idx_food_input_supplier (supplier_id,document_id),
                    FOREIGN KEY (document_id) REFERENCES cds_noitru_food_document(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            ],
        ],

        '20261221_028_noitru_food_safety' => [
            'description' => 'Hồ sơ kiểm thực và lưu mẫu theo ngày',
            'statements' => [
                "CREATE TABLE IF NOT EXISTS cds_noitru_food_safety (
                    record_date DATE NOT NULL PRIMARY KEY,
                    revision INT UNSIGNED NOT NULL,
                    payload MEDIUMTEXT NOT NULL,
                    updated_by VARCHAR(191) NOT NULL,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    closed_at DATETIME NULL,
                    closed_by VARCHAR(191) NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            ],
        ],

    ];
}
function ntb_schema_applied(PDO $pdo): array
{
    require_once __DIR__ . '/database_migrations.php';
    return array_intersect_key(cds_db_applied_migrations($pdo), ntb_schema());
}
function ntb_schema_pending(PDO $pdo): array { return array_diff_key(ntb_schema(), ntb_schema_applied($pdo)); }
/** Chỉ có CREATE TABLE IF NOT EXISTS và một dòng khóa; không đọc, sửa hay xóa bảng cũ. */
function ntb_schema_install(PDO $pdo): array
{
    require_once __DIR__ . '/database_migrations.php';
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute(['cds_noitru_bep_schema']);
    if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Đang có người tạo bảng. Hãy thử lại sau.');
    $done = [];
    try {
        cds_db_ensure_migration_table($pdo);
        foreach (ntb_schema_pending($pdo) as $id => $step) {
            foreach ($step['statements'] as $sql) $pdo->exec($sql);
            $pdo->prepare('INSERT INTO cds_schema_migrations (migration_id, description, applied_at) VALUES (?, ?, NOW())')->execute([$id, $step['description']]);
            $done[] = $id;
        }
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['cds_noitru_bep_schema']);
    }
    return $done;
}

/** Lưu thực đơn nhập từ Excel khi thực đơn chưa bị người khác đổi; giữ nguyên mọi trường khác. */
function ntb_menu_save(string $week, array $fields, string $expected): void
{
    $stale = false;
    $saved = cds_json_update(NOITRU_MENUS, static function (array $rows) use ($week, $fields, $expected, &$stale) {
        foreach ($rows as $i => $row) {
            if (($row['week_start'] ?? '') !== $week) continue;
            if (!hash_equals($expected, hash('sha256', serialize($row)))) { $stale = true; return false; }
            $rows[$i] = array_merge($row, $fields, ['updated_at' => noitru_now()]);
            return $rows;
        }
        if (!hash_equals($expected, hash('sha256', serialize([])))) { $stale = true; return false; }
        $rows[] = ['week_start' => $week] + $fields + ['id' => noitru_uid('mn'), 'created_at' => noitru_now()];
        return $rows;
    }, []);
    if ($stale) throw new InvalidArgumentException('Thực đơn đã thay đổi. Hãy tải tệp lại để xem trước.');
    if ($saved === false) throw new RuntimeException('Chưa lưu được thực đơn.');
}
