<?php
/** Batch exam placement: pure bounded preview, then one explicit, locked save. */
require_once __DIR__.'/timetable_exam_config.php';

function tte_exam_batch_rule(array $data,string $id):array{
    foreach((array)($data['exam_sessions']??[])as$rule)if(($rule['id']??'')===$id&&($rule['enabled']??false)===true)return $rule;
    throw new RuntimeException('Cấu hình kiểm tra đã thay đổi. Hãy chọn lại buổi kiểm tra.');
}
function tte_exam_batch_identity(array $entry):array{
    foreach(['activity_id','day','session','period']as$key)unset($entry[$key]);
    return $entry;
}
/** Only exact current identities may move. Imported/stale rows remain obstacles, never guessed or rebound. */
function tte_exam_batch_activities(array $data,array $assignments,array $plan):array{
    $activities=array_column(ttb_apply_lesson_rules(ttb_activities($assignments,$data['groups']),$data),null,'id');
    foreach(array_merge($plan['entries'],$plan['unplaced'])as$entry){
        $id=(string)($entry['activity_id']??$entry['id']??'');$current=$activities[$id]??null;
        if(!$current)continue;
        $classes=(array)($entry['classes']??[]);$expected=$current['classes'];sort($classes,SORT_STRING);sort($expected,SORT_STRING);
        if(($entry['teacher']??'')!==$current['teacher']||($entry['subject']??'')!==$current['subject']||$classes!==$expected)unset($activities[$id]);
    }
    return $activities;
}
function tte_exam_batch_lesson(array $entry,bool $placed=true):string{
    return ($entry['subject']??'Môn chưa rõ').' · '.implode('+',(array)($entry['classes']??[])).' · '.($entry['teacher']??'').' · '.($placed?ttb_ai_slot_text($entry):'Chưa xếp');
}
function tte_exam_batch_validate(array $data,array $assignments,array $before,array $after,array $rule):array{
    if(ttb_ai_transition_errors($before,$after))throw new RuntimeException('Đề xuất làm thay đổi danh sách tiết hoặc tiết đã khóa.');
    $old=array_column($before['entries'],null,'activity_id');$pending=array_column($before['unplaced'],null,'id');$seen=[];
    $activities=tte_exam_batch_activities($data,$assignments,$before);
    foreach($after['entries']as$entry){
        $id=(string)($entry['activity_id']??'');$source=$old[$id]??$pending[$id]??null;
        if(!$source||isset($seen[$id])||tte_exam_batch_identity($source)!==tte_exam_batch_identity($entry))throw new RuntimeException('Danh tính hoặc phân công tiết học đã thay đổi.');
        if(!isset($activities[$id])&&(!isset($old[$id])||$source!==$entry))throw new RuntimeException('Phải giữ nguyên tiết chưa khớp phân công hiện tại: '.tte_exam_batch_lesson($source,isset($old[$id])).'.');
        $seen[$id]=true;
        if(!isset($old[$id])||ttb_ai_slot_text($old[$id])!==ttb_ai_slot_text($entry)){
            if(array_diff((array)$entry['classes'],$rule['classes']))throw new RuntimeException('Đề xuất vượt phạm vi lớp kiểm tra.');
        }
    }
    foreach($old as$id=>$entry)if(!isset($seen[$id]))throw new RuntimeException('Không được đẩy tiết đang xếp về danh sách chưa xếp.');
    foreach($after['unplaced']as$entry)if(!isset($pending[$entry['id']])||$pending[$entry['id']]!==$entry)throw new RuntimeException('Danh sách tiết chưa xếp đã bị thay đổi ngoài phạm vi.');
    foreach($rule['classes']as$class)for($p=$rule['period_from'];$p<=$rule['period_to'];$p++){
        $hits=array_filter($after['entries'],fn($e)=>in_array($class,$e['classes'],true)&&ttb_exam_matches($rule,$e)&&(int)$e['period']===$p);
        if(count($hits)!==1)throw new RuntimeException('Chưa xếp đủ môn kiểm tra cho lớp '.$class.' tại tiết '.$p.'.');
    }
    $errors=ttb_ai_errors($data,$assignments,$after);
    $new=array_diff($errors,ttb_ai_errors($data,$assignments,$before));
    if($new)throw new RuntimeException('Chưa thể xếp đồng loạt: '.implode('; ',array_slice(array_values($new),0,3)));
    return $errors;
}
function tte_exam_batch_preview(array $post,array $data,array $assignments,string $csrf):array{
    $plan=tte_ai_context($post,$data,$assignments,$csrf);$rule=tte_exam_batch_rule($data,(string)($post['exam_id']??''));
    $activities=tte_exam_batch_activities($data,$assignments,$plan);
    $placed=array_column($plan['entries'],null,'activity_id');$pending=array_column($plan['unplaced'],null,'id');$sources=$placed+$pending;
    $units=[];$unitFor=[];$preserved=[];
    foreach($sources as$id=>$source){
        if(!isset($activities[$id])){$preserved[]=tte_exam_batch_lesson($source,isset($placed[$id]));continue;}
        $a=$activities[$id];$key=!empty($a['pair_id'])?'pair:'.$a['pair_id']:'lesson:'.$id;
        $units[$key][]=$id;$unitFor[$id]=$key;
    }
    foreach($units as&$ids)usort($ids,fn($a,$b)=>($activities[$a]['pair_order']??0)<=>($activities[$b]['pair_order']??0));unset($ids);
    // Identity is preserved verbatim; canonical rules are used only to test positions.
    $move=static function(string $id,array $slot)use($sources):array{return array_merge($sources[$id],['activity_id'=>$id,'day'=>(int)$slot['day'],'session'=>$slot['session'],'period'=>(int)$slot['period']]);};
    $canMove=static function(string $id,array $slot)use($placed,$activities,$data,$plan):bool{
        if(!empty($placed[$id]['locked'])&&ttb_ai_slot_text($placed[$id])!==ttb_ai_slot_text($slot))return false;
        return ttb_plan_slot_error($plan,(int)$slot['day'],$slot['session'])===''&&ttb_manual_slot_error($data,$activities[$id],(int)$slot['day'],$slot['session'],(int)$slot['period'])==='';
    };
    $deadline=microtime(true)+6;$nodes=0;$attempts=0;$lastReason='';
    $tick=static function()use(&$nodes,$deadline):void{if(++$nodes>15000||microtime(true)>$deadline)throw new RuntimeException('Chưa tìm được cách xếp trong thời gian giới hạn. Hãy giải phóng thêm ô hoặc thu hẹp số lớp rồi xem trước lại; lịch chưa thay đổi.');};
    $choices=[];
    foreach($rule['classes']as$class){
        $available=[];
        foreach($units as$key=>$ids){
            if(count($ids)>2||(!empty($activities[$ids[0]]['pair_id'])&&count($ids)!==2))continue;
            foreach($ids as$id)if($activities[$id]['subject']!==$rule['subject']||$activities[$id]['classes']!==[$class])continue 2;
            $available[$key]=$ids;
        }
        // Keep already correct lessons first, then use unplaced lessons before moving others.
        uasort($available,static function($a,$b)use($placed,$rule){
            $rank=static function($ids)use($placed,$rule){$r=0;foreach($ids as$id)$r+=isset($placed[$id])?(ttb_exam_matches($rule,$placed[$id])?0:20):10;return $r;};
            return $rank($a)<=>$rank($b)?:strcmp(implode('|',$a),implode('|',$b));
        });
        $options=[];
        $pack=function(int $period,array $used,array $entries)use(&$pack,&$options,$available,$rule,$canMove,$move,$tick):void{
            $tick();if(count($options)>=12)return;
            if($period>$rule['period_to']){$options[]=$entries;return;}
            foreach($available as$key=>$ids){
                if(isset($used[$key])||$period+count($ids)-1>$rule['period_to'])continue;
                $next=$entries;
                foreach($ids as$i=>$id){$slot=['day'=>$rule['day'],'session'=>$rule['session'],'period'=>$period+$i];if(!$canMove($id,$slot))continue 2;$next[$id]=$move($id,$slot);}
                $pack($period+count($ids),$used+[$key=>true],$next);
            }
        };
        $pack((int)$rule['period_from'],[],[]);
        if(!$options){
            $unresolved=[];foreach($sources as$id=>$source)if(!isset($activities[$id])&&($source['subject']??'')===$rule['subject']&&in_array($class,(array)($source['classes']??[]),true))$unresolved[]=tte_exam_batch_lesson($source,isset($placed[$id]));
            if($unresolved)throw new RuntimeException('Lớp '.$class.': chưa đủ tiết kiểm tra khớp phân công hiện tại. Đang giữ nguyên: '.implode('; ',array_slice($unresolved,0,3)).'. Hãy đối chiếu phân công và phương án; chưa đổi lịch.');
            throw new RuntimeException('Lớp '.$class.': không đủ tiết độc lập phù hợp cho khoảng kiểm tra. Cặp 2 tiết phải được xếp cùng nhau; kiểm tra tiết khóa, cố định hoặc tiết ghép lớp.');
        }
        $choices[]=$options;
    }
    $baseline=array_merge(ttb_validate_entries($plan['entries'],array_values($activities),$data),ttb_subject_constraint_errors($data,$plan['entries']));
    $valid=static function(array $entries,array $added)use($activities,$data,$baseline,$canMove):bool{
        foreach($added as$e)if(!$canMove($e['activity_id'],$e))return false;
        // Whole units are added at once, so an intermediate half-pair is never tested.
        $canonical=array_map(fn($e)=>array_merge($e,$activities[$e['activity_id']]??[]),$entries);
        return !array_diff(array_merge(ttb_validate_entries($canonical,array_values($activities),$data),ttb_subject_constraint_errors($data,$canonical)),$baseline);
    };
    $solve=function(array $exam)use($plan,$rule,$placed,$units,$unitFor,$activities,$data,$move,$valid,$tick,&$lastReason,$assignments):?array{
        $displaced=[];
        foreach($placed as$id=>$entry)if(!isset($exam[$id])&&(int)$entry['day']===(int)$rule['day']&&$entry['session']===$rule['session']&&(int)$entry['period']>=$rule['period_from']&&(int)$entry['period']<=$rule['period_to']&&array_intersect($entry['classes'],$rule['classes'])){
            if(!isset($unitFor[$id])){$lastReason='Ô kiểm tra đang có tiết chưa khớp phân công hiện tại: '.tte_exam_batch_lesson($entry).'. Tiết này được giữ nguyên, cần đối chiếu trước khi chuyển';return null;}
            $displaced[$unitFor[$id]]=true;
        }
        $remove=$exam;
        foreach($displaced as$key=>$_)foreach($units[$key]as$id){
            if(!empty($placed[$id]['locked'])||!empty($activities[$id]['fixed_day'])||array_diff($activities[$id]['classes'],$rule['classes'])){$lastReason='Ô kiểm tra có tiết khóa, cố định hoặc ghép với lớp ngoài phạm vi: '.$activities[$id]['subject'].' · '.implode('+',$activities[$id]['classes']);return null;}
            $remove[$id]=true;
        }
        $base=array_values(array_filter($plan['entries'],fn($e)=>!isset($remove[$e['activity_id']])));
        $base=array_merge($base,array_values($exam));
        if(!$valid($base,array_values($exam))){$lastReason='Giờ kiểm tra vướng lớp, giáo viên ngoài phạm vi, phòng hoặc ràng buộc đã khai báo.';return null;}
        $todo=array_keys($displaced);usort($todo,fn($a,$b)=>count($units[$b])<=>count($units[$a]));
        $slots=ttb_slots($data['settings']);$vacated=[];foreach($exam as$id=>$_)if(isset($placed[$id]))$vacated[ttb_ai_slot_text($placed[$id])]=true;
        usort($slots,fn($a,$b)=>(isset($vacated[ttb_ai_slot_text($b)])<=>isset($vacated[ttb_ai_slot_text($a)])));
        $search=function(int $index,array $entries)use(&$search,$todo,$units,$slots,$move,$valid,$tick,$plan,$exam,$data,$assignments,$rule,&$lastReason):?array{
            $tick();
            if($index===count($todo)){
                $copy=$plan;$copy['entries']=$entries;$copy['unplaced']=array_values(array_filter($plan['unplaced'],fn($u)=>!isset($exam[$u['id']])));
                try{$copy['errors']=tte_exam_batch_validate($data,$assignments,$plan,$copy,$rule);}catch(RuntimeException $e){$lastReason=$e->getMessage();return null;}
                $copy['score']=count($copy['unplaced'])*100000+count($copy['errors'])*1000000+ttb_global_penalty($entries,$data['settings']);return $copy;
            }
            foreach($slots as$slot){$added=[];foreach($units[$todo[$index]]as$i=>$id){$next=$slot;$next['period']+=$i;$max=(int)$data['settings'][$slot['session']==='Sáng'?'morning_periods':'afternoon_periods'];if($next['period']>$max)continue 2;$added[]=$move($id,$next);}
                $next=array_merge($entries,$added);if(!$valid($next,$added))continue;
                $result=$search($index+1,$next);if($result)return $result;
            }
            return null;
        };
        return $search(0,$base);
    };
    $combine=function(int $index,array $exam)use(&$combine,$choices,$solve,$tick,&$attempts):?array{
        $tick();if($attempts>=64)return null;
        if($index===count($choices)){$attempts++;return $solve($exam);}
        foreach($choices[$index]as$option){$result=$combine($index+1,$exam+$option);if($result)return $result;}return null;
    };
    $candidate=$combine(0,[]);
    if(!$candidate)throw new RuntimeException(($lastReason?:'Chưa tìm được ô hợp lệ để chuyển các môn đang chiếm giờ kiểm tra.').' Hãy giải phóng ô hoặc điều chỉnh ràng buộc rồi xem trước lại; lịch chưa thay đổi.');
    $changes=ttb_ai_changes($plan,$candidate);
    return ['token'=>bin2hex(random_bytes(24)),'created_at'=>time(),'workspace'=>$data['_workspace_id'],'plan_id'=>$plan['id'],'fingerprint'=>ttb_ai_fingerprint($data,$assignments,$plan),'exam_id'=>$rule['id'],'candidate'=>$candidate,'changes'=>$changes,'preserved'=>$preserved,'class_count'=>count($rule['classes']),'exam_count'=>count($rule['classes'])*($rule['period_to']-$rule['period_from']+1),'unplaced_before'=>count($plan['unplaced']),'unplaced_after'=>count($candidate['unplaced'])];
}
function tte_exam_batch_apply(array $post,array $preview,string $csrf):void{
    if($csrf===''||!hash_equals($csrf,(string)($post['csrf']??'')))throw new RuntimeException('Phiên làm việc không hợp lệ.');
    if(empty($preview['token'])||!hash_equals((string)$preview['token'],(string)($post['preview_token']??''))||time()-(int)($preview['created_at']??0)>900)throw new RuntimeException('Bản xem trước đã hết hạn. Hãy xếp đồng loạt lại để xem trước.');
    $workspace=(string)($post['workspace_id']??'');
    if(!ttb_optimizer_lock($workspace))throw new RuntimeException('Tuần này đang được xử lý ở cửa sổ khác.');
    try{
        $data=ttb_data();$assignments=ttb_assignments();$plan=tte_ai_context($post,$data,$assignments,$csrf);
        if(($preview['workspace']??'')!==$workspace||($preview['plan_id']??'')!==$plan['id']||($preview['fingerprint']??'')!==ttb_ai_fingerprint($data,$assignments,$plan))throw new RuntimeException('Lịch hoặc ràng buộc đã thay đổi. Hãy xem trước lại.');
        $rule=tte_exam_batch_rule($data,(string)($preview['exam_id']??''));$copy=$preview['candidate']??null;
        if(!is_array($copy)||!ttb_ai_changes($plan,$copy))throw new RuntimeException('Không có thay đổi để áp dụng.');
        $errors=tte_exam_batch_validate($data,$assignments,$plan,$copy,$rule);
        ttb_plan_remember($plan,'Xếp kiểm tra đồng loạt: '.$rule['subject']);
        foreach(['entries','unplaced','score']as$key)$plan[$key]=$copy[$key];
        $plan['errors']=$errors;$plan['updated_at']=date('c');ttb_replace_plan($data,$plan);
        if(!ttb_save($data))throw new RuntimeException('Không lưu được lịch kiểm tra. Hãy tải lại để kiểm tra.');
    }finally{ttb_optimizer_unlock($workspace);}
}

