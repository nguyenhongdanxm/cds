<?php
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/noitru_food_supplier.php';
require_once __DIR__ . '/noitru_food_input.php';

function nt_food_document_kinds(): array {
    return ['purchase'=>'Bảng kê mua hàng','receipt'=>'Phiếu nhập kho','issue'=>'Phiếu xuất kho',
        'support_in'=>'Tiếp nhận hỗ trợ','support_use'=>'Sử dụng hỗ trợ'];
}

function nt_food_amount($raw, string $label, int $length): int {
    if (!is_string($raw) || !ctype_digit($raw) || strlen($raw) > $length) {
        throw new InvalidArgumentException($label . ' phải là số nguyên đồng không âm.');
    }
    return (int)$raw;
}

function nt_food_quantity(string $raw, int $row): int {
    if (!preg_match('/^([0-9]{1,7})(?:[.,]([0-9]{1,3}))?$/D', $raw, $parts)) {
        throw new InvalidArgumentException('Số lượng ở dòng '.$row.' phải là số dương, tối đa ba chữ số thập phân.');
    }
    $milli = (int)$parts[1] * 1000 + (int)str_pad($parts[2] ?? '', 3, '0');
    if ($milli === 0) throw new InvalidArgumentException('Số lượng ở dòng '.$row.' phải lớn hơn 0.');
    return $milli;
}

function nt_food_key(array $row): string {
    return mb_strtolower($row['item'], 'UTF-8') . "\t" . mb_strtolower($row['unit'], 'UTF-8');
}

function nt_food_lines($input, string $kind): array {
    if (!is_string($input) || strlen($input) > 50000) throw new InvalidArgumentException('Danh sách mặt hàng không hợp lệ.');
    $lines = [];
    foreach (preg_split('/\R/u', trim($input)) ?: [] as $n=>$line) {
        if (trim($line) === '') continue;
        $fields = array_map(static fn($field) => trim(preg_replace('/\s+/u',' ',$field)), explode(str_contains($line,"\t")?"\t":';',$line));
        if (count($fields) !== 4) throw new InvalidArgumentException('Dòng '.($n+1).' cần 4 cột: tên, đơn vị, số lượng và đơn giá.');
        [$item,$unit,$quantity,$price] = $fields;
        if ($item === '' || $unit === '' || mb_strlen($item,'UTF-8') > 160 || mb_strlen($unit,'UTF-8') > 32) {
            throw new InvalidArgumentException('Tên hoặc đơn vị ở dòng '.($n+1).' không hợp lệ.');
        }
        $cash = mb_strtolower($unit,'UTF-8') === 'đồng';
        if ($cash && !in_array($kind,['support_in','support_use'],true)) {
            throw new InvalidArgumentException('Đơn vị đồng chỉ dùng cho khoản hỗ trợ bằng tiền.');
        }
        $milli = $cash ? nt_food_amount($quantity,'Tiền hỗ trợ',9)*1000 : nt_food_quantity($quantity,$n+1);
        if ($milli <= 0) throw new InvalidArgumentException('Khoản hỗ trợ bằng tiền phải lớn hơn 0.');
        $unitPrice = $cash ? 1 : nt_food_amount($price,'Đơn giá dòng '.($n+1),9);
        $total = intdiv($milli,1000)*$unitPrice + intdiv(($milli % 1000)*$unitPrice+500,1000);
        $row = ['item'=>$item,'unit'=>$unit,'quantity_milli'=>$milli,'unit_price_vnd'=>$unitPrice,'total_vnd'=>$total];
        $key = nt_food_key($row);
        if (isset($lines[$key])) throw new InvalidArgumentException('Mặt hàng và đơn vị bị lặp tại dòng '.($n+1).'.');
        $lines[$key] = $row;
    }
    if (!$lines || count($lines) > 100) throw new InvalidArgumentException('Mỗi chứng từ cần từ 1 đến 100 dòng.');
    return $lines;
}

function nt_food_document(int $id): ?array {
    if ($id < 1) return null;
    $db = cds_db();
    $stmt = $db->prepare('SELECT * FROM cds_noitru_food_document WHERE id=?');
    $stmt->execute([$id]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$doc) return null;
    $stmt = $db->prepare('SELECT line_no,item,unit,quantity_milli,unit_price_vnd,total_vnd FROM cds_noitru_food_line WHERE document_id=? ORDER BY line_no');
    $stmt->execute([$id]);
    $doc['lines'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (nt_food_input_ready($db)) {
        $stmt = $db->prepare('SELECT line_no,supplier_id,details FROM cds_noitru_food_input WHERE document_id=?');
        $stmt->execute([$id]);
        $details = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'line_no');
        $doc['details'] = json_decode($details[0]['details'] ?? '[]', true, 16, JSON_THROW_ON_ERROR);
        foreach ($doc['lines'] as &$line) {
            $entry = $details[$line['line_no']] ?? [];
            $line['details'] = json_decode($entry['details'] ?? '[]', true, 16, JSON_THROW_ON_ERROR);
            $line['supplier_id'] = $entry['supplier_id'] ?? null;
        }
        unset($line);
    }
    return $doc;
}

