<?php
require_once __DIR__ . '/noitru_meal_settlement_export.php';
require_once __DIR__ . '/noitru_menu_export.php';
require_once __DIR__ . '/noitru_food_export.php';
require_once __DIR__ . '/noitru_rice_register_export.php';

function nt_dossier_rice_opening(string $first, array $rice): float {
    $before = date('Y-m-d', strtotime($first . ' -1 day'));
    $opening = -(float)noitru_rice_usage_summary('2000-01-01', $before, $rice)['total_kg'];
    foreach ($rice['transactions'] ?? [] as $transaction) {
        if (!empty($transaction['date']) && $transaction['date'] < $first) {
            $opening += (($transaction['type'] ?? '') === 'in' ? 1 : -1) * (float)($transaction['kg'] ?? 0);
        }
    }
    return round($opening,3);
}

function nt_dossier_workbook_bytes(string $file): string {
    try {
        $bytes = file_get_contents($file);
        if ($bytes === false) throw new RuntimeException('Không đọc được biểu vừa tạo.');
        return $bytes;
    } finally {
        @unlink($file);
    }
}

function nt_dossier_build(array $version, string $actor): string {
    $data = $version['data'];
    $month = $data['month'];
    $from = $month.'-01';
    $to = date('Y-m-t',strtotime($from));
    $context = ntb_xlsx_month_context($month);
    if (($data['meal_hash'] ?? '') !== nt_settlement_meal_hash($context)) {
        throw new InvalidArgumentException('Báo ăn đã thay đổi sau khi chốt quyết toán. Hãy đối chiếu và chốt phiên bản quyết toán mới.');
    }
    $files = [];
    $pack = static function ($filename,array $names,array $sheets,string $title) use (&$files,$actor): void {
        $files[$filename] = nt_dossier_workbook_bytes(ntb_xlsx_build_workbook($names,$sheets,$title,$actor));
    };
    $students = noitru_assignment_apply(noitru_boarders_for_month($month));
    $files['Mau-03-Cham-com-sang.xlsx'] = nt_dossier_workbook_bytes(ntb_build_meal_month_xlsx($students,$month,'breakfast',$actor,'all',null,$context));
    $files['Mau-04-Cham-com-trua-toi.xlsx'] = nt_dossier_workbook_bytes(ntb_build_meal_month_xlsx($students,$month,'lunch_dinner',$actor,'all',null,$context));
    $files['Mau-07-08-Quyet-toan.xlsx'] = nt_dossier_workbook_bytes(nt_settlement_workbook($version));

    $allFood = nt_food_rows('2000-01-01',$to);
    $monthFood = array_values(array_filter($allFood,fn($line)=>$line['document_date'] >= $from));
    $pack('Mau-01-02-Theo-doi-ho-tro.xlsx',['Mẫu số 01','Mẫu số 02'],
        [nt_food_support_received_sheet($monthFood,$month),nt_food_support_used_sheet($allFood,$month)],'Tiếp nhận và sử dụng hỗ trợ');
    $pack('Bang-ke-mua-hang-Nhap-Xuat-kho.xlsx',['BKMH-NK-XK','TH mặt hàng theo HKD'],
        nt_food_purchase_sheets($monthFood,$month),'Bảng kê và chứng từ kho');
    $foodByDate = [];
    foreach ($monthFood as $line) $foodByDate[$line['document_date']][] = $line;
    $days = [];
    foreach ($context['reports'] as $classReports) {
        foreach (array_keys($classReports) as $day) $days[$day] = true;
    }
    foreach ($foodByDate as $day=>$lines) {
        foreach ($lines as $line) if ($line['kind'] === 'issue' && $line['meal'] !== '') $days[$day] = true;
    }
    ksort($days);
    $portionNames = $portionSheets = [];
    foreach (array_keys($days) as $date) {
        $overview = nt_meal_day_overview($date,noitru_assignment_apply(noitru_boarders_on_date($date)));
        $portionNames[] = date('d-m',strtotime($date));
        $portionSheets[] = nt_food_portion_sheet($foodByDate[$date] ?? [],$overview,$date);
    }
    $pack('Mau-05-Khau-phan.xlsx',$portionNames ?: ['Mẫu số 05'],$portionSheets ?: [
        nt_food_portion_sheet([],['classes'=>[],'meals'=>[
            'sang'=>['state'=>'off','eat'=>0],'trua'=>['state'=>'off','eat'=>0],'toi'=>['state'=>'off','eat'=>0],
        ]],$from),
    ],'Công khai khẩu phần');

    $menuNames = $menuSheets = [];
    foreach (noitru_menus_all() as $menu) {
        $week = (string)($menu['week_start'] ?? '');
        if (!csdl_class_date($week) || $week > $to || date('Y-m-d',strtotime($week.' +6 days')) < $from) continue;
        $schoolWeek = csdl_week_for_date($week);
        $menuNames[] = date('d-m',strtotime($week));
        $menuSheets[] = ntb_xlsx_week_menu_xml($menu,$week,$data['school_year'],(string)($schoolWeek['number'] ?? ''));
    }
    $pack('Mau-06-Thuc-don.xlsx',$menuNames ?: ['Mẫu số 06'],
        $menuSheets ?: [ntb_xlsx_week_menu_xml([],$from,$data['school_year'])],'Công khai thực đơn');

    $rice = noitru_rice_data();
    $pack('Mau-09-So-xuat-gao.xlsx',['Mẫu số 09'],[ntb_xlsx_rice_register_xml($month,$rice,noitru_rice_usage_summary($from,$to,$rice),
        nt_dossier_rice_opening($from,$rice),$data['school_year'])],'Sổ theo dõi xuất gạo');
    $files['Thong-tin-bo-ho-so.txt'] = "Tháng ".$month."\nPhiên bản quyết toán ".$version['id']."\n"
        . "Mẫu 05 lấy thực phẩm từ phiếu xuất đã gắn bữa. Mẫu 09 phản ánh định mức gạo tại thời điểm tạo bộ hồ sơ.\n"
        . (!$menuSheets ? "Chưa có thực đơn tuần trong tháng. Mẫu 06 để trống chi tiết.\n" : '')
        . (!$monthFood ? "Chưa có giao dịch thực phẩm hoặc hỗ trợ trong tháng. Kiểm tra các biểu nghiệp vụ liên quan trước khi nộp.\n" : '');
    $zip = tempnam(sys_get_temp_dir(),'ntpack_');
    if ($zip === false) throw new RuntimeException('Không tạo được bộ hồ sơ tạm.');
    try {
        ntb_xlsx_write_zip($files,$zip);
        return nt_dossier_workbook_bytes($zip);
    } finally {
        if (is_file($zip)) @unlink($zip);
    }
}

