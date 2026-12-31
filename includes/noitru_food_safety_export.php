<?php
require_once __DIR__ . '/noitru_food_export.php';

function nt_safety_print_value(string $key, string $value): string|int {
    if ($key==='meal') return (nt_safety_meals()[$value] ?? $value);
    if ($key==='servings' && $value!=='') return (int)$value;
    if (in_array($key, ['received','prep','cooked','portioned','eaten','taken','disposed'], true) && $value!=='') {
        return date("H:i\nd/m/Y",strtotime($value));
    }
    return $value;
}

function nt_safety_export_sheet(string $date, string $section, array $entry, string $school, bool $closed): string {
    $layouts = [
        'fresh'=>['KIỂM TRA TRƯỚC KHI CHẾ BIẾN THỨC ĂN (BƯỚC 1) · I. THỰC PHẨM TƯƠI SỐNG',
            ['item','received','qty','supplier','address','carrier','document','sanitary','quarantine','result','test','note'],
            ['E7:G7','K7:L7','M7:N7'], ['E'=>'Nơi cung cấp','K'=>'Kiểm tra cảm quan','M'=>'Xét nghiệm nhanh (nếu có)'],
            [5,15,11,8,12,13,11,12,9,9,6,6,6,6,15]],
        'dry'=>['KIỂM TRA TRƯỚC KHI CHẾ BIẾN THỨC ĂN (BƯỚC 1) · II. THỰC PHẨM KHÔ, BAO GÓI VÀ PHỤ GIA',
            ['item','maker','maker_address','received','qty','supplier','carrier','address','expiry','storage','document','result','note'],
            ['G7:I7','M7:N7'], ['G'=>'Nơi cung cấp','M'=>'Kiểm tra cảm quan'],
            [5,13,14,15,10,7,12,11,13,9,10,12,6,6,15]],
        'prep'=>['KIỂM TRA KHI CHẾ BIẾN THỨC ĂN (BƯỚC 2)',
            ['meal','item','ingredients','servings','prep','cooked','staff','tools','area','result','note'],
            ['H7:J7','K7:L7'], ['H'=>'Kiểm tra điều kiện vệ sinh','K'=>'Kiểm tra cảm quan'],
            [5,8,15,17,7,11,11,12,11,12,6,6,15]],
        'serve'=>['KIỂM TRA TRƯỚC KHI ĂN (BƯỚC 3)',
            ['meal','item','servings','portioned','eaten','tools','result','note'],
            ['H7:I7'], ['H'=>'Kiểm tra cảm quan'],
            [5,11,20,9,14,14,22,8,8,22]],
        'sample'=>['SỔ LƯU MẪU THỨC ĂN VÀ HỦY THỨC ĂN LƯU',
            ['item','meal','servings','amount','container','temperature','taken','disposed','note','keeper','disposer'],
            [], [], [5,16,8,8,12,12,9,12,12,14,13,13]],
    ];
    [$title,$keys,$groupMerges,$groups,$widths] = $layouts[$section];
    $lastCol = ntb_xlsx_col(count($widths));
    $rows = [
        nt_food_xml_row(1,[$school],3),
        nt_food_xml_row(2,[$title],2),
        nt_food_xml_row(3,['Ngày '.date('d/m/Y',strtotime($date)).($closed ? '' : ' · BẢN NHÁP')],3),
        nt_food_xml_row(4,['Người kiểm tra: '.($entry['inspector'] ?? '')],3),
        nt_food_xml_row(5,['Đại diện nhà bếp / giám sát: '.($entry['representative'] ?? '')],3),
        nt_food_xml_row(6,['Địa điểm kiểm tra: Nhà bếp / Phòng ăn'],10),
        nt_food_xml_row(7,$groups,6,21),
    ];
    $fields = nt_safety_sections()[$section][1];
    $head = ['TT'];
    foreach ($keys as $key) {
        if (in_array($key,['result','test'],true)) array_push($head,'Đạt','Không đạt');
        else $head[] = $fields[$key];
    }
    $rows[] = nt_food_xml_row(8,$head,6,36);
    $merges = $groupMerges;
    for ($i=1;$i<=6;$i++) $merges[] = 'A'.$i.':'.$lastCol.$i;
    $number = 9;
    foreach ($entry['rows'] ?? [] as $index=>$row) {
        $values = [$index+1];
        foreach ($keys as $key) {
            $value = $row[$key] ?? '';
            if (in_array($key,['result','test'],true)) array_push($values,$value==='pass' ? 'X' : '',$value==='fail' ? 'X' : '');
            else $values[] = nt_safety_print_value($key,$value);
        }
        $rows[] = nt_food_xml_row($number++,$values,5);
    }
    if ($number===9) {
        $rows[] = nt_food_xml_row($number,[isset($entry['empty']) && $entry['empty']!=='' ? 'Không phát sinh: '.$entry['empty'] : 'Chưa có dữ liệu'],10);
        $merges[] = 'A'.$number.':'.$lastCol.$number;
        $number++;
    }
    $right = ntb_xlsx_col((int)ceil(count($widths)/2)+1);
    $left = ntb_xlsx_col((int)ceil(count($widths)/2));
    $rows[] = nt_food_xml_row($number,['A'=>'Người kiểm tra (ký và ghi rõ họ tên)',$right=>'Đại diện nhà bếp / Giám sát (ký và ghi rõ họ tên)'],3,48);
    $merges[] = 'A'.$number.':'.$left.$number;
    $merges[] = $right.$number.':'.$lastCol.$number;
    return nt_food_xml_sheet($rows,count($widths),$number,$merges,$widths);
}

function nt_safety_export(string $date, array $record): void {
    $data = $record['data'];
    $school = $data['school'] ?? cds_form_school_name();
    $guide = [
        nt_food_xml_row(1,['THÔNG TIN CHUNG KIỂM THỰC VÀ LƯU MẪU'],2),
        nt_food_xml_row(2,['Trường',$school],5),
        nt_food_xml_row(3,['Ngày',date('d/m/Y',strtotime($date))],5),
        nt_food_xml_row(4,['Trạng thái',$record['closed_at'] ? 'Đã chốt' : 'Bản nháp'],5),
        nt_food_xml_row(5,['Người cập nhật / chốt',$record['closed_by'] ?? $record['updated_by'] ?? ''],5),
        nt_food_xml_row(6,['Bữa','Số suất xác nhận','Món ăn','Nguyên liệu chính'],6),
    ];
    $row = 7;
    foreach ($data['prep']['rows'] ?? [] as $dish) {
        $guide[] = nt_food_xml_row($row++,[
            nt_safety_print_value('meal',$dish['meal'] ?? ''),nt_safety_print_value('servings',$dish['servings'] ?? ''),
            $dish['item'] ?? '',$dish['ingredients'] ?? '',
        ],5);
    }
    $pages = [nt_food_xml_sheet($guide,4,$row-1,['A1:D1'],[31,24,32,56])];
    foreach (array_keys(nt_safety_sections()) as $key) {
        $pages[] = nt_safety_export_sheet($date,$key,$data[$key] ?? [],$school,(bool)$record['closed_at']);
    }
    $file = ntb_xlsx_build_workbook(['DANH_MUC','B1 THUC PHAM TUOI','B2 THUC PHAM KHO','BUOC2','BUOC3','LUUMAU'],
        $pages,'Kiểm thực và lưu mẫu ngày '.$date,$record['closed_by'] ?? $record['updated_by'] ?? '');
    ntb_xlsx_download_workbook($file, 'kiem-thuc-luu-mau-'.$date.($record['closed_at'] ? '' : '-nhap').'.xlsx');
}
