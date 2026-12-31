<?php
require_once __DIR__ . '/noitru_dossier_hub.php';
$today = csdl_class_today();
$month = nt_hub_month($_GET['month'] ?? null,$today);
$first = $month.'-01';
$last = date('Y-m-t',strtotime($first));
$workDate = substr($today,0,7) === $month ? $today : $first;
$previousMonth = date('Y-m',strtotime($first.' -1 month'));
$nextMonth = date('Y-m',strtotime($first.' +1 month'));
$canFood = can_perm('nt.gao');
$canMenu = can_perm('nt.thucdon');
$canPublish = $canFood && $canMenu && can_edit_perm('nt.buaan.tonghop');
$warehouse = nt_hub_url('food_stock',['stock_view'=>'warehouse','month'=>$month]);
$settlement = nt_hub_url('meal_summary',['meal_settings'=>'settlement','month'=>$month,'date'=>$workDate]);
$finance = nt_hub_url('meal_summary',['meal_settings'=>'finance','date'=>$workDate]);
$schema = nt_hub_read('cấu trúc MySQL', static fn()=>ntb_schema_applied(cds_db()));
$required = [
    '20261214_021_noitru_meal_finance'=>'021 · Mức hỗ trợ',
    '20261214_023_noitru_meal_settlements'=>'023 · Quyết toán',
    '20261214_024_noitru_food_ledger'=>'024 · Sổ thực phẩm',
    '20261214_025_noitru_dossier_archives'=>'025 · Hồ sơ ZIP',
];
$missingSchema = $schema === null ? [] : array_diff_key($required,$schema);
$context = nt_hub_read('báo ăn',static fn()=>ntb_xlsx_month_context($month));
$meals = $context === null ? null : nt_hub_meals($context);
$food = $canFood && isset($schema['20261214_024_noitru_food_ledger'])
    ? nt_hub_read('sổ thực phẩm',static fn()=>nt_hub_food(nt_food_rows($first,$last),$meals['locked'] ?? [])) : null;
$weeks = $canMenu ? nt_hub_read('thực đơn',static fn()=>nt_hub_menu_weeks(noitru_menus_all(),$first,$last)) : null;
$rice = $canFood ? nt_hub_read('sổ gạo',static fn()=>nt_hub_rice(noitru_rice_data(),$first,$last)) : null;
$version = isset($schema['20261214_023_noitru_meal_settlements'])
    ? nt_hub_read('quyết toán',static fn()=>nt_settlement_version($month) ?: false) : null;
$supportDate = is_array($version) ? ($version['data']['support_on'] ?? $first) : $first;
$rules = isset($schema['20261214_021_noitru_meal_finance']) ? nt_hub_read('mức hỗ trợ',static fn()=>[
    'Nội trú'=>noitru_finance_rule_on('nt',$supportDate) !== null,
]) : null;
$archive = $canFood && $canMenu && is_array($version) && isset($schema['20261214_025_noitru_dossier_archives'])
    ? nt_hub_read('ZIP đã lưu',static fn()=>nt_hub_has_archive(cds_db(),(int)$version['id'])) : null;
$mealPrimary = nt_hub_read('nguồn báo ăn',static fn()=>cds_meal_primary_enabled());
$kitchenPrimary = $canFood && $canMenu ? nt_hub_read('nguồn kho và thực đơn',static fn(): bool=>is_array(noitru_menus_all()) && is_array(noitru_rice_data())) : null;
$matches = is_array($version) && $context !== null
    ? nt_hub_read('đối chiếu bản chốt',static fn()=>($version['data']['meal_hash'] ?? '') === nt_settlement_meal_hash($context)) : null;
$draftReady = $canPublish && is_array($version) && $archive === false && $matches === true
    && $mealPrimary === true && $kitchenPrimary === true && $schema !== null && !$missingSchema
    && $food !== null && $weeks !== null && $rice !== null;
