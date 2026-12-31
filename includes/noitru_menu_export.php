<?php
require_once __DIR__ . '/noitru_bep_xlsx.php';

function ntb_xlsx_week_menu_xml(array $menu, string $week, string $schoolYear, string $weekNumber = ''): string {
    $end = date('Y-m-d', strtotime($week . ' +6 days'));
    $title = 'BẢNG CÔNG KHAI THỰC ĐƠN TRONG TUẦN' . ($weekNumber === '' ? '' : ' THỨ ' . $weekNumber) . ' NĂM HỌC ' . $schoolYear;
    $period = '(Từ ngày ' . date('d/m/Y', strtotime($week)) . ' đến ngày ' . date('d/m/Y', strtotime($end)) . ')';
    $rows = [
        '<row r="1">'.ntb_xlsx_text_cell('E1','Mẫu số 06',3).'</row>',
        '<row r="2" ht="40">'.ntb_xlsx_text_cell('A2','Trường: '.cds_form_school_name(),10).ntb_xlsx_text_cell('B2',$title,2).'</row>',
        '<row r="3" ht="22">'.ntb_xlsx_text_cell('A3',$period,3).'</row>',
        '<row r="4" ht="22">'.ntb_xlsx_text_cell('A4','Thứ',6).ntb_xlsx_text_cell('B4','Sáng',6)
            .ntb_xlsx_text_cell('C4','Trưa',6).ntb_xlsx_text_cell('D4','Tối',6).ntb_xlsx_text_cell('E4','Ghi chú',6).'</row>',
    ];
    $dayLabels = ['mon'=>'Thứ 2','tue'=>'Thứ 3','wed'=>'Thứ 4','thu'=>'Thứ 5','fri'=>'Thứ 6','sat'=>'Thứ 7','sun'=>'CN'];
    $row = 5;
    foreach ($dayLabels as $day => $label) {
        $lines = [];
        foreach (['sang','trua','toi'] as $meal) {
            $value = $menu['meals'][$day][$meal] ?? '';
            $dishes = is_array($value) ? $value : explode(',', (string)$value);
            $lines[$meal] = implode("\n", array_filter(array_map('trim', $dishes)));
        }
        $notes = (string)($menu['notes'][$day] ?? '');
        $lineCount = max(array_map(static fn($cell) => substr_count($cell, "\n") + 1, $lines + ['notes'=>$notes]));
        $height = max(30, min(200, 16 * $lineCount + 8));
        $rows[] = '<row r="'.$row.'" ht="'.$height.'" customHeight="1">'.ntb_xlsx_text_cell('A'.$row,$label,4)
            .ntb_xlsx_text_cell('B'.$row,$lines['sang'],4).ntb_xlsx_text_cell('C'.$row,$lines['trua'],4)
            .ntb_xlsx_text_cell('D'.$row,$lines['toi'],4).ntb_xlsx_text_cell('E'.$row,$notes,4).'</row>';
        $row++;
    }
    $rows[] = '<row r="12" ht="22">'.ntb_xlsx_text_cell('D12',trim(cds_form_place() . ' ngày ..... tháng ..... năm ' . substr($week,0,4)),9).'</row>';
    $rows[] = '<row r="13" ht="22">'.ntb_xlsx_text_cell('A13','Cán bộ tiếp phẩm',3).ntb_xlsx_text_cell('D13','Thủ trưởng đơn vị',3).'</row>';
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:E13"/><cols><col min="1" max="1" width="24" customWidth="1"/>'
        . '<col min="2" max="4" width="32" customWidth="1"/><col min="5" max="5" width="22" customWidth="1"/></cols>'
        . '<sheetData>'.implode('', $rows).'</sheetData>'
        . '<mergeCells count="5"><mergeCell ref="B2:E2"/><mergeCell ref="A3:E3"/><mergeCell ref="D12:E12"/><mergeCell ref="A13:B13"/><mergeCell ref="D13:E13"/></mergeCells>'
        . '<pageMargins left="0.25" right="0.25" top="0.4" bottom="0.4" header="0.1" footer="0.1"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="1"/></worksheet>';
}
