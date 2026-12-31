<?php
require_once __DIR__ . '/noitru_food_ledger.php';

function nt_safety_sections(): array {
    $fresh = ['item'=>'Tên thực phẩm','received'=>'Thời gian nhập','qty'=>'Khối lượng',
        'supplier'=>'Tên cơ sở cung cấp','address'=>'Địa chỉ / SĐT','carrier'=>'Người giao hàng','document'=>'Chứng từ, hóa đơn'];
    return [
        'fresh'=>['Bước 1 · Thực phẩm tươi', $fresh + [
            'sanitary'=>'Giấy ĐKVS, thú y','quarantine'=>'Giấy kiểm dịch','result'=>'Cảm quan','test'=>'Xét nghiệm nhanh (nếu có)','note'=>'Biện pháp xử lý / ghi chú']],
        'dry'=>['Bước 1 · Thực phẩm khô', [
            'item'=>'Tên thực phẩm','maker'=>'Tên cơ sở sản xuất','maker_address'=>'Địa chỉ sản xuất','received'=>'Thời gian nhập',
            'qty'=>'Số lượng','supplier'=>'Tên cơ sở cung cấp','carrier'=>'Người giao hàng','address'=>'Địa chỉ / SĐT',
            'expiry'=>'Hạn sử dụng','storage'=>'Điều kiện bảo quản','document'=>'Chứng từ, hóa đơn','result'=>'Cảm quan','note'=>'Biện pháp xử lý / ghi chú']],
        'prep'=>['Bước 2 · Khi chế biến', [
            'meal'=>'Bữa ăn','item'=>'Tên món ăn','ingredients'=>'Nguyên liệu chính','servings'=>'Số suất',
            'prep'=>'Kết thúc sơ chế','cooked'=>'Kết thúc chế biến','staff'=>'Vệ sinh người chế biến','tools'=>'Vệ sinh dụng cụ',
            'area'=>'Khu vực chế biến','result'=>'Cảm quan','note'=>'Biện pháp xử lý / ghi chú']],
        'serve'=>['Bước 3 · Trước khi ăn', [
            'meal'=>'Bữa ăn','item'=>'Tên món ăn','servings'=>'Số suất','portioned'=>'Chia món xong','eaten'=>'Bắt đầu ăn',
            'tools'=>'Dụng cụ, che đậy và bảo quản','result'=>'Cảm quan','note'=>'Biện pháp xử lý / ghi chú']],
        'sample'=>['Lưu mẫu và hủy mẫu', [
            'item'=>'Tên mẫu thức ăn','meal'=>'Bữa ăn','servings'=>'Số suất','amount'=>'Khối lượng / thể tích (g/ml)',
            'container'=>'Dụng cụ đựng mẫu','temperature'=>'Nhiệt độ (°C)','taken'=>'Thời gian lấy mẫu',
            'disposed'=>'Thời gian hủy mẫu','note'=>'Chất lượng mẫu / ghi chú','keeper'=>'Người lưu mẫu','disposer'=>'Người hủy mẫu']],
    ];
}

function nt_safety_meals(): array {
    return ['sang'=>'Sáng','trua'=>'Trưa','toi'=>'Tối'];
}

function nt_safety_url(string $date, array $params = []): string {
    return BASE_URL.'noitru_bep.php?'.http_build_query(['tab'=>'food_safety','date'=>$date] + $params);
}

