<?php
require_once __DIR__ . '/noitru_food_ledger.php';
require_once __DIR__ . '/noitru_bep_xlsx.php';

function nt_food_xml_row(int $row, array $values, int $style = 4, int $height = 24): string {
    $cells = '<row r="'.$row.'" ht="'.$height.'" customHeight="1">';
    foreach ($values as $column=>$value) {
        $ref = (is_int($column) ? ntb_xlsx_col($column+1) : $column).$row;
        $cells .= is_int($value) || is_float($value) ? ntb_xlsx_number_cell($ref,$value,$style) : ntb_xlsx_text_cell($ref,$value,$style);
    }
    return $cells . '</row>';
}

function nt_food_xml_sheet(array $rows, int $columns, int $lastRow, array $merges = [], array $widths = []): string {
    $cols = '<cols>';
    for ($i=1;$i<=$columns;$i++) $cols .= '<col min="'.$i.'" max="'.$i.'" width="'.($widths[$i-1] ?? 13).'" customWidth="1"/>';
    $cols .= '</cols>';
    $mergeXml = $merges
        ? '<mergeCells count="'.count($merges).'">'.implode('',array_map(fn($range)=>'<mergeCell ref="'.$range.'"/>',$merges)).'</mergeCells>'
        : '';
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:'.ntb_xlsx_col($columns).$lastRow.'"/>'.$cols.'<sheetData>'.implode('', $rows).'</sheetData>'.$mergeXml
        . '<pageMargins left="0.25" right="0.25" top="0.4" bottom="0.4" header="0.1" footer="0.1"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
}

function nt_food_support_received_sheet(array $lines, string $month): string {
    $rows = [
        nt_food_xml_row(1,['H'=>'Mẫu số: 01'],3),
        nt_food_xml_row(2,['A'=>'Trường: '.cds_form_school_name(),'C'=>"CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM\nĐộc lập - Tự do - Hạnh phúc"],3,38),
        nt_food_xml_row(3,['TỔNG HỢP CÁC KHOẢN HỖ TRỢ CỦA CÁC TỔ CHỨC, CÁ NHÂN'],2),
        nt_food_xml_row(4,['TT','Tên tổ chức cá nhân hỗ trợ','Ngày tháng năm hỗ trợ','Hỗ trợ bằng lương thực, thực phẩm','','','Hỗ trợ bằng tiền (đồng)','Ghi chú'],6,34),
        nt_food_xml_row(5,['D'=>'Loại lương thực, thực phẩm','E'=>'Đơn vị tính','F'=>'Số lượng'],6,31),
    ];
    $row = 6;
    $cash = 0;
    foreach ($lines as $line) {
        if ($line['kind'] !== 'support_in') continue;
        $isMoney = mb_strtolower($line['unit'],'UTF-8') === 'đồng';
        $amount = $line['quantity_milli']/1000;
        if ($isMoney) $cash += $amount;
        $rows[] = nt_food_xml_row($row,[$row-5,$line['party'],date('d/m/Y',strtotime($line['document_date'])),
            $isMoney?'':$line['item'],$isMoney?'':$line['unit'],$isMoney?'':$amount,$isMoney?$amount:'',$line['purpose']]);
        $row++;
    }
    $rows[] = nt_food_xml_row($row++,['B'=>'Cộng tháng '.$month,'G'=>$cash],8);
    $rows[] = nt_food_xml_row($row++,['E'=>'Ngày ..... tháng ..... năm .....'],9);
    $rows[] = nt_food_xml_row($row,['A'=>'Kế toán','E'=>'Thủ trưởng đơn vị'],3);
    return nt_food_xml_sheet($rows,8,$row,['A2:B2','C2:H2','A3:H3','A4:A5','B4:B5','C4:C5','D4:F4','G4:G5','H4:H5',
        'E'.($row-1).':H'.($row-1),'A'.$row.':C'.$row,'E'.$row.':H'.$row],[6,28,18,27,12,12,18,24]);
}

