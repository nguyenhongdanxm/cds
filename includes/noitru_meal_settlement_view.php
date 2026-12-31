<?php
require_once __DIR__ . '/noitru_meal_settlement.php';
$closingMonth = substr($date, 0, 7);
$closingAvailable = true;
$versions = [];
$latest = null;
$previous = null;
try {
    $closingMonth = nt_settlement_month($_GET['month'] ?? $closingMonth);
    $latest = nt_settlement_version($closingMonth);
    $previous = $latest ?? nt_settlement_version(date('Y-m', strtotime($closingMonth . '-01 -1 month')));
    $stmt = cds_db()->prepare('SELECT s.id,s.created_at,s.created_by,a.settlement_id AS archive_id
        FROM cds_noitru_meal_settlements s LEFT JOIN cds_noitru_dossier_archive a ON a.settlement_id=s.id
        WHERE s.period_month=? ORDER BY s.id DESC LIMIT 20');
    $stmt->execute([$closingMonth]);
    $versions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $error) {
    error_log('Đọc quyết toán: ' . $error->getMessage());
    $closingAvailable = false;
}
$closingRoute = BASE_URL.'noitru_bep.php?'.http_build_query(['tab'=>'meal_summary','meal_settings'=>'settlement','date'=>$date]);
$closingIDs = array_column($previous['data']['rows'] ?? [], 'id');
$closingRoster = [];
if ($closingAvailable) {
    foreach (ntb_xlsx_month_context($closingMonth)['reports'] as $className => $dayReports) {
        foreach ($dayReports as $meals) foreach ($meals as $meal => $report) foreach ($report['eaters'] as $sid => $unused) {
            $closingRoster[$sid] ??= ['class' => $className, 'sang' => 0, 'trua' => 0, 'toi' => 0];
            $closingRoster[$sid]['class'] = $className;
            $closingRoster[$sid][$meal]++;
        }
    }
    foreach (csdl_students_all() as $student) if (isset($closingRoster[$student['id'] ?? ''])) $closingRoster[$student['id']]['name'] = (string)($student['name'] ?? '');
    uasort($closingRoster, static fn($a, $b) => csdl_compare_class_names($a['class'], $b['class']) ?: strnatcasecmp($a['name'] ?? '', $b['name'] ?? ''));
}
$closingPrefilled = !$closingIDs && $closingRoster;
if ($closingPrefilled) $closingIDs = array_keys($closingRoster);
?>
<section class="card card-soft mb-3">
  <div class="card-header bg-white fw-bold">Quyết toán tiền ăn theo tháng</div>
  <div class="card-body">
    <form method="get" class="d-flex align-items-end flex-wrap gap-2 mb-3">
      <input type="hidden" name="tab" value="meal_summary"><input type="hidden" name="meal_settings" value="settlement"><input type="hidden" name="date" value="<?= e($date) ?>">
      <div><label class="form-label" for="ntSettlementMonth">Tháng quyết toán</label><input type="month" class="form-control" id="ntSettlementMonth" name="month" value="<?= e($closingMonth) ?>" required></div>
      <button class="btn btn-outline-secondary">Xem tháng</button>
    </form>
    <?php if (!$closingAvailable): ?>
      <div class="alert alert-warning mb-0">Chưa đọc được quyết toán trong MySQL. Kiểm tra tháng và bản cập nhật cơ sở dữ liệu.</div>
    <?php else: ?>
      <?php if ($latest): ?>
        <div class="table-responsive mb-3">
          <table class="table table-sm align-middle">
            <caption class="caption-top">Bản chốt mới nhất</caption>
            <thead><tr><th>Lớp</th><th>Học sinh</th><th>Hỗ trợ</th><th>Tiền ăn</th><th>Còn lại</th></tr></thead>
            <tbody><?php foreach ($latest['data']['totals'] as $class=>$values): ?>
              <tr><td><?= e($class) ?></td><td><?= $values['students'] ?></td><td><?= number_format($values['support'],0,',','.') ?></td><td><?= number_format($values['cost'],0,',','.') ?></td><td><?= number_format($values['balance'],0,',','.') ?></td></tr>
            <?php endforeach; ?></tbody>
          </table>
        </div>
        <ul class="list-group mb-3" aria-label="Phiên bản đã chốt">
          <?php foreach ($versions as $version): ?>
            <li class="list-group-item d-flex align-items-center justify-content-between flex-wrap gap-2"><span>Bản <?= (int)$version['id'] ?> · <?= e($version['created_at']) ?> · <?= e($version['created_by']) ?></span>
              <div class="d-flex flex-wrap gap-2">
              <a class="btn btn-sm btn-outline-success" href="<?= e($closingRoute.'&'.http_build_query(['export'=>'settlement','month'=>$closingMonth,'version'=>$version['id']])) ?>">Tải Mẫu 07–08</a>
              <?php if (can_perm('nt.gao') && can_perm('nt.thucdon')): ?>
                <?php if ($version['archive_id']): ?>
                  <a class="btn btn-sm btn-success" href="<?= e($closingRoute.'&'.http_build_query(['export'=>'dossier','month'=>$closingMonth,'version'=>$version['id']])) ?>">Tải bộ hồ sơ đã lưu</a>
                <?php elseif ((int)$version['id'] === (int)$latest['id']): ?>
                  <form method="post" action="<?= e($closingRoute) ?>">
                    <input type="hidden" name="action" value="meal_dossier_publish"><input type="hidden" name="token" value="<?= e(nt_settlement_token()) ?>">
                    <input type="hidden" name="month" value="<?= e($closingMonth) ?>"><input type="hidden" name="version" value="<?= (int)$version['id'] ?>">
                    <button class="btn btn-sm btn-success">Xuất bộ hồ sơ</button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <details <?= $latest ? '' : 'open' ?>>
        <summary class="fw-semibold"><?= $latest ? 'Chốt phiên bản mới' : 'Chốt quyết toán' ?></summary>
        <form class="mt-3" method="post" action="<?= e($closingRoute.'&month='.urlencode($closingMonth)) ?>">
          <input type="hidden" name="action" value="meal_settlement_close"><input type="hidden" name="month" value="<?= e($closingMonth) ?>">
          <input type="hidden" name="token" value="<?= e(nt_settlement_token()) ?>"><input type="hidden" name="date" value="<?= e($date) ?>">
          <label for="ntSettlementSupport" class="form-label">Ngày xác định mức hỗ trợ tháng</label>
          <input class="form-control mb-3" id="ntSettlementSupport" name="support_on" type="date" value="<?= e($latest['data']['support_on'] ?? $closingMonth.'-01') ?>" max="<?= e(date('Y-m-t',strtotime($closingMonth.'-01'))) ?>" required>
          <label for="ntSettlementEligible" class="form-label">Danh sách mã học sinh hưởng hỗ trợ</label>
          <textarea class="form-control font-monospace" id="ntSettlementEligible" name="eligible" rows="9" maxlength="250000" required><?= e(implode("\n",$closingIDs)) ?></textarea>
          <div class="form-text">Mỗi dòng một mã học sinh trong CSDL. Có thể dán ba cột từ Excel theo thứ tự mã học sinh, mức hỗ trợ riêng, tiền thực chi. Để trống hai cột tiền để áp dụng mức và cách tính đang có hiệu lực.</div>
          <?php if ($closingPrefilled): ?><div class="form-text">Đã điền sẵn học sinh có suất ăn trong tháng. Hãy bỏ người không hưởng và thêm người còn thiếu.</div><?php endif; ?>
          <?php if ($closingRoster): ?><details class="border rounded-3 p-2 mt-2"><summary>Đối chiếu mã và họ tên (<?= count($closingRoster) ?> học sinh có suất)</summary><div class="table-responsive" style="max-height:360px"><table class="table table-sm mb-0"><thead><tr><th>Mã</th><th>Họ và tên</th><th>Lớp</th><th>Sáng</th><th>Trưa</th><th>Tối</th></tr></thead><tbody><?php foreach ($closingRoster as $sid => $row): ?><tr><td class="font-monospace small"><?= e($sid) ?></td><td><?= e($row['name'] ?? '') ?></td><td><?= e($row['class']) ?></td><td><?= $row['sang'] ?></td><td><?= $row['trua'] ?></td><td><?= $row['toi'] ?></td></tr><?php endforeach; ?></tbody></table></div></details><?php endif; ?>
          <?php if ($previous): ?><div class="form-text">Đã điền lại danh sách mã từ bản chốt tháng <?= e($previous['data']['month']) ?>. Hãy kiểm tra học sinh thêm, chuyển hoặc thôi hưởng.</div><?php endif; ?>
          <label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required><span class="form-check-label">Tôi đã đối chiếu danh sách hưởng hỗ trợ, số bữa đã chốt và tiền thực chi.</span></label>
          <button class="btn btn-nt mt-3">Chốt phiên bản quyết toán</button>
        </form>
      </details>
    <?php endif; ?>
  </div>
</section>
