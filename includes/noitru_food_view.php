<?php
require_once __DIR__ . '/noitru_food_ledger.php';
require_once __DIR__ . '/noitru_meal_settlement.php';
$foodMonth = date('Y-m');
$foodInStock = $tab === 'food_stock';
$foodSections = [
    'purchase'=>['purchase'],
    'warehouse'=>['receipt','issue'],
    'support'=>['support_in','support_use'],
    'suppliers'=>[],
];
$foodKinds = nt_food_document_kinds();
$visibleKinds = $foodInStock ? array_intersect_key($foodKinds, array_flip($foodSections[$stockView])) : $foodKinds;
$foodAvailable = true;
$foodInputReady = false;
$foodMissingTables = false;
$foodDocs = [];
$sourceDocs = [];
$foodCopy = null;
$foodSuppliers = [];
$foodSupplierScope = allowed_classes() === null;
$foodSupplierAvailable = $foodSupplierScope;
$foodSupplierFilter = null;
if ($foodSupplierScope) {
    try {
        $foodSuppliers = nt_food_suppliers();
        if (isset($visibleKinds['purchase'])) {
            $foodSupplierFilter = filter_var($_GET['supplier_id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: null;
        }
    } catch (PDOException $error) {
        if ($error->getCode() !== '42S02') error_log('Danh mục nhà cung cấp: ' . $error->getMessage());
        $foodSupplierAvailable = false;
    }
}
$foodSource = filter_var($_GET['copy_doc'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: null;
try {
    $foodMonth = nt_settlement_month($foodInStock ? $stockMonth : ($_GET['month'] ?? $foodMonth));
    $stockRows = $visibleKinds ? nt_food_rows($foodMonth.'-01',date('Y-m-t',strtotime($foodMonth.'-01')), $foodSupplierFilter) : [];
    foreach ($stockRows as $line) {
        if (in_array($line['kind'],['purchase','receipt','support_in'],true)) $sourceDocs[(int)$line['id']] ??= $line;
        if (!isset($visibleKinds[$line['kind']])) continue;
        $id = (int)$line['id'];
        $foodDocs[$id] ??= $line + ['total'=>0];
        $foodDocs[$id]['total'] += $line['total_vnd'];
    }
    if ($foodSource !== null) $foodCopy = nt_food_document($foodSource);
    if ($visibleKinds) $foodInputReady = nt_food_input_ready(cds_db());
} catch (Throwable $error) {
    error_log('Sổ thực phẩm: ' . $error->getMessage());
    $foodAvailable = false;
    $foodMissingTables = $error instanceof PDOException && (string)$error->getCode() === '42S02';
}
$foodExportRoute = BASE_URL . 'noitru_bep.php?tab=rice&food_view=ledger&month='.urlencode($foodMonth);
$foodRoute = $foodInStock ? $stockUrl($stockView, $foodMonth) : $foodExportRoute;
$transitions = ['purchase'=>'receipt','receipt'=>'issue','support_in'=>'support_use'];
$nextKind = $transitions[$foodCopy['kind'] ?? ''] ?? ($foodCopy['kind'] ?? '');
if (!isset($visibleKinds[$nextKind])) {
    $foodCopy = null;
    $nextKind = '';
}
$prefillDay = $_GET['issue_date'] ?? null;
$prefillMeal = $_GET['issue_meal'] ?? null;
$prefillIssue = $foodInStock && $stockView === 'warehouse' && (!$foodCopy || $nextKind === 'issue')
    && is_string($prefillDay) && csdl_class_date($prefillDay) && substr($prefillDay, 0, 7) === $foodMonth
    && in_array($prefillMeal, ['sang','trua','toi'], true);
$nextKind = $prefillIssue ? 'issue' : ($nextKind ?: array_key_first($visibleKinds));
$linkedSource = $foodCopy && $nextKind !== $foodCopy['kind'] ? $foodCopy['id'] : '';
$defaultFoodDate = csdl_class_today();
if (substr($defaultFoodDate, 0, 7) !== $foodMonth) $defaultFoodDate = $foodMonth.'-01';
$supplierHistoryRoute = $foodInStock ? $stockUrl('purchase', $foodMonth) : $foodRoute;
$foodRows = [];
foreach ($foodCopy['lines'] ?? [] as $line) {
    $foodRows[] = implode("\t",[$line['item'],$line['unit'],$line['quantity_milli']/1000,$line['unit_price_vnd']]);
}
?>
<link rel="stylesheet" href="<?= e(BASE_URL.'assets/noitru-food-input.css?v=20261221-1') ?>">
<section class="card card-soft mb-3 nt-food-panel">
  <div class="card-header bg-white fw-bold"><?= e($foodInStock ? $stockTabs[$stockView] : 'Mua hàng, kho thực phẩm và khoản hỗ trợ') ?></div>
  <div class="card-body">
    <?php if ($foodInStock && $stockView === 'suppliers'): ?>
      <?php if ($foodSupplierAvailable): require __DIR__ . '/noitru_food_supplier_view.php'; else: ?>
        <p class="text-muted mb-0">Chưa đọc được danh mục nhà cung cấp. Kiểm tra kết nối và bảng phần 026.</p>
      <?php endif; ?>
    <?php else: ?>
      <?php if (!$foodAvailable || (!$foodInputReady && (isset($visibleKinds['purchase']) || isset($visibleKinds['receipt'])))): ?>
        <div class="alert alert-warning">
          <?= e($foodMissingTables ? 'Chưa có bảng sổ thực phẩm. Cần chạy bảng phần 024.'
              : (!$foodAvailable ? 'Chưa kết nối được sổ thực phẩm. Kiểm tra cấu hình và quyền MySQL của trường.'
              : 'Cần chạy bảng phần 027 để lưu các trường nhập liệu mới.')) ?>
          <a class="alert-link" href="<?= e(BASE_URL.'noitru_bep.php?tab=meal_dossier') ?>">Mở Hồ sơ bữa ăn để tạo bảng</a>
        </div>
      <?php endif; ?>
      <div class="d-flex gap-2 flex-wrap mb-3">
        <form method="get" class="d-flex flex-wrap gap-2 align-items-end nt-food-filters">
          <input type="hidden" name="tab" value="<?= e($tab) ?>">
          <?php if ($foodInStock): ?><input type="hidden" name="stock_view" value="<?= e($stockView) ?>"><?php else: ?><input type="hidden" name="food_view" value="ledger"><?php endif; ?>
          <div><label class="form-label" for="ntFoodMonth">Tháng</label><input class="form-control" type="month" name="month" id="ntFoodMonth" required value="<?= e($foodMonth) ?>"></div>
          <?php if (isset($visibleKinds['purchase']) && $foodSupplierAvailable && $foodSuppliers): ?>
            <div><label class="form-label" for="ntFoodSupplierFilter">Nhà cung cấp</label>
              <select class="form-select" name="supplier_id" id="ntFoodSupplierFilter">
                <option value="">Tất cả chứng từ</option>
                <?php foreach ($foodSuppliers as $supplier): ?><option value="<?= (int)$supplier['id'] ?>" <?= $foodSupplierFilter === (int)$supplier['id'] ? 'selected' : '' ?>><?= e($supplier['name'] . ($supplier['address'] !== '' ? ' · ' . $supplier['address'] : '')) ?></option><?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
          <button class="btn btn-outline-secondary">Xem sổ</button>
        </form>
        <?php if (isset($visibleKinds['purchase']) || isset($visibleKinds['receipt'])): ?>
          <a class="btn btn-outline-success align-self-end" href="<?= e($foodExportRoute.'&export=food_purchase'.($foodSupplierFilter ? '&supplier_id='.$foodSupplierFilter : '')) ?>">Bảng kê và chứng từ kho</a>
        <?php endif; ?>
        <?php if (isset($visibleKinds['support_in'])): ?>
          <a class="btn btn-outline-success align-self-end" href="<?= e($foodExportRoute.'&export=food_support') ?>">Mẫu 01–02</a>
        <?php endif; ?>
        <?php if (isset($visibleKinds['issue'])): ?>
        <form method="get" class="d-flex flex-wrap gap-2 align-items-end nt-food-filters">
          <input type="hidden" name="tab" value="rice"><input type="hidden" name="food_view" value="ledger"><input type="hidden" name="month" value="<?= e($foodMonth) ?>"><input type="hidden" name="export" value="food_portion">
          <div><label class="form-label" for="ntFoodPortionDay">Ngày công khai</label><input class="form-control" id="ntFoodPortionDay" name="date" type="date" value="<?= e($foodMonth.'-01') ?>" required></div>
          <button class="btn btn-outline-success">Mẫu 05</button>
        </form>
        <?php endif; ?>
      </div>
      <?php if (!$foodInStock): ?>
        <?php if ($foodSupplierAvailable): require __DIR__ . '/noitru_food_supplier_view.php'; else: ?>
          <p class="text-muted small">Cần cập nhật cấu trúc MySQL để dùng danh mục nhà cung cấp.</p>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($canEditCurrent): ?>
        <details class="border rounded-3 p-3 mb-3" id="ntFoodEntry" <?= ($foodInStock || $foodCopy || $prefillIssue) ? 'open' : '' ?>>
          <summary class="fw-semibold"><?= $foodCopy ? 'Lập từ chứng từ '.e($foodCopy['document_no']) : e($prefillIssue ? 'Lập phiếu xuất thực phẩm' : ($stockView === 'purchase' && $foodInStock ? 'Lập bảng kê mua hàng' : 'Lập chứng từ')) ?></summary>
          <form method="post" class="mt-3" id="ntFoodForm" data-ledger-ready="<?= (int)$foodAvailable ?>" data-input-ready="<?= (int)$foodInputReady ?>" data-copy-route="<?= e($foodRoute) ?>" action="<?= e($foodRoute) ?>">
            <input type="hidden" name="action" value="food_document_save"><input type="hidden" name="month" value="<?= e($foodMonth) ?>">
            <input type="hidden" name="food_token" value="<?= e(nt_food_token()) ?>">
            <div class="row g-3">
              <div class="col-md-4" <?= count($visibleKinds) === 1 ? 'hidden' : '' ?>><label for="ntFoodKind" class="form-label">Loại chứng từ</label><select class="form-select" name="kind" id="ntFoodKind"><?php foreach ($visibleKinds as $kind=>$label): ?><option value="<?= e($kind) ?>" <?= $kind === $nextKind ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
              <div class="col-md-4"><label for="ntFoodNumber" class="form-label">Số chứng từ</label><input required class="form-control" name="document_no" id="ntFoodNumber" maxlength="64"></div>
              <div class="col-md-4"><label for="ntFoodDate" class="form-label">Ngày chứng từ</label><input required type="date" class="form-control" name="document_date" id="ntFoodDate" value="<?= e($prefillIssue ? $prefillDay : ($foodCopy['document_date'] ?? $defaultFoodDate)) ?>"></div>
              <?php if (isset($visibleKinds['purchase']) && $foodSuppliers): ?>
                <div class="col-12" id="ntFoodSupplierField" data-food-group="purchase">
                  <label for="ntFoodSupplier" class="form-label">Chọn nhà cung cấp khi mua hàng</label>
                  <select name="supplier_id" id="ntFoodSupplier" class="form-select">
                    <option value="">Tự nhập tên và địa chỉ</option>
                    <?php foreach ($foodSuppliers as $supplier): if (!$supplier['active']) continue; ?>
                      <option value="<?= (int)$supplier['id'] ?>"><?= e($supplier['name'] . ($supplier['address'] !== '' ? ' · ' . $supplier['address'] : '')) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              <?php endif; ?>
              <div class="col-md-6"><label for="ntFoodParty" class="form-label" id="ntFoodPartyLabel">Hộ kinh doanh, người giao/nhận hoặc bên hỗ trợ</label><input class="form-control" name="party" id="ntFoodParty" maxlength="191" value="<?= e($foodCopy['party'] ?? '') ?>"></div>
              <div class="col-md-6" data-food-group="linked">
                <label for="ntFoodSource" class="form-label">Chứng từ gốc</label>
                <div class="input-group">
                  <select class="form-select" name="source_id" id="ntFoodSource">
                    <option value="">Chọn chứng từ</option>
                    <?php if ($linkedSource && !isset($sourceDocs[(int)$linkedSource])) $sourceDocs[(int)$linkedSource] = $foodCopy; ?>
                    <?php foreach (array_reverse($sourceDocs,true) as $id=>$document): ?>
                      <option value="<?= (int)$id ?>" data-source-kind="<?= e($document['kind']) ?>" <?= (int)$linkedSource === (int)$id ? 'selected' : '' ?>><?= e($document['document_no'].' · '.date('d/m',strtotime($document['document_date'])).' · '.$document['party']) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="button" class="btn btn-outline-secondary" id="ntFoodLoadSource" disabled>Nạp dòng</button>
                </div>
              </div>
              <div class="col-md-4" data-food-group="issue"><label for="ntFoodMeal" class="form-label">Bữa sử dụng khi xuất kho</label><select class="form-select" name="meal" id="ntFoodMeal"><option value="">Chưa gắn bữa</option><?php foreach (['sang'=>'Sáng','trua'=>'Trưa','toi'=>'Tối'] as $meal=>$label): ?><option value="<?= e($meal) ?>" <?= $prefillIssue && $prefillMeal === $meal ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
            </div>
            <?php require __DIR__ . '/noitru_food_input_view.php'; ?>
            <button type="submit" id="ntFoodSave" class="btn btn-nt mt-3" disabled>Ghi chứng từ</button>
          </form>
        </details>
      <?php endif; ?>
      <?php if ($foodAvailable): ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead><tr><th>ID</th><th>Ngày</th><th>Loại chứng từ</th><th>Số</th><th>Người giao/nhận</th><th>Thành tiền</th><th></th></tr></thead>
          <tbody><?php foreach (array_reverse($foodDocs) as $doc): ?>
            <tr><td><?= (int)$doc['id'] ?></td><td><?= e(date('d/m/Y',strtotime($doc['document_date']))) ?></td><td><?= e($foodKinds[$doc['kind']]) ?></td><td><?= e($doc['document_no']) ?></td><td><?= e($doc['party']) ?></td><td><?= number_format($doc['total'],0,',','.') ?> đ</td>
              <td><?php if ($canEditCurrent):
              $copyView = in_array($doc['kind'], ['purchase','receipt','issue'], true) ? 'warehouse' : 'support';
              $copyRoute = $foodInStock ? $stockUrl($copyView, $foodMonth) : $foodRoute;
              $copyLabel = ['purchase'=>'Lập phiếu nhập','receipt'=>'Lập phiếu xuất','support_in'=>'Ghi sử dụng'][$doc['kind']] ?? 'Dùng lại';
              ?><a href="<?= e($copyRoute.'&copy_doc='.(int)$doc['id'].'#ntFoodEntry') ?>"><?= e($copyLabel) ?></a><?php endif; ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$foodDocs): ?><tr><td colspan="7" class="text-muted">Chưa ghi chứng từ trong tháng này.</td></tr><?php endif; ?></tbody>
        </table>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<?php if ($canEditCurrent && ($visibleKinds || $foodSupplierAvailable)): ?>
<script src="<?= e(BASE_URL.'assets/noitru-food-input.js?v=20261221-1') ?>" defer></script>
<?php endif; ?>
