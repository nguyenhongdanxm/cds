<?php
require_once __DIR__.'/student_class_history.php';
require_once __DIR__ . '/form_profile.php';
/**
 * Bộ tạo Excel cho Hồ sơ bữa ăn (Mẫu 01–09). Tách khỏi sổ tháng đang vận hành.
 * Dữ liệu đầu vào: $exportStudents, $exportMonth, $exportType, $exportUser.
 */

function ntb_xlsx_xml($value) {
    return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function ntb_xlsx_col($number) {
    $name = '';
    while ($number > 0) {
        $number--;
        $name = chr(65 + ($number % 26)) . $name;
        $number = intdiv($number, 26);
    }
    return $name;
}

function ntb_xlsx_text_cell($ref, $value, $style = 0) {
    return '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . ntb_xlsx_xml($value) . '</t></is></c>';
}

function ntb_xlsx_number_cell($ref, $value, $style = 0) {
    return '<c r="' . $ref . '" s="' . $style . '"><v>' . (float)$value . '</v></c>';
}

function ntb_xlsx_formula_cell($ref, $formula, $cached, $style = 0) {
    return '<c r="' . $ref . '" s="' . $style . '"><f>' . ntb_xlsx_xml($formula) . '</f><v>' . (float)$cached . '</v></c>';
}

function ntb_xlsx_safe_sheet_name($name, array &$used) {
    $name = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/u', '-', trim((string)$name)) ?: 'Lớp';
    $name = mb_substr($name, 0, 31);
    $base = $name;
    $i = 2;
    while (isset($used[mb_strtolower($name, 'UTF-8')])) {
        $suffix = '-' . $i++;
        $name = mb_substr($base, 0, 31 - mb_strlen($suffix)) . $suffix;
    }
    $used[mb_strtolower($name, 'UTF-8')] = true;
    return $name;
}

/** Ngày chuyển trường/nghỉ học vẫn được tính; từ ngày kế tiếp ngừng tích ăn. */
function ntb_xlsx_styles_xml() {
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="5">'
        . '<font><sz val="10"/><name val="Times New Roman"/></font>'
        . '<font><b/><sz val="10"/><name val="Times New Roman"/></font>'
        . '<font><b/><sz val="14"/><name val="Times New Roman"/></font>'
        . '<font><b/><sz val="11"/><name val="Times New Roman"/></font>'
        . '<font><i/><sz val="10"/><name val="Times New Roman"/></font>'
        . '</fonts>'
        . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFD9EAF7"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF2CC"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="3"><border/><border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border>'
        . '<border><left style="medium"/><right style="medium"/><top style="medium"/><bottom style="medium"/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="12">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="2" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}

function ntb_xlsx_column_number(string $column): int {
    $number = 0;
    foreach (str_split($column) as $letter) $number = $number * 26 + ord($letter) - 64;
    return $number;
}

function ntb_xlsx_wrap_lines(string $text, int $capacity): int {
    $lines = 0;
    foreach (preg_split('/\R/u',trim($text)) ?: [] as $paragraph) {
        $lines++;
        $used = 0;
        foreach (preg_split('/\s+/u',trim($paragraph),-1,PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $width = mb_strwidth($word,'UTF-8');
            if ($used > 0 && $used + 1 + $width > $capacity) {
                $lines++;
                $used = 0;
            }
            if ($width > $capacity) {
                $lines += intdiv($width - 1,$capacity);
                $width = ($width - 1) % $capacity + 1;
            }
            $used += ($used ? 1 : 0) + $width;
        }
    }
    return $lines;
}

/** Size rows for wrapped cells, including merged titles and headings. */
function ntb_xlsx_layout_sheet(string $xml): array {
    if (!class_exists(DOMDocument::class)) return [$xml,0];
    $doc = new DOMDocument();
    if (!$doc->loadXML($xml,LIBXML_NONET)) throw new RuntimeException('Không đọc được bố cục biểu Excel.');
    $widths = $merges = $heights = $rows = [];
    foreach ($doc->getElementsByTagName('col') as $column) {
        for ($i=(int)$column->getAttribute('min');$i<=(int)$column->getAttribute('max');$i++) {
            $widths[$i] = (float)$column->getAttribute('width');
        }
    }
    $columns = $widths ? max(array_keys($widths)) : 1;
    foreach ($doc->getElementsByTagName('mergeCell') as $merge) {
        if (preg_match('/^([A-Z]+)([0-9]+):([A-Z]+)([0-9]+)$/D',$merge->getAttribute('ref'),$match)) {
            $merges[$match[1].$match[2]] = [ntb_xlsx_column_number($match[3]),(int)$match[4]];
        }
    }
    $repeat = 0;
    foreach ($doc->getElementsByTagName('row') as $row) {
        $number = (int)$row->getAttribute('r');
        $rows[$number] = $row;
        $heights[$number] = max(15,(float)$row->getAttribute('ht'));
        foreach ($row->getElementsByTagName('c') as $cell) {
            if ($columns !== 23 && $number <= 9 && $cell->getAttribute('s') === '6') $repeat = $number;
        }
    }
    foreach ($doc->getElementsByTagName('c') as $cell) {
        if ($cell->getAttribute('t') !== 'inlineStr' || trim($cell->textContent) === '') continue;
        $ref = $cell->getAttribute('r');
        if (!preg_match('/^([A-Z]+)([0-9]+)$/D',$ref,$match)) continue;
        $column = ntb_xlsx_column_number($match[1]);
        $row = (int)$match[2];
        [$lastColumn,$lastRow] = $merges[$ref] ?? [$column,$row];
        $width = 0;
        for ($i=$column;$i<=$lastColumn;$i++) $width += $widths[$i] ?? 8.43;
        $font = match ($cell->getAttribute('s')) { '2'=>14, '3'=>11, default=>10 };
        $capacity = max(2,(int)floor(($width - 1) * 0.96 * 10 / $font));
        $required = ntb_xlsx_wrap_lines($cell->textContent,$capacity) * ($font * 1.28) + 6;
        $available = 0;
        for ($i=$row;$i<=$lastRow;$i++) $available += $heights[$i] ?? 15;
        if ($required > $available) $heights[$row] += ceil($required - $available);
    }
    foreach ($rows as $number=>$row) {
        $row->setAttribute('ht',(string)min(409,$heights[$number]));
        $row->setAttribute('customHeight','1');
    }
    $margins = $doc->getElementsByTagName('pageMargins')->item(0);
    if ($margins) {
        foreach (['left'=>'0.3','right'=>'0.3','top'=>'0.45','bottom'=>'0.45','header'=>'0.2','footer'=>'0.2'] as $key=>$value) {
            $margins->setAttribute($key,$value);
        }
    }
    $page = $doc->getElementsByTagName('pageSetup')->item(0);
    if ($page) {
        $page->setAttribute('paperSize',$columns >= 15 ? '8' : '9');
        $page->setAttribute('fitToWidth','1');
        $page->setAttribute('fitToHeight','0');
    }
    return [$doc->saveXML(),$repeat];
}

function ntb_xlsx_write_zip(array $files, $target) {
    $body = '';
    $central = '';
    $offset = 0;
    $timestamp = getdate();
    $dosTime = (($timestamp['hours'] & 0x1f) << 11) | (($timestamp['minutes'] & 0x3f) << 5) | (($timestamp['seconds'] >> 1) & 0x1f);
    $dosDate = ((($timestamp['year'] - 1980) & 0x7f) << 9) | (($timestamp['mon'] & 0x0f) << 5) | ($timestamp['mday'] & 0x1f);
    foreach ($files as $name => $content) {
        $name = str_replace('\\', '/', $name);
        $size = strlen($content);
        $crc = crc32($content);
        $compressed = gzdeflate($content, 4);
        $method = $compressed !== false && strlen($compressed) < $size ? 8 : 0;
        $payload = $method === 8 ? $compressed : $content;
        $packedSize = strlen($payload);
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $method, $dosTime, $dosDate, $crc, $packedSize, $size, strlen($name), 0) . $name . $payload;
        $body .= $local;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $method, $dosTime, $dosDate, $crc, $packedSize, $size, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $offset += strlen($local);
    }
    $end = pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), strlen($body), 0);
    if (file_put_contents($target, $body . $central . $end) === false) throw new RuntimeException('Không thể ghi tệp Excel tạm.');
}

