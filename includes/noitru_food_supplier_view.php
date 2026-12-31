<?php
$editSupplierId = filter_var($_GET['edit_supplier'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$supplierEdit = null;
foreach ($foodSuppliers as $supplier) {
    if ((int)$supplier['id'] === $editSupplierId) $supplierEdit = $supplier;
}
?>
<div id="ntFoodSuppliers">
  <p class="small nt-food-help mb-3">Chọn nhà cung cấp đã lưu khi lập bảng kê mua hàng để dùng lại tên và địa chỉ.</p>
  <?php if ($canEditCurrent): ?>
    <details class="nt-food-tools mb-2" <?= $supplierEdit ? 'open' : '' ?>>
      <summary class="fw-semibold"><?= $supplierEdit ? 'Sửa nhà cung cấp' : 'Thêm một nhà cung cấp' ?></summary>
    <form method="post" class="mt-3" action="<?= e($foodRoute) ?>">
      <input type="hidden" name="action" value="food_supplier_save">
      <input type="hidden" name="supplier_id" value="<?= e($supplierEdit['id'] ?? '') ?>">
      <input type="hidden" name="month" value="<?= e($foodMonth) ?>">
      <input type="hidden" name="food_token" value="<?= e(nt_food_token()) ?>">
      <div class="row g-2">
        <div class="col-md-6"><label for="ntSupplierName" class="form-label">Tên nhà cung cấp</label>
          <input required class="form-control" id="ntSupplierName" name="name" maxlength="191" value="<?= e($supplierEdit['name'] ?? '') ?>"></div>
        <div class="col-md-6"><label for="ntSupplierAddress" class="form-label">Địa chỉ</label>
          <input class="form-control" id="ntSupplierAddress" name="address" maxlength="255" value="<?= e($supplierEdit['address'] ?? '') ?>"></div>
        <div class="col-md-4"><label for="ntSupplierPhone" class="form-label">Điện thoại</label>
          <input class="form-control" id="ntSupplierPhone" name="phone" type="tel" maxlength="50" value="<?= e($supplierEdit['phone'] ?? '') ?>"></div>
        <div class="col-md-4"><label for="ntSupplierTax" class="form-label">Mã số thuế</label>
          <input class="form-control" id="ntSupplierTax" name="tax_code" maxlength="32" value="<?= e($supplierEdit['tax_code'] ?? '') ?>"></div>
        <div class="col-md-4 d-flex align-items-end pb-2">
          <label><input class="form-check-input me-1" type="checkbox" name="active" value="1" <?= !$supplierEdit || $supplierEdit['active'] ? 'checked' : '' ?>> Đang sử dụng</label>
        </div>
      </div>
      <button class="btn btn-nt mt-3"><?= $supplierEdit ? 'Lưu thay đổi' : 'Thêm nhà cung cấp' ?></button>
      <?php if ($supplierEdit): ?><a class="btn btn-outline-secondary mt-3" href="<?= e($foodRoute) ?>">Hủy</a><?php endif; ?>
    </form>
    </details>
    <details class="nt-food-tools mb-3" id="ntSupplierExcel" data-route="<?= e($stockUrl('suppliers', $foodMonth)) ?>" data-type="suppliers">
      <summary class="fw-semibold">Thêm nhiều nhà cung cấp từ Excel</summary>
      <p class="small nt-food-help mt-2 mb-2">Tải mẫu, điền thông tin rồi mở tệp để kiểm tra. Nhà cung cấp mới được đánh dấu đang sử dụng. Trùng tên và địa chỉ sẽ được báo khi lưu.</p>
      <div class="d-flex flex-wrap align-items-center gap-2">
        <a class="btn btn-outline-success btn-sm" href="<?= e($stockUrl('suppliers', $foodMonth, ['export'=>'food_input_template','type'=>'suppliers'])) ?>"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Tải mẫu Excel</a>
        <input type="file" class="form-control form-control-sm nt-food-file" data-food-file aria-label="Tệp Excel nhà cung cấp" accept=".xlsx">
        <button class="btn btn-outline-primary btn-sm" type="button" data-food-read>Đọc tệp Excel</button>
      </div>
      <div class="small mt-2" role="status" data-food-status></div>
      <form class="mt-3" data-food-suppliers-preview hidden>
        <input type="hidden" name="food_token" value="<?= e(nt_food_token()) ?>">
        <div class="table-responsive nt-food-table">
          <table class="table table-sm align-middle mb-0" style="min-width:38rem">
            <thead><tr><th>Tên</th><th>Địa chỉ</th><th>Điện thoại</th><th>Mã số thuế</th><th><span class="visually-hidden">Thao tác</span></th></tr></thead>
            <tbody></tbody>
          </table>
        </div>
        <button class="btn btn-nt btn-sm mt-2" type="submit">Lưu nhà cung cấp mới</button>
      </form>
    </details>
  <?php endif; ?>
  <div class="table-responsive nt-food-table mt-3"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Tên</th><th>Địa chỉ</th><th>Điện thoại</th><th>Mã số thuế</th><th>Trạng thái</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($foodSuppliers as $supplier): ?>
        <tr><td><?= e($supplier['name']) ?></td><td><?= e($supplier['address']) ?></td><td><?= e($supplier['phone']) ?></td>
          <td><?= e($supplier['tax_code']) ?></td><td><?= $supplier['active'] ? 'Đang sử dụng' : 'Ngừng sử dụng' ?></td>
          <td><a href="<?= e($supplierHistoryRoute.'&supplier_id='.(int)$supplier['id']) ?>">Lịch sử mua</a>
            <?php if ($canEditCurrent): ?> · <a href="<?= e($foodRoute.'&edit_supplier='.(int)$supplier['id']) ?>">Sửa</a><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$foodSuppliers): ?><tr><td colspan="6" class="text-muted">Chưa có nhà cung cấp.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
