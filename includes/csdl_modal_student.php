<?php
/** Modal HS — $editing, $classes */
$editingDob = '';
if (!empty($editing['dob'])) {
  $parsedDob = csdl_io_parse_date($editing['dob']);
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $parsedDob)) $editingDob = $parsedDob;
}
?>
<div class="modal fade" id="modalStudent" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <form method="post" enctype="multipart/form-data" class="student-record-form <?=!empty($studentReadOnly)?'student-readonly-form':''?>">
        <input type="hidden" name="action" value="student_save"><input type="hidden" name="student_csrf" value="<?=e($_SESSION['teacher_signature_csrf'])?>"><input type="hidden" name="class_version" value="<?=e($editing?csdl_class_version($editing):'')?>">
        <input type="hidden" name="id" id="s_id" value="<?= e($editing['id'] ?? '') ?>">
        <div class="modal-header">
          <h5 class="modal-title" id="modalStudentTitle"><?= !empty($studentReadOnly) ? 'Thông tin học sinh' : ($editing ? 'Sửa học sinh' : 'Thêm học sinh') ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <?php if(!empty($studentReadOnly)):?><div class="alert alert-info py-2"><i class="bi bi-eye"></i> Chế độ chỉ xem — giáo viên chủ nhiệm không thể sửa hồ sơ học sinh.</div><?php endif;?>
          <fieldset <?=!empty($studentReadOnly)?'disabled':''?>><div class="row g-3">
            <div class="col-12">
              <div class="d-flex flex-wrap gap-3 align-items-center p-3 border rounded-3 bg-light">
                <img id="studentPhotoPreview" src="<?=!empty($editing['id'])?e(BASE_URL.'student_photo.php?id='.rawurlencode((string)$editing['id']).'&v='.time()):''?>" alt="Ảnh thẻ học sinh" style="width:105px;height:140px;object-fit:cover;border-radius:10px;border:1px solid #cbd5e1;background:#e9eef4;<?=empty($editing['id'])?'visibility:hidden':''?>">
                <div class="flex-grow-1">
                  <label class="form-label small fw-bold">Ảnh thẻ học sinh</label>
                  <input id="studentPhotoInput" type="file" name="student_photo" class="form-control" accept="image/jpeg,image/png,image/webp">
                  <div class="form-text">Giữ nguyên ảnh gốc JPG, PNG hoặc WebP; tối thiểu 300 × 400 px; tối đa 20 MB. Ảnh được dùng chung trong CSDL, Quản lý nội trú và in thẻ.</div>
                  <?php if(!empty($editing['id'])):?><label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_student_photo" value="1"><span class="form-check-label small">Xóa ảnh hiện tại</span></label><?php endif;?>
                </div>
              </div>
            </div>
            <div class="col-md-4"><label class="form-label small">Họ và tên *</label>
              <input type="text" name="name" class="form-control" required value="<?= e($editing['name'] ?? '') ?>"></div>
            <div class="col-md-2"><label class="form-label small">Mã HS</label>
              <input type="text" name="code" class="form-control" value="<?= e($editing['code'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label small">CCCD</label>
              <input type="text" name="cccd" class="form-control" value="<?= e($editing['cccd'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label small">Số thẻ BHYT</label><input type="text" name="health_insurance_number" class="form-control" value="<?= e($editing['health_insurance_number'] ?? '') ?>" placeholder="Nhập số trên thẻ BHYT"><div class="form-text">Giữ nguyên số 0 ở đầu và ký tự trên thẻ.</div></div>
            <div class="col-md-3"><label class="form-label small">Lớp</label>
              <select name="class_id" class="form-select">
                <option value="">—</option>
                <?php foreach ($classes as $c): if (empty($c['active'])) continue; ?>
                  <option value="<?= e($c['id']) ?>" <?= (($editing['class_id'] ?? '') === $c['id'])?'selected':'' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select></div>
            <div class="col-12 border rounded p-3 bg-light"><strong>Chuyển lớp có ngày hiệu lực</strong><p class="small text-muted mb-2">Để chuyển lớp, chọn lớp đến ở ô Lớp, nhập ngày hiệu lực rồi bấm Lưu. Trước ngày đó thuộc lớp cũ; từ ngày đó thuộc lớp mới. Không xóa học sinh hoặc dữ liệu báo ăn.</p><div class="row g-2"><div class="col-md-4"><label class="form-label small">Ngày hiệu lực đổi lớp</label><input type="date" name="class_effective_date" class="form-control" value="<?=csdl_class_today()?>"></div><div class="col-md-8"><label class="form-label small">Lý do chuyển lớp</label><input name="class_reason" maxlength="500" class="form-control"></div></div>
            <?php if(!empty($editing['class_history'])):?><details class="mt-2"><summary>Lịch sử / lịch chuyển lớp đã đặt</summary><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Hiệu lực</th><th>Từ lớp</th><th>Đến lớp</th><th>Lý do</th></tr></thead><tbody><?php foreach($editing['class_history']as$move):?><tr><td><?=e($move['effective_date'])?></td><td><?=e($move['from_name'])?></td><td><?=e($move['to_name'])?></td><td><?=e($move['reason'])?></td></tr><?php endforeach;?></tbody></table></div></details><?php endif;?></div>
            <?php
              $pendingMoves=array_values(array_filter((array)($editing['class_history']??[]),static fn($move)=>($move['effective_date']??'')>csdl_class_today()));
              $lastMove=!empty($editing['class_history'])?end($editing['class_history']):null;
            ?>
            <?php if($pendingMoves):?>
              <div class="col-12">
                <div class="alert alert-warning py-2 mb-0 small">
                  Có <?=count($pendingMoves)?> lịch chuyển lớp chưa có hiệu lực.
                  <?php if($lastMove&&($lastMove['effective_date']??'')>csdl_class_today()&&!empty($editing['id'])&&empty($studentReadOnly)):?>
                    <button type="submit" form="cancelPendingClassTransfer" class="btn btn-sm btn-outline-danger ms-2" onclick="return confirm('Hủy lịch chuyển lớp cuối cùng? Lịch sử hủy sẽ được ghi lại.');">Hủy lịch cuối cùng (<?=e($lastMove['effective_date'])?>)</button>
                  <?php endif;?>
                </div>
              </div>
            <?php endif;?>
            <?php if(!empty($editing['class_history_cancellations'])):?>
              <div class="col-12"><details><summary>Nhật ký hủy lịch chuyển lớp (<?=count($editing['class_history_cancellations'])?>)</summary><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Ngày đã hẹn</th><th>Lớp đến</th><th>Người hủy</th><th>Thời điểm hủy</th></tr></thead><tbody>
              <?php foreach($editing['class_history_cancellations'] as $cancel):?><tr><td><?=e($cancel['effective_date']??'')?></td><td><?=e($cancel['to_name']??'')?></td><td><?=e($cancel['cancelled_by']??'')?></td><td><?=e($cancel['cancelled_at']??'')?></td></tr><?php endforeach;?>
              </tbody></table></div></details></div>
            <?php endif;?>
            <div class="col-md-2"><label class="form-label small">Giới tính</label>
              <select name="gender" class="form-select">
                <option value="">—</option>
                <option value="Nam" <?= (($editing['gender'] ?? '')==='Nam')?'selected':'' ?>>Nam</option>
                <option value="Nữ" <?= (($editing['gender'] ?? '')==='Nữ')?'selected':'' ?>>Nữ</option>
              </select></div>
            <div class="col-md-3"><label class="form-label small">Ngày sinh</label>
              <input type="date" name="dob" class="form-control" value="<?= e($editingDob) ?>"></div>
            <div class="col-md-3"><label class="form-label small">Ngày nhập trường *</label>
              <input type="date" name="admission_date" class="form-control" value="<?= e($editing ? ($editing['admission_date'] ?? '') : date('Y-m-d')) ?>" <?= $editing?'':'required' ?>><div class="form-text"><?= $editing && empty($editing['admission_date'])?'Học sinh cũ: để trống để giữ nguyên dữ liệu lịch sử.':'Báo ăn và gạo bắt đầu tính từ ngày này.' ?></div></div>
            <div class="col-md-3"><label class="form-label small">Dân tộc</label>
              <input type="text" name="ethnicity" class="form-control" value="<?= e($editing['ethnicity'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label small">SĐT HS</label>
              <input type="text" name="phone" class="form-control" value="<?= e($editing['phone'] ?? '') ?>"></div>
            <div class="col-md-6"><label class="form-label small">Quê quán</label>
              <input type="text" name="hometown" class="form-control" value="<?= e($editing['hometown'] ?? '') ?>"></div>
            <div class="col-md-6"><label class="form-label small">Địa chỉ</label>
              <input type="text" name="address" class="form-control" value="<?= e($editing['address'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label small">Họ tên PH</label>
              <input type="text" name="parent_name" class="form-control" value="<?= e($editing['parent_name'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label small">SĐT PH</label>
              <input type="text" name="parent_phone" class="form-control" value="<?= e($editing['parent_phone'] ?? '') ?>"></div>
            <div class="col-md-2"><label class="form-label small">Phòng KTX</label>
              <input type="text" name="room_ktx" class="form-control" value="<?= e($editing['room_ktx'] ?? '') ?>"></div>
            <div class="col-md-2"><label class="form-label small">Nhóm ăn</label>
              <input type="text" name="meal_group" class="form-control" value="<?= e($editing['meal_group'] ?? '') ?>"></div>
            <div class="col-md-8"><label class="form-label small">Ghi chú</label>
              <input type="text" name="note" class="form-control" value="<?= e($editing['note'] ?? '') ?>"></div>
            <div class="col-md-4">
              <div class="form-check"><input class="form-check-input" type="checkbox" name="boarder" id="brd" <?= !empty($editing['boarder'])?'checked':'' ?>><label class="form-check-label" for="brd">Nội trú</label></div>
              <div class="form-check"><input class="form-check-input" type="checkbox" name="active" id="sact" <?= ($editing === null || !empty($editing['active']))?'checked':'' ?>><label class="form-check-label" for="sact">Đang học</label></div>
            </div>
          </div></fieldset>
        </div>
        <div class="modal-footer justify-content-between">
          <div class="d-flex gap-2">
            <?php if(!empty($studentPrevId)):?><a class="btn btn-outline-primary" href="<?=$studentViewUrl($studentPrevId)?>"><i class="bi bi-chevron-left"></i> Học sinh trước</a><?php endif;?>
            <?php if(!empty($studentNextId)):?><a class="btn btn-outline-primary" href="<?=$studentViewUrl($studentNextId)?>">Học sinh tiếp theo <i class="bi bi-chevron-right"></i></a><?php endif;?>
          </div>
          <div class="d-flex gap-2 align-items-center"><?php if(!empty($studentPosition)):?><span class="text-muted small"><?=$studentPosition?> / <?=count($students)?></span><?php endif;?><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><?php if(empty($studentReadOnly)):?><button type="submit" class="btn btn-primary">Lưu</button><?php endif;?></div>
        </div>
      </form>
    </div>
  </div>
</div>
<?php if(!empty($editing['id'])&&empty($studentReadOnly)):?>
<form id="cancelPendingClassTransfer" method="post" style="display:none">
  <input type="hidden" name="action" value="student_class_cancel">
  <input type="hidden" name="id" value="<?=e($editing['id'])?>">
  <input type="hidden" name="student_csrf" value="<?=e($_SESSION['teacher_signature_csrf'])?>">
  <input type="hidden" name="class_version" value="<?=e(csdl_class_version($editing))?>">
</form>
<?php endif;?>
<script>
document.getElementById('studentPhotoInput')?.addEventListener('change',function(){var file=this.files&&this.files[0],img=document.getElementById('studentPhotoPreview');if(!file||!img)return;img.src=URL.createObjectURL(file);img.style.visibility='visible'});
document.getElementById('studentPhotoPreview')?.addEventListener('error',function(){this.style.visibility='hidden'});
</script>