/**
 * Nguồn suất ăn của hồ sơ. Dùng đúng quy tắc của sổ tháng đang vận hành
 * (nt_xlsx_month_context, nt_xlsx_student_can_count_on), không có cách đếm riêng.
 */
function ntb_xlsx_month_context(string $month): array {
    require_once __DIR__ . '/noitru_meal_month_export.php';
    $source = nt_xlsx_month_context($month);
    $first = $month . '-01';
    $days = (int)date('t', strtotime($first));
    $states = $reports = $byClass = $classStudents = [];
    foreach (noitru_boarders_for_month($month) as $student) {
        $class = trim((string)($student['class_name'] ?? ''));
        if ($class === '') continue;
        $classStudents[$class][] = $student;
        $byClass[$class][(string)$student['id']] = $student;
    }
    for ($day = 1; $day <= $days; $day++) {
        $date = sprintf('%s-%02d', $month, $day);
        foreach (['sang', 'trua', 'toi'] as $meal) {
            $states[$date][$meal] = noitru_meal_state($date, $meal)['status'] ?? 'open';
            if (!empty($source['off'][$date . '|' . $meal])) continue;
            foreach ($classStudents as $class => $students) {
                if (!isset($source['reported'][$date . '|' . $class . '|' . $meal])) continue;
                $eaters = [];
                foreach ($students as $student) {
                    if (!nt_xlsx_student_can_count_on($student, $date)) continue;
                    if (($source['maps'][$date][$student['id']][$meal] ?? '') === 'yes') $eaters[(string)$student['id']] = 'nt';
                }
                $reports[$class][$date][$meal] = ['eaters' => $eaters, 'legacy' => 0];
            }
        }
    }
    return ['reports' => $reports, 'states' => $states, 'students' => $byClass, 'group' => 'all'];
}

