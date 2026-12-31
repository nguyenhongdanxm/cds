<?php
require_once __DIR__ . '/noitru_meal_finance.php';
$financeGroup = 'nt';
$financeDate = csdl_class_today();
$financeRule = null;
$financeHistory = [];
$financeAvailable = true;
try {
    $financeRule = noitru_finance_rule_on($financeGroup, $financeDate);
    $financeHistory = noitru_finance_rule_history();
} catch (Throwable $error) {
    error_log('Cài đặt tiền ăn: ' . $error->getMessage());
    $financeAvailable = false;
}
$financeModes = noitru_finance_calculation_modes();
$financeRoute = BASE_URL . 'noitru_bep.php?' . http_build_query(['tab'=>'meal_summary','date'=>$date,'meal_settings'=>'finance']);
?>
<section class="card card-soft mb-3">
  <div class="card-header bg-white fw-bold">Mức hỗ trợ và cách tính tiền ăn</div>
  <div class="card-body">
    <?php if (!$financeAvailable): ?>
      <div class="alert alert-warning mb-0">Chưa đọc được cài đặt tiền ăn trong MySQL. Quản trị viên cần kiểm tra kết nối và chạy bản cập nhật cơ sở dữ liệu.</div>
    <?php else: ?>
      <form method="post" action="<?= e($financeRoute . '&finance_group=' . $financeGroup) ?>">
        <input type="hidden" name="action" value="meal_finance_rule_save">
        <input type="hidden" name="finance_token" value="<?= e(noitru_finance_rule_token()) ?>">
        <input type="hidden" name="roster_group" value="<?= e($financeGroup) ?>">
        <input type="hidden" name="return_date" value="<?= e($date) ?>">
        <div class="row g-3">
          <div class="col-12 col-md-4"><label for="ntFinanceStart" class="form-label">Ngày bắt đầu áp dụng</label><input required type="date" class="form-control" id="ntFinanceStart" name="effective_on" value="<?= e($financeDate) ?>"></div>
          <div class="col-12 col-md-8"><label for="ntFinanceBasis" class="form-label">Căn cứ áp dụng</label><input required maxlength="180" class="form-control" id="ntFinanceBasis" name="legal_reference" value="<?= e($financeRule['legal_reference'] ?? '') ?>"></div>
          <div class="col-12 col-md-4"><label for="ntFinanceMode" class="form-label">Cách tính tiền ăn</label><select required class="form-select" id="ntFinanceMode" name="calculation_mode">
            <?php foreach ($financeModes as $key=>$label): ?><option value="<?= e($key) ?>" <?= ($financeRule['calculation_mode'] ?? 'per_meal') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select></div>
          <div class="col-12 col-md-4"><label for="ntFinanceSupport" class="form-label">Mức hỗ trợ mỗi tháng (đồng)</label><input required type="number" min="0" max="999999999" step="1" class="form-control" id="ntFinanceSupport" name="monthly_support_vnd" value="<?= e($financeRule['monthly_support_vnd'] ?? '') ?>"></div>
          <?php foreach (['breakfast_vnd'=>'Bữa sáng','lunch_vnd'=>'Bữa trưa','dinner_vnd'=>'Bữa tối','daily_vnd'=>'Ngày có ăn'] as $key=>$label): ?>
            <div class="col-6 col-md-3" data-finance-mode="<?= $key === 'daily_vnd' ? 'per_day' : 'per_meal' ?>"><label for="ntFinance-<?= e($key) ?>" class="form-label"><?= e($label) ?> (đồng)</label><input type="number" min="0" max="999999999" step="1" class="form-control" id="ntFinance-<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($financeRule[$key] ?? '') ?>"></div>
          <?php endforeach; ?>
        </div>
        <button type="submit" class="btn btn-nt mt-3">Lưu mức theo ngày hiệu lực</button>
      </form>
      <script>
        (() => {
          const mode = document.getElementById('ntFinanceMode');
          const update = () => {
            mode.form.querySelectorAll('[data-finance-mode]').forEach((field) => {
              const active = field.dataset.financeMode === mode.value;
              field.hidden = !active;
              const input = field.querySelector('input');
              input.disabled = !active;
              input.required = active;
            });
          };
          mode.addEventListener('change', update);
          update();
        })();
      </script>
      <div class="table-responsive mt-3">
        <table class="table table-sm align-middle mb-0">
          <caption class="caption-top">Lịch sử mức tiền ăn</caption>
          <thead><tr><th>Phiên bản</th><th>Hiệu lực từ</th><th>Nhóm</th><th>Căn cứ</th><th>Hỗ trợ/tháng</th><th>Cách tính</th><th>Người lưu</th></tr></thead>
          <tbody>
            <?php foreach ($financeHistory as $rule): ?>
              <tr><td><?= (int)$rule['id'] ?></td><td><?= e(date('d/m/Y', strtotime($rule['effective_on']))) ?></td><td><?= $rule['roster_group'] === 'nt' ? 'NT' : 'BT' ?></td><td><?= e($rule['legal_reference']) ?></td><td><?= number_format((int)$rule['monthly_support_vnd'], 0, ',', '.') ?> đ</td>
                <td><?= e($financeModes[$rule['calculation_mode']] ?? '') ?>
                  <?php if ($rule['calculation_mode'] === 'per_meal'): ?><small class="d-block">Sáng <?= number_format((int)$rule['breakfast_vnd'], 0, ',', '.') ?> đ · Trưa <?= number_format((int)$rule['lunch_vnd'], 0, ',', '.') ?> đ · Tối <?= number_format((int)$rule['dinner_vnd'], 0, ',', '.') ?> đ</small>
                  <?php elseif ($rule['calculation_mode'] === 'per_day'): ?><small class="d-block"><?= number_format((int)$rule['daily_vnd'], 0, ',', '.') ?> đ/ngày</small><?php endif; ?>
                </td><td><?= e($rule['created_by']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$financeHistory): ?><tr><td colspan="7" class="text-muted">Chưa có mức tiền ăn.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>
