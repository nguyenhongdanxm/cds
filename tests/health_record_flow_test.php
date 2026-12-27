<?php
/** Synthetic HTTP regression: execute the real save handler and render the real form. */
declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    define('BASE_URL', '/');
    define('NOITRU_MEDICINES', getenv('HEALTH_TEST_DIR').'/medicines.json');
    define('NOITRU_MEDICINE_TX', getenv('HEALTH_TEST_DIR').'/transactions.json');
    define('NOITRU_HEALTH', getenv('HEALTH_TEST_DIR').'/health.json');
    function load_json($file, $default = []) { return is_file($file) ? json_decode(file_get_contents($file), true) : $default; }
    function save_json($file, $rows) { return file_put_contents($file, json_encode($rows, JSON_UNESCAPED_UNICODE)) !== false; }
    function flash($message, $type = 'success') { save_json(getenv('HEALTH_TEST_DIR').'/flash.json', compact('message', 'type')); }
    function can_class($class) { return $class === '6A'; }
    function noitru_boarders_on_date($date) { return [['id'=>'student-a','name'=>'Học sinh A','class_name'=>'6A','code'=>'A'],['id'=>'student-b','name'=>'Học sinh B','class_name'=>'6A','code'=>'B']]; }
    function noitru_require_student_scope($id) { if (!in_array($id, ['student-a','student-b'], true)) throw new RuntimeException('Ngoài phạm vi.'); }
    function noitru_assignment_apply($rows) { return $rows; }
    function noitru_medicines_all() { return load_json(NOITRU_MEDICINES); }
    function noitru_health_all() { return load_json(NOITRU_HEALTH); }
    function noitru_medicine_find($id) { foreach (noitru_medicines_all() as $row) if ($row['id'] === $id) return $row; return null; }
    function noitru_medicine_adjust($id, $delta, $type, $note, $by) {
        $rows = noitru_medicines_all();
        foreach ($rows as &$row) if ($row['id'] === $id) $row['quantity'] += $delta;
        unset($row);
        save_json(NOITRU_MEDICINES, $rows);
        $tx = load_json(NOITRU_MEDICINE_TX); $tx[] = compact('id','delta','type'); save_json(NOITRU_MEDICINE_TX, $tx);
    }
    function noitru_health_save($record) {
        $rows = noitru_health_all();
        if ($record['id'] === '') $record['id'] = 'health-'.(count($rows)+1);
        $found = false;
        foreach ($rows as &$row) if ($row['id'] === $record['id']) { $row = $record; $found = true; }
        unset($row);
        if (!$found) $rows[] = $record;
        save_json(NOITRU_HEALTH, $rows); return $record['id'];
    }
    function e($text) { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
    function csdl_compare_class_names($a, $b) { return strcmp($a, $b); }
    function csdl_sort_students(&$rows) { usort($rows, fn($a,$b) => strcmp($a['name'],$b['name'])); }
    $user = ['name'=>'Test']; $canEditCurrent = true; $canDeleteCurrent = true;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') require __DIR__.'/../includes/noitru_health_record_save.php';
    $boarders = noitru_boarders_on_date($_GET['date'] ?? date('Y-m-d'));
    require __DIR__.'/../includes/noitru_health_view.php';
    return;
}

function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function request($base, $path, $post = null) {
    $options = ['http'=>['ignore_errors'=>true,'follow_location'=>0,'timeout'=>5]];
    if ($post !== null) $options['http'] += ['method'=>'POST','header'=>"Content-Type: application/x-www-form-urlencoded\r\n",'content'=>http_build_query($post)];
    $body = file_get_contents($base.$path, false, stream_context_create($options));
    return [$body, $http_response_header];
}
function location($headers) { foreach ($headers as $header) if (stripos($header,'Location: ') === 0) return substr($header,10); return ''; }
function xpath($body) { $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$body); return new DOMXPath($dom); }
function cleanForm($body, $date) {
    $xp = xpath($body);
    check($xp->evaluate('string(//form[@id="healthRecordForm"]/input[@name="id"]/@value)') === '', 'New form must have no record ID');
    check($xp->query('//input[@name="student_id" and (@checked or @disabled)]')->length === 0, 'All pupils must be selectable, with none preselected');
    check($xp->query('//input[@name="student_id"]')->length === 2, 'Both pupils present');
    check($xp->evaluate('string(//textarea[@name="diagnosis"])') === '', 'Diagnosis cleared');
    check($xp->evaluate('string(//input[@name="treatment"]/@value)') === '', 'Treatment cleared');
    check($xp->evaluate('string(//textarea[@name="note"])') === '', 'Note cleared');
    check($xp->query('//input[@name="parent_contacted" and @checked]')->length === 0, 'Parent contact cleared');
    check(str_contains($body, 'const savedMedicines=[];'), 'No previous medicines or quantities restored by JS');
    check($xp->evaluate('string(//input[@name="date"]/@value)') === $date, 'Selected date retained');
}