function ntb_xlsx_sheet_xml($className, array $students, $month, $type, $schoolYear, $homeroomTeacherName = '', ?array $monthContext = null) {
    $start = $month . '-01';
    $daysInMonth = (int)date('t', strtotime($start));
    $monthNumber = (int)date('m', strtotime($start));
    $yearNumber = (int)date('Y', strtotime($start));
    $monthContext=$monthContext??ntb_xlsx_month_context($month);
    $dayData = [];
    for ($day = 1; $day <= $daysInMonth; $day++) {
        $date = sprintf('%s-%02d', $month, $day);
        $dayData[$day] = $monthContext['reports'][$className][$date] ?? [];
    }
    $totalCol = ntb_xlsx_col(34);
    $signCol = ntb_xlsx_col(35);
    $breakfast = $type === 'breakfast';
    $title = $breakfast
        ? 'BẢNG THEO DÕI HỌC SINH ĂN TẬP TRUNG (BỮA SÁNG) TẠI TRƯỜNG'
        : 'BẢNG THEO DÕI HỌC SINH ĂN TẬP TRUNG (BỮA TRƯA, BỮA CHIỀU) TẠI TRƯỜNG';
    $totalLabel = $breakfast ? 'Tổng số bữa ăn sáng trong tháng' : 'Tổng số bữa ăn trong tháng';
    $formNumber = $breakfast ? '03' : '04';
    $group = $monthContext['group'] ?? 'all';
    $groupLabel = $group === 'all' ? '' : ' · ' . ['nt'=>'Nội trú'][$group];
    $rows = [];
    $rows[] = '<row r="1" ht="22">' . ntb_xlsx_text_cell('AH1', 'Mẫu số: ' . $formNumber, 3) . '</row>';
    $rows[] = '<row r="2" ht="34">' . ntb_xlsx_text_cell('A2', 'Trường: ' . cds_form_school_name() . "\nLớp: " . $className . $groupLabel, 5) . ntb_xlsx_text_cell('C2', "CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM\nĐộc lập - Tự do - Hạnh phúc", 2) . '</row>';
    $rows[] = '<row r="3" ht="32">' . ntb_xlsx_text_cell('A3', $title . ' THEO NĐ 66/2025/NĐ-CP NĂM HỌC ' . $schoolYear, 2) . '</row>';
    $rows[] = '<row r="4" ht="22">' . ntb_xlsx_text_cell('A4', 'Tháng ' . $monthNumber . ' năm ' . $yearNumber, 3) . '</row>';
    $rows[] = '<row r="5" ht="42">' . ntb_xlsx_text_cell('A5', 'TT', 6) . ntb_xlsx_text_cell('B5', 'Họ và tên', 6) . ntb_xlsx_text_cell('C5', 'Theo dõi số bữa ăn tại trường trong tháng (Ngày trên, thứ dưới)', 6) . ntb_xlsx_text_cell($totalCol . '5', $totalLabel, 6) . ntb_xlsx_text_cell($signCol . '5', 'Ký nhận của học sinh', 6) . '</row>';
    $dayHeader = '<row r="6" ht="20">';
    $weekdayHeader = '<row r="7" ht="20">';
    for ($day = 1; $day <= 31; $day++) {
        $col = ntb_xlsx_col(2 + $day);
        $dayHeader .= ntb_xlsx_text_cell($col . '6', $day <= $daysInMonth ? sprintf('%02d', $day) : '', 6);
        $weekday = '';
        if ($day <= $daysInMonth) {
            $n = (int)date('N', strtotime(sprintf('%s-%02d', $month, $day)));
            $weekday = $n === 7 ? 'CN' : (string)($n + 1);
        }
        $weekdayHeader .= ntb_xlsx_text_cell($col . '7', $weekday, 6);
    }
    $rows[] = $dayHeader . '</row>';
    $rows[] = $weekdayHeader . '</row>';

    $firstStudentRow = 8;
    $dayTotals = array_fill(1, 31, 0);
    foreach ($students as $index => $student) {
        $rowNumber = $firstStudentRow + $index;
        $mealCount = 0;
        $cells = ntb_xlsx_number_cell('A' . $rowNumber, $index + 1, 4) . ntb_xlsx_text_cell('B' . $rowNumber, $student['name'] ?? '', 5);
        for ($day = 1; $day <= 31; $day++) {
            $symbol = '';
            $valueCount = 0;
            if ($day <= $daysInMonth) {
                $info = $dayData[$day];
                $id = $student['id'];
                if ($breakfast) {
                    if (isset($info['sang']['eaters'][$id])) { $symbol = 'x'; $valueCount = 1; }
                } else {
                    $lunchYes = isset($info['trua']['eaters'][$id]);
                    $dinnerYes = isset($info['toi']['eaters'][$id]);
                    if ($lunchYes && $dinnerYes) { $symbol = 'X'; $valueCount = 2; }
                    elseif ($lunchYes) { $symbol = '\\'; $valueCount = 1; }
                    elseif ($dinnerYes) { $symbol = '/'; $valueCount = 1; }
                }
            }
            $mealCount += $valueCount;
            $dayTotals[$day] += $valueCount;
            $cells .= ntb_xlsx_text_cell(ntb_xlsx_col(2 + $day) . $rowNumber, $symbol, 4);
        }
        $cells .= ntb_xlsx_number_cell($totalCol . $rowNumber, $mealCount, 4) . ntb_xlsx_text_cell($signCol . $rowNumber, '', 4);
        $rows[] = '<row r="' . $rowNumber . '" ht="20">' . $cells . '</row>';
    }
    $totalRow = $firstStudentRow + count($students);
    $totalCells = ntb_xlsx_text_cell('A' . $totalRow, '', 8) . ntb_xlsx_text_cell('B' . $totalRow, 'Cộng', 8);
    for ($day = 1; $day <= 31; $day++) $totalCells .= ntb_xlsx_number_cell(ntb_xlsx_col(2 + $day) . $totalRow, $dayTotals[$day], 8);
    $grandTotal = array_sum($dayTotals);
    $totalCells .= ntb_xlsx_number_cell($totalCol . $totalRow, $grandTotal, 8) . ntb_xlsx_text_cell($signCol . $totalRow, '', 8);
    $rows[] = '<row r="' . $totalRow . '" ht="22">' . $totalCells . '</row>';
    $noteRow = $totalRow + 1;
    $merges = [
        'AH1:AI1','A2:B2','C2:AI2','A3:AI3','A4:AI4',
        'A5:A7','B5:B7','C5:AG5','AH5:AH7','AI5:AI7',
    ];
    if ($breakfast) {
        $rows[] = '<row r="' . $noteRow . '" ht="22">' . ntb_xlsx_text_cell('A' . $noteRow, 'Ghi chú: Học sinh ăn sáng đánh dấu (x), học sinh không ăn để trống.', 10) . '</row>';
        $merges[] = 'A'.$noteRow.':AI'.$noteRow;
        $dateRow = $noteRow + 1;
    } else {
        $symbols = ['X: Ăn cả bữa trưa và chiều', '\\: Ăn buổi trưa', '/: Ăn buổi chiều', 'P: Nghỉ phép', 'Ô: Nghỉ ốm'];
        foreach ($symbols as $i => $symbol) {
            $row = $noteRow + $i;
            $label = $i === 0 ? ntb_xlsx_text_cell('B'.$row, 'Ký hiệu chấm:', 10) : '';
            $rows[] = '<row r="'.$row.'" ht="18">'.$label.ntb_xlsx_text_cell('D'.$row, $symbol, 10).'</row>';
            $merges[] = 'D'.$row.':T'.$row;
        }
        $dateRow = $noteRow + count($symbols);
    }
    $signRow = $dateRow + 1;
    $teacherRow = $signRow + 1;
    $rows[] = '<row r="'.$dateRow.'" ht="22">'.ntb_xlsx_text_cell('Y'.$dateRow, (cds_form_place() !== '' ? cds_form_place() . ', ' : '') . 'ngày ..... tháng ..... năm ' . $yearNumber, 9).'</row>';
    $rows[] = '<row r="'.$signRow.'" ht="24">'.ntb_xlsx_text_cell('B'.$signRow, 'Giáo viên chủ nhiệm', 3).ntb_xlsx_text_cell('Y'.$signRow, 'Thủ trưởng đơn vị', 3).'</row>';
    $rows[] = '<row r="'.$teacherRow.'" ht="22">'.ntb_xlsx_text_cell('B'.$teacherRow, trim((string)$homeroomTeacherName), 3).'</row>';
    $merges = array_merge($merges, ['Y'.$dateRow.':AI'.$dateRow,'B'.$signRow.':H'.$signRow,'Y'.$signRow.':AI'.$signRow,'B'.$teacherRow.':H'.$teacherRow]);
    $mergeXml = '<mergeCells count="' . count($merges) . '">';
    foreach ($merges as $merge) $mergeXml .= '<mergeCell ref="' . $merge . '"/>';
    $mergeXml .= '</mergeCells>';
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:AI' . $teacherRow . '"/>'
        . '<sheetViews><sheetView showGridLines="0" workbookViewId="0"><pane xSplit="2" ySplit="7" topLeftCell="C8" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="20"/>'
        . '<cols><col min="1" max="1" width="4" customWidth="1"/><col min="2" max="2" width="24" customWidth="1"/><col min="3" max="33" width="4.2" customWidth="1"/><col min="34" max="34" width="13" customWidth="1"/><col min="35" max="35" width="16" customWidth="1"/></cols>'
        . '<sheetData>' . implode('', $rows) . '</sheetData>' . $mergeXml
        . '<printOptions horizontalCentered="1" verticalCentered="0"/>'
        . '<pageMargins left="0.2" right="0.2" top="0.35" bottom="0.35" header="0.1" footer="0.1"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0" horizontalDpi="300" verticalDpi="300"/>'
        . '</worksheet>';
}

