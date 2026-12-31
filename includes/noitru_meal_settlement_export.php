<?php
require_once __DIR__ . '/noitru_meal_settlement.php';

function nt_settlement_sheet_xml(array $data, ?string $class): string {
    $school = $class === null;
    $form = $school ? '08' : '07';
    $title = $school ? 'BẢNG QUYẾT TOÁN TIỀN ĂN HỌC SINH' : 'BẢNG QUYẾT TOÁN KINH PHÍ HỖ TRỢ TIỀN ĂN HỌC SINH';
    $basis = implode(', ', $data['references']);
    $title .= ($basis === '' ? '' : ' THEO ' . $basis) . ' NĂM HỌC ' . $data['school_year'];
    $rows = [
        '<row r="1">'.ntb_xlsx_text_cell($school?'G1':'I1','Mẫu số: '.$form,3).'</row>',
        '<row r="2" ht="34">'.ntb_xlsx_text_cell('A2','Trường: '.$data['school'].($school?'':"\nLớp: ".$class),10)
            .ntb_xlsx_text_cell('C2',"CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM\nĐộc lập - Tự do - Hạnh phúc",2).'</row>',
        '<row r="3" ht="44">'.ntb_xlsx_text_cell('A3',$title,2).'</row>',
        '<row r="4" ht="22">'.ntb_xlsx_text_cell('A4','Tháng '.substr($data['month'],5,2).' năm '.substr($data['month'],0,4),3).'</row>',
        '<row r="5" ht="22">'.ntb_xlsx_text_cell('A5',$school?'(Tổng hợp toàn trường)':'(Chi tiết theo từng lớp)',3).'</row>',
    ];
    $labels = $school
        ? ['TT','Lớp','Tổng số học sinh được hưởng chế độ','Tổng số tiền ăn được hỗ trợ trong tháng','Tổng cộng tiền ăn trong tháng','Số kinh phí còn tồn','Ghi chú']
        : ['TT','Họ và tên','Tiền hỗ trợ một tháng','Tổng số bữa ăn trong tháng','','','Tổng cộng tiền ăn một tháng','Số kinh phí còn tồn','Ký nhận của học sinh'];
    $cells = '';
    foreach ($labels as $i=>$label) $cells .= ntb_xlsx_text_cell(ntb_xlsx_col($i+1).'6',$label,6);
    $rows[] = '<row r="6" ht="44">'.$cells.'</row>';
    $lastColumn = $school ? 'G' : 'I';
    $merges = ['A2:B2', 'C2:'.$lastColumn.'2','A3:'.$lastColumn.'3','A4:'.$lastColumn.'4','A5:'.$lastColumn.'5'];
    if (!$school) {
        $rows[] = '<row r="7" ht="22">'.ntb_xlsx_text_cell('D7','Bữa sáng',6).ntb_xlsx_text_cell('E7','Bữa trưa',6)
            .ntb_xlsx_text_cell('F7','Bữa chiều',6).'</row>';
        $merges = array_merge($merges, ['A6:A7','B6:B7','C6:C7','D6:F6','G6:G7','H6:H7','I6:I7']);
    }
    $row = $school ? 8 : 9;
    $start = $row;
    $total = array_fill_keys($school?['C','D','E','F']:['C','D','E','F','G','H'],0);
    $report = $school ? $data['totals'] : array_values(array_filter($data['rows'],fn($student)=>$student['class']===$class));
    foreach ($report as $label=>$item) {
        $cells = ntb_xlsx_number_cell('A'.$row,$row-$start+1,4)
            .ntb_xlsx_text_cell('B'.$row,$school?(string)$label:$item['name'],5);
        $amounts = $school
            ? ['C'=>$item['students'],'D'=>$item['support'],'E'=>$item['cost'],'F'=>$item['balance']]
            : ['C'=>$item['support'],'D'=>$item['meals']['sang'],'E'=>$item['meals']['trua'],
               'F'=>$item['meals']['toi'],'G'=>$item['cost'],'H'=>$item['balance']];
        foreach ($amounts as $col=>$amount) {
            $total[$col] += $amount;
            $cells .= $col === ($school?'F':'H')
                ? ntb_xlsx_formula_cell($col.$row,($school?'D':'C').$row.'-'.($school?'E':'G').$row,$amount,4)
                : ntb_xlsx_number_cell($col.$row,$amount,4);
        }
        $rows[] = '<row r="'.$row.'" ht="22">'.$cells.ntb_xlsx_text_cell(($school?'G':'I').$row,'',4).'</row>';
        $row++;
    }
    $cells = ntb_xlsx_text_cell('B'.$row,'Cộng',8);
    foreach ($total as $col=>$amount) {
        $cells .= ntb_xlsx_formula_cell($col.$row,'SUM('.$col.$start.':'.$col.($row-1).')',$amount,8);
    }
    $rows[] = '<row r="'.$row.'" ht="24">'.$cells.'</row>';
    $row++;
    $signerColumn = $school ? 'E' : 'F';
    $rows[] = '<row r="'.$row.'" ht="24">'.ntb_xlsx_text_cell($signerColumn.$row,trim($data['place'].' ngày ..... tháng ..... năm .....'),9).'</row>';
    $merges[] = $signerColumn.$row.':'.$lastColumn.$row;
    $row++;
    $rows[] = '<row r="'.$row.'" ht="24">'.ntb_xlsx_text_cell('A'.$row,$school?'Kế toán':'Giáo viên chủ nhiệm',3)
        .ntb_xlsx_text_cell($signerColumn.$row,'Thủ trưởng đơn vị',3).'</row>';
    $merges[] = 'A'.$row.':B'.$row;
    $merges[] = $signerColumn.$row.':'.$lastColumn.$row;
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:'.$lastColumn.$row.'"/><cols><col min="1" max="1" width="6" customWidth="1"/>'
        . '<col min="2" max="2" width="'.($school ? 18 : 31).'" customWidth="1"/>'
        . '<col min="3" max="'.($school ? 7 : 9).'" width="17" customWidth="1"/></cols>'
        . '<sheetData>'.implode('', $rows).'</sheetData><mergeCells count="'.count($merges).'">'
        . implode('',array_map(fn($range)=>'<mergeCell ref="'.$range.'"/>',$merges)).'</mergeCells>'
        . '<pageMargins left="0.25" right="0.25" top="0.4" bottom="0.4" header="0.1" footer="0.1"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
}

function nt_settlement_workbook(array $version): string {
    $data = $version['data'];
    $names = ['Tổng hợp QT trường'];
    $used = ['tổng hợp qt trường'=>true];
    $sheets = [nt_settlement_sheet_xml($data,null)];
    foreach (array_keys($data['totals']) as $class) {
        $names[] = ntb_xlsx_safe_sheet_name((string)$class,$used);
        $sheets[] = nt_settlement_sheet_xml($data,(string)$class);
    }
    return ntb_xlsx_build_workbook($names,$sheets,'Quyết toán tiền ăn tháng '.$data['month'],$version['created_by']);
}

function nt_settlement_download(array $version): void {
    $data = $version['data'];
    $file = nt_settlement_workbook($version);
    ntb_xlsx_download_workbook($file,'mau-07-08-quyet-toan-'.$data['month'].'-v'.(int)$version['id'].'.xlsx');
}
