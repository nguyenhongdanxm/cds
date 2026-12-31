<?php
$date = $_GET['date'] ?? csdl_class_today();
if (!is_string($date) || !csdl_class_date($date)) $date = csdl_class_today();
$sections = nt_safety_sections();
$step = $_GET['step'] ?? 'fresh';
if (!is_string($step) || !isset($sections[$step])) $step = 'fresh';
[$title,$fields] = $sections[$step];
$meals = nt_safety_meals();
$record = $source = null;
try {
    $record = nt_safety_record($date);
} catch (Throwable $error) {
    error_log('Đọc kiểm thực: '.$error->getMessage());
}
if ($record && !$record['closed_at']) {
    try {
        $source = nt_safety_day($date);
    } catch (Throwable $error) {
        error_log('Đọc nguồn kiểm thực: '.$error->getMessage());
    }
}
$retry = $_SESSION['nt_safety_retry'] ?? [];
unset($_SESSION['nt_safety_retry']);
$posted = ($retry['date'] ?? '')===$date && ($retry['step'] ?? '')===$step
    && ($retry['post']['revision'] ?? null)===(string)($record['revision'] ?? 0) ? $retry['post'] : [];
$entry = $record['data'][$step] ?? [];
$meta = static fn($key,$default='') => is_string($posted[$key] ?? null) ? $posted[$key] : ($entry[$key] ?? $default);
$rows = $posted['row'] ?? nt_safety_rows_for($record['data'] ?? [],$source ?? ['rows'=>array_fill_keys(array_keys($sections),[])],$step);
$edit = $record && !$record['closed_at'] && $canEditCurrent;
$renderRow = static function ($index, array $row, bool $editable) use ($fields,$meals): void {
    ?>
    <tr data-safety-row>
      <td class="text-nowrap">
        <span data-safety-number><?= is_int($index) ? $index+1 : '' ?></span>
        <?php if ($editable): ?><input type="hidden" name="row[<?= e($index) ?>][ref]" value="<?= e(is_string($row['ref'] ?? null) ? $row['ref'] : '') ?>"><?php endif; ?>
      </td>
      <?php foreach ($fields as $key=>$label):
        $name = 'row['.$index.']['.$key.']';
        $value = is_string($row[$key] ?? null) ? $row[$key] : '';
        $options = match($key) {
            'meal'=>$meals, 'result','test'=>['pass'=>'Đạt','fail'=>'Không đạt'], default=>[],
        };
        $type = in_array($key,['received','prep','cooked','portioned','eaten','taken','disposed'],true) ? 'datetime-local' : 'text';
        ?>
        <td>
        <?php if (!$editable): ?><?= e($options[$value] ?? ($type==='datetime-local' ? str_replace('T',' ',$value) : $value)) ?>
        <?php elseif ($options): ?>
          <select class="form-select form-select-sm" aria-label="<?= e($label) ?>" name="<?= e($name) ?>">
            <option value="">—</option>
            <?php foreach ($options as $option=>$optionLabel): ?><option value="<?= e($option) ?>" <?= $value===$option ? 'selected' : '' ?>><?= e($optionLabel) ?></option><?php endforeach; ?>
          </select>
        <?php else: ?>
          <input class="form-control form-control-sm" type="<?= $type ?>" <?= $key==='servings' ? 'inputmode="numeric"' : '' ?>
            aria-label="<?= e($label) ?>" name="<?= e($name) ?>" maxlength="500" value="<?= e($value) ?>">
        <?php endif; ?>
        </td>
      <?php endforeach; ?>
      <?php if ($editable): ?><td><button type="button" class="btn btn-sm btn-outline-secondary" data-safety-remove aria-label="Bỏ dòng">Bỏ</button></td><?php endif; ?>
    </tr>
    <?php
};
?>
<style>
.nt-safety{min-width:0}
.nt-safety-tabs{display:flex;gap:.4rem;flex-wrap:wrap}
.nt-safety-table{position:relative;max-height:58vh;border:1px solid #dee7ef;border-radius:.7rem}
.nt-safety-table th{position:sticky;top:0;z-index:1;white-space:normal;min-width:9rem}
.nt-safety-table td{max-width:23rem;overflow-wrap:anywhere}
.nt-safety-table th:first-child,.nt-safety-table th:last-child{min-width:3.2rem}
.nt-safety-table :is(input,select){min-width:8.5rem}
.nt-safety-table input[type="datetime-local"]{min-width:12rem}
</style>
<section class="nt-safety">
  <header class="nt-page-head mb-3 align-items-start flex-wrap gap-2">
    <div><h4 class="mb-1">Kiểm thực và lưu mẫu</h4><div class="subtitle">Hồ sơ an toàn thực phẩm theo ngày</div></div>
    <form method="get" class="d-flex align-items-end gap-2">
      <input type="hidden" name="tab" value="food_safety">
      <input type="hidden" name="step" value="<?= e($step) ?>">
      <label class="small">Ngày hồ sơ<input class="form-control" type="date" name="date" value="<?= e($date) ?>" required></label>
      <button class="btn btn-nt">Xem ngày</button>
    </form>
  </header>
  <?php if (!$record): ?><div class="alert alert-warning">Chưa đọc được kho hồ sơ. Kiểm tra kết nối và bảng Hồ sơ bữa ăn.</div>
  <?php else: ?>
    <?php if ($record['closed_at']): ?><div class="alert alert-success">Đã chốt ngày <?= e(date('d/m/Y H:i',strtotime($record['closed_at']))) ?> · <?= e($record['closed_by']) ?></div>
    <?php elseif (!$source): ?><div class="alert alert-warning">Chưa đọc đủ dữ liệu từ Bữa ăn. Có thể tiếp tục với phần hồ sơ đã lưu.</div><?php endif; ?>
    <?php if ($source): ?>
      <details class="card card-soft mb-3"><summary class="card-body fw-semibold">Nguồn dữ liệu từ Bữa ăn</summary>
        <div class="card-body pt-0 row g-2">
          <?php foreach ($meals as $meal=>$label): $summary = $source['summary'][$meal]; ?>
            <div class="col-md-4"><div class="border rounded-3 p-2 h-100">
              <strong><?= e($label) ?></strong> · <?= $summary['off'] ? 'Bữa nghỉ' : ($summary['servings']==='' ? 'Báo ăn còn thiếu' : e($summary['servings']).' suất đã báo') ?>
              <?php if ($summary['ingredients']!==''): ?><div class="small text-muted"><?= e($summary['ingredients']) ?></div><?php endif; ?>
            </div></div>
          <?php endforeach; ?>
          <?php if (can_perm('nt.buaan.tonghop')): ?><div class="col-12"><a href="<?= e(BASE_URL.'noitru.php?'.http_build_query(['tab'=>'meal_summary','date'=>$date])) ?>">Xem tổng hợp bữa ăn</a></div><?php endif; ?>
        </div>
      </details>
    <?php endif; ?>
    <nav class="nt-safety-tabs mb-3" aria-label="Các phần hồ sơ kiểm thực">
      <?php foreach ($sections as $key=>[$label]): ?>
        <a class="btn btn-sm <?= $step===$key ? 'btn-nt' : 'btn-outline-secondary' ?>" href="<?= e(nt_safety_url($date,['step'=>$key])) ?>"
          <?= $step===$key ? 'aria-current="page"' : '' ?>><?= e($label) ?><?= isset($record['data'][$key]) ? ' ✓' : '' ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="card card-soft"><div class="card-body">
      <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
        <h5 class="mb-0"><?= e($title) ?></h5>
        <?php if ($record['data']): ?><a class="btn btn-outline-success btn-sm" href="<?= e(nt_safety_url($date,['export'=>'xlsx'])) ?>">Tải <?= $record['closed_at'] ? '' : 'bản nháp ' ?>Excel</a><?php endif; ?>
      </div>
      <?php if ($edit): ?>
      <form method="post" id="ntSafetyForm">
        <input type="hidden" name="action" value="save"><input type="hidden" name="food_token" value="<?= e(nt_food_token()) ?>">
        <input type="hidden" name="revision" value="<?= (int)$record['revision'] ?>">
        <div class="row g-2 mb-3">
          <label class="col-md-6 small">Người kiểm tra<input class="form-control" name="inspector" maxlength="191" value="<?= e($meta('inspector',$user['name'] ?? '')) ?>"></label>
          <label class="col-md-6 small">Đại diện nhà bếp / giám sát<input class="form-control" name="representative" maxlength="191" value="<?= e($meta('representative')) ?>"></label>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
          <button class="btn btn-sm btn-outline-primary" type="button" id="ntSafetyAdd">Thêm dòng</button>
          <?php if ($source && in_array($step,['fresh','dry'],true)): ?>
            <?php $assigned = array_merge(array_column($record['data']['fresh']['rows'] ?? [],'ref'),array_column($record['data']['dry']['rows'] ?? [],'ref')); ?>
            <label class="small">Lấy một dòng từ chứng từ<select class="form-select form-select-sm" name="stock_ref">
              <option value="">Chọn dòng để nạp khi lưu</option>
              <?php foreach ($source['received'] as $line): $ref=nt_safety_receipt($line)['ref']; if(in_array($ref,$assigned,true)) continue; ?>
                <option value="<?= e($ref) ?>"><?= e($line['item'].' · '.$line['document_no'].' · '.nt_safety_quantity($line)) ?></option>
              <?php endforeach; ?>
            </select></label>
          <?php elseif ($source): ?>
            <button class="btn btn-sm btn-outline-primary" type="submit" name="pull" value="1">Nạp thêm món <?= $step==='prep' ? 'từ thực đơn' : 'từ Bước 2' ?></button>
          <?php endif; ?>
        </div>
        <p class="small text-muted">Ghi thời gian và kết quả thực tế. Chọn trạng thái cho từng dòng sau khi kiểm tra.</p>
      <?php elseif ($entry): ?>
        <p class="small text-muted"><?= e(implode(' · ',array_filter([$entry['inspector'] ?? '',$entry['representative'] ?? '']))) ?></p>
      <?php endif; ?>
      <div class="table-responsive nt-safety-table">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>TT</th><?php foreach ($fields as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?><?php if ($edit): ?><th scope="col">Bỏ</th><?php endif; ?></tr></thead>
          <tbody id="ntSafetyRows">
            <?php foreach (array_values($rows) as $i=>$row): if (is_array($row)) $renderRow($i,$row,$edit); endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($edit): ?>
        <label class="small mt-3">Lý do không phát sinh (nếu bảng trống)
          <input class="form-control" name="empty" maxlength="191" value="<?= e($meta('empty')) ?>">
        </label>
        <div class="mt-3"><input type="hidden" name="form_end" value="1"><button class="btn btn-nt">Lưu phần này</button></div>
      </form>
      <template id="ntSafetyRowTemplate"><?php $renderRow('__INDEX__',[],true); ?></template>
      <script src="<?= e(BASE_URL.'assets/noitru-food-safety.js?v=20261221-1') ?>" defer></script>
      <?php if ($record['data']): ?>
      <details class="mt-4 border-top pt-3">
        <summary>Chốt hồ sơ ngày</summary>
        <p class="small mt-2">Hệ thống kiểm tra các phần đã lưu và thông tin hủy mẫu trước khi chốt. Bản chốt dùng để in và ký.</p>
        <form method="post">
          <input type="hidden" name="action" value="close"><input type="hidden" name="revision" value="<?= (int)$record['revision'] ?>">
          <input type="hidden" name="food_token" value="<?= e(nt_food_token()) ?>">
          <button class="btn btn-outline-success">Chốt hồ sơ</button>
        </form>
      </details>
      <?php endif; ?>
      <?php elseif (!empty($entry['empty'])): ?><p class="small mt-2 mb-0">Không phát sinh · <?= e($entry['empty']) ?></p><?php endif; ?>
    </div></div>
  <?php endif; ?>
</section>