$export = is_array($version) ? ['month'=>$month,'version'=>(int)$version['id'],'date'=>$workDate] : [];
$monthLabel = date('m/Y',strtotime($first));
$mealLabels = ['sang'=>'Sáng', 'trua'=>'Trưa', 'toi'=>'Tối'];
?>
<link rel="stylesheet" href="<?= e(BASE_URL.'assets/noitru-meal-dossier.css?v=20261223-1') ?>">
<div class="nt-dossier">
<section class="nt-dossier-hero" aria-labelledby="ntDossierTitle">
  <div class="nt-dossier-heading">
    <div>
      <h4 id="ntDossierTitle">Hồ sơ bữa ăn</h4>
      <p>Tháng <?= e($monthLabel) ?> <span aria-hidden="true">·</span> Năm học <?= e(ntb_school_year()) ?></p>
    </div>
    <form method="get" class="nt-dossier-period">
      <input type="hidden" name="tab" value="meal_dossier">
      <label for="ntDossierMonth">Tháng hồ sơ</label>
      <div class="nt-dossier-period-controls">
        <?php if ($previousMonth >= '2000-01'): ?><a class="btn nt-dossier-back" href="<?= e(nt_hub_url('meal_dossier',['month'=>$previousMonth])) ?>" aria-label="Tháng trước"></a><?php endif; ?>
        <input type="month" class="form-control" id="ntDossierMonth" name="month" value="<?= e($month) ?>" min="2000-01" max="2100-12" required>
        <?php if ($nextMonth <= '2100-12'): ?><a class="btn nt-dossier-back" href="<?= e(nt_hub_url('meal_dossier',['month'=>$nextMonth])) ?>" aria-label="Tháng sau"></a><?php endif; ?>
        <button class="btn nt-dossier-primary">Xem tháng</button>
      </div>
    </form>
  </div>
  <div class="nt-dossier-quick">
    <a class="btn nt-dossier-primary" href="#ntHubZip"><i class="bi bi-file-earmark-zip" aria-hidden="true"></i> Bộ hồ sơ ZIP</a>
    <?php if (can_perm('nt.baoan')): ?><a class="btn nt-dossier-secondary" href="<?= e(nt_hub_url('meals',['date'=>$workDate])) ?>"><i class="bi bi-cup-hot" aria-hidden="true"></i> Báo ăn</a><?php endif; ?>
    <?php if ($canFood): ?><a class="btn nt-dossier-secondary" href="<?= e(nt_hub_url('food_stock',['stock_view'=>'purchase','month'=>$month])) ?>"><i class="bi bi-cart3" aria-hidden="true"></i> Nhập mua hàng</a><?php endif; ?>
    <?php if (can_perm('nt.yte')): ?><a class="btn nt-dossier-secondary" href="<?= e(nt_hub_url('food_safety',['date'=>$workDate])) ?>"><i class="bi bi-clipboard2-check" aria-hidden="true"></i> Kiểm thực và lưu mẫu</a><?php endif; ?>
    <details class="nt-dossier-options">
      <summary class="btn nt-dossier-secondary"><i class="bi bi-three-dots" aria-hidden="true"></i> Thiết lập</summary>
      <div>
        <a href="<?= e($finance) ?>">Mức hỗ trợ và cách tính</a>
        <?php if ($canFood && isset($schema['20261214_026_noitru_food_suppliers'])): ?><a href="<?= e(nt_hub_url('food_stock',['stock_view'=>'suppliers','month'=>$month])) ?>">Nhà cung cấp</a><?php endif; ?>
      </div>
    </details>
  </div>
</section>
<?php if ($schema === null || $missingSchema || $mealPrimary !== true || ($canFood && $canMenu && $kitchenPrimary !== true)): ?>
  <div class="alert alert-warning nt-dossier-warning">
    <strong>Cấu hình dữ liệu cho bộ hồ sơ</strong>
    <ul class="mb-0 mt-1">
      <?php if ($schema === null): ?><li>Chưa kiểm tra được cấu trúc MySQL.</li>
      <?php elseif ($missingSchema): ?><li>Chưa tạo bảng: <?= e(implode(', ',$missingSchema)) ?>. Quản trị bấm Tạo bảng ở đầu trang.</li><?php endif; ?>
      <?php if ($mealPrimary !== true): ?><li><?= $mealPrimary === false ? 'Báo ăn chưa bật nguồn ghi chính MySQL.' : 'Chưa xác minh nguồn MySQL của báo ăn.' ?></li><?php endif; ?>
      <?php if ($canFood && $canMenu && $kitchenPrimary !== true): ?><li>Chưa đọc được thực đơn hoặc kho gạo.</li><?php endif; ?>
    </ul>
  </div>