$dir = sys_get_temp_dir().'/health-flow-'.bin2hex(random_bytes(6)); mkdir($dir);
$seed = [['id'=>'health-1','student_id'=>'student-a','student_name'=>'Học sinh A','class_name'=>'6A','date'=>'2026-12-27','type'=>'medicine','diagnosis'=>'Triệu chứng A','treatment'=>'Theo dõi A','note'=>'Ghi chú A','parent_contacted'=>true,'medicines'=>[['id'=>'medicine-1','name'=>'Thuốc mẫu','unit'=>'viên','quantity'=>3]]]];
file_put_contents($dir.'/health.json', json_encode($seed));
file_put_contents($dir.'/medicines.json', json_encode([['id'=>'medicine-1','name'=>'Thuốc mẫu','unit'=>'viên','quantity'=>17]]));
file_put_contents($dir.'/transactions.json', '[]');
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error); check((bool)$socket, $error);
$address = stream_socket_get_name($socket, false); fclose($socket);
$env = getenv(); $env['HEALTH_TEST_DIR'] = $dir;
$server = proc_open([PHP_BINARY,'-d','display_errors=1','-d','opcache.enable_cli=0','-d','opcache.jit=0','-d','opcache.jit_buffer_size=0','-S',$address,__FILE__], [0=>['pipe','r'],1=>['file',$dir.'/server.log','a'],2=>['file',$dir.'/server.log','a']], $pipes, __DIR__.'/..', $env);
check(is_resource($server), 'Test server starts'); fclose($pipes[0]);
$base = 'http://'.$address;
try {
    $ready = false;
    for ($i=0; $i<100; $i++) { $probe = @stream_socket_client('tcp://'.$address, $errno, $error, .1); if ($probe) { fclose($probe); $ready = true; break; } usleep(20000); }
    check($ready, 'Test server ready');
    $editPath = '/noitru.php?tab=health&health_view=record&edit=health-1&date=2026-12-27';
    [$body] = request($base, $editPath); $xp = xpath($body);
    check($xp->query('//input[@name="student_id" and @value="student-b" and @disabled]')->length === 1, 'Editing still protects pupil identity');
    check($xp->evaluate('string(//textarea[@name="diagnosis"])') === 'Triệu chứng A', 'History edit retains saved values');
    $newPath = $xp->evaluate('string(//a[@id="healthNewRecord"]/@href)');
    check($newPath === '/noitru.php?tab=health&health_view=record&date=2026-12-27', 'Visible new-record link removes edit ID and retains date');
    $before = file_get_contents($dir.'/health.json');
    [$body] = request($base, $newPath); cleanForm($body, '2026-12-27');
    check(file_get_contents($dir.'/health.json') === $before, 'Starting new form never writes a record');

    $post = ['id'=>'health-1','student_id'=>'student-a','date'=>'2026-12-27','type'=>'medicine','diagnosis'=>'Đã sửa A','treatment'=>'Xử trí A','note'=>'Ghi chú A','parent_contacted'=>'1','medicine_id'=>['medicine-1'],'medicine_qty'=>[3]];
    [, $headers] = request($base, $editPath, $post);
    check(location($headers) === $newPath, 'Successful edit redirects out of edit mode');
    [$body] = request($base, location($headers)); cleanForm($body, '2026-12-27');
    check(json_decode(file_get_contents($dir.'/medicines.json'),true)[0]['quantity'] === 17, 'Editing same quantity does not issue medicines twice');

    $post = ['id'=>'','student_id'=>'student-b','date'=>'2026-12-27','type'=>'medicine','diagnosis'=>'Triệu chứng B','medicine_id'=>['medicine-1'],'medicine_qty'=>[2]];
    [, $headers] = request($base, $newPath, $post);
    check(location($headers) === $newPath, 'Successful create returns blank form');
    [$body] = request($base, location($headers)); cleanForm($body, '2026-12-27');
    $records = json_decode(file_get_contents($dir.'/health.json'),true);
    check(count($records) === 2 && $records[0]['student_id'] === 'student-a' && $records[0]['diagnosis'] === 'Đã sửa A', 'Second pupil never overwrites the first');
    check($records[1]['student_id'] === 'student-b' && $records[1]['diagnosis'] === 'Triệu chứng B' && $records[1]['medicines'][0]['quantity'] === 2, 'Second pupil keeps separate values');
    check(json_decode(file_get_contents($dir.'/medicines.json'),true)[0]['quantity'] === 15, 'New visit issues only its own quantity');
    check(count(json_decode(file_get_contents($dir.'/transactions.json'),true)) === 1, 'Exactly one inventory transaction');

    $before = array_map('file_get_contents', [$dir.'/health.json',$dir.'/medicines.json',$dir.'/transactions.json']);
    $post['id'] = 'health-1'; // Forged attempt to reassign an existing record.
    [, $headers] = request($base, $editPath, $post);
    check(location($headers) === '/noitru.php?tab=health&health_view=record&edit=health-1', 'Rejected edit stays in edit mode');
    check(json_decode(file_get_contents($dir.'/flash.json'),true)['type'] === 'danger', 'Rejected edit reports failure');
    $post['student_id'] = 'student-a'; $post['medicine_qty'] = [999];
    [, $headers] = request($base, $editPath, $post);
    check(str_contains(location($headers), 'edit=health-1'), 'Insufficient stock does not redirect to success form');
    check(array_map('file_get_contents', [$dir.'/health.json',$dir.'/medicines.json',$dir.'/transactions.json']) === $before, 'Failed saves leave both records and stock unchanged');
    [$body] = request($base, $newPath.'&student_id=student-b');
    check(xpath($body)->query('//input[@name="student_id" and @value="student-b" and @checked and not(@disabled)]')->length === 1, 'QR preselection remains supported');
    $serverLog = file_get_contents($dir.'/server.log');
    check(!preg_match('/PHP (Warning|Fatal|Notice|Deprecated)|Parse error/', $serverLog), 'No runtime warnings: '.$serverLog);
    echo "PASS health record HTTP flow: clear after create/edit, selectable next pupil, date retained, visible edit exit, separate records, stock deltas and rejected edits preserved.\n";
} finally {
    proc_terminate($server); proc_close($server);
    foreach (glob($dir.'/*') as $file) unlink($file);
    rmdir($dir);
}
