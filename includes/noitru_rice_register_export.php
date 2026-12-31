<?php
require_once __DIR__ . '/noitru_bep_xlsx.php';

/** Mẫu 09 hiển thị cả giao dịch kho và lượng xuất tự động từ bữa đã chốt. */
function ntb_xlsx_rice_register_xml(string $month, array $rice, array $usage, float $opening, string $schoolYear): string {
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $transactions = [];
    foreach ($rice['transactions'] ?? [] as $transaction) {
        $date = (string)($transaction['date'] ?? '');
        if ($date >= $from && $date <= $to) $transactions[$date][] = $transaction;
    }
    $title = 'SỔ THEO DÕI XUẤT GẠO HÀNG NGÀY NẤU ĂN CHO HỌC SINH NĂM HỌC ' . $schoolYear;
    $rows = [
        '<row r="1" ht="22">'.ntb_xlsx_text_cell('P1','Mẫu số 09',3).'</row>',
        '<row r="2" ht="34">'.ntb_xlsx_text_cell('A2','Trường: '.cds_form_school_name(),10)
            .ntb_xlsx_text_cell('C2',"CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM\nĐộc lập - Tự do - Hạnh phúc",2).'</row>',
        '<row r="3" ht="30">'.ntb_xlsx_text_cell('A3',$title,2).'</row>',
        '<row r="4" ht="22">'.ntb_xlsx_text_cell('A4','Tháng '.date('m/Y',strtotime($from)),3).'</row>',
        '<row r="5" ht="27">'.ntb_xlsx_text_cell('A5','STT',6).ntb_xlsx_text_cell('B5','Ngày, tháng, năm',6)
            .ntb_xlsx_text_cell('C5','Tổng số gạo',6).ntb_xlsx_text_cell('E5','Buổi trưa',6)
            .ntb_xlsx_text_cell('H5','Số gạo còn lại (kg)',6).ntb_xlsx_text_cell('I5','Ký nhận',6)
            .ntb_xlsx_text_cell('K5','Buổi chiều',6).ntb_xlsx_text_cell('N5','Số gạo còn lại (kg)',6)
            .ntb_xlsx_text_cell('O5','Ký nhận',6).ntb_xlsx_text_cell('Q5','Ghi chú',6).'</row>',
    ];
    $headers = ['C'=>'Nhập theo đợt','D'=>'Số gạo (kg)','E'=>'Học sinh','F'=>'Định mức ăn/HS (g)','G'=>'Số gạo xuất (kg)',
        'I'=>'Thủ kho','J'=>'Nhà bếp','K'=>'Học sinh','L'=>'Định mức ăn/HS (g)','M'=>'Số gạo xuất (kg)','O'=>'Thủ kho','P'=>'Nhà bếp'];
    $row = '<row r="6" ht="38">';
    foreach ($headers as $column => $label) $row .= ntb_xlsx_text_cell($column.'6',$label,6);
    $rows[] = $row . '</row>';
    $row = 7;
    $index = 0;
    $balance = $opening;
    $rows[] = '<row r="'.$row.'" ht="22">'.ntb_xlsx_text_cell('B'.$row,'Tồn đầu tháng',8).ntb_xlsx_number_cell('N'.$row,$opening,8).'</row>';
    foreach (array_unique(array_merge(array_keys($transactions), array_keys($usage['days']))) as $day) {
        if ($day < $from || $day > $to) continue;
        $days[$day] = true;
    }
    $days = $days ?? [];
    ksort($days);
    $lunchKg = $dinnerKg = $imports = 0;
    foreach (array_keys($days) as $day) {
        $data = $usage['days'][$day] ?? [];
        foreach ($transactions[$day] ?? [] as $transaction) {
            $row++;
            $kg = (float)($transaction['kg'] ?? 0);
            $receipt = ($transaction['type'] ?? '') === 'in';
            $balance = round($balance + ($receipt ? $kg : -$kg), 3);
            if ($receipt) $imports += $kg;
            $label = $receipt ? 'Nhập kho' : 'Xuất kho ghi tay';
            $note = trim($label . ' ' . ($receipt ? '' : ntb_xlsx_kg_label($kg).' ') . ($transaction['note'] ?? ''));
            $rows[] = '<row r="'.$row.'" ht="22">'.ntb_xlsx_number_cell('A'.$row,++$index,4)
                .ntb_xlsx_text_cell('B'.$row,date('d/m/Y',strtotime($day)),4)
                .ntb_xlsx_text_cell('C'.$row,$receipt ? (string)($transaction['receipt_no'] ?? $transaction['id'] ?? '') : '',4)
                .($receipt ? ntb_xlsx_number_cell('D'.$row,$kg,4) : ntb_xlsx_text_cell('D'.$row,'',4))
                .ntb_xlsx_number_cell('N'.$row,$balance,4).ntb_xlsx_text_cell('Q'.$row,$note,4).'</row>';
        }
        if (!$data) continue;
        $row++;
        $breakfast = (float)($data['sang']['kg'] ?? 0);
        $lunch = (float)($data['trua']['kg'] ?? 0);
        $dinner = (float)($data['toi']['kg'] ?? 0);
        $lunchKg += $lunch;
        $dinnerKg += $dinner;
        $afterLunch = round($balance - $breakfast - $lunch, 3);
        $balance = round($afterLunch - $dinner, 3);
        $values = [
            'E'=>$data['trua']['students'] ?? 0, 'F'=>$rice['settings']['trua_grams'] ?? 180, 'G'=>$lunch, 'H'=>$afterLunch,
            'K'=>$data['toi']['students'] ?? 0, 'L'=>$rice['settings']['toi_grams'] ?? 180, 'M'=>$dinner, 'N'=>$balance,
        ];
        $cells = ntb_xlsx_number_cell('A'.$row,++$index,4).ntb_xlsx_text_cell('B'.$row,date('d/m/Y',strtotime($day)),4);
        foreach (['C','D','E','F','G','H','I','J','K','L','M','N','O','P'] as $column) {
            $cells .= isset($values[$column]) ? ntb_xlsx_number_cell($column.$row,$values[$column],4) : ntb_xlsx_text_cell($column.$row,'',4);
        }
        if ($breakfast > 0) $cells .= ntb_xlsx_text_cell('Q'.$row,'Xuất bữa sáng: '.ntb_xlsx_kg_label($breakfast),4);
        $rows[] = '<row r="'.$row.'" ht="24">'.$cells.'</row>';
    }
    $row++;
    $rows[] = '<row r="'.$row.'" ht="22">'.ntb_xlsx_text_cell('B'.$row,'Tổng / Tồn cuối',8)
        .ntb_xlsx_number_cell('D'.$row,round($imports,3),8).ntb_xlsx_number_cell('G'.$row,round($lunchKg,3),8)
        .ntb_xlsx_number_cell('M'.$row,round($dinnerKg,3),8).ntb_xlsx_number_cell('N'.$row,$balance,8).'</row>';
    $row++;
    $rows[] = '<row r="'.$row.'" ht="26">'.ntb_xlsx_text_cell('A'.$row,'Gạo xuất theo số suất đã chốt và định mức đang lưu. Nhập kho và xuất ghi tay là giao dịch riêng.',10).'</row>';
    $merges = ['P1:Q1','A2:B2','C2:Q2','A3:Q3','A4:Q4','A5:A6','B5:B6','C5:D5','E5:G5',
        'H5:H6','I5:J5','K5:M5','N5:N6','O5:P5','Q5:Q6','A'.$row.':Q'.$row];
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:Q'.$row.'"/><cols><col min="1" max="1" width="5" customWidth="1"/>'
        . '<col min="2" max="3" width="16" customWidth="1"/><col min="4" max="16" width="11" customWidth="1"/>'
        . '<col min="17" max="17" width="26" customWidth="1"/></cols><sheetData>'.implode('', $rows).'</sheetData>'
        . '<mergeCells count="'.count($merges).'">'.implode('',array_map(fn($range)=>'<mergeCell ref="'.$range.'"/>',$merges)).'</mergeCells>'
        . '<pageMargins left="0.25" right="0.25" top="0.4" bottom="0.4" header="0.1" footer="0.1"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
}

function ntb_xlsx_kg_label(float $value): string {
    return number_format($value, 3, ',', '.') . ' kg';
}
