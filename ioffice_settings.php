<?php
ini_set('display_errors', '0');
// Standalone credential page: do not inject global scripts or SVG UI under strict CSP.
define('CDS_GLOBAL_UI_BUFFERED', true);
require_once __DIR__ . '/includes/auth.php';
require_login();
$user = current_user();
if (($user['role'] ?? '') !== 'admin') { http_response_code(403); exit('Chỉ quản trị viên được quản lý tài khoản ngoài CDS.'); }
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Content-Type-Options: nosniff');
// Do not trust client-supplied X-Forwarded-Proto. Configure HTTPS at the origin.
$https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
if (!$https) { http_response_code(400); exit('Trang lưu tài khoản chỉ hoạt động qua HTTPS tại máy chủ.'); }
require_once __DIR__ . '/includes/ioffice_vault.php';
if (empty($_SESSION['ioffice_csrf'])) $_SESSION['ioffice_csrf'] = bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['ioffice_csrf'], $_POST['csrf'])) {
            throw new RuntimeException('Phiên làm việc không hợp lệ. Hãy tải lại trang.');
        }
        if (($_POST['consent'] ?? '') !== '1') throw new RuntimeException('Cần xác nhận cho phép lưu tài khoản.');
        $service = $_POST['service'] ?? 'ioffice';
        if (!is_string($service)) throw new RuntimeException('Dịch vụ không hợp lệ.');
        $profile = cds_external_account($service);
        $url = $_POST['url'] ?? $profile['url'];
        if (!is_string($url) || !is_string($_POST['username'] ?? null) || !is_string($_POST['password'] ?? null)) {
            throw new RuntimeException('Hãy nhập đường dẫn, tên truy cập và mật khẩu.');
        }
        $url = cds_external_account_url($service, $url);
        cds_external_vault_prepare();
        cds_external_vault_save($service, $url, $_POST['username'], $_POST['password']);
        flash('Đã lưu tài khoản mã hóa cho '.$profile['label'].'. Chưa xác minh đăng nhập.', 'success');
        $_SESSION['ioffice_csrf'] = bin2hex(random_bytes(32));
    } catch (Throwable $e) {
        flash($e instanceof RuntimeException ? $e->getMessage() : 'Không lưu được tài khoản. Kiểm tra cấu hình kho.', 'danger');
    } finally {
        if (function_exists('sodium_memzero') && isset($_POST['password']) && is_string($_POST['password'])) sodium_memzero($_POST['password']);
        unset($_POST['password']);
    }
    $selected = $_POST['service'] ?? '';
    $section = is_string($selected) && isset(cds_external_accounts()[$selected]) ? '#'.$selected : '';
    header('Location: ' . BASE_URL . 'ioffice_settings.php' . $section); exit;
}
$profiles = cds_external_accounts();
$canInitialize = cds_ioffice_vault_default_dir() && function_exists('sodium_crypto_secretbox');
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Ủy quyền tài khoản ngoài – TrolyAI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6fb;color:#182a42;font:16px/1.6 system-ui,sans-serif}main{max-width:850px;margin:auto;padding:24px}header{background:linear-gradient(120deg,#273d71,#176c85);color:white;padding:24px;border-radius:20px}h1{margin:0;font-size:26px}h2{font-size:19px}section{background:white;padding:24px;margin-top:18px;border:1px solid #dce4ef;border-radius:16px}a{color:#255a93}header a{color:white}label{display:block;font-weight:600;margin-top:16px}input:not([type=checkbox]){width:100%;font:inherit;padding:12px;border:1px solid #aab9cb;border-radius:8px}button{background:#215b91;color:white;font:inherit;border:0;border-radius:9px;padding:12px 20px;margin-top:20px}button:disabled{opacity:.5}small{color:#52647b}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:10px;border-bottom:1px solid #e4eaf2}.alert{padding:12px;border:1px solid #9bb1cb;border-radius:8px;margin-top:16px}.alert-danger{background:#fff1f1}.alert-success{background:#ecfff4}code{overflow-wrap:anywhere}input[type=checkbox]{width:20px;height:20px;vertical-align:middle}
</style></head>
<body><main>
<header>
<a href="<?=e(BASE_URL)?>trolyai.php#connections">← TrolyAI Workspace</a>
<h1>Ủy quyền tài khoản ngoài</h1>
<p>Lưu thông tin để chuẩn bị kết nối phục vụ kiểm tra, đọc và thống kê.</p>
</header>
<?php show_flash(); ?>
<?php foreach ($profiles as $service => $profile):
    $status = cds_external_vault_status($service);
    $prefix = 'external-'.$service;
?>
<section id="<?=e($service)?>" aria-labelledby="<?=e($prefix)?>-title">
<h2 id="<?=e($prefix)?>-title"><?=e($profile['label'])?></h2>
<table>
<tr><th scope="row">Kho bảo mật</th><td><?=e(!$status['ready'] && $canInitialize ? 'CDS sẽ thử tạo kho riêng khi lưu.' : $status['message'])?></td></tr>
<tr><th scope="row">Tài khoản</th><td><?=$status['saved'] ? 'Đã lưu mã hóa' : 'Chưa xác nhận thông tin đã lưu'?></td></tr>
<tr><th scope="row">Kết nối để đọc và thống kê</th><td>Chưa có bộ kết nối trực tiếp</td></tr>
</table>
<p><a href="<?=e($status['url'])?>" target="_blank" rel="noopener noreferrer">Mở cổng <?=e($profile['label'])?></a></p>
<form method="post" action="<?=e(BASE_URL)?>ioffice_settings.php#<?=e($service)?>" autocomplete="off">
<input type="hidden" name="csrf" value="<?=e($_SESSION['ioffice_csrf'])?>">
<input type="hidden" name="service" value="<?=e($service)?>">
<fieldset <?=$status['ready'] || $canInitialize ? '' : 'disabled'?> style="border:0;padding:0;margin:0">
<label for="<?=e($prefix)?>-url">Đường dẫn trang cần truy cập</label>
<input type="url" id="<?=e($prefix)?>-url" name="url" maxlength="512" required value="<?=e($status['url'])?>">
<label for="<?=e($prefix)?>-username">Tài khoản</label>
<input id="<?=e($prefix)?>-username" name="username" autocomplete="off" maxlength="250" required>
<label for="<?=e($prefix)?>-password">Mật khẩu</label>
<input type="password" id="<?=e($prefix)?>-password" name="password" autocomplete="new-password" maxlength="4096" required>
<label><input type="checkbox" name="consent" value="1" required> Cho phép CDS lưu tài khoản mã hóa cho mục đích kiểm tra, đọc và thống kê khi kết nối được cấu hình.</label>
<button type="submit"><?=$status['saved'] ? 'Cập nhật tài khoản' : 'Lưu tài khoản bảo mật'?></button>
</fieldset>
</form>
</section>
<?php endforeach; ?>
<section><h2>Kiểm tra hosting</h2><p>PHP Sodium <?=function_exists('sodium_crypto_secretbox') ? 'đang bật' : 'cần được bật'?>. Hướng dẫn cấu hình kho trong <code>docs/ioffice-cpanel.md</code>.</p></section>
</main></body></html>
