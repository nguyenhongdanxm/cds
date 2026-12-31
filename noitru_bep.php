<?php
/* Hồ sơ & kho bữa ăn. Trang riêng, chỉ đọc số suất từ báo ăn; không thay thao tác báo ăn, gạo, thực đơn đang có. */
require_once 'includes/auth.php';
require_once 'includes/noitru_store.php';
require_once 'includes/noitru_assignment_store.php';
require_once 'includes/noitru_meal_overview.php';
require_once 'includes/noitru_bep_module.php';
require_login();
$user = current_user();
require_module('noitru', 'view');
header('Cache-Control: private, no-store');
if (!ntb_available()) {
    flash('Hồ sơ bữa ăn chưa được mở cho tài khoản này.', 'warning');
    header('Location: ' . BASE_URL . 'noitru.php');
    exit;
}

$tabPerms = ['meal_dossier' => 'nt.buaan.tonghop', 'food_stock' => 'nt.gao', 'food_safety' => 'nt.yte',
    'meal_summary' => 'nt.buaan.tonghop', 'rice' => 'nt.gao', 'menu' => 'nt.thucdon'];
$tab = is_string($_GET['tab'] ?? null) && isset($tabPerms[$_GET['tab']]) ? $_GET['tab'] : 'meal_dossier';
require_perm($tabPerms[$tab]);
$canEditCurrent = can_edit_perm($tabPerms[$tab]);

$go = static function (string $tab, array $params = []): never {
    header('Location: ' . BASE_URL . 'noitru_bep.php?' . http_build_query(['tab' => $tab] + $params));
    exit;
};
$run = static function (callable $work, string $problem, string $log): void {
    try {
        $work();
    } catch (InvalidArgumentException $error) {
        flash($error->getMessage(), 'warning');
    } catch (Throwable $error) {
        error_log('Hồ sơ bữa ăn · ' . $log . ': ' . $error->getMessage());
        flash($problem, 'danger');
    }
};
$check = static function ($given, string $token): void {
    if (!is_string($given) || !hash_equals($token, $given)) throw new InvalidArgumentException('Phiên nhập đã hết hạn. Tải lại trang để thử lại.');
};
$monthOf = static fn($value): string => is_string($value) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D', $value) ? $value : date('Y-m');
$stockTabs = ['purchase' => 'Mua hàng', 'warehouse' => 'Kho thực phẩm', 'suppliers' => 'Nhà cung cấp', 'support' => 'Hỗ trợ'];
$stockView = is_string($_GET['stock_view'] ?? null) && isset($stockTabs[$_GET['stock_view']]) ? $_GET['stock_view'] : 'purchase';
$stockMonth = $monthOf($_GET['month'] ?? null);
$stockUrl = static fn(string $view, string $month, array $params = []): string =>
    BASE_URL . 'noitru_bep.php?' . http_build_query(['tab' => 'food_stock', 'stock_view' => $view, 'month' => $month] + $params);
$date = is_string($_GET['date'] ?? null) && csdl_class_date($_GET['date']) ? $_GET['date'] : csdl_class_today();

