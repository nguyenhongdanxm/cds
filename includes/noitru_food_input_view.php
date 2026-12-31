<?php
$entryHeader = ($foodCopy['kind'] ?? null) === $nextKind ? ($foodCopy['details'] ?? []) : [];
$entryRows = $foodCopy['lines'] ?? [[]];
$entryFields = [
    'buyer'=>['Người mua hàng',191,'purchase',$user['name'] ?? ''],
    'department'=>['Bộ phận / phòng ban',191,'stock',''],
    'unit_code'=>['Mã đơn vị SDNS',32,'stock',''],
    'book_no'=>['Quyển số',64,'purchase',''],
    'debit'=>['Tài khoản nợ',32,'purchase',''],
    'credit'=>['Tài khoản có',32,'purchase',''],
    'warehouse'=>['Tên kho',191,'warehouse',''],
    'warehouse_address'=>['Địa điểm kho',255,'warehouse',''],
    'reference'=>['Số, ngày và thông tin chứng từ kèm theo',255,'warehouse',''],
];
$sameKind = ($foodCopy['kind'] ?? null) === $nextKind;
$renderFoodItem = static function ($index, array $line) use ($foodSuppliers,$sameKind): void {
    $detail = $line['details'] ?? [];
    $reference = $sameKind ? ($detail['reference_milli'] ?? null) : ($line['quantity_milli'] ?? null);
    $name = static fn($field)=>'items['.$index.']['.$field.']';
    ?>
    <tr data-food-item>
      <td class="nt-food-select"><input type="checkbox" class="form-check-input" data-food-pick aria-label="Chọn dòng"></td>
      <td><input class="form-control form-control-sm" aria-label="Tên hàng, quy cách" name="<?= e($name('item')) ?>" maxlength="160" value="<?= e($line['item'] ?? '') ?>"></td>
      <td data-food-group="purchase" data-food-extra style="min-width:16rem">
        <?php if ($foodSuppliers): ?><select class="form-select form-select-sm mb-1" aria-label="Nhà cung cấp của dòng" name="<?= e($name('supplier_id')) ?>">
          <option value="">Theo nhà cung cấp chung hoặc tự nhập</option>
          <?php foreach ($foodSuppliers as $supplier): if (!$supplier['active']) continue; ?>
            <option value="<?= (int)$supplier['id'] ?>" <?= (int)($line['supplier_id'] ?? 0) === (int)$supplier['id'] ? 'selected' : '' ?>><?= e($supplier['name']) ?></option>
          <?php endforeach; ?>
        </select><?php endif; ?>
        <input class="form-control form-control-sm" aria-label="Địa chỉ mua hàng" placeholder="Địa chỉ mua hàng" name="<?= e($name('purchase_address')) ?>" maxlength="255" value="<?= e($detail['purchase_address'] ?? '') ?>">
      </td>
      <td data-food-group="warehouse" data-food-extra><input class="form-control form-control-sm" aria-label="Mã hàng" name="<?= e($name('item_code')) ?>" maxlength="64" value="<?= e($detail['item_code'] ?? '') ?>"></td>
      <td><input class="form-control form-control-sm" aria-label="Đơn vị tính" name="<?= e($name('unit')) ?>" maxlength="32" value="<?= e($line['unit'] ?? '') ?>"></td>
      <td data-food-group="warehouse" data-food-extra><input class="form-control form-control-sm" aria-label="Số lượng theo chứng từ hoặc yêu cầu" name="<?= e($name('reference_quantity')) ?>" inputmode="decimal" maxlength="12" value="<?= e($reference === null ? '' : $reference/1000) ?>"></td>
      <td><input class="form-control form-control-sm" aria-label="Số lượng" name="<?= e($name('quantity')) ?>" inputmode="decimal" maxlength="12" value="<?= e(isset($line['quantity_milli']) ? $line['quantity_milli']/1000 : '') ?>"></td>
      <td><input class="form-control form-control-sm" aria-label="Đơn giá" name="<?= e($name('price')) ?>" inputmode="numeric" maxlength="15" value="<?= e($line['unit_price_vnd'] ?? '') ?>"></td>
      <td class="text-end text-nowrap" data-food-total></td>
      <td><button type="button" class="btn btn-sm btn-outline-secondary" data-food-remove>Xóa</button></td>
    </tr>
    <?php
};
?>
<details class="my-3">
  <summary class="small fw-semibold">Thông tin thêm trên chứng từ</summary>
  <div class="row g-2 mt-1">
    <div class="col-md-6"><label for="ntFoodAddress" class="form-label">Địa chỉ</label><input class="form-control" name="contact_address" id="ntFoodAddress" maxlength="255" value="<?= e($foodCopy['contact_address'] ?? '') ?>"></div>
    <div class="col-md-6"><label for="ntFoodPurpose" class="form-label">Mục đích hoặc ghi chú</label><input class="form-control" name="purpose" id="ntFoodPurpose" maxlength="255"></div>
    <?php foreach ($entryFields as $key=>[$label,$limit,$group,$default]): ?>
      <label class="col-md-4" data-food-group="<?= e($group) ?>">
        <span class="form-label"><?= e($label) ?></span>
        <input class="form-control" name="<?= e($key) ?>" maxlength="<?= $limit ?>" value="<?= e($entryHeader[$key] ?? $default) ?>">
      </label>
    <?php endforeach; ?>
  </div>