<?php endif; ?>

<?php
$monthPeriod = 'Tháng '.$monthLabel;
$supportUrl = nt_hub_url('rice',['food_view'=>'ledger','month'=>$month,'export'=>'food_support']);
$supportSource = nt_hub_url('food_stock',['stock_view'=>'support','month'=>$month]);
$purchaseUrl = nt_hub_url('rice',['food_view'=>'ledger','month'=>$month,'export'=>'food_purchase']);
$purchaseSource = nt_hub_url('food_stock',['stock_view'=>'purchase','month'=>$month]);
$settlementUrl = $export ? nt_hub_url('meal_summary',['export'=>'settlement']+$export) : null;
$mealSource = nt_hub_url('meal_summary',['date'=>$workDate,'period_month'=>$month]);
$versionInfo = match (true) {
    $version === null => 'Chưa đọc được quyết toán từ MySQL.',
    $version === false => 'Chưa có bản quyết toán đã chốt.',
    default => 'Bản chốt #'.(int)$version['id'].' · '.($version['created_at'] ?? ''),
};
$portionDate = $food['portion_dates'][0] ?? $workDate;
$rows = [];
if ($canFood) {
    $rows[] = ['code'=>'01','title'=>'Tổng hợp các khoản hỗ trợ của các tổ chức, cá nhân','scope'=>$monthPeriod,
        'info'=>$food === null ? 'Chưa đọc được chứng từ hỗ trợ.' : $food['documents']['support_in'].' chứng từ tiếp nhận trong tháng.',
        'source'=>[$supportSource,'Xem chứng từ hỗ trợ'],'download'=>$food === null ? null : [$supportUrl,'Tải Excel 01–02']];
    $rows[] = ['code'=>'02','title'=>'Theo dõi sử dụng các khoản hỗ trợ của các tổ chức, cá nhân','scope'=>$monthPeriod,
        'info'=>$food === null ? 'Chưa đọc được chứng từ hỗ trợ.' : $food['documents']['support_use'].' chứng từ sử dụng trong tháng.',
        'source'=>[$supportSource,'Xem chứng từ hỗ trợ'],'download'=>$food === null ? null : [$supportUrl,'Tải Excel 01–02']];
}
$rows[] = ['code'=>'03','title'=>'Bảng theo dõi học sinh ăn tập trung bữa sáng','scope'=>$monthPeriod.' · Từng lớp và toàn trường',
    'info'=>$meals === null ? 'Chưa đọc được báo ăn.' : number_format($meals['counts']['sang'],0,',','.').' suất sáng đã ghi.',
    'source'=>[$mealSource,'Kiểm tra và chốt bữa'],'form'=>$meals === null ? null : 'month_breakfast'];
$rows[] = ['code'=>'04','title'=>'Bảng theo dõi học sinh ăn tập trung bữa trưa, bữa tối','scope'=>$monthPeriod.' · Từng lớp và toàn trường',
    'info'=>$meals === null ? 'Chưa đọc được báo ăn.' : number_format($meals['counts']['trua'],0,',','.').' suất trưa · '.number_format($meals['counts']['toi'],0,',','.').' suất tối đã ghi.',
    'source'=>[$mealSource,'Kiểm tra và chốt bữa'],'form'=>$meals === null ? null : 'month_lunch_dinner'];