function nt_safety_record(string $date): array {
    $stmt = cds_db()->prepare('SELECT revision,payload,updated_by,closed_at,closed_by FROM cds_noitru_food_safety WHERE record_date=?');
    $stmt->execute([$date]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['revision'=>0,'data'=>[],'closed_at'=>null,'closed_by'=>null,'updated_by'=>null];
    $row['data'] = json_decode($row['payload'], true, 64, JSON_THROW_ON_ERROR);
    unset($row['payload']);
    return $row;
}

function nt_safety_day(string $date): array {
    $calendar = csdl_week_for_date($date);
    $week = $calendar['start'] ?? date('Y-m-d', strtotime('monday this week', strtotime($date)));
    $menu = noitru_menu_for_week($week) ?? [];
    $day = strtolower(date('D', strtotime($date)));
    $reports = nt_meal_day_overview($date, noitru_boarders_on_date($date))['meals'];
    $rows = ['fresh'=>[],'dry'=>[],'prep'=>[],'serve'=>[],'sample'=>[]];
    $summary = [];
    $food = nt_food_rows($date,$date);
    $used = [];
    foreach ($food as $line) {
        if ($line['kind'] !== 'issue' || !isset(nt_safety_meals()[$line['meal']])) continue;
        $used[$line['meal']][] = $line['item'].' '.nt_safety_quantity($line);
    }
    foreach (nt_safety_meals() as $meal=>$label) {
        $report = $reports[$meal] ?? [];
        $off = ($report['state'] ?? '') === 'off';
        $ready = $off || (!empty($report['reported']) && empty($report['missing']));
        $servings = $ready ? (string)($report['eat'] ?? 0) : '';
        $summary[$meal] = ['servings'=>$servings,'off'=>$off,'ingredients'=>implode(', ', $used[$meal] ?? [])];
        if ($off) continue;
        $value = $menu['meals'][$day][$meal] ?? '';
        $names = is_array($value) ? $value : preg_split('/[,;\r\n]+/u', (string)$value);
        foreach (array_unique(array_map('trim', $names ?: [])) as $name) {
            if ($name === '') continue;
            $item = ['item'=>$name,'meal'=>$meal,'servings'=>$servings,
                'ref'=>$meal.':'.substr(hash('sha256', mb_strtolower($name, 'UTF-8')), 0, 20)];
            foreach (['prep','serve','sample'] as $section) $rows[$section][] = $item;
        }
    }
    $purchases = [];
    $receipts = [];
    $linked = [];
    foreach ($food as $line) {
        if ($line['kind']==='purchase') $purchases[] = $line;
        if ($line['kind']!=='receipt') continue;
        $sourceId = (int)$line['source_id'];
        if ($sourceId) {
            if (!array_key_exists($sourceId,$linked)) $linked[$sourceId] = nt_food_document($sourceId);
            $origin = $linked[$sourceId];
            $line['supplier'] = $origin['party'] ?? '';
            $line['supplier_address'] = $origin['contact_address'] ?? '';
        }
        $receipts[] = $line;
    }
    foreach ($purchases as $line) if (!array_key_exists((int)$line['id'],$linked)) $receipts[] = $line;
    return ['rows'=>$rows,'summary'=>$summary,'received'=>$receipts];
}

function nt_safety_quantity(array $line): string {
    return rtrim(rtrim(number_format($line['quantity_milli']/1000, 3, ',', ''), '0'), ',').' '.$line['unit'];
}

function nt_safety_receipt(array $line): array {
    return ['ref'=>'stock:'.$line['id'].':'.$line['line_no'],'item'=>$line['item'],
        'qty'=>nt_safety_quantity($line),'document'=>($line['source_no'] ? $line['source_no'].' / ' : '').$line['document_no'],
        'carrier'=>$line['kind']==='receipt' ? $line['party'] : '',
        'supplier'=>$line['kind']==='purchase' ? $line['party'] : ($line['supplier'] ?? ''),
        'address'=>$line['kind']==='purchase' ? (string)(($line['detail']['purchase_address'] ?? '') ?: $line['contact_address']) : ($line['supplier_address'] ?? '')];
}

function nt_safety_rows_for(array $data, array $source, string $section): array {
    if (isset($data[$section])) return $data[$section]['rows'];
    if (in_array($section, ['serve','sample'], true) && isset($data['prep']) && !$data['prep']['empty']) {
        return array_map(static fn($row)=>array_intersect_key($row, array_flip(['ref','item','meal','servings'])), $data['prep']['rows']);
    }
    return $source['rows'][$section];
}

function nt_safety_text(mixed $raw, int $max = 500): string {
    if (!is_string($raw) || !mb_check_encoding($raw,'UTF-8') || mb_strlen($raw,'UTF-8') > $max) {
        throw new InvalidArgumentException('Một ô vượt độ dài hoặc chứa dữ liệu không hợp lệ.');
    }
    return trim($raw);
}

function nt_safety_section_input(array $post, string $section, array $source, array $data): array {
    $fields = nt_safety_sections()[$section][1];
    $received = [];
    foreach ($source['received'] as $line) {
        $row = nt_safety_receipt($line);
        $received[$row['ref']] = $row;
    }
    $rows = [];
    $used = [];
    $input = $post['row'] ?? [];
    if (!is_array($input) || count($input)>60 || !isset($post['form_end'])) {
        throw new InvalidArgumentException('Mỗi phần lưu được tối đa 60 dòng. Vui lòng kiểm tra số dòng.');
    }
    foreach ($input as $entry) {
        if (!is_array($entry)) throw new InvalidArgumentException('Dòng hồ sơ không hợp lệ.');
        $row = [];
        foreach ($fields as $key=>$label) $row[$key] = nt_safety_text($entry[$key] ?? '');
        $ref = nt_safety_text($entry['ref'] ?? '', 70);
        if (!array_filter($row, static fn($value)=>$value!=='')) continue;
        if ($row['item']==='') throw new InvalidArgumentException('Nhập tên thực phẩm hoặc tên món cho dòng có dữ liệu.');
        if (isset($row['result']) && !in_array($row['result'], ['','pass','fail'], true)) throw new InvalidArgumentException('Kết quả kiểm tra không hợp lệ.');
        if (isset($row['test']) && !in_array($row['test'], ['','pass','fail'], true)) throw new InvalidArgumentException('Kết quả xét nghiệm không hợp lệ.');
        if (isset($row['meal']) && !isset(nt_safety_meals()[$row['meal']])) throw new InvalidArgumentException('Chọn bữa cho từng món.');
        if (isset($row['servings']) && $row['servings']!=='' && !preg_match('/^\d{1,6}$/D',$row['servings'])) {
            throw new InvalidArgumentException('Số suất phải là số nguyên không âm.');
        }
        foreach (['received','prep','cooked','portioned','eaten','taken','disposed'] as $key) {
            if (!isset($row[$key]) || $row[$key]==='') continue;
            $value = $row[$key];
            if (!preg_match('/^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d$/D',$value)
                || !csdl_class_date(substr($value,0,10))) {
                throw new InvalidArgumentException('Kiểm tra ngày và giờ ở cột '.$fields[$key].'.');
            }
        }
        if ($section==='sample' && $row['disposed']!=='' && ($row['taken']==='' || $row['disposed']<$row['taken'])) {
            throw new InvalidArgumentException('Giờ hủy mẫu phải sau hoặc bằng giờ lấy mẫu đã ghi.');
        }
        if ($section==='prep' && $row['prep']!=='' && $row['cooked']!=='' && $row['prep']>$row['cooked']) {
            throw new InvalidArgumentException('Giờ chế biến xong phải sau giờ sơ chế.');
        }
        if ($section==='serve' && $row['portioned']!=='' && $row['eaten']!=='' && $row['portioned']>$row['eaten']) {
            throw new InvalidArgumentException('Giờ ăn phải sau giờ chia món.');
        }
        if ($ref!=='') $used[$ref] = true;
        $rows[] = ['ref'=>$ref] + $row;
    }
    $empty = nt_safety_text($post['empty'] ?? '', 191);
    if (($post['pull'] ?? '')==='1' && $empty==='') {
        $other = $section === 'fresh' ? 'dry' : 'fresh';
        foreach ($data[$other]['rows'] ?? [] as $row) if ($row['ref']!=='') $used[$row['ref']] = true;
        $available = in_array($section, ['fresh','dry'], true) ? $received : nt_safety_rows_for(
            array_diff_key($data, [$section=>true]), $source, $section);
        foreach ($available as $row) {
            if (isset($used[$row['ref']])) continue;
            $rows[] = $row;
            $used[$row['ref']] = true;
        }
    }
    if (!empty($post['stock_ref'])) {
        $ref = nt_safety_text($post['stock_ref'],70);
        $other = $section === 'fresh' ? 'dry' : 'fresh';
        if (!in_array($section, ['fresh','dry'], true) || !isset($received[$ref])) throw new InvalidArgumentException('Chứng từ gốc không hợp lệ.');
        foreach ($data[$other]['rows'] ?? [] as $row) if ($row['ref']===$ref) throw new InvalidArgumentException('Dòng chứng từ đã có trong phần thực phẩm còn lại.');
        if (!isset($used[$ref])) $rows[] = $received[$ref];
    }
    if (count($rows)>60) throw new InvalidArgumentException('Mỗi phần lưu được tối đa 60 dòng.');
    if ($empty!=='' && $rows) throw new InvalidArgumentException('Chỉ điền lý do không phát sinh khi phần này không còn dòng.');
    return ['rows'=>$rows,'empty'=>$empty,'inspector'=>nt_safety_text($post['inspector'] ?? '',191),
        'representative'=>nt_safety_text($post['representative'] ?? '',191)];
}

function nt_safety_close_check(array $data): void {
    $required = [
        'fresh'=>['received','qty','result'], 'dry'=>['received','qty','result'],
        'prep'=>['servings','prep','cooked','staff','tools','area','result'],
        'serve'=>['servings','portioned','eaten','tools','result'],
        'sample'=>['servings','amount','container','temperature','taken','disposed','keeper','disposer'],
    ];
    foreach (nt_safety_sections() as $section=>[$title]) {
        $entry = $data[$section] ?? [];
        if (!empty($entry['empty'])) continue;
        if (empty($entry['rows']) || empty($entry['inspector'])) {
            throw new InvalidArgumentException($title.' cần có dữ liệu và người kiểm tra, hoặc lý do không phát sinh.');
        }
        foreach ($entry['rows'] as $i=>$row) {
            foreach ($required[$section] as $key) {
                if (($row[$key] ?? '')==='') throw new InvalidArgumentException($title.' còn thiếu thông tin tại dòng '.($i+1).'.');
            }
            if (in_array('fail', [$row['result'] ?? '',$row['test'] ?? ''], true) && empty($row['note'])) {
                throw new InvalidArgumentException($title.' cần ghi biện pháp xử lý cho dòng không đạt.');
            }
        }
    }
    $meals = [];
    foreach (['prep','serve','sample'] as $section) {
        foreach ($data[$section]['rows'] ?? [] as $row) $meals[$section][] = [$row['meal'], mb_strtolower($row['item'],'UTF-8'), (int)$row['servings']];
        if (isset($meals[$section])) sort($meals[$section]);
    }
    if (($meals['prep'] ?? [])!==($meals['serve'] ?? []) || ($meals['serve'] ?? [])!==($meals['sample'] ?? [])) {
        throw new InvalidArgumentException('Hãy đối chiếu món và số suất giữa Bước 2, Bước 3 và sổ lưu mẫu trước khi chốt.');
    }
}

function nt_safety_handle(array $user): void {
    $date = $_GET['date'] ?? csdl_class_today();
    if (!is_string($date) || !csdl_class_date($date)) $date = csdl_class_today();
    if (($_GET['export'] ?? '')==='xlsx' && $_SERVER['REQUEST_METHOD']==='GET') {
        require_once __DIR__ . '/noitru_food_safety_export.php';
        try {
            $record = nt_safety_record($date);
            if (!$record['data']) throw new InvalidArgumentException('Cần lưu dữ liệu trước khi xuất hồ sơ.');
            nt_safety_export($date, $record);
        } catch (InvalidArgumentException $error) {
            flash($error->getMessage(),'warning');
        } catch (Throwable $error) {
            error_log('Xuất kiểm thực: '.$error->getMessage());
            flash('Chưa xuất được hồ sơ. Kiểm tra kết nối MySQL và cấu hình Excel.','warning');
        }
        header('Location: '.nt_safety_url($date));
        exit;
    }
    if ($_SERVER['REQUEST_METHOD']!=='POST') return;
    require_perm_level('nt.yte','edit');
    $section = $_GET['step'] ?? 'fresh';
    if (!is_string($section) || !isset(nt_safety_sections()[$section])) $section = 'fresh';
    try {
        $token = $_POST['food_token'] ?? null;
        if (!is_string($token) || !hash_equals(nt_food_token(),$token)) throw new InvalidArgumentException('Phiên lưu đã hết hạn.');
        $record = nt_safety_record($date);
        if ($record['closed_at']) throw new InvalidArgumentException('Hồ sơ ngày này đã chốt.');
        if ((string)$record['revision'] !== ($_POST['revision'] ?? '')) throw new InvalidArgumentException('Hồ sơ vừa thay đổi. Vui lòng kiểm tra lại trước khi lưu.');
        $data = $record['data'];
        $closing = ($_POST['action'] ?? '') === 'close';
        $actor = nt_safety_text($user['name'] ?? '',191);
        if ($closing) {
            nt_safety_close_check($data);
            $data['school'] = defined('SCHOOL_NAME') ? SCHOOL_NAME : '';
        } elseif (($_POST['action'] ?? '') === 'save') {
            $sources = (!empty($_POST['stock_ref']) || ($_POST['pull'] ?? '')==='1') ? nt_safety_day($date) : ['received'=>[],'rows'=>[]];
            $data[$section] = nt_safety_section_input($_POST,$section,$sources,$data);
        } else throw new InvalidArgumentException('Thao tác hồ sơ không hợp lệ.');
        nt_safety_save($date, (int)$record['revision'], $data, $actor, $closing);
        flash($closing ? 'Đã chốt hồ sơ kiểm thực và lưu mẫu.' : 'Đã lưu phần hồ sơ.');
    } catch (InvalidArgumentException $error) {
        flash($error->getMessage(),'warning');
        if (($_POST['action'] ?? '')==='save' && is_array($_POST['row'] ?? null)) {
            $_SESSION['nt_safety_retry'] = ['date'=>$date,'step'=>$section,'post'=>array_intersect_key($_POST, array_flip(
                ['row','revision','empty','inspector','representative']))];
        }
    } catch (Throwable $error) {
        error_log('Lưu kiểm thực: '.$error->getMessage());
        flash('Chưa lưu được hồ sơ. Kiểm tra kết nối và bảng Hồ sơ bữa ăn.','danger');
    }
    header('Location: '.nt_safety_url($date,['step'=>$section]));
    exit;
}

function nt_safety_save(string $date, int $revision, array $data, string $actor, bool $closing): void {
    $db = cds_db();
    $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (!$revision) {
        $insert = $db->prepare('INSERT INTO cds_noitru_food_safety (record_date,revision,payload,updated_by)
            VALUES (?,1,?,?) ON DUPLICATE KEY UPDATE revision=revision');
        $insert->execute([$date,$payload,$actor]);
        if ($insert->rowCount()===1) return;
    } else {
        $update = $db->prepare('UPDATE cds_noitru_food_safety SET revision=revision+1,payload=?,updated_by=?,
            closed_by=?,closed_at=IF(?=1,NOW(),NULL) WHERE record_date=? AND revision=? AND closed_at IS NULL');
        $update->execute([$payload,$actor,$closing ? $actor : null,(int)$closing,$date,$revision]);
        if ($update->rowCount()===1) return;
    }
    throw new InvalidArgumentException('Một người khác vừa cập nhật hồ sơ. Tải lại trang để kiểm tra.');
}