function nt_food_support_used_sheet(array $lines, string $month): string {
    $from = $month.'-01';
    $rows = [
        nt_food_xml_row(1,['H'=>'Mẫu số: 02'],3),
        nt_food_xml_row(2,['A'=>'Trường: '.cds_form_school_name(),'C'=>"CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM\nĐộc lập - Tự do - Hạnh phúc"],3,38),
        nt_food_xml_row(3,['THEO DÕI SỬ DỤNG CÁC KHOẢN HỖ TRỢ CỦA CÁC TỔ CHỨC, CÁ NHÂN'],2),
        nt_food_xml_row(4,['Tháng '.date('m/Y',strtotime($from))],3),
        nt_food_xml_row(5,['TT','Tên khoản hỗ trợ (hiện vật hoặc tiền)','Đơn vị tính','Tồn tháng trước chuyển sang','Sử dụng trong tháng','','Còn tồn cuối tháng','Ghi chú'],6,35),
        nt_food_xml_row(6,['E'=>'Số lượng','F'=>'Nội dung sử dụng'],6),
    ];
    $source = [];
    foreach ($lines as $line) {
        if ($line['kind'] === 'support_in') $source[$line['id']] = $line['party'];
    }
    $groups = [];
    foreach ($lines as $line) {
        if (!in_array($line['kind'],['support_in','support_use'],true)) continue;
        $received = $line['kind'] === 'support_in';
        $id = $received ? $line['id'] : $line['source_id'];
        $key = $id . ':' . nt_food_key($line);
        $groups[$key] ??= ['item'=>$line['item'],'unit'=>$line['unit'],'party'=>$source[$id] ?? $line['party'],
            'opening'=>0,'receive'=>0,'use'=>0,'purpose'=>[]];
        $quantity = (int)$line['quantity_milli'];
        if ($line['document_date'] < $from) {
            $groups[$key]['opening'] += $received ? $quantity : -$quantity;
        } elseif ($received) {
            $groups[$key]['receive'] += $quantity;
        } else {
            $groups[$key]['use'] += $quantity;
            if ($line['purpose'] !== '') $groups[$key]['purpose'][$line['purpose']] = true;
        }
    }
    $row = 7;
    foreach ($groups as $group) {
        if (!$group['opening'] && !$group['receive'] && !$group['use']) continue;
        $rows[] = nt_food_xml_row($row,[$row-6,$group['item'],$group['unit'],$group['opening']/1000,$group['use']/1000,
            implode('; ',array_keys($group['purpose'])),($group['opening']+$group['receive']-$group['use'])/1000,
            $group['party'].($group['receive']?' · Nhận trong tháng: '.($group['receive']/1000):'')],4,32);
        $row++;
    }
    $rows[] = nt_food_xml_row($row++,['E'=>'Ngày ..... tháng ..... năm .....'],9);
    $rows[] = nt_food_xml_row($row,['A'=>'Kế toán','E'=>'Thủ trưởng đơn vị'],3);
    return nt_food_xml_sheet($rows,8,$row,['A2:B2','C2:H2','A3:H3','A4:H4','A5:A6','B5:B6','C5:C6','D5:D6','E5:F5','G5:G6','H5:H6',
        'E'.($row-1).':H'.($row-1),'A'.$row.':C'.$row,'E'.$row.':H'.$row],[6,28,12,16,13,24,14,29]);
}