if ($canFood) {
    $rows[] = ['code'=>'05','title'=>'Bảng công khai khẩu phần ăn của học sinh','scope'=>'Theo ngày',
        'info'=>$food === null ? 'Chưa đọc được sổ thực phẩm.' : $food['linked'].' bữa có phiếu xuất đã gắn ngày và bữa.',
        'source'=>[$warehouse,'Xem kho thực phẩm'],'form'=>$food === null ? null : 'food_portion'];
}
if ($canMenu) {
    $rows[] = ['code'=>'06','title'=>'Bảng công khai thực đơn trong tuần','scope'=>'Theo tuần',
        'info'=>$weeks === null ? 'Chưa đọc được thực đơn.' : (!$weeks ? 'Chưa có thực đơn tuần trong kỳ.' : count($weeks).' tuần có thực đơn trong kỳ.'),
        'source'=>[nt_hub_url('menu',['menu_view'=>'week','week'=>$workDate]),'Xem thực đơn tuần'],'form'=>$weeks ? 'menu_week' : null];
}
$rows[] = ['code'=>'07','title'=>'Bảng quyết toán kinh phí hỗ trợ tiền ăn học sinh','scope'=>$monthPeriod.' · Chi tiết từng lớp',
    'info'=>$versionInfo,'source'=>[$settlement,'Xem quyết toán tháng'],'download'=>$settlementUrl ? [$settlementUrl,'Tải Excel 07–08'] : null];
$rows[] = ['code'=>'08','title'=>'Bảng quyết toán tiền ăn học sinh','scope'=>$monthPeriod.' · Tổng hợp toàn trường',
    'info'=>$versionInfo,'source'=>[$settlement,'Xem quyết toán tháng'],'download'=>$settlementUrl ? [$settlementUrl,'Tải Excel 07–08'] : null];
