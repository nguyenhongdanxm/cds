<?php
require_once __DIR__ . '/noitru_menu_import.php';

function nt_food_excel_columns(string $type): array {
    return match ($type) {
        'items' => ['item'=>'Tên hàng','unit'=>'Đơn vị tính','quantity'=>'Số lượng','price'=>'Đơn giá'],
        'suppliers' => ['name'=>'Tên nhà cung cấp','address'=>'Địa chỉ','phone'=>'Điện thoại','tax_code'=>'Mã số thuế'],
        default => throw new InvalidArgumentException('Mẫu nhập không hợp lệ.'),
    };
}

function nt_food_excel_download(string $type): void {
    $columns = nt_food_excel_columns($type);
    require_once __DIR__ . '/noitru_bep_xlsx.php';
    $widths = $type === 'items' ? [39,17,15,16] : [34,50,20,23];
    $textColumns = $type === 'items' ? [1,2] : [1,2,3,4];
    $sheet = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols>';
    foreach ($widths as $i=>$width) {
        $column = $i + 1;
        $sheet .= '<col min="'.$column.'" max="'.$column.'" width="'.$width.'" customWidth="1"'
            . (in_array($column, $textColumns, true) ? ' style="11"' : '') . '/>';
    }
    $sheet .= '</cols><sheetData><row r="1">';
    foreach (array_values($columns) as $i=>$label) $sheet .= ntb_xlsx_text_cell(ntb_xlsx_col($i+1).'1', $label, 6);
    $sheet .= '</row></sheetData></worksheet>';

    $instructions = $type === 'items'
        ? ['Điền mỗi mặt hàng một dòng dưới tiêu đề của trang đầu tiên.',
           'Số lượng phải lớn hơn 0, tối đa 3 chữ số thập phân. Đơn giá là số nguyên đồng.',
           'Ví dụ: Gạo tẻ | kg | 12,500 | 18500']
        : ['Điền mỗi nhà cung cấp một dòng dưới tiêu đề của trang đầu tiên.',
           'Tên là bắt buộc. Cột điện thoại và mã số thuế được định dạng văn bản để giữ số 0 đầu.',
           'Tệp dùng để thêm mới. Tên và địa chỉ trùng sẽ được báo khi lưu.'];
    $instructions[] = 'Tối đa 100 dòng. Nếu sao chép công thức, hãy dán dưới dạng giá trị.';
    $guide = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>'
        . '<col min="1" max="1" width="100" customWidth="1"/></cols><sheetData>';
    foreach ($instructions as $i=>$line) {
        $row = $i + 1;
        $guide .= '<row r="'.$row.'">'.ntb_xlsx_text_cell('A'.$row, $line, 10).'</row>';
    }
    $guide .= '</sheetData></worksheet>';
    $title = $type === 'items' ? 'Hàng hóa' : 'Nhà cung cấp';
    $file = ntb_xlsx_build_workbook([$title, 'Hướng dẫn'], [$sheet, $guide], 'Mẫu nhập '.$title);
    ntb_xlsx_download_workbook($file, $type === 'items' ? 'mau-nhap-hang-hoa.xlsx' : 'mau-nhap-nha-cung-cap.xlsx');
}

function nt_food_excel_preview(array $file, string $type): array {
    $columns = nt_food_excel_columns($type);
    $path = $file['tmp_name'] ?? '';
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new InvalidArgumentException('Chưa nhận được tệp. Chọn lại tệp .xlsx tối đa 2 MB.');
    }
    if (filesize($path) > 2000000 || strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'xlsx') {
        throw new InvalidArgumentException('Chọn tệp .xlsx tối đa 2 MB.');
    }
    return nt_food_excel_parse(nt_menu_import_xlsx($path, 'Tệp nhập chỉ gồm tối đa 100 dòng dữ liệu.', true), $columns, $type);
}

function nt_food_excel_parse(array $data, array $columns, string $type): array {
    $header = $data[1] ?? [];
    unset($data[1]);
    $positions = [];
    foreach ($columns as $key=>$label) {
        $matches = array_keys(array_filter($header,
            static fn($value)=>nt_menu_import_label($value) === nt_menu_import_label($label)));
        if (count($matches) !== 1) throw new InvalidArgumentException('Tiêu đề cần một cột “'.$label.'”. Hãy kiểm tra mẫu tải xuống.');
        $positions[$key] = $matches[0];
    }

    $rows = [];
    foreach ($data as $line=>$cells) {
        $row = array_map(static fn($position)=>trim($cells[$position] ?? ''), $positions);
        if (!array_filter($row, static fn($value)=>$value !== '')) continue;
        try {
            if ($type === 'items') {
                if ($row['quantity'] === '' || $row['price'] === '') throw new InvalidArgumentException('Cần nhập số lượng và đơn giá.');
                nt_food_input_lines([$row], 'purchase');
            } else {
                nt_food_supplier_values($row + ['active'=>'1']);
            }
        } catch (InvalidArgumentException $error) {
            throw new InvalidArgumentException('Dòng '.$line.' của bảng nhập. '.$error->getMessage());
        }
        $rows[] = $row;
    }
    if (!$rows || count($rows) > 100) throw new InvalidArgumentException('Tệp cần có từ 1 đến 100 dòng dữ liệu.');
    return $rows;
}