function nt_food_portion_sheet(array $lines, array $overview, string $date): string {
    $meals = ['sang'=>'Bữa sáng','trua'=>'Bữa trưa','toi'=>'Bữa chiều'];
    $classMeals = [];
    $map = noitru_meals_for_date($date);
    foreach ($overview['meals'] as $meal=>$entry) {
        if ($entry['state'] === 'off') continue;
        foreach ($entry['reported'] as $class=>$report) {
            $classMeals[$class][$meal] = noitru_meal_report_effective_counts($report,$date,$meal,$map)['eat'];
        }
    }
    $items = [];
    $riceIssues = [];
    foreach ($lines as $line) {
        if ($line['kind'] !== 'issue' || !isset($meals[$line['meal']])) continue;
        $key = nt_food_key($line).':'.$line['unit_price_vnd'];
        $items[$key] ??= ['item'=>$line['item'],'unit'=>$line['unit'],'price'=>(int)$line['unit_price_vnd'],'meals'=>[]];
        $items[$key]['meals'][$line['meal']]['qty'] = ($items[$key]['meals'][$line['meal']]['qty'] ?? 0)+(int)$line['quantity_milli'];
        $items[$key]['meals'][$line['meal']]['total'] = ($items[$key]['meals'][$line['meal']]['total'] ?? 0)+(int)$line['total_vnd'];
        if (preg_match('/^gạo(?:\s|$)/iu', $line['item']) && strcasecmp($line['unit'],'kg') === 0) {
            $riceIssues[$line['meal']] = true;
        }
    }
    $riceDay = noitru_rice_usage_summary($date,$date)['days'][$date] ?? [];
    $rice = ['item'=>'Gạo theo định mức','unit'=>'kg','price'=>'','meals'=>[]];
    foreach ($meals as $meal=>$label) {
        $kg = (float)($riceDay[$meal]['kg'] ?? 0);
        if ($kg > 0 && !isset($riceIssues[$meal])) {
            $rice['meals'][$meal] = ['qty'=>(int)round($kg*1000),'total'=>null];
        }
    }
    if ($rice['meals']) $items[] = $rice;
    $classes = array_keys($overview['classes']);
    $items = array_values($items);
    $rows = [
        nt_food_xml_row(1,['N'=>'Mẫu số: 05'],3),
        nt_food_xml_row(2,['Trường: '.cds_form_school_name()],3),
        nt_food_xml_row(3,['D'=>'BẢNG CÔNG KHAI KHẨU PHẦN ĂN CỦA HỌC SINH'],2),
        nt_food_xml_row(4,['D'=>'Ngày '.date('d/m/Y',strtotime($date))],3),
        nt_food_xml_row(5,['Lớp','Số học sinh ăn','','','Tên loại thực phẩm, hàng hóa','Đơn vị tính','Bữa sáng','','','Bữa trưa','','','Bữa chiều','',''],6,28),
        nt_food_xml_row(6,['B'=>'Bữa sáng','C'=>'Bữa trưa','D'=>'Bữa chiều','G'=>'Số lượng','H'=>'Đơn giá','I'=>'Thành tiền',
            'J'=>'Số lượng','K'=>'Đơn giá','L'=>'Thành tiền','M'=>'Số lượng','N'=>'Đơn giá','O'=>'Thành tiền'],6,28),
    ];
    $totals = array_fill_keys(array_keys($meals),0);
    $row = 7;
    for ($i=0;$i<max(count($classes),count($items));$i++) {
        $class = $classes[$i] ?? '';
        $item = $items[$i] ?? [];
        $values = [$class];
        foreach ($meals as $meal=>$label) $values[] = $class === '' ? '' : ($classMeals[$class][$meal] ?? '');
        $values[] = $item['item'] ?? '';
        $values[] = $item['unit'] ?? '';
        foreach ($meals as $meal=>$label) {
            $used = $item['meals'][$meal] ?? null;
            array_push($values,$used ? $used['qty']/1000 : '',$used ? $item['price'] : '',$used['total'] ?? '');
            $totals[$meal] += $used['total'] ?? 0;
        }
        $rows[] = nt_food_xml_row($row++,$values);
    }
    $rows[] = nt_food_xml_row($row++,['A'=>'Cộng','B'=>$overview['meals']['sang']['eat'],'C'=>$overview['meals']['trua']['eat'],
        'D'=>$overview['meals']['toi']['eat'],'I'=>$totals['sang'],'L'=>$totals['trua'],'O'=>$totals['toi']],8);
    $rows[] = nt_food_xml_row($row++,['A'=>'Lượng thực phẩm lấy từ phiếu xuất theo bữa. Gạo theo định mức lấy từ sổ gạo khi chưa có phiếu xuất gạo của bữa.'],10);
    $rows[] = nt_food_xml_row($row,['A'=>'Cán bộ tiếp phẩm','J'=>'Thủ trưởng đơn vị'],3);
    return nt_food_xml_sheet($rows,15,$row,['N1:O1','A2:O2','D3:O3','D4:O4','A5:A6','B5:D5','E5:E6','F5:F6','G5:I5','J5:L5','M5:O5',
        'A'.($row-1).':O'.($row-1),'A'.$row.':E'.$row,'J'.$row.':O'.$row],[9,9,9,9,30,11]);
}

function nt_food_purchase_vendor(array $line): string {
    $detail = $line['detail'] ?? [];
    $header = $line['header'] ?? [];
    $name = $detail['supplier_name'] ?? $line['party'];
    if (empty($detail['supplier_name']) && $name === ($header['buyer'] ?? null)) $name = '';
    $address = !empty($detail['supplier_name']) ? ($detail['purchase_address'] ?? '')
        : (($detail['purchase_address'] ?? '') ?: $line['contact_address']);
    return implode(', ',array_filter([$name,$address],static fn($value)=>$value !== '')) ?: 'Chưa ghi nơi mua';
}

