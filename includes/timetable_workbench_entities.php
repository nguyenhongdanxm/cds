<?php
/** Read-only navigation for the current rendered plan. No store calls or mutation actions. */
$wbTeacherMode=in_array($mode,['teacher','teachers'],true);
$wbEntityValues=$wbTeacherMode?$teachers:$classes;
$wbEntityCurrent=$wbTeacherMode?$teacher:$class;
?>
<div class="wb-entity-list" aria-label="<?= $wbTeacherMode?'Danh sách giáo viên':'Danh sách lớp' ?>">
  <p class="wb-rail-caption"><?= $wbTeacherMode?'Giáo viên':'Lớp học' ?> · <?=count($wbEntityValues)?></p>
  <div class="wb-entity-items" id="workbenchEntities">
    <?php foreach($wbEntityValues as$wbEntity):
      $wbQuery=['mode'=>$wbTeacherMode?'teacher':'class'];
      $wbQuery[$wbTeacherMode?'teacher':'class']=$wbEntity;
      $wbStats=$wbTeacherMode?null:($classStats[$wbEntity]??null);
    ?>
    <a href="/tkb_editor.php?<?=e(http_build_query($wbQuery))?>" data-wb-entity="<?=e($wbEntity)?>" <?= $wbEntity===$wbEntityCurrent?'aria-current="page"':'' ?>>
      <span><?=e($wbEntity)?></span>
      <?php if($wbStats):?><small title="Đã xếp / Tổng tiết phân công"><?=e($wbStats['placed'])?>/<?=e(rtrim(rtrim(number_format((float)$wbStats['total'],2,'.',''),'0'),'.'))?></small><?php endif;?>
    </a>
    <?php endforeach;?>
  </div>
  <div class="wb-entity-empty" id="workbenchEntityEmpty" hidden>Không có kết quả phù hợp.</div>
</div>