if ($tab === 'food_safety') {
    require_once __DIR__ . '/includes/noitru_food_safety.php';
    nt_safety_handle($user);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $actor = (string)($user['name'] ?? '');
    if (in_array($action, ['ntb_mode', 'ntb_schema'], true)) {
        $run(static function () use ($action, $actor, $check): void {
            if (!ntb_is_admin()) throw new InvalidArgumentException('Chỉ quản trị được thực hiện thao tác này.');
            $check($_POST['token'] ?? null, ntb_token());
            if ($action === 'ntb_schema') {
                $done = ntb_schema_install(cds_db());
                flash($done ? 'Đã tạo ' . count($done) . ' nhóm bảng mới. Bảng cũ không thay đổi.' : 'Các bảng đã có đủ.');
                return;
            }
            $mode = (string)($_POST['mode'] ?? '');
            if ($mode === 'on' && ntb_schema_pending(cds_db())) throw new InvalidArgumentException('Cần tạo bảng trước khi mở cho người khác.');
            ntb_mode_save($mode, $actor);
            flash($mode === 'on' ? 'Đã mở cho người có quyền.' : 'Đã thu lại, chỉ quản trị dùng. Dữ liệu đã nhập vẫn còn.');
        }, 'Chưa thực hiện được. Kiểm tra kết nối và quyền tạo bảng MySQL.', $action);
        $go('meal_dossier');
    }
    $needs = ['food_document_save' => 'nt.gao', 'food_supplier_save' => 'nt.gao', 'food_excel_preview' => 'nt.gao', 'food_supplier_import' => 'nt.gao',
        'menu_import_preview' => 'nt.thucdon', 'menu_import_confirm' => 'nt.thucdon',
        'meal_finance_rule_save' => 'nt.buaan.tonghop', 'meal_settlement_close' => 'nt.buaan.tonghop', 'meal_dossier_publish' => 'nt.buaan.tonghop'];
    if (!isset($needs[$action])) { http_response_code(400); exit('Thao tác không hợp lệ.'); }
    require_perm_level($needs[$action], 'edit');

    if (in_array($action, ['food_excel_preview', 'food_supplier_import'], true)) {
        require_once __DIR__ . '/includes/noitru_food_ledger.php';
        require_once __DIR__ . '/includes/noitru_food_excel.php';
        header('Content-Type: application/json; charset=UTF-8');
        try {
            $check($_POST['food_token'] ?? null, nt_food_token());
            if ($action === 'food_excel_preview') {
                $response = ['rows' => nt_food_excel_preview($_FILES['food_file'] ?? [], is_string($_POST['type'] ?? null) ? $_POST['type'] : '')];
            } else {
                $count = nt_food_supplier_import(is_array($_POST['suppliers'] ?? null) ? $_POST['suppliers'] : []);
                flash('Đã thêm ' . $count . ' nhà cung cấp.');
                $response = ['saved' => $count];
            }
        } catch (InvalidArgumentException $error) {
            http_response_code(422);
            $response = ['error' => $error->getMessage()];
        } catch (Throwable $error) {
            error_log('Hồ sơ bữa ăn · nhập Excel: ' . $error->getMessage());
            http_response_code(500);
            $response = ['error' => 'Chưa xử lý được tệp hoặc chưa kết nối được cơ sở dữ liệu. Vui lòng thử lại.'];
        }
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    if ($action === 'food_supplier_save') {
        require_once __DIR__ . '/includes/noitru_food_ledger.php';
        $run(static function () use ($check): void {
            $check($_POST['food_token'] ?? null, nt_food_token());
            nt_food_supplier_save($_POST);
            flash('Đã lưu nhà cung cấp.');
        }, 'Chưa lưu được nhà cung cấp. Kiểm tra kết nối MySQL.', $action);
        $go('food_stock', ['stock_view' => 'suppliers', 'month' => $monthOf($_POST['month'] ?? null)]);
    }
    if ($action === 'food_document_save') {
        require_once __DIR__ . '/includes/noitru_food_ledger.php';
        $run(static function () use ($actor): void {
            nt_food_save($_POST, $actor);
            flash('Đã ghi chứng từ.');
        }, 'Chưa ghi được chứng từ. Kiểm tra kết nối MySQL và bảng Hồ sơ bữa ăn.', $action);
        $day = $_POST['document_date'] ?? null;
        $go('food_stock', ['stock_view' => match ($_POST['kind'] ?? '') { 'receipt', 'issue' => 'warehouse', 'support_in', 'support_use' => 'support', default => 'purchase' },
            'month' => is_string($day) && csdl_class_date($day) ? substr($day, 0, 7) : $monthOf($_POST['month'] ?? null)]);
    }
    if (in_array($action, ['menu_import_preview', 'menu_import_confirm'], true)) {
        require_once __DIR__ . '/includes/noitru_menu_import.php';
        $week = is_string($_POST['week_start'] ?? null) ? $_POST['week_start'] : '';
        $run(static function () use ($action, $week, $check): void {
            $check($_POST['menu_import_token'] ?? null, nt_menu_import_token());
            if (!csdl_class_date($week) || (csdl_week_for_date($week)['start'] ?? null) !== $week) throw new InvalidArgumentException('Chọn tuần học hợp lệ để nhập thực đơn.');
            if ($action === 'menu_import_preview') {
                unset($_SESSION['nt_menu_import_preview']);
                $_SESSION['nt_menu_import_preview'] = ['plan' => nt_menu_import_upload($_FILES['menu_file'] ?? []), 'id' => bin2hex(random_bytes(16)), 'week' => $week,
                    'version' => hash('sha256', serialize(noitru_menu_for_week($week) ?? [])), 'created' => time()];
                return;
            }
            $preview = $_SESSION['nt_menu_import_preview'] ?? [];
            if (($_POST['menu_preview_id'] ?? null) !== ($preview['id'] ?? '') || ($preview['week'] ?? '') !== $week || time() - ($preview['created'] ?? 0) > 1800) throw new InvalidArgumentException('Bản xem trước đã hết hạn. Hãy tải tệp lại.');
            ntb_menu_save($week, nt_menu_import_fields(noitru_menu_for_week($week) ?? [], $preview['plan']), $preview['version']);
            unset($_SESSION['nt_menu_import_preview']);
            flash('Đã nhập thực đơn tuần.');
        }, 'Chưa nhập được thực đơn. Kiểm tra tệp và trạng thái máy chủ.', $action);
        $go('menu', ['week' => $week]);
    }
    $month = $monthOf($_POST['month'] ?? null);
    if ($action === 'meal_finance_rule_save') {
        require_once __DIR__ . '/includes/noitru_meal_finance.php';
        $_POST['roster_group'] = 'nt';
        $run(static function () use ($actor): void {
            noitru_finance_rule_save($_POST, $actor);
            flash('Đã lưu phiên bản mức tiền ăn.');
        }, 'Chưa lưu được mức tiền ăn. Kiểm tra kết nối MySQL và bảng Hồ sơ bữa ăn.', $action);
        $go('meal_summary', ['meal_settings' => 'finance', 'date' => $date]);
    }
    if ($action === 'meal_settlement_close') {
        require_once __DIR__ . '/includes/noitru_meal_settlement.php';
        $run(static function () use ($actor): void {
            nt_settlement_close($_POST, $actor);
            flash('Đã chốt phiên bản quyết toán. Có thể tải Mẫu 07–08.');
        }, 'Chưa chốt được quyết toán. Kiểm tra báo ăn và kết nối MySQL.', $action);
    }
    if ($action === 'meal_dossier_publish') {
        require_perm('nt.gao');
        require_perm('nt.thucdon');
        require_once __DIR__ . '/includes/noitru_dossier_export.php';
        $run(static function () use ($month, $check, $actor): void {
            $check($_POST['token'] ?? null, nt_settlement_token());
            $id = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $snapshot = $id ? nt_settlement_version($month, $id) : null;
            if (!$snapshot) throw new InvalidArgumentException('Cần chốt quyết toán trước khi xuất bộ hồ sơ.');
            nt_dossier_download_bytes(nt_dossier_publish($snapshot, $actor), $month, (int)$snapshot['id']);
        }, 'Chưa xuất được bộ hồ sơ. Kiểm tra kết nối MySQL và dữ liệu tháng.', $action);
    }
    $go('meal_summary', ['meal_settings' => 'settlement', 'month' => $month, 'date' => $date]);
}

$export = is_string($_GET['export'] ?? null) ? $_GET['export'] : '';
if ($export !== '') {
    $actor = (string)($user['name'] ?? '');
    $month = $monthOf($_GET['month'] ?? null);
    $schoolYear = defined('SCHOOL_YEAR') ? SCHOOL_YEAR : '';
    require_once __DIR__ . '/includes/noitru_bep_xlsx.php';
    $run(static function () use ($tab, $export, $month, $date, $actor, $schoolYear): void {
        if ($tab === 'food_stock' && $export === 'food_input_template') {
            require_perm_level('nt.gao', 'edit');
            require_once __DIR__ . '/includes/noitru_food_excel.php';
            nt_food_excel_download(is_string($_GET['type'] ?? null) ? $_GET['type'] : '');
            exit;
        }
        if ($tab === 'menu' && $export === 'xlsx') {
            $request = is_string($_GET['week'] ?? null) && csdl_class_date($_GET['week']) ? $_GET['week'] : csdl_class_today();
            $calendar = csdl_week_for_date($request);
            $week = $calendar['start'] ?? date('Y-m-d', strtotime('monday this week', strtotime($request)));
            $blank = ($_GET['import_template'] ?? '') === '1';
            $menu = $blank ? [] : noitru_menu_for_week($week);
            if (!$blank && !$menu) throw new InvalidArgumentException('Tuần đã chọn chưa có thực đơn.');
            require_once __DIR__ . '/includes/noitru_menu_export.php';
            $sheet = ntb_xlsx_week_menu_xml($menu, $week, $schoolYear, (string)($calendar['number'] ?? ''));
            ntb_xlsx_download_workbook(ntb_xlsx_build_workbook(['Mẫu số 06'], [$sheet], 'Công khai thực đơn tuần', $actor), ($blank ? 'mau-nhap-thuc-don-' : 'mau-06-thuc-don-') . $week . '.xlsx');
        }
        if ($tab === 'meal_summary' && in_array($export, ['month_breakfast', 'month_lunch_dinner'], true)) {
            $type = $export === 'month_breakfast' ? 'breakfast' : 'lunch_dinner';
            $file = ntb_build_meal_month_xlsx(noitru_assignment_apply(noitru_boarders_for_month($month)), $month, $type, $actor);
            ntb_xlsx_download_workbook($file, ($type === 'breakfast' ? 'mau-03-bua-sang-' : 'mau-04-bua-trua-toi-') . $month . '.xlsx');
        }
        if ($tab === 'meal_summary' && in_array($export, ['settlement', 'dossier'], true)) {
            require_once __DIR__ . '/includes/noitru_meal_settlement_export.php';
            $id = filter_var($_GET['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $snapshot = $id ? nt_settlement_version($month, $id) : null;
            if (!$snapshot) throw new InvalidArgumentException('Không tìm thấy phiên bản quyết toán đã chốt.');
            if ($export === 'settlement') { nt_settlement_download($snapshot); exit; }
            require_perm('nt.gao');
            require_perm('nt.thucdon');
            require_once __DIR__ . '/includes/noitru_dossier_export.php';
            $bytes = nt_dossier_archive(cds_db(), $id);
            if ($bytes === null) throw new InvalidArgumentException('Chưa có bộ hồ sơ đã lưu cho phiên bản này.');
            nt_dossier_download_bytes($bytes, $month, $id);
        }
        if ($tab === 'rice' && $export === 'register') {
            require_once __DIR__ . '/includes/noitru_dossier_export.php';
            $rice = noitru_rice_data();
            $usage = noitru_rice_usage_summary($month . '-01', date('Y-m-t', strtotime($month . '-01')), $rice);
            $sheet = ntb_xlsx_rice_register_xml($month, $rice, $usage, nt_dossier_rice_opening($month . '-01', $rice), $schoolYear);
            ntb_xlsx_download_workbook(ntb_xlsx_build_workbook(['Mẫu số 09'], [$sheet], 'Sổ theo dõi xuất gạo', $actor), 'mau-09-so-xuat-gao-' . $month . '.xlsx');
        }
        if ($tab === 'rice' && in_array($export, ['food_purchase', 'food_support', 'food_portion'], true)) {
            require_once __DIR__ . '/includes/noitru_food_export.php';
            $from = $month . '-01';
            $to = date('Y-m-t', strtotime($from));
            if ($export === 'food_portion') {
                $overview = nt_meal_day_overview($date, noitru_assignment_apply(noitru_boarders_on_date($date)));
                [$names, $sheets, $file] = [['Mẫu số 05'], [nt_food_portion_sheet(nt_food_rows($date, $date), $overview, $date)], 'mau-05-khau-phan-' . $date];
            } elseif ($export === 'food_support') {
                $lines = nt_food_rows('2000-01-01', $to);
                [$names, $file] = [['Mẫu số 01', 'Mẫu số 02'], 'mau-01-02-ho-tro-' . $month];
                $sheets = [nt_food_support_received_sheet(array_filter($lines, static fn($line) => $line['document_date'] >= $from), $month), nt_food_support_used_sheet($lines, $month)];
            } else {
                [$names, $file] = [['BKMH-NK-XK', 'TH mặt hàng theo HKD'], 'bang-ke-nhap-xuat-' . $month];
                $sheets = nt_food_purchase_sheets(nt_food_rows($from, $to, nt_food_supplier_id($_GET['supplier_id'] ?? null)), $month);
            }
            ntb_xlsx_download_workbook(ntb_xlsx_build_workbook($names, $sheets, 'Hồ sơ bữa ăn tháng ' . $month, $actor), $file . '.xlsx');
        }
        throw new InvalidArgumentException('Biểu cần tải không hợp lệ.');
    }, 'Chưa xuất được biểu. Kiểm tra kết nối MySQL và dữ liệu tháng.', 'xuất ' . $export);
    if ($tab === 'menu') $go('menu', ['week' => is_string($_GET['week'] ?? null) ? $_GET['week'] : '']);
    $go(can_perm('nt.buaan.tonghop') ? 'meal_dossier' : 'food_stock', ['month' => $month]);
}
if ($tab === 'rice') $go('food_stock', ['month' => $stockMonth]);

$pageTitles = ['meal_dossier' => 'Hồ sơ bữa ăn', 'food_stock' => 'Mua hàng & kho', 'food_safety' => 'Kiểm thực & lưu mẫu',
    'meal_summary' => ($_GET['meal_settings'] ?? '') === 'finance' ? 'Mức hỗ trợ và tiền ăn' : 'Quyết toán tiền ăn', 'menu' => 'Thực đơn Excel'];
$pending = null;
if (ntb_is_admin()) try { $pending = count(ntb_schema_pending(cds_db())); } catch (Throwable $error) { error_log('Hồ sơ bữa ăn · bảng: ' . $error->getMessage()); }
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitles[$tab]) ?> – CDS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= BASE_URL ?>assets/noitru-layout.css?v=20261110-1" rel="stylesheet">
<style>
:root{--primary:#d63384;--pd:#a61e5c}body{background:#f8f0f4}.card-soft{background:#fff;border:none;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.06)}
.table thead th{font-size:.75rem;color:#667;background:#fce8f0}.btn-nt{background:var(--primary);border-color:var(--primary);color:#fff}.btn-nt:hover{background:var(--pd);color:#fff}
.menu-subtabs{display:inline-flex;max-width:100%;overflow:auto;padding:5px;border-radius:15px;background:#eaf1f5}.menu-subtabs a{padding:.62rem 1rem;border-radius:12px;color:#526b83;text-decoration:none;font-weight:700;white-space:nowrap}.menu-subtabs a.active{background:#fff;color:#a61e5c}
.ntb-admin{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:space-between;padding:.7rem 1rem;margin-bottom:1rem;border:1px solid #f1c6d9;border-radius:12px;background:#fff7fb}.ntb-admin form{margin:0}
@media(max-width:767px){.menu-subtabs{display:flex}}
</style>
</head>
<body class="nt-body">
<?php $nt_sec = $tab === 'menu' ? 'menu' : ($tab === 'meal_summary' ? 'meal_dossier' : $tab); require __DIR__ . '/includes/noitru_shell.php'; ?>
<main class="nt-main"><div class="nt-content">
<?php show_flash(); ?>
<?php if (ntb_is_admin()): $mode = ntb_mode(); ?>
<div class="ntb-admin"><span><?= $mode === 'on' ? '<strong>Đang mở</strong> cho người có quyền Bữa ăn, Gạo, Thực đơn hoặc Y tế.' : '<strong>Đang dùng thử:</strong> chỉ quản trị thấy các mục này.' ?></span>
  <div class="d-flex flex-wrap gap-2">
  <?php if ($pending): ?><form method="post"><input type="hidden" name="action" value="ntb_schema"><input type="hidden" name="token" value="<?= e(ntb_token()) ?>"><button class="btn btn-sm btn-nt">Tạo bảng dữ liệu (<?= $pending ?>)</button></form>
  <?php elseif ($pending === null): ?><span class="text-danger small">Chưa kết nối được MySQL.</span>
  <?php else: ?><form method="post"><input type="hidden" name="action" value="ntb_mode"><input type="hidden" name="token" value="<?= e(ntb_token()) ?>"><input type="hidden" name="mode" value="<?= $mode === 'on' ? 'admin' : 'on' ?>"><button class="btn btn-sm <?= $mode === 'on' ? 'btn-outline-secondary' : 'btn-nt' ?>"><?= $mode === 'on' ? 'Thu lại, chỉ quản trị dùng' : 'Mở cho người có quyền' ?></button></form><?php endif; ?>
  </div></div>
<?php endif; ?>
<?php if ($tab === 'meal_dossier'): require __DIR__ . '/includes/noitru_dossier_hub_view.php'; ?>
<?php elseif ($tab === 'food_safety'): require __DIR__ . '/includes/noitru_food_safety_view.php'; ?>
<?php elseif ($tab === 'food_stock'): ?>
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><h3 class="mb-0">Mua hàng &amp; kho</h3><a class="btn btn-outline-secondary" href="<?= e(BASE_URL . 'noitru.php?tab=rice&month=' . urlencode($stockMonth)) ?>">Kho gạo</a></div>
  <nav class="menu-subtabs mb-3" aria-label="Mua hàng và kho"><?php foreach ($stockTabs as $key => $label): ?><a href="<?= e($stockUrl($key, $stockMonth)) ?>"<?= $stockView === $key ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
  <?php require __DIR__ . '/includes/noitru_food_view.php'; ?>
<?php elseif ($tab === 'menu'):
  $weekRequest = is_string($_GET['week'] ?? null) && csdl_class_date($_GET['week']) ? $_GET['week'] : csdl_class_today();
  $week = csdl_week_for_date($weekRequest)['start'] ?? date('Y-m-d', strtotime('monday this week', strtotime($weekRequest)));
  $dayLabels = ['mon' => 'Thứ 2', 'tue' => 'Thứ 3', 'wed' => 'Thứ 4', 'thu' => 'Thứ 5', 'fri' => 'Thứ 6', 'sat' => 'Thứ 7', 'sun' => 'Chủ nhật']; ?>
  <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3"><h3 class="mb-0">Thực đơn Excel · tuần <?= e(date('d/m/Y', strtotime($week))) ?></h3>
    <form method="get" class="d-flex gap-2"><input type="hidden" name="tab" value="menu"><input class="form-control" type="date" name="week" value="<?= e($week) ?>" aria-label="Ngày trong tuần"><button class="btn btn-outline-secondary text-nowrap">Chọn tuần</button></form></div>
  <div class="d-flex flex-wrap gap-2 mb-3"><a class="btn btn-outline-success" href="<?= e(BASE_URL . 'noitru_bep.php?' . http_build_query(['tab' => 'menu', 'week' => $week, 'export' => 'xlsx'])) ?>">Tải Mẫu 06 tuần này</a><a class="btn btn-outline-secondary" href="<?= e(BASE_URL . 'noitru.php?' . http_build_query(['tab' => 'menu', 'menu_view' => 'week', 'week' => $week])) ?>">Mở thực đơn tuần</a></div>
  <?php if ($canEditCurrent) require __DIR__ . '/includes/noitru_menu_import_view.php'; ?>
<?php else: ?>
  <nav class="menu-subtabs mb-3" aria-label="Tiền ăn"><?php $setting = ($_GET['meal_settings'] ?? '') === 'finance' ? 'finance' : 'settlement'; foreach (['settlement' => 'Quyết toán tháng', 'finance' => 'Mức hỗ trợ và cách tính'] as $key => $label): ?><a href="<?= e(BASE_URL . 'noitru_bep.php?' . http_build_query(['tab' => 'meal_summary', 'meal_settings' => $key, 'date' => $date])) ?>"<?= $setting === $key ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
  <?php if (!$canEditCurrent): ?><div class="alert alert-light border">Tài khoản này chỉ xem.</div><?php endif; ?>
  <?php require __DIR__ . ($setting === 'finance' ? '/includes/noitru_meal_finance_view.php' : '/includes/noitru_meal_settlement_view.php'); ?>
<?php endif; ?>
</div></main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
