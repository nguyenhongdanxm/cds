<?php
/** Local encrypted credentials for the TrolyAI external account profiles. */
function cds_external_accounts(): array
{
    return [
        'ioffice' => [
            'label' => 'VNPT iOffice',
            'host' => 'vpdttq.vnptioffice.vn',
            'url' => 'https://vpdttq.vnptioffice.vn/qlvbdh/main?lang=vi',
            'paths' => ['/', '/qlvbdh/main'],
            'query' => ['lang=vi'],
            'file' => 'account.enc',
        ],
        'csdl-nganh' => [
            'label' => 'CSDL ngành giáo dục Tuyên Quang',
            'host' => 'truong.tuyenquang.edu.vn',
            'url' => 'https://truong.tuyenquang.edu.vn/Login.aspx?returnUrl=~/default.aspx',
            'paths' => ['/', '/Login.aspx', '/default.aspx'],
            'query' => ['returnUrl=~/default.aspx'],
            'file' => 'education-account.enc',
        ],
    ];
}

function cds_external_account(string $service): array
{
    return cds_external_accounts()[$service] ?? throw new RuntimeException('Dịch vụ không hợp lệ.');
}

function cds_external_account_url(string $service, string $url): string
{
    $target = cds_external_account($service);
    $url = trim($url);
    $parts = parse_url($url);
    if (strlen($url) > 512 || preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, '\\')
        || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
        || strtolower($parts['host'] ?? '') !== $target['host']
        || array_intersect_key($parts, array_flip(['port','user','pass','fragment']))
        || !in_array($parts['path'] ?? '/', $target['paths'], true)
        || (isset($parts['query']) && !in_array(rawurldecode($parts['query']), $target['query'], true))
    ) {
        throw new RuntimeException('Dùng đường dẫn HTTPS đúng cổng '.$target['label'].' ghi trong biểu mẫu.');
    }
    return $url;
}

function cds_ioffice_vault_default_dir(): bool
{
    return (string)getenv('CDS_IOFFICE_VAULT_DIR') === '' && function_exists('cds_instance_private_path');
}

function cds_ioffice_vault_dir(bool $create = false): string
{
    $useDefault = cds_ioffice_vault_default_dir();
    $path = $useDefault ? cds_instance_private_path('external-accounts') : (string)getenv('CDS_IOFFICE_VAULT_DIR');
    if ($path === '' || $path[0] !== '/' || is_link($path)) {
        throw new RuntimeException('Cần cấu hình kho tài khoản ngoài thư mục web.');
    }
    $real = realpath($path);
    if ($real === false) {
        if (!$create || !$useDefault) throw new RuntimeException('Kho chưa được khởi tạo trên hosting.');
        $parent = realpath(dirname($path));
        if ($parent === false) {
            $grandparent = realpath(dirname($path, 2));
            if ($grandparent === false) throw new RuntimeException('Không tìm thấy thư mục cấu hình riêng của CDS.');
            $parent = $grandparent.'/'.basename(dirname($path));
        }
        $real = rtrim($parent, '/').'/'.basename($path);
        cds_ioffice_vault_check_location($real);
        if (!@mkdir($real, 0700, true) && !is_dir($real)) {
            throw new RuntimeException('Hosting chưa cho phép tạo kho tài khoản riêng. Kiểm tra quyền thư mục.');
        }
        if (is_link($real) || realpath($real) !== $real) throw new RuntimeException('Vị trí kho đã thay đổi.');
    }
    cds_ioffice_vault_check_location($real);
    if (!is_dir($real)) throw new RuntimeException('Kho chưa được khởi tạo trên hosting.');
    clearstatcache(true, $real);
    if ((fileperms($real) & 0777) !== 0700 || !is_writable($real)) {
        throw new RuntimeException('Thư mục kho phải có quyền 0700 và cho phép ghi.');
    }
    if (!function_exists('sodium_crypto_secretbox')) throw new RuntimeException('Hosting cần bật PHP Sodium.');
    return $real;
}

function cds_ioffice_vault_check_location(string $real): void
{
    $roots = [dirname(__DIR__), $_SERVER['DOCUMENT_ROOT'] ?? ''];
    for ($parent = $real; $parent !== '/'; $parent = dirname($parent)) {
        if (in_array(basename($parent), ['public_html', 'www', 'htdocs'], true)) {
            throw new RuntimeException('Kho phải nằm ngoài thư mục web.');
        }
    }
    foreach ($roots as $root) {
        $root = $root !== '' ? realpath($root) : false;
        if ($root !== false && ($real === $root || str_starts_with($real, rtrim($root, '/') . '/'))) {
            throw new RuntimeException('Kho phải nằm ngoài thư mục web.');
        }
    }
}

function cds_ioffice_private_file(string $path): string
{
    clearstatcache(true, $path);
    if (is_link($path) || !is_file($path) || (fileperms($path) & 0777) !== 0600) {
        throw new RuntimeException('Tệp kho không hợp lệ hoặc chưa có quyền 0600.');
    }
    $data = @file_get_contents($path);
    if (!is_string($data)) throw new RuntimeException('Không đọc được kho bảo mật.');
    return $data;
}

function cds_ioffice_vault_key(string $dir): string
{
    $key = cds_ioffice_private_file($dir . '/master.key');
    if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new RuntimeException('Khóa kho không hợp lệ.');
    return $key;
}

