<?php
/** Presentation only; no form submission or timetable writes. */
$diagnosticKinds=['pair'=>'Cặp tiết','class'=>'Trùng lớp','teacher'=>'Trùng giáo viên','room'=>'Trùng phòng','fixed'=>'Tiết cố định','busy'=>'Bận / không học','subject'=>'Ràng buộc môn','sequence'=>'Thứ tự môn','other'=>'Cần đối chiếu'];
?>
<section class="wb-diagnostics" aria-labelledby="diagnosticsTitle" data-diagnostic-mode="<?=e($mode)?>" data-diagnostic-class="<?=e($class)?>" data-diagnostic-teacher="<?=e($teacher)?>">
  <h3 id="diagnosticsTitle" tabindex="-1">Lỗi và hướng xử lý</h3>
  <p class="wb-diagnostic-note">Kiểm tra lại trên bản nháp hiện tại: <strong><?=count($editorDiagnostics['issues'])?> nhóm lỗi</strong> · <?=e($editorDiagnostics['placed'])?> tiết đã xếp · <?=e($editorDiagnostics['unplaced'])?> chưa xếp. Xếp đủ 100% số tiết chưa đồng nghĩa với lịch hợp lệ.</p>
  <div class="wb-diagnostic-filters">
    <label for="diagnosticSearch">Tìm lỗi, môn, lớp hoặc giáo viên</label><input id="diagnosticSearch" class="form-control form-control-sm" type="search" placeholder="Ví dụ: Ngữ văn 6B">
    <label class="visually-hidden" for="diagnosticKind">Loại lỗi</label><select class="form-select form-select-sm" id="diagnosticKind"><option value="">Tất cả loại lỗi</option><?php foreach($diagnosticKinds as $key=>$label):?><option value="<?=e($key)?>"><?=e($label)?></option><?php endforeach;?></select>
    <?php if(in_array($mode,['class','teacher'],true)):?><label><input type="checkbox" id="diagnosticScope"> Chỉ liên quan <?=e($mode==='class'?'lớp '.$class:'giáo viên '.$teacher)?></label><?php endif;?>
  </div>
  <p id="diagnosticResultCount" role="status" aria-live="polite"><?=count($editorDiagnostics['issues'])?> / <?=count($editorDiagnostics['issues'])?> nhóm lỗi</p>
  <div id="diagnosticIssues">
  <?php foreach($editorDiagnostics['issues']as $index=>$issue):?>
    <details class="wb-diagnostic-card" id="<?=e($issue['id'])?>" data-diagnostic-kind="<?=e($issue['kind'])?>" data-diagnostic-classes="<?=e(json_encode($issue['classes'],JSON_UNESCAPED_UNICODE))?>" data-diagnostic-teachers="<?=e(json_encode($issue['teachers'],JSON_UNESCAPED_UNICODE))?>" <?=$index<3?'open':''?>>
      <summary><span class="wb-diagnostic-type"><?=e($diagnosticKinds[$issue['kind']])?></span><strong><?=e($issue['message'])?></strong></summary>
      <?php if($issue['lessons']):?><ul class="wb-diagnostic-lessons"><?php foreach($issue['lessons']as $row):?><li><strong><?=e($row['subject']??'')?></strong> · <?=e(implode(' + ',(array)($row['classes']??[])))?><br><?=e($row['teacher']??'')?> · <?=e(tte_diagnostic_slot($row))?><?php if(!empty($row['locked'])||!empty($row['fixed_day'])):?><span class="wb-diagnostic-lock"><?=!empty($row['fixed_day'])?'Tiết cố định':'Đã khóa'?></span><?php endif;?></li><?php endforeach;?></ul><?php else:?><p class="small">Chưa xác định được tiết cụ thể từ cảnh báo này; hãy đối chiếu cấu hình liên quan.</p><?php endif;?>
      <div class="wb-diagnostic-advice"><strong>Gợi ý xử lý</strong><p><?=e($issue['advice'])?></p><small>Gợi ý cần được đối chiếu với lịch; chưa tự thay đổi hay xác nhận vị trí thay thế.</small></div>
      <div class="wb-diagnostic-links">
      <?php foreach($issue['classes']as $cn):?><a class="btn btn-sm btn-outline-primary" href="<?=e('/tkb_editor.php?'.http_build_query(['mode'=>'class','class'=>$cn,'diagnostics'=>'1']))?>">Xem lớp <?=e($cn)?></a><?php endforeach;?>
      <?php foreach($issue['teachers']as $tn):?><a class="btn btn-sm btn-outline-secondary" href="<?=e('/tkb_editor.php?'.http_build_query(['mode'=>'teacher','teacher'=>$tn,'diagnostics'=>'1']))?>">Xem GV <?=e($tn)?></a><?php endforeach;?>
      <?php $constraintPath=in_array($issue['panel'],['double','fixed','sequence'],true)?'/chuyenmon/tkb_lesson_constraints.php':'/tkb_constraints.php';$constraintPanel=$issue['panel']==='calendar'?'schooldays':$issue['panel'];?><a class="btn btn-sm btn-outline-secondary" href="<?=e($constraintPath.'?'.http_build_query(['panel'=>$constraintPanel]))?>">Xem ràng buộc</a>
      <?php if($issue['kind']==='pair'):?><a class="btn btn-sm btn-outline-secondary" href="/tkb_editor.php?mode=unplaced">Xem tiết chưa xếp</a><?php endif;?>
      </div>
    </details>
  <?php endforeach;?>
  </div>
  <p class="wb-diagnostic-empty" id="diagnosticEmpty" <?=!$editorDiagnostics['issues']?'':'hidden'?>><?=$editorDiagnostics['issues']?'Không có lỗi khớp bộ lọc. Bỏ lọc để xem toàn phương án.':'Chưa phát hiện lỗi bằng các kiểm tra hiện có. Đối chiếu tiết chưa xếp và cấu hình trước khi công bố.'?></p>
  <?php if($editorDiagnostics['cached']):?><details class="wb-diagnostic-cached"><summary>Cảnh báo lưu từ trước (<?=count($editorDiagnostics['cached'])?>)</summary><p>Những cảnh báo sau chưa tái hiện qua kiểm tra hiện tại, không cộng vào số lỗi phía trên. Dữ liệu đã lưu được giữ nguyên.</p><ul><?php foreach($editorDiagnostics['cached']as $warning):?><li><?=e($warning)?></li><?php endforeach;?></ul></details><?php endif;?>
  <div class="wb-diagnostic-advice"><strong>Thứ tự xử lý</strong><p>Ưu tiên trùng lớp/GV/phòng và tiết cố định → cặp tiết, khung môn → tiết chưa xếp → xem lại trước khi công bố. Dùng Hoàn tác nếu đổi nhầm.</p></div>
  <h4 class="h6 mt-3">Tiết chưa xếp và điểm nghẽn toàn phương án</h4>
  <?php foreach(['Lớp còn thiếu'=>$diag['missing_class'],'Môn còn thiếu'=>$diag['missing_subject'],'Giáo viên còn thiếu'=>$diag['missing_teacher'],'Nguyên nhân dự kiến'=>$diag['bottlenecks']]as $label=>$rows):?><details class="diag-group"><summary><?=e($label)?></summary><?php if($rows):?><ul><?php arsort($rows);foreach($rows as $name=>$count):?><li><?=e($name)?>: <strong><?=e($count)?></strong></li><?php endforeach;?></ul><?php else:?><span class="text-success small">Không có</span><?php endif;?></details><?php endforeach;?>
</section>