function nt_food_rows(string $from, string $to, ?int $supplierId = null): array {
    $db = cds_db();
    $structured = nt_food_input_ready($db);
    $extra = $structured ? ',h.details AS header_json,r.details AS line_json' : '';
    $join = $structured ? ' LEFT JOIN cds_noitru_food_input h ON h.document_id=d.id AND h.line_no=0
        LEFT JOIN cds_noitru_food_input r ON r.document_id=d.id AND r.line_no=l.line_no' : '';
    $filter = '';
    if ($supplierId !== null) {
        $join .= ' LEFT JOIN cds_noitru_food_document_supplier f ON f.document_id=d.id';
        $filter = $structured ? ' AND COALESCE(r.supplier_id,f.supplier_id)=?' : ' AND f.supplier_id=?';
    }
    $stmt = $db->prepare('SELECT d.id,d.kind,d.document_date,d.document_no,d.source_id,src.document_no AS source_no,
           src.document_date AS source_date,d.party,d.contact_address,d.meal,d.purpose,d.actor,
           l.line_no,l.item,l.unit,l.quantity_milli,l.unit_price_vnd,l.total_vnd' . $extra . '
        FROM cds_noitru_food_document d JOIN cds_noitru_food_line l ON l.document_id=d.id
        LEFT JOIN cds_noitru_food_document src ON src.id=d.source_id' . $join . '
        WHERE d.document_date BETWEEN ? AND ?' . $filter . ' ORDER BY d.document_date,d.id,l.line_no');
    $stmt->execute($supplierId === null ? [$from,$to] : [$from,$to,$supplierId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['header'] = json_decode($row['header_json'] ?? '[]', true, 16, JSON_THROW_ON_ERROR);
        $row['detail'] = json_decode($row['line_json'] ?? '[]', true, 16, JSON_THROW_ON_ERROR);
        unset($row['header_json'], $row['line_json']);
    }
    unset($row);
    return $rows;
}

function nt_food_token(): string {
    $_SESSION['nt_food_token'] ??= bin2hex(random_bytes(24));
    return $_SESSION['nt_food_token'];
}

function nt_food_validate_stock(PDO $db, array $lines): void {
    $stmt = $db->prepare("SELECT d.document_date,d.kind,SUM(l.quantity_milli) AS quantity
        FROM cds_noitru_food_line l JOIN cds_noitru_food_document d ON d.id=l.document_id
        WHERE LOWER(l.item) COLLATE utf8mb4_bin=LOWER(?) COLLATE utf8mb4_bin
          AND LOWER(l.unit) COLLATE utf8mb4_bin=LOWER(?) COLLATE utf8mb4_bin AND d.kind IN ('receipt','issue')
        GROUP BY d.document_date,d.kind ORDER BY d.document_date,d.kind DESC");
    foreach ($lines as $line) {
        $stmt->execute([$line['item'],$line['unit']]);
        $balance = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $movement) {
            $balance += ($movement['kind'] === 'receipt' ? 1 : -1)*(int)$movement['quantity'];
            if ($balance < 0) throw new InvalidArgumentException('Tồn kho của '.$line['item'].' bị âm ngày '.$movement['document_date'].'.');
        }
    }
}

function nt_food_save(array $input, string $actor): void {
    $kind = $input['kind'] ?? '';
    $date = $input['document_date'] ?? '';
    $token = $input['food_token'] ?? '';
    if (!is_string($token) || !hash_equals(nt_food_token(),$token)) throw new InvalidArgumentException('Phiên nhập đã hết hạn. Tải lại trang để thử lại.');
    if (!is_string($kind) || !isset(nt_food_document_kinds()[$kind]) || !is_string($date) || !csdl_class_date($date)) {
        throw new InvalidArgumentException('Chọn loại chứng từ và ngày hợp lệ.');
    }
    $fields = [];
    foreach (['document_no'=>64,'party'=>191,'contact_address'=>255,'purpose'=>255] as $key=>$limit) {
        $fields[$key] = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        if (mb_strlen($fields[$key],'UTF-8') > $limit) throw new InvalidArgumentException('Một trong các thông tin chứng từ vượt số ký tự cho phép.');
    }
    $supplierId = $kind === 'purchase' ? nt_food_supplier_id($input['supplier_id'] ?? null) : null;
    $structured = array_key_exists('items', $input) && in_array($kind,['purchase','receipt','issue'],true);
    $header = $structured ? nt_food_input_header($input, $kind) : [];
    if ($kind === 'purchase' && $fields['party'] === '' && $supplierId === null) $fields['party'] = $header['buyer'] ?? '';
    if ($fields['document_no'] === '' || ($fields['party'] === '' && $supplierId === null)) {
        throw new InvalidArgumentException('Cần số chứng từ và tên đơn vị hoặc người giao, nhận.');
    }
    $meal = $input['meal'] ?? '';
    if ($kind === 'issue' && !in_array($meal,['sang','trua','toi',''],true)) throw new InvalidArgumentException('Bữa sử dụng không hợp lệ.');
    if ($kind !== 'issue') $meal = '';
    $sourceId = filter_var($input['source_id'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: null;
    if ($kind === 'support_use' && $sourceId === null) throw new InvalidArgumentException('Chọn khoản hỗ trợ gốc để ghi sử dụng.');
    $lines = $structured ? nt_food_input_lines($input['items'], $kind) : nt_food_lines($input['lines'] ?? null,$kind);
    $db = cds_db();
    if ($structured && !nt_food_input_ready($db)) {
        throw new InvalidArgumentException('Cần tạo bảng Hồ sơ bữa ăn trước khi ghi chứng từ.');
    }
    $db->beginTransaction();
    try {
        $db->query('SELECT id FROM cds_noitru_food_write_lock WHERE id=1 FOR UPDATE')->fetchColumn();
        $source = $sourceId === null ? null : nt_food_document($sourceId);
        $expectedSource = ['receipt'=>'purchase','issue'=>'receipt','support_use'=>'support_in'][$kind] ?? null;
        if ($sourceId !== null && (!$source || $source['kind'] !== $expectedSource || $source['document_date'] > $date)) {
            throw new InvalidArgumentException('Chứng từ gốc không đúng loại hoặc có ngày sau chứng từ đang lập.');
        }
        if ($supplierId !== null) {
            $supplier = nt_food_supplier_for_purchase($db,$supplierId);
            $fields['party'] = $supplier['name'];
            $fields['contact_address'] = $supplier['address'];
        }
        $stmt = $db->prepare('INSERT INTO cds_noitru_food_document
            (kind,document_date,document_no,source_id,party,contact_address,meal,purpose,actor,request_token)
            VALUES (?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$kind,$date,$fields['document_no'],$sourceId,$fields['party'],$fields['contact_address'],
            $meal,$fields['purpose'],mb_substr($actor,0,191,'UTF-8'),$token]);
        $id = (int)$db->lastInsertId();
        if ($supplierId !== null) {
            $db->prepare('INSERT INTO cds_noitru_food_document_supplier (document_id,supplier_id) VALUES (?,?)')->execute([$id,$supplierId]);
        }
        $insert = $db->prepare('INSERT INTO cds_noitru_food_line
            (document_id,line_no,item,unit,quantity_milli,unit_price_vnd,total_vnd) VALUES (?,?,?,?,?,?,?)');
        $inputStmt = $structured ? $db->prepare('INSERT INTO cds_noitru_food_input (document_id,line_no,supplier_id,details) VALUES (?,?,?,?)') : null;
        if ($inputStmt) $inputStmt->execute([$id,0,null,json_encode($header,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        $suppliers = [];
        $index = 0;
        foreach ($lines as $line) {
            $insert->execute([$id,++$index,$line['item'],$line['unit'],$line['quantity_milli'],$line['unit_price_vnd'],$line['total_vnd']]);
            if ($inputStmt) {
                $supplierKey = $line['supplier_id'];
                $details = $line['details'];
                if ($supplierKey !== null) {
                    $supplier = $suppliers[$supplierKey] ??= nt_food_supplier_for_purchase($db,$supplierKey);
                    $details['supplier_name'] = $supplier['name'];
                    if ($details['purchase_address'] === '') $details['purchase_address'] = $supplier['address'];
                }
                $inputStmt->execute([$id,$index,$supplierKey,json_encode($details,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            }
        }
        if ($source) {
            $limits = [];
            foreach ($source['lines'] as $line) {
                $key = nt_food_key($line);
                $limits[$key] = ($limits[$key] ?? 0) + (int)$line['quantity_milli'];
            }
            $used = $db->prepare('SELECT l.item COLLATE utf8mb4_bin AS item,l.unit COLLATE utf8mb4_bin AS unit,SUM(l.quantity_milli) AS quantity
                FROM cds_noitru_food_document d JOIN cds_noitru_food_line l ON l.document_id=d.id
                WHERE d.source_id=? AND d.kind=? GROUP BY l.item COLLATE utf8mb4_bin,l.unit COLLATE utf8mb4_bin');
            $used->execute([$sourceId,$kind]);
            $usedQuantities = [];
            foreach ($used->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $key = nt_food_key($row);
                $usedQuantities[$key] = ($usedQuantities[$key] ?? 0) + (int)$row['quantity'];
                if ($usedQuantities[$key] > ($limits[$key] ?? 0)) {
                    throw new InvalidArgumentException('Số lượng '.$row['item'].' vượt chứng từ gốc.');
                }
            }
        }
        if ($kind === 'issue' || $kind === 'receipt') nt_food_validate_stock($db,$lines);
        $db->commit();
        unset($_SESSION['nt_food_token']);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        if ($error instanceof PDOException && $error->getCode() === '23000') {
            throw new InvalidArgumentException('Số chứng từ đã được sử dụng hoặc phiếu vừa được gửi. Tải lại để kiểm tra.');
        }
        throw $error;
    }
}
