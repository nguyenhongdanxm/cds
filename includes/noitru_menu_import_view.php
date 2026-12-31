<?php
require_once __DIR__ . '/noitru_menu_import.php';
$pendingMenuImport = $_SESSION['nt_menu_import_preview'] ?? null;
?>
<details class="card card-soft p-3 mb-3" <?= ($pendingMenuImport['week'] ?? '') === $week ? 'open' : '' ?>>
  <summary class="fw-semibold">Nhập thực đơn Excel / CSV</summary>
  <form method="post" enctype="multipart/form-data" class="mt-3 d-flex gap-2 flex-wrap align-items-end">
    <input type="hidden" name="action" value="menu_import_preview">
    <input type="hidden" name="week_start" value="<?= e($week) ?>">
    <input type="hidden" name="menu_import_token" value="<?= e(nt_menu_import_token()) ?>">
    <div><label for="ntMenuImportFile" class="form-label">Tệp thực đơn</label>
      <input id="ntMenuImportFile" class="form-control" type="file" name="menu_file" accept=".xlsx,.csv" required>
    </div>
    <button class="btn btn-outline-primary">Xem trước</button>
    <a class="btn btn-outline-secondary" href="<?= e(BASE_URL.'noitru_bep.php?' . http_build_query([
        'tab'=>'menu','menu_view'=>'week','week'=>$week,'export'=>'xlsx','import_template'=>'1',
    ])) ?>">Tải mẫu Excel</a>
  </form>
  <p class="form-text">Dùng Mẫu 06 hoặc bảng có các cột Thứ, Sáng, Trưa, Tối, Ghi chú. Các ô trống trong tệp giữ nguyên nội dung hiện có.</p>
  <?php if (($pendingMenuImport['week'] ?? '') === $week): ?>
    <div class="table-responsive"><table class="table table-sm">
      <thead><tr><th>Thứ</th><th>Sáng</th><th>Trưa</th><th>Tối</th><th>Ghi chú</th></tr></thead>
      <tbody><?php foreach ($pendingMenuImport['plan'] as $day=>$items): ?>
        <tr><th><?= e($dayLabels[$day]) ?></th><?php foreach (['sang','trua','toi','note'] as $key): ?>
          <td><?= e($items[$key] ?? '—') ?></td>
        <?php endforeach; ?></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <form method="post">
      <input type="hidden" name="action" value="menu_import_confirm">
      <input type="hidden" name="week_start" value="<?= e($week) ?>">
      <input type="hidden" name="menu_import_token" value="<?= e(nt_menu_import_token()) ?>">
      <input type="hidden" name="menu_preview_id" value="<?= e($pendingMenuImport['id']) ?>">
      <button class="btn btn-nt">Lưu vào tuần <?= e(date('d/m/Y', strtotime($week))) ?></button>
    </form>
  <?php endif; ?>
</details>