if ($canFood) {
    $rows[] = ['code'=>'09','title'=>'Sổ theo dõi xuất gạo hằng ngày nấu ăn cho học sinh','scope'=>$monthPeriod,
        'info'=>$rice === null ? 'Chưa đọc được sổ gạo.' : $rice['in'].' lần nhập · '.$rice['out'].' lần xuất ghi sổ.',
        'source'=>[nt_hub_url('rice',['month'=>$month]),'Xem sổ gạo'],
        'download'=>$rice === null ? null : [nt_hub_url('rice',['month'=>$month,'export'=>'register']),'Tải Excel 09']];
    foreach ([
        ['06-VT','Bảng kê mua hàng','purchase','bảng kê mua',$purchaseSource,'Mở mua hàng'],
        ['PNK','Phiếu nhập kho','receipt','phiếu nhập',$warehouse,'Mở kho thực phẩm'],
        ['PXK','Phiếu xuất kho','issue','phiếu xuất',$warehouse,'Mở kho thực phẩm'],
        ['HKD','Tổng hợp mặt hàng theo từng hộ kinh doanh','purchase','bảng kê dùng để tổng hợp',$purchaseSource,'Mở mua hàng'],
    ] as [$code,$title,$kind,$unit,$url,$link]) {
        $rows[] = ['code'=>$code,'title'=>$title,'scope'=>$monthPeriod,'stock'=>true,
            'info'=>$food === null ? 'Chưa đọc được sổ thực phẩm.' : $food['documents'][$kind].' '.$unit.' trong tháng.',
            'source'=>[$url,$link],'download'=>$food === null ? null : [$purchaseUrl,'Tải file mua hàng và kho']];
    }
}
?>
<section class="nt-dossier-panel" aria-labelledby="ntHubFiles">
  <div class="nt-dossier-panel-head">
    <div class="nt-dossier-panel-title">
      <div><h5 id="ntHubFiles">Danh sách hồ sơ</h5>
        <p>Mẫu 07–08 tải chung.<?php if ($canFood): ?> Mẫu 01–02 và chứng từ kho cũng tải theo bộ.<?php endif; ?></p>
      </div>
      <?php if ($meals !== null): ?>
        <div class="nt-dossier-metrics">
          <span><strong><?= (int)$meals['days'] ?></strong> ngày có báo ăn</span>
          <span><strong><?= count($meals['locked']) ?></strong> bữa đã chốt có suất</span>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($meals !== null && ($meals['open'] || $meals['legacy'])): ?>
      <div class="small text-warning-emphasis pt-2">
        <?php if ($meals['open']): ?><?= $meals['open'] ?> bữa có suất chưa chốt. <?php endif; ?>
        <?php if ($meals['legacy']): ?><?= $meals['legacy'] ?> bữa chỉ còn tổng suất. Bổ sung danh sách học sinh trước khi quyết toán.<?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($matches === false): ?><p class="small text-warning-emphasis mb-0 mt-2">Báo ăn đã thay đổi so với bản chốt. Đối chiếu và chốt bản mới trước khi tạo ZIP.</p><?php endif; ?>
    <?php if ($rules !== null): ?>
      <div class="nt-dossier-support"><span>Mức hỗ trợ ngày <?= e(date('d/m/Y',strtotime($supportDate))) ?></span>
        <?php foreach ($rules as $label=>$present): ?><span class="nt-dossier-tag <?= $present ? '' : 'nt-dossier-tag-warning' ?>"><?= e($label) ?> · <?= $present ? 'Có mức' : 'Chưa có mức' ?></span><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($food !== null && ($food['unlinked'] || $food['missing'])): ?>
      <details class="nt-dossier-issue small">
        <summary class="text-warning-emphasis">Đối chiếu phiếu xuất</summary>
        <p class="mb-1"><?= $food['unlinked'] ?> phiếu xuất chưa gắn bữa · <?= count($food['missing']) ?> bữa đã chốt có suất chưa có phiếu xuất.</p>
        <?php if ($food['missing'] && can_edit_perm('nt.gao')): ?>
          <ul class="mb-1"><?php foreach (array_slice($food['missing'],0,3) as $key): [$day,$meal] = explode('|',$key); ?>
            <li><a href="<?= e($warehouse.'&'.http_build_query(['issue_date'=>$day,'issue_meal'=>$meal]).'#ntFoodEntry') ?>">Lập phiếu xuất <?= e($mealLabels[$meal] ?? $meal) ?> ngày <?= e(date('d/m',strtotime($day))) ?></a></li>
          <?php endforeach; ?></ul>
        <?php endif; ?>
      </details>
    <?php endif; ?>
  </div>
  <div class="nt-dossier-table-wrap">
    <table class="table nt-dossier-table align-middle mb-0" role="table" aria-labelledby="ntHubFiles">
      <thead role="rowgroup"><tr role="row">
        <th scope="col" role="columnheader" class="ps-3 text-nowrap">Mã biểu</th>
        <th scope="col" role="columnheader">Tên hồ sơ</th>
        <th scope="col" role="columnheader">Kỳ và tình trạng</th>
        <th scope="col" role="columnheader" class="pe-3">Tải hồ sơ</th>
      </tr></thead>
      <tbody role="rowgroup">
        <?php $inStockSection = false; foreach ($rows as $row): ?>
        <?php if (!empty($row['stock']) && !$inStockSection): $inStockSection = true; ?>
          <tr class="nt-dossier-stock-group" role="row"><th colspan="4" scope="colgroup" role="columnheader" class="ps-3">Chứng từ mua hàng và kho</th></tr>
        <?php endif; ?>
        <tr class="nt-dossier-file" role="row">
          <td class="nt-dossier-code" role="cell"><span><?= e($row['code']) ?></span></td>
          <th scope="row" role="rowheader" class="nt-dossier-name">
            <?= e($row['title']) ?>
            <a class="nt-dossier-source" href="<?= e($row['source'][0]) ?>"><?= e($row['source'][1]) ?> <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
          </th>
          <td class="nt-dossier-info" role="cell">
            <div><?= e($row['scope']) ?></div>
            <div class="small text-muted"><?= e($row['info']) ?></div>
          </td>
          <td class="nt-dossier-download" role="cell">
            <?php if (!empty($row['download'])): ?>
              <a class="btn btn-sm nt-dossier-export" aria-label="<?= e($row['download'][1].' — '.$row['title']) ?>" href="<?= e($row['download'][0]) ?>"><i class="bi bi-download" aria-hidden="true"></i> <?= e($row['download'][1]) ?></a>
            <?php elseif (!empty($row['form'])): $form = $row['form']; $control = 'ntHubDownload'.$row['code']; ?>
              <form method="get" class="nt-dossier-export-form">
                <?php if ($form === 'food_portion'): ?>
                  <input type="hidden" name="tab" value="rice"><input type="hidden" name="food_view" value="ledger"><input type="hidden" name="month" value="<?= e($month) ?>">
                  <label class="visually-hidden" for="<?= e($control) ?>">Ngày công khai khẩu phần</label>
                  <input class="form-control form-control-sm" type="date" id="<?= e($control) ?>" name="date" value="<?= e($portionDate) ?>" min="<?= e($first) ?>" max="<?= e($last) ?>" required>
                <?php elseif ($form === 'menu_week'): ?>
                  <input type="hidden" name="tab" value="menu"><input type="hidden" name="menu_view" value="week">
                  <label class="visually-hidden" for="<?= e($control) ?>">Tuần thực đơn</label>
                  <select class="form-select form-select-sm" id="<?= e($control) ?>" name="week">
                    <?php foreach ($weeks as $week): ?><option value="<?= e($week) ?>"><?= e(date('d/m/Y',strtotime($week))) ?></option><?php endforeach; ?>
                  </select>
                <?php else: ?>
                  <input type="hidden" name="tab" value="meal_summary"><input type="hidden" name="month" value="<?= e($month) ?>">
                <?php endif; ?>
                <button class="btn btn-sm nt-dossier-export text-nowrap" name="export" value="<?= e($form === 'menu_week' ? 'xlsx' : $form) ?>"><i class="bi bi-download" aria-hidden="true"></i> Tải Excel <?= e($row['code']) ?></button>
              </form>
            <?php else: ?>
              <span class="nt-dossier-tag">Chưa thể tải</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="nt-dossier-panel nt-dossier-zip" aria-labelledby="ntHubZip"><div class="nt-dossier-panel-head">
  <h5 id="ntHubZip" tabindex="-1"><i class="bi bi-file-earmark-zip" aria-hidden="true"></i> Xuất bộ hồ sơ tháng</h5>
  <p>Mẫu 01–09, bảng kê mua hàng, phiếu nhập và phiếu xuất kho trong một tệp ZIP theo phiên bản quyết toán.</p>
  <?php if (!$canFood || !$canMenu): ?>
    <p class="small text-muted mb-0">Cần quyền xem Gạo và Thực đơn để xuất hoặc tải bộ hồ sơ.</p>
  <?php elseif ($archive === true): ?>
    <a class="btn nt-dossier-primary" href="<?= e(nt_hub_url('meal_summary',['export'=>'dossier']+$export)) ?>">Tải ZIP bản #<?= (int)$version['id'] ?> đã lưu</a>
  <?php elseif ($draftReady): ?>
    <form method="post" action="<?= e($settlement) ?>">
      <input type="hidden" name="action" value="meal_dossier_publish">
      <input type="hidden" name="token" value="<?= e(nt_settlement_token()) ?>">
      <input type="hidden" name="month" value="<?= e($month) ?>">
      <input type="hidden" name="version" value="<?= (int)$version['id'] ?>">
      <button class="btn nt-dossier-primary">Tạo và tải ZIP bản #<?= (int)$version['id'] ?></button>
    </form>
  <?php else: ?>
    <p class="small text-muted mb-2"><?php
      if (!$canPublish) echo 'Tạo bộ hồ sơ cần quyền sửa Tổng hợp bữa ăn.';
      elseif (!is_array($version)) echo 'Cần có bản quyết toán đã chốt.';
      elseif ($matches === false) echo 'Cần chốt lại quyết toán sau khi thay đổi báo ăn.';
      else echo 'Kiểm tra cấu hình MySQL và các nguồn dữ liệu trên trang trước khi tạo ZIP.';
    ?></p>
    <a class="btn btn-outline-secondary" href="<?= e($settlement) ?>">Xem phiên bản quyết toán</a>
  <?php endif; ?>
  <?php if ($canFood && $canMenu && ($draftReady || $archive === true)): ?>
    <div class="small text-muted mt-2">Mở từng biểu để kiểm tra nghiệp vụ nào trong tháng còn trống trước khi sử dụng hồ sơ.</div>
  <?php endif; ?>
</div></section>
</div>
