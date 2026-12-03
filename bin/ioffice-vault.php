<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/instance_config.php';
require_once dirname(__DIR__) . '/includes/ioffice_vault.php';
try {
    if (($argv[1] ?? '') === 'init') cds_ioffice_vault_init();
    elseif (($argv[1] ?? '') !== 'check') throw new RuntimeException('Dùng: php bin/ioffice-vault.php init|check');
    $ready = true;
    foreach (cds_external_accounts() as $id => $profile) {
        $status = cds_external_vault_status($id);
        $ready = $ready && $status['ready'];
        echo $profile['label'].' · '.$status['message'].PHP_EOL;
        if ($status['ready']) {
            echo $status['saved'] ? "Đã lưu tài khoản. Chưa xác minh đăng nhập.\n" : "Chưa nhập tài khoản.\n";
        }
    }
    echo 'PHP cURL: ' . (extension_loaded('curl') ? 'Có' : 'Thiếu') . PHP_EOL;
    echo 'PHP proc_open: ' . (function_exists('proc_open') ? 'Có' : 'Bị tắt') . PHP_EOL;
    echo "Khả năng chạy Chromium/Playwright và Cron Jobs: cần nhà cung cấp hosting xác nhận.\n";
    exit($ready ? 0 : 1);
} catch (Throwable $e) { fwrite(STDERR, "Không khởi tạo được kho. Kiểm tra đường dẫn, quyền và PHP Sodium.\n"); exit(1); }