function nt_food_purchase_sheets(array $lines, string $month): array {
    $dates = [];
    $vendors = [];
    foreach ($lines as $line) {
        $kind = $line['kind'];
        if (!in_array($kind,['purchase','receipt','issue'],true)) continue;
        $dates[$line['document_date']][$kind][$line['id']][] = $line;
        if ($kind !== 'purchase') continue;
        $vendor = nt_food_purchase_vendor($line);
        $key = nt_food_key($line).':'.$line['unit_price_vnd'];
        $vendors[$vendor][$key] ??= ['item'=>$line['item'],'unit'=>$line['unit'],'price'=>(int)$line['unit_price_vnd'],'qty'=>0,'total'=>0];
        $vendors[$vendor][$key]['qty'] += (int)$line['quantity_milli'];
        $vendors[$vendor][$key]['total'] += (int)$line['total_vnd'];
    }
    $kinds = ['purchase','issue','receipt'];
    $rows = [];
    $merges = [];
    $row = 1;
    foreach ($dates as $date=>$documents) {
        $grouped = array_map(fn($kind)=>array_values($documents[$kind] ?? []),$kinds);
        for ($i=0;$i<max(array_map('count',$grouped));$i++) {
            $pack = array_map(fn($entry)=>$entry[$i] ?? [],$grouped);
            $header = array_map(fn($lines)=>$lines[0] ?? [],$pack);
            foreach ([
                ['A:D','E:G','H:O','P:W'], ['B:G','J:O','R:W'],
                ['B:E','F:G','J:L','M:O','R:T','U:W'],
                ['A:G','H:O','P:W'], ['A:G','H:O','P:W'], ['A:E','F:G','H:O','P:W'],
                ['A:G','H:O','P:W'], ['H:O','P:W'],
            ] as $offset=>$ranges) {
                foreach ($ranges as $range) {
                    [$left,$right] = explode(':',$range);
                    $merges[] = $left.($row+$offset).':'.$right.($row+$offset);
                }
            }
            $rows[] = nt_food_xml_row($row++,['A'=>'Đơn vị: '.cds_form_school_name(),'E'=>'Mẫu số: 06 - VT',
                'H'=>'Đơn vị: '.cds_form_school_name(),'P'=>'Đơn vị: '.cds_form_school_name()],10);
            $rows[] = nt_food_xml_row($row++,['B'=>'BẢNG KÊ MUA HÀNG','J'=>'PHIẾU XUẤT KHO','R'=>'PHIẾU NHẬP KHO'],2,30);
            $rows[] = nt_food_xml_row($row++,['B'=>'Ngày '.date('d/m/Y',strtotime($date)),'F'=>'Số: '.($header[0]['document_no'] ?? ''),
                'J'=>'Ngày '.date('d/m/Y',strtotime($date)),'M'=>'Số: '.($header[1]['document_no'] ?? ''),
                'R'=>'Ngày '.date('d/m/Y',strtotime($date)),'U'=>'Số: '.($header[2]['document_no'] ?? '')],10);
            [$purchaseInfo,$issueInfo,$receiptInfo] = array_map(static fn($doc)=>$doc['header'] ?? [],$header);
            $rows[] = nt_food_xml_row($row++,['A'=>'Mã đơn vị SDNS: '.($purchaseInfo['unit_code'] ?? ''),
                'H'=>'Mã đơn vị SDNS: '.($issueInfo['unit_code'] ?? ''),'P'=>'Mã đơn vị SDNS: '.($receiptInfo['unit_code'] ?? '')],10);
            $rows[] = nt_food_xml_row($row++,['A'=>'Người mua: '.(($purchaseInfo['buyer'] ?? '') ?: ($header[0]['actor'] ?? '')),
                'H'=>'Người nhận: '.($header[1]['party'] ?? ''),'P'=>'Người giao: '.($header[2]['party'] ?? '')],10);
            $rows[] = nt_food_xml_row($row++,['A'=>'Bộ phận: '.($purchaseInfo['department'] ?? ''),'F'=>'Quyển số: '.($purchaseInfo['book_no'] ?? ''),
                'H'=>'Bộ phận: '.($issueInfo['department'] ?? ''),'P'=>'Bộ phận: '.($receiptInfo['department'] ?? '')],10);
            $reference = trim(($header[2]['source_no'] ?? '').' '.($header[2]['source_date'] ?? ''));
            $rows[] = nt_food_xml_row($row++,['A'=>'Nợ: '.($purchaseInfo['debit'] ?? '').'   Có: '.($purchaseInfo['credit'] ?? ''),
                'H'=>'Lý do xuất: '.($header[1]['purpose'] ?? ''),'P'=>'Theo chứng từ: '.(($receiptInfo['reference'] ?? '') ?: $reference)],10);
            $rows[] = nt_food_xml_row($row++,['H'=>'Kho: '.($issueInfo['warehouse'] ?? '').' · '.($issueInfo['warehouse_address'] ?? ''),
                'P'=>'Kho: '.($receiptInfo['warehouse'] ?? '').' · '.($receiptInfo['warehouse_address'] ?? '')],10);
            if (!empty($issueInfo['reference'])) {
                $merges[] = 'H'.$row.':O'.$row;
                $rows[] = nt_food_xml_row($row++,['H'=>'Theo chứng từ: '.$issueInfo['reference']],10);
            }
            $rows[] = nt_food_xml_row($row++,['TT','Tên hàng','Địa chỉ mua','Đơn vị','Số lượng','Đơn giá','Thành tiền',
                'TT','Tên hàng','Mã số','Đơn vị','Yêu cầu','Thực xuất','Đơn giá','Thành tiền',
                'TT','Tên hàng','Mã số','Đơn vị','Theo chứng từ','Thực nhập','Đơn giá','Thành tiền'],6,32);
            $sums = [0,0,0];
            for ($j=0;$j<max(array_map('count',$pack));$j++) {
                $values = [];
                foreach ($pack as $kindIndex=>$document) {
                    $line = $document[$j] ?? null;
                    $width = $kindIndex === 0 ? 7 : 8;
                    if ($line === null) {
                        $values = array_merge($values,array_fill(0,$width,''));
                        continue;
                    }
                    $quantity = $line['quantity_milli']/1000;
                    $detail = $line['detail'] ?? [];
                    $fields = $kindIndex === 0
                        ? [$j+1,$line['item'],nt_food_purchase_vendor($line),$line['unit'],$quantity,(int)$line['unit_price_vnd'],(int)$line['total_vnd']]
                        : [$j+1,$line['item'],$detail['item_code'] ?? '',$line['unit'],
                            isset($detail['reference_milli']) ? $detail['reference_milli']/1000 : '',
                            $quantity,(int)$line['unit_price_vnd'],(int)$line['total_vnd']];
                    $sums[$kindIndex] += (int)$line['total_vnd'];
                    $values = array_merge($values,$fields);
                }
                $rows[] = nt_food_xml_row($row++,$values);
            }
            $rows[] = nt_food_xml_row($row++,['B'=>'Cộng','G'=>$sums[0],'I'=>'Cộng','O'=>$sums[1],'Q'=>'Cộng','W'=>$sums[2]],8);
            foreach (['A:D','E:G','H:J','K:M','N:O','P:R','S:U','V:W'] as $range) {
                [$left,$right] = explode(':',$range);
                $merges[] = $left.$row.':'.$right.$row;
            }
            $rows[] = nt_food_xml_row($row++,['A'=>'Người mua hàng','E'=>'Kế toán','H'=>'Người lập phiếu','K'=>'Người nhận hàng',
                'N'=>'Thủ kho','P'=>'Người lập phiếu','S'=>'Người giao hàng','V'=>'Thủ kho'],3);
            $row++;
        }
    }
    if (!$rows) {
        $rows[] = nt_food_xml_row($row++,['Chưa có chứng từ mua hàng, nhập kho hoặc xuất kho trong tháng '.$month],10);
        $merges[] = 'A1:W1';
    }
    $purchase = nt_food_xml_sheet($rows,23,$row-1,$merges,[4,23,22,8,9,11,13,4,22,8,8,9,9,11,13,4,22,8,8,9,9,11,13]);
    $rows = [
        nt_food_xml_row(1,['TỔNG HỢP MẶT HÀNG THEO TỪNG HỘ KINH DOANH'],2),
        nt_food_xml_row(2,['Tháng '.date('m/Y',strtotime($month.'-01'))],3),
        nt_food_xml_row(4,['STT','Tên mặt hàng','Đơn vị tính','Đơn giá (đồng)','Số lượng','Tổng tiền (đồng)'],6,30),
    ];
    $row = 5;
    $merges = ['A1:F1','A2:F2'];
    foreach ($vendors as $vendor=>$items) {
        $rows[] = nt_food_xml_row($row,['A'=>$vendor],8);
        $merges[] = 'A'.$row.':F'.$row;
        $row++;
        $index = $sum = 0;
        foreach ($items as $item) {
            $sum += $item['total'];
            $rows[] = nt_food_xml_row($row++,[++$index,$item['item'],$item['unit'],$item['price'],$item['qty']/1000,$item['total']]);
        }
        $merges[] = 'A'.$row.':E'.$row;
        $rows[] = nt_food_xml_row($row++,['A'=>'Cộng hộ kinh doanh','F'=>$sum],8);
    }
    return [$purchase,nt_food_xml_sheet($rows,6,$row-1,$merges,[10,32,15,15,13,19])];
}