function ntb_xlsx_school_summary_xml(array $classes, $month, $type, $schoolYear, ?array $monthContext = null, ?string $singleMeal = null) {
    $start = $month . '-01';
    $daysInMonth = (int)date('t', strtotime($start));
    $monthNumber = (int)date('m', strtotime($start));
    $yearNumber = (int)date('Y', strtotime($start));
    $labels = ['sang'=>'Sáng','trua'=>'Trưa','toi'=>'Tối'];
    $singleMeal ??= $type === 'breakfast' ? 'sang' : null;
    $mealKeys = $singleMeal === null ? ['trua'=>'Trưa','toi'=>'Tối'] : [$singleMeal=>$labels[$singleMeal]];
    $monthContext=$monthContext??ntb_xlsx_month_context($month);
    $group = $monthContext['group'];
    $groupLabel = $group === 'all' ? '' : ' · ' . ['nt'=>'Nội trú'][$group];
    $totalCol = ntb_xlsx_col(34);
    $rows = [];
    $rows[] = '<row r="1" ht="22">' . ntb_xlsx_text_cell('A1', cds_form_school_name(), 1) . ntb_xlsx_text_cell('K1', 'CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM', 3) . '</row>';
    $rows[] = '<row r="2" ht="20">' . ntb_xlsx_text_cell('K2', 'Độc lập - Tự do - Hạnh phúc', 3) . '</row>';
    $rows[] = '<row r="3" ht="8"></row>';
    $title = $singleMeal === null ? 'TỔNG HỢP SUẤT ĂN BỮA TRƯA, BỮA TỐI TOÀN TRƯỜNG'
        : 'BẢNG CHẤM CƠM TOÀN TRƯỜNG – BỮA ' . mb_strtoupper($labels[$singleMeal], 'UTF-8');
    $rows[] = '<row r="4" ht="26">' . ntb_xlsx_text_cell('A4', $title, 2) . '</row>';
    $rows[] = '<row r="5" ht="22">' . ntb_xlsx_text_cell('A5', 'Tháng ' . $monthNumber . ' năm ' . $yearNumber . ' · Năm học ' . $schoolYear . $groupLabel, 3) . '</row>';
    $rows[] = '<row r="6" ht="36">' . ntb_xlsx_text_cell('A6', $singleMeal ? 'TT' : 'Lớp', 6) . ntb_xlsx_text_cell('B6', $singleMeal ? 'Lớp' : 'Bữa', 6) . ntb_xlsx_text_cell('C6', 'Số suất ăn theo từng ngày trong tháng (Ngày trên, thứ dưới)', 6) . ntb_xlsx_text_cell($totalCol . '6', 'Tổng lượt HS', 6) . '</row>';
    $dayHeader = '<row r="7" ht="22">';
    $weekdayHeader = '<row r="8" ht="22">';
    for ($day=1;$day<=31;$day++) {
        $col = ntb_xlsx_col(2 + $day);
        $weekday = $day <= $daysInMonth ? (int)date('N', strtotime(sprintf('%s-%02d', $month, $day))) : null;
        $dayHeader .= ntb_xlsx_text_cell($col.'7', $weekday === null ? '' : (string)$day, 6);
        $weekdayHeader .= ntb_xlsx_text_cell($col.'8', $weekday === null ? '' : ($weekday === 7 ? 'CN' : (string)($weekday + 1)), 6);
    }
    $rows[] = $dayHeader . '</row>';
    $rows[] = $weekdayHeader . '</row>';
    $rowNumber = 9;
    $classIndex = 0;
    $legacyTotal = 0;
    $totals = [];
    foreach ($mealKeys as $mealKey=>$unused) $totals[$mealKey] = array_fill(1,31,0);
    $merges = ['A1:J1','K1:AH1','K2:AH2','A4:AH4','A5:AH5','A6:A8','B6:B8','C6:AG6','AH6:AH8'];
    foreach (array_keys($classes) as $className) {
        $classIndex++;
        $classStartRow = $rowNumber;
        foreach ($mealKeys as $mealKey=>$mealLabel) {
            $cells = $singleMeal
                ? ntb_xlsx_number_cell('A'.$rowNumber, $classIndex, 4).ntb_xlsx_text_cell('B'.$rowNumber, $className, 5)
                : ntb_xlsx_text_cell('A'.$rowNumber, $className, 5).ntb_xlsx_text_cell('B'.$rowNumber, $mealLabel, 4);
            $rowTotal = 0;
            for ($day=1;$day<=31;$day++) {
                $ref = ntb_xlsx_col(2+$day).$rowNumber;
                if ($day>$daysInMonth) { $cells .= ntb_xlsx_text_cell($ref, '', 4); continue; }
                $date = sprintf('%s-%02d',$month,$day);
                $isOff = ($monthContext['states'][$date][$mealKey] ?? 'open') === 'off';
                $report = $monthContext['reports'][$className][$date][$mealKey] ?? null;
                if (!$isOff && $report === null) { $cells .= ntb_xlsx_text_cell($ref, '', 4); continue; }
                $legacy = $report['legacy'] ?? 0;
                $legacyTotal += $legacy;
                $count = count($report['eaters'] ?? []) + $legacy;
                $rowTotal += $count;$totals[$mealKey][$day] += $count;
                $cells .= ntb_xlsx_number_cell($ref,$count,4);
            }
            $cells .= ntb_xlsx_number_cell($totalCol.$rowNumber,$rowTotal,8);
            $rows[] = '<row r="'.$rowNumber.'" ht="20">'.$cells.'</row>';
            $rowNumber++;
        }
        if (count($mealKeys)>1) $merges[] = 'A'.$classStartRow.':A'.($rowNumber-1);
    }
    foreach ($mealKeys as $mealKey=>$mealLabel) {
        $cells = ntb_xlsx_text_cell('A'.$rowNumber,$singleMeal ? 'TỔNG' : 'TOÀN TRƯỜNG',8) . ntb_xlsx_text_cell('B'.$rowNumber,$singleMeal ? '' : $mealLabel,8);
        for ($day=1;$day<=31;$day++) {
            $ref = ntb_xlsx_col(2+$day).$rowNumber;
            $cells .= $day <= $daysInMonth ? ntb_xlsx_number_cell($ref,$totals[$mealKey][$day],8) : ntb_xlsx_text_cell($ref,'',8);
        }
        $cells .= ntb_xlsx_number_cell($totalCol.$rowNumber,array_sum($totals[$mealKey]),8);
        $rows[] = '<row r="'.$rowNumber.'" ht="22">'.$cells.'</row>';$rowNumber++;
    }
    if (count($mealKeys)>1) $merges[] = 'A'.($rowNumber-count($mealKeys)).':A'.($rowNumber-1);
    $noteRow = $rowNumber;
    $note = 'Ô trống: chưa có phiếu của lớp/nhóm. Số 0: bữa nghỉ hoặc không có suất ăn.';
    if ($legacyTotal > 0) $note .= ' Có '.$legacyTotal.' suất từ phiếu cũ chỉ còn số chốt, không có danh sách chi tiết.';
    $rows[] = '<row r="'.$noteRow.'" ht="28">'.ntb_xlsx_text_cell('A'.$noteRow,$note,10).'</row>';
    $merges[] = 'A'.$noteRow.':AH'.$noteRow;
    $mergeXml = '<mergeCells count="'.count($merges).'">';foreach($merges as $merge)$mergeXml.='<mergeCell ref="'.$merge.'"/>';$mergeXml.='</mergeCells>';
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:AH'.$noteRow.'"/><sheetViews><sheetView showGridLines="0" workbookViewId="0"><pane xSplit="2" ySplit="8" topLeftCell="C9" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="20"/><cols><col min="1" max="1" width="12" customWidth="1"/><col min="2" max="2" width="9" customWidth="1"/><col min="3" max="33" width="4.2" customWidth="1"/><col min="34" max="34" width="13" customWidth="1"/></cols>'
        . '<sheetData>'.implode('',$rows).'</sheetData>'.$mergeXml.'<printOptions horizontalCentered="1"/><pageMargins left="0.2" right="0.2" top="0.35" bottom="0.35" header="0.1" footer="0.1"/><pageSetup paperSize="8" orientation="landscape" fitToWidth="1" fitToHeight="0" horizontalDpi="300" verticalDpi="300"/></worksheet>';
}