</details>

<div data-food-group="stock" class="mt-3">
  <div class="nt-food-tools mb-3" id="ntFoodExcel" data-route="<?= e($stockUrl('purchase', $foodMonth)) ?>" data-type="items">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
      <strong>Hàng hóa</strong>
      <a class="btn btn-outline-success btn-sm" href="<?= e($stockUrl('purchase', $foodMonth, ['export'=>'food_input_template','type'=>'items'])) ?>"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Tải mẫu Excel</a>
    </div>
    <p class="small nt-food-help mt-2 mb-2">Điền mẫu rồi chọn tệp, hoặc dán bốn cột từ Excel. Kiểm tra các dòng trong bảng trước khi ghi chứng từ.</p>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <input type="file" class="form-control form-control-sm nt-food-file" data-food-file aria-label="Tệp Excel hàng hóa" accept=".xlsx">
      <button class="btn btn-outline-primary btn-sm" type="button" data-food-read>Đọc tệp Excel</button>
    </div>
    <details class="small mt-2">
      <summary>Dán từ Excel</summary>
      <label for="ntFoodPaste" class="form-label mt-2">Tên hàng, đơn vị, số lượng, đơn giá. Có thể dán cả hàng tiêu đề.</label>
      <textarea class="form-control" id="ntFoodPaste" rows="3" maxlength="50000"></textarea>
      <button class="btn btn-outline-primary btn-sm mt-2" type="button" id="ntFoodPasteApply">Thêm dòng đã dán</button>
    </details>
    <div class="small mt-2" role="status" id="ntFoodPasteStatus" data-food-status></div>
  </div>

  <div class="d-flex gap-2 flex-wrap align-items-center mb-2">
    <button type="button" class="btn btn-outline-primary btn-sm" id="ntFoodAddLine"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm dòng</button>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="ntFoodExtra" aria-pressed="false">Hiện cột in bổ sung</button>
  </div>
  <details class="nt-food-tools mb-2" id="ntFoodBulk">
    <summary class="fw-semibold">Sửa nhanh nhiều dòng <span id="ntFoodPickCount" class="small text-muted"></span></summary>
    <p class="small nt-food-help mt-2 mb-2">Chọn các dòng cần sửa. Nhập một giá trị để áp dụng chung. Để trống ô nào thì giữ giá trị hiện có của ô đó.</p>
    <div class="nt-food-bulk-fields">
      <label class="small">Số lượng mới<input class="form-control form-control-sm" id="ntFoodBulkQty" inputmode="decimal" maxlength="12" placeholder="Ví dụ 12,5"></label>
      <label class="small">Đơn giá mới (đồng)<input class="form-control form-control-sm" id="ntFoodBulkPrice" inputmode="numeric" maxlength="15" placeholder="Ví dụ 18.500"></label>
      <button class="btn btn-outline-primary btn-sm" type="button" id="ntFoodBulkApply">Áp dụng cho dòng đã chọn</button>
    </div>
    <p class="small nt-food-help mt-2 mb-0">Mỗi dòng một giá trị khác nhau? Sao chép một cột từ Excel rồi dán vào ô số lượng hoặc đơn giá đầu tiên cần sửa.</p>
    <div class="small mt-2" role="status" id="ntFoodBulkStatus"></div>
  </details>
  <div class="table-responsive nt-food-table">
    <table class="table table-sm align-middle mb-0" style="min-width:38rem">
      <thead><tr>
        <th class="nt-food-select"><input type="checkbox" class="form-check-input" id="ntFoodPickAll" aria-label="Chọn tất cả dòng có dữ liệu"></th>
        <th style="min-width:11rem">Tên hàng, quy cách</th><th data-food-group="purchase" data-food-extra>Nhà cung cấp / địa chỉ mua</th>
        <th data-food-group="warehouse" data-food-extra>Mã hàng</th><th>ĐVT</th><th data-food-group="warehouse" data-food-extra id="ntFoodReferenceLabel">Theo chứng từ</th>
        <th id="ntFoodQuantityLabel">Số lượng</th><th>Đơn giá</th><th class="text-end">Thành tiền</th><th><span class="visually-hidden">Thao tác</span></th>
      </tr></thead>
      <tbody id="ntFoodItems"><?php foreach ($entryRows as $index=>$line) $renderFoodItem($index,$line); ?></tbody>
    </table>
  </div>
  <p class="mb-1 mt-2 text-end">Tổng cộng <output class="fw-semibold" id="ntFoodGrandTotal">0 đ</output></p>
</div>
<template id="ntFoodItemTemplate"><?php $renderFoodItem('__INDEX__',[]); ?></template>
<div data-food-group="support" class="mt-3">
  <label class="form-label" for="ntFoodLines">Dòng chứng từ hỗ trợ</label>
  <textarea required class="form-control font-monospace" name="lines" id="ntFoodLines" rows="6" maxlength="50000"><?= e(implode("\n",$foodRows)) ?></textarea>
  <div class="form-text">Dán 4 cột tên mặt hàng, đơn vị, số lượng và đơn giá. Với hỗ trợ bằng tiền, dùng đơn vị “đồng” và nhập số tiền vào cột số lượng.</div>
</div>