function nt_dossier_archive(PDO $db,int $version): ?string {
    $stmt = $db->prepare('SELECT archive FROM cds_noitru_dossier_archive WHERE settlement_id=?');
    $stmt->execute([$version]);
    $bytes = $stmt->fetchColumn();
    return $bytes === false ? null : $bytes;
}

function nt_dossier_publish(array $version, string $actor): string {
    if (!cds_meal_primary_enabled()) {
        throw new InvalidArgumentException('Cần dùng MySQL làm nguồn chính của báo ăn trước khi chốt bộ hồ sơ.');
    }
    $db = cds_db();
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT id FROM cds_noitru_meal_settlements WHERE id=? FOR UPDATE');
        $id = (int)$version['id'];
        $lock->execute([$id]);
        $lock->fetchColumn();
        $bytes = nt_dossier_archive($db,$id);
        if ($bytes === null) {
            $bytes = nt_dossier_build($version,$actor);
            $packetLimit = (int)$db->query('SELECT @@max_allowed_packet')->fetchColumn();
            if (strlen($bytes) + 4096 > $packetLimit) {
                throw new InvalidArgumentException('Bộ hồ sơ vượt dung lượng gói dữ liệu mà MySQL đang cho phép.');
            }
            $insert = $db->prepare('INSERT INTO cds_noitru_dossier_archive (settlement_id,archive,created_by) VALUES (?,?,?)');
            $insert->bindValue(1,$id,PDO::PARAM_INT);
            $insert->bindValue(2,$bytes,PDO::PARAM_LOB);
            $insert->bindValue(3,mb_substr($actor,0,191,'UTF-8'));
            $insert->execute();
        }
        $db->commit();
        return $bytes;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function nt_dossier_download_bytes(string $bytes, string $month, int $version): void {
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="ho-so-bua-an-'.$month.'-v'.$version.'.zip"');
    header('Content-Length: '.strlen($bytes));
    header('Cache-Control: private, no-store');
    echo $bytes;
    exit;
}