function ntb_build_meal_month_xlsx(array $students, string $month, string $type, string $exportedBy = '', string $group = 'all',
    ?callable $canExportClass = null, ?array $monthContext = null): string {
    if (!preg_match('/^\\d{4}-\\d{2}$/', $month)) $month = date('Y-m');
    if (!in_array($type, ['breakfast','lunch_dinner'], true)) $type = 'breakfast';
    $monthContext ??= ntb_xlsx_month_context($month);
    $classes = $monthContext['students'];
    foreach (array_keys($monthContext['reports']) as $class) $classes[$class] ??= [];
    foreach ($students as $student) {
        $class = trim($student['class_name'] ?? '');
        if ($class === '' || ($canExportClass && !$canExportClass($class))) continue;
        $classes[$class][$student['id']] ??= $student;
    }
    uksort($classes, 'csdl_compare_class_names');
    foreach ($classes as &$classStudents) {
        $classStudents = array_values($classStudents);
        csdl_sort_students($classStudents);
    }
    unset($classStudents);
    if (!$classes) throw new RuntimeException('Không có lớp học sinh phù hợp để xuất báo cáo.');
    $teachersById = [];
    foreach (csdl_teachers_all() as $teacher) {
        $teacherId = trim((string)($teacher['id'] ?? ''));
        if ($teacherId !== '') $teachersById[$teacherId] = trim((string)($teacher['name'] ?? ''));
    }
    $homeroomTeachers = [];
    foreach (csdl_classes_all() as $classRow) {
        $className = trim((string)($classRow['name'] ?? ''));
        if ($className === '') continue;
        $teacherName = trim((string)($classRow['homeroom_teacher_name'] ?? ''));
        $teacherId = trim((string)($classRow['homeroom_teacher_id'] ?? ''));
        if ($teacherName === '' && $teacherId !== '') $teacherName = $teachersById[$teacherId] ?? '';
        $homeroomTeachers[$className] = $teacherName;
    }
    $schoolYear = defined('SCHOOL_YEAR') ? str_replace('–', '-', SCHOOL_YEAR) : (date('Y') . '-' . (date('Y') + 1));
    $sheetNames = ['Toàn trường'];
    $usedNames = [];
    $usedNames[mb_strtolower('Toàn trường','UTF-8')] = true;
    $sheetXml = [ntb_xlsx_school_summary_xml($classes, $month, $type, $schoolYear, $monthContext)];
    if ($type === 'lunch_dinner') {
        foreach (['trua'=>'Bữa trưa','toi'=>'Bữa tối'] as $meal => $label) {
            $sheetNames[] = ntb_xlsx_safe_sheet_name($label, $usedNames);
            $sheetXml[] = ntb_xlsx_school_summary_xml($classes, $month, $type, $schoolYear, $monthContext, $meal);
        }
    }
    foreach ($classes as $className => $classStudents) {
        $sheetNames[] = ntb_xlsx_safe_sheet_name($className, $usedNames);
        $sheetXml[] = ntb_xlsx_sheet_xml($className, $classStudents, $month, $type, $schoolYear, $homeroomTeachers[$className] ?? '', $monthContext);
    }
    return ntb_xlsx_build_workbook($sheetNames, $sheetXml, 'Báo cáo bữa ăn tháng ' . $month, $exportedBy);
}


