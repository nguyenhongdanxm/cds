<?php

function nt_food_input_ready(PDO $db): bool {
    try {
        $db->query('SELECT document_id FROM cds_noitru_food_input LIMIT 0');
        return true;
    } catch (PDOException $error) {
        if ((string)$error->getCode() !== '42S02') throw $error;
        return false;
    }
}

function nt_food_input_text(array $input, string $key, int $limit): string {
    $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    if (mb_strlen($value, 'UTF-8') > $limit) {
        throw new InvalidArgumentException('Thông tin chứng từ vượt số ký tự cho phép.');
    }
    return $value;
}

function nt_food_input_header(array $input, string $kind): array {
    $limits = match ($kind) {
        'purchase' => ['buyer'=>191,'department'=>191,'unit_code'=>32,'book_no'=>64,'debit'=>32,'credit'=>32],
        'receipt', 'issue' => ['department'=>191,'unit_code'=>32,'warehouse'=>191,'warehouse_address'=>255,'reference'=>255],
        default => [],
    };
    $header = [];
    foreach ($limits as $key=>$limit) {
        $header[$key] = nt_food_input_text($input, $key, $limit);
    }
    return $header;
}

function nt_food_input_lines($input, string $kind): array {
    if (!is_array($input) || count($input) > 100) {
        throw new InvalidArgumentException('Mỗi chứng từ cần từ 1 đến 100 dòng.');
    }
    $lines = [];
    $purchase = $kind === 'purchase';
    foreach (array_values($input) as $index=>$entry) {
        $row = $index + 1;
        if (!is_array($entry)) throw new InvalidArgumentException('Dòng hàng hóa không hợp lệ.');
        $item = nt_food_input_text($entry, 'item', 160);
        $unit = nt_food_input_text($entry, 'unit', 32);
        $qty = nt_food_input_text($entry, 'quantity', 12);
        $price = nt_food_input_text($entry, 'price', 15);
        $details = $purchase
            ? ['purchase_address'=>nt_food_input_text($entry, 'purchase_address', 255)]
            : ['item_code'=>nt_food_input_text($entry, 'item_code', 64)];
        $reference = $purchase ? '' : nt_food_input_text($entry, 'reference_quantity', 12);
        $supplierId = $purchase ? nt_food_supplier_id($entry['supplier_id'] ?? null) : null;
        if ($item === '' && $unit === '' && $qty === '' && $price === '' && $reference === ''
            && !array_filter($details, static fn($value)=>$value !== '') && $supplierId === null) continue;
        if ($item === '' || $unit === '' || mb_strtolower($unit, 'UTF-8') === 'đồng') {
            throw new InvalidArgumentException('Tên hoặc đơn vị ở dòng '.$row.' không hợp lệ.');
        }
        if ($reference !== '') {
            $details['reference_milli'] = preg_match('/^0+(?:[.,]0+)?$/D', $reference) ? 0 : nt_food_quantity($reference, $row);
        }
        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $price)) $price = str_replace('.', '', $price);
        $milli = nt_food_quantity($qty, $row);
        $unitPrice = nt_food_amount($price, 'Đơn giá dòng '.$row, 9);
        $total = intdiv($milli,1000)*$unitPrice + intdiv(($milli % 1000)*$unitPrice+500,1000);
        $lines[] = ['item'=>$item,'unit'=>$unit,'quantity_milli'=>$milli,'unit_price_vnd'=>$unitPrice,'total_vnd'=>$total,
            'supplier_id'=>$supplierId,'details'=>$details];
    }
    if (!$lines) throw new InvalidArgumentException('Nhập ít nhất một dòng hàng hóa.');
    return $lines;
}
