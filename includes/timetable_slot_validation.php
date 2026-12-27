<?php
/** Kiểm tra vị trí tiết dùng chung cho chỉnh tay và đề xuất AI. */
function ttb_manual_slot_error(array$data,array$entry,int$day,string$session,int$period):string{$slot=['day'=>$day,'session'=>$session,'period'=>$period,'key'=>ttb_slot_key($day,$session,$period)];if(ttb_slot_unavailable($data,$entry,$slot))return'Giáo viên hoặc lớp bận/không học tại vị trí này.';if(!empty($entry['fixed_day'])&&($day!==(int)$entry['fixed_day']||(!empty($entry['fixed_session'])&&$session!==(string)$entry['fixed_session'])||(!empty($entry['fixed_period'])&&$period!==(int)$entry['fixed_period'])))return'Tiết cố định không thể chuyển khỏi vị trí đã khai báo.';if(!empty($entry['allowed_session'])&&$session!==(string)$entry['allowed_session'])return'Môn học không được xếp vào buổi này.';if(!empty($entry['allowed_period_from'])&&$period<(int)$entry['allowed_period_from'])return'Tiết nằm trước khoảng được phép của môn.';if(!empty($entry['allowed_period_to'])&&$period>(int)$entry['allowed_period_to'])return'Tiết nằm sau khoảng được phép của môn.';return'';}
function ttb_transfer_class_matches(string$class,string$scope,string$value):bool{if($scope==='school')return true;if($scope==='class')return$class===$value;return ttb_class_grade($class)===(ltrim($value,'0')?:'0');}
function ttb_transfer_entry_matches(array$entry,string$scope,string$value):bool{foreach((array)($entry['classes']??[])as$class)if(ttb_transfer_class_matches((string)$class,$scope,$value))return true;return false;}
function ttb_transfer_entry_fully_matches(array$entry,string$scope,string$value):bool{$classes=(array)($entry['classes']??[]);if(!$classes)return false;foreach($classes as$class)if(!ttb_transfer_class_matches((string)$class,$scope,$value))return false;return true;}

/**
 * A manual move must not be blocked by an untouched, already-broken pair elsewhere.
 * Only the validation copy waives that exact pair; stored rows and full diagnostics keep it.
 */
function ttb_manual_edit_errors(array $data,array $activities,array $before,array $after):array {
    $rules=[];
    foreach($activities as $activity)$rules[(string)$activity['id']]=$activity;
    $pairs=static function(array $entries)use($rules):array{
        $groups=[];
        foreach($entries as $entry){
            $effective=array_merge($rules[(string)($entry['activity_id']??'')]??[],$entry);
            if(!empty($effective['pair_id']))$groups[(string)$effective['pair_id']][]=$effective;
        }
        foreach($groups as &$group)usort($group,static fn($a,$b)=>strcmp(serialize($a),serialize($b)));
        unset($group);
        return $groups;
    };
    $oldPairs=$pairs($before);$newPairs=$pairs($after);$unchanged=[];
    foreach($newPairs as $id=>$pair){
        if(!isset($oldPairs[$id])||$oldPairs[$id]!==$pair)continue;
        if(count($pair)!==2||$pair[0]['day']!==$pair[1]['day']||$pair[0]['session']!==$pair[1]['session']||abs((int)$pair[0]['period']-(int)$pair[1]['period'])!==1)$unchanged[$id]=true;
    }
    $validation=[];
    foreach($after as $entry){
        $effective=array_merge($rules[(string)($entry['activity_id']??'')]??[],$entry);
        if(isset($unchanged[(string)($effective['pair_id']??'')]))$entry['pair_id']='';
        $validation[]=$entry;
    }
    return array_values(array_unique(array_merge(ttb_validate_entries($validation,$activities,$data),ttb_subject_constraint_errors($data,$validation))));
}