function ntb_xlsx_build_workbook(array $sheetNames, array $sheetXml, string $documentTitle, string $exportedBy = ''): string {
    $printTitles = '';
    foreach ($sheetXml as $i=>$xml) {
        [$sheetXml[$i],$repeat] = ntb_xlsx_layout_sheet($xml);
        if ($repeat > 0) {
            $sheet = "'".str_replace("'","''",$sheetNames[$i])."'";
            $printTitles .= '<definedName name="_xlnm.Print_Titles" localSheetId="'.$i.'">'.ntb_xlsx_xml($sheet.'!$1:$'.$repeat).'</definedName>';
        }
    }
    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>';
    foreach ($sheetNames as $i => $unused) $contentTypes .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    $contentTypes .= '</Types>';
    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView activeTab="0"/></bookViews><sheets>';
    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    foreach ($sheetNames as $i => $sheetName) {
        $n = $i + 1;
        $workbook .= '<sheet name="' . ntb_xlsx_xml($sheetName) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $workbookRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
    }
    $styleRelId = count($sheetNames) + 1;
    $workbook .= '</sheets>'.($printTitles === '' ? '' : '<definedNames>'.$printTitles.'</definedNames>')
        . '<calcPr calcId="191029" fullCalcOnLoad="1" forceFullCalc="1"/></workbook>';
    $workbookRels .= '<Relationship Id="rId' . $styleRelId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $files = [
        '[Content_Types].xml' => $contentTypes,
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>',
        'xl/workbook.xml' => $workbook,
        'xl/_rels/workbook.xml.rels' => $workbookRels,
        'xl/styles.xml' => ntb_xlsx_styles_xml(),
        'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>' . ntb_xlsx_xml($documentTitle) . '</dc:title><dc:creator>' . ntb_xlsx_xml($exportedBy) . '</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\\TH:i:s\\Z') . '</dcterms:created></cp:coreProperties>',
        'docProps/app.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>CDS Nội trú</Application><TitlesOfParts><vt:vector size="' . count($sheetNames) . '" baseType="lpstr">' . implode('', array_map(fn($name) => '<vt:lpstr>' . ntb_xlsx_xml($name) . '</vt:lpstr>', $sheetNames)) . '</vt:vector></TitlesOfParts></Properties>',
    ];
    foreach ($sheetXml as $i => $xml) $files['xl/worksheets/sheet' . ($i + 1) . '.xml'] = $xml;
    $tmp = tempnam(sys_get_temp_dir(), 'ntmeal_');
    if ($tmp === false) throw new RuntimeException('Không tạo được tệp Excel tạm.');
    try {
        ntb_xlsx_write_zip($files, $tmp);
    } catch (Throwable $error) {
        @unlink($tmp);
        throw $error;
    }
    return $tmp;
}

function ntb_xlsx_download_workbook(string $tmp, string $filename): void {
    ntb_download_generated_file($tmp,$filename,'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
}

function ntb_download_generated_file(string $tmp, string $filename, string $contentType): void {
    header('Content-Type: '.$contentType);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: private, no-store');
    readfile($tmp);
    @unlink($tmp);
    exit;
}