function cds_ioffice_vault_write(string $path, string $contents): void
{
    if (is_link($path)) throw new RuntimeException('Không ghi vào liên kết tệp.');
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(12));
    $mask = umask(0077);
    try {
        $stream = @fopen($tmp, 'xb');
        if ($stream === false) throw new RuntimeException('Không tạo được tệp kho.');
        try {
            if (fwrite($stream, $contents) !== strlen($contents) || !fflush($stream)) {
                throw new RuntimeException('Không ghi được tệp kho.');
            }
        } finally { fclose($stream); }
        if (!chmod($tmp, 0600) || !rename($tmp, $path)) throw new RuntimeException('Không lưu được kho.');
    } finally {
        if (is_file($tmp)) @unlink($tmp);
        umask($mask);
    }
}

/** Publish a complete key atomically. Concurrent initialization must never replace a key. */
function cds_ioffice_vault_create_key(string $dir): bool
{
    $path = $dir.'/master.key';
    if (file_exists($path) || is_link($path)) return false;
    foreach (cds_external_accounts() as $profile) {
        $record = $dir.'/'.$profile['file'];
        if (file_exists($record) || is_link($record)) {
            throw new RuntimeException('Kho đã có tài khoản. Cần khôi phục khóa hiện có từ bản sao lưu.');
        }
    }
    $tmp = $path.'.new.'.bin2hex(random_bytes(12));
    $key = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    try {
        cds_ioffice_vault_write($tmp, $key);
        if (@link($tmp, $path)) return true;
        if (file_exists($path) || is_link($path)) return false;
        throw new RuntimeException('Không tạo được khóa bảo mật. Kiểm tra quyền hosting.');
    } finally {
        sodium_memzero($key);
        if (is_file($tmp)) @unlink($tmp);
    }
}

function cds_ioffice_vault_init(): void
{
    if (PHP_SAPI !== 'cli') throw new RuntimeException('Chỉ khởi tạo kho bằng Terminal cPanel.');
    if (!cds_ioffice_vault_create_key(cds_ioffice_vault_dir(cds_ioffice_vault_default_dir()))) {
        throw new RuntimeException('Khóa đã tồn tại. Không ghi đè.');
    }
}

/** Called only after the controller has checked admin, HTTPS, CSRF and consent. */
function cds_external_vault_prepare(): void
{
    if (!cds_ioffice_vault_default_dir()) return;
    $dir = cds_ioffice_vault_dir(true);
    cds_ioffice_vault_create_key($dir);
}

function cds_ioffice_vault_save(string $username, string $password): void
{
    cds_external_vault_save('ioffice', cds_external_account('ioffice')['url'], $username, $password);
}

function cds_external_vault_save(string $service, string $url, string $username, string $password): void
{
    $profile = cds_external_account($service);
    $url = cds_external_account_url($service, $url);
    $username = trim($username);
    if ($username === '' || strlen($username) > 250 || $password === '' || strlen($password) > 4096) {
        throw new RuntimeException('Tên truy cập hoặc mật khẩu không hợp lệ.');
    }
    $dir = cds_ioffice_vault_dir();
    $key = cds_ioffice_vault_key($dir);
    $plain = '';
    try {
        $plain = json_encode(['origin'=>'https://'.$profile['host'], 'service'=>$service, 'url'=>$url,
            'username'=>$username, 'password'=>$password, 'updated_at'=>gmdate('c')], JSON_THROW_ON_ERROR);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $encrypted = sodium_crypto_secretbox($plain, $nonce, $key);
        cds_ioffice_vault_write($dir . '/' . $profile['file'], 'CDSIO1:' . base64_encode($nonce . $encrypted));
    } finally { sodium_memzero($plain); sodium_memzero($key); }
}

/** Only internal server-side code may use this; never echo or log the result. */
function cds_ioffice_vault_read(): ?array
{
    return cds_external_vault_read('ioffice');
}

function cds_external_vault_read(string $service): ?array
{
    $profile = cds_external_account($service);
    $dir = cds_ioffice_vault_dir();
    $key = cds_ioffice_vault_key($dir);
    try {
        $file = $dir.'/'.$profile['file'];
        if (!file_exists($file) && !is_link($file)) return null;
        $raw = cds_ioffice_private_file($file);
        $bytes = str_starts_with($raw, 'CDSIO1:') ? base64_decode(substr($raw, 7), true) : false;
        if ($bytes === false || strlen($bytes) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new RuntimeException('Dữ liệu kho không hợp lệ.');
        }
        $plain = sodium_crypto_secretbox_open(substr($bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
        if ($plain === false) throw new RuntimeException('Không giải mã được kho; kiểm tra khóa và bản sao lưu.');
        try {
            $record = json_decode($plain, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($record) || ($record['origin'] ?? '') !== 'https://'.$profile['host']
                || ($record['service'] ?? ($service === 'ioffice' ? 'ioffice' : '')) !== $service
                || !is_string($record['username'] ?? null) || !is_string($record['password'] ?? null)) {
                throw new RuntimeException('Tài khoản trong kho không hợp lệ.');
            }
            $record['url'] = cds_external_account_url($service, $record['url'] ?? $profile['url']);
            return $record;
        } finally { sodium_memzero($plain); }
    } finally { sodium_memzero($key); }
}

function cds_ioffice_vault_status(): array
{
    return cds_external_vault_status('ioffice');
}

function cds_external_vault_status(string $service): array
{
    $profile = cds_external_account($service);
    try {
        $record = cds_external_vault_read($service);
        $at = $record['updated_at'] ?? '';
        if ($record !== null) sodium_memzero($record['password']);
        return ['ready'=>true, 'saved'=>$record !== null, 'updated_at'=>$at, 'url'=>$record['url'] ?? $profile['url'], 'message'=>'Kho đã sẵn sàng.'];
    } catch (Throwable $e) {
        return ['ready'=>false, 'saved'=>false, 'updated_at'=>'', 'url'=>$profile['url'], 'message'=>$e instanceof RuntimeException
            ? $e->getMessage() : 'Không đọc được kho bảo mật.'];
    }
}
