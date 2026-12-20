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
/** A version prefix changes the namespace, not the assignment's identity. No name-only matching. */
function tte_exam_batch_base_assignment(string $id):string{
    for($i=0;$i<4&&preg_match('/^v[0-9]{14}_(.+)$/D',$id,$m);$i++)$id=$m[1];
    return $id;
}
function tte_exam_batch_same_assignment(array $entry,array $activity):bool{
    $classes=(array)($entry['classes']??[]);$expected=(array)($activity['classes']??[]);sort($classes,SORT_STRING);sort($expected,SORT_STRING);
    return ($entry['teacher']??'')===($activity['teacher']??'')&&($entry['subject']??'')===($activity['subject']??'')&&$classes===$expected;
}
/** Read-only projection also covers activities newly introduced after a weekly-load increase. */
function tte_exam_batch_project_rules(array $data,array $assignments):array{
    $byBase=[];foreach($assignments as$a)$byBase[tte_exam_batch_base_assignment((string)$a['id'])][]=(string)$a['id'];
    $resolve=static function(string $old)use($byBase):?string{$ids=$byBase[tte_exam_batch_base_assignment($old)]??[];return count($ids)===1?$ids[0]:null;};
    $copy=$data;
    foreach($copy['groups']as&$group){$ids=[];foreach((array)($group['assignment_ids']??[])as$old){$id=$resolve((string)$old);if($id===null)continue 2;$ids[]=$id;}$group['assignment_ids']=$ids;}unset($group);
    foreach((array)($data['double_lessons']??[])as$old=>$rule){$id=$resolve((string)$old);if($id!==null&&!array_key_exists($id,$copy['double_lessons']))$copy['double_lessons'][$id]=$rule;}
    $inventory=array_column(ttb_activities($assignments,$copy['groups']),null,'id');
    foreach(['fixed_lessons','room_assignments']as$key)foreach((array)($data[$key]??[])as$old=>$rule){
        if(!preg_match('/^(.+)_([1-9][0-9]*)$/D',(string)$old,$m))continue;
        $assignment=$resolve($m[1]);if($assignment===null)continue;$id=$assignment.'_'.$m[2];
        if(isset($inventory[$id])&&!array_key_exists($id,$copy[$key]))$copy[$key][$id]=$rule;
    }
    return $copy;
}
function tte_exam_batch_context(array $data,array $assignments,array $plan):array{
    $checkData=tte_exam_batch_project_rules($data,$assignments);
    $raw=array_column(ttb_activities($assignments,$checkData['groups']),null,'id');$byBase=[];$sources=[];$grouped=ttb_group_map($data['groups']);
    foreach($assignments as$a)$byBase[tte_exam_batch_base_assignment((string)$a['id'])][]=$a;
    foreach(['entries'=>'activity_id','unplaced'=>'id']as$list=>$key)foreach($plan[$list]as$entry)$sources[(string)($entry[$key]??'')]=$entry;
    $aliases=[];$assignmentAliases=[];$claims=[];
    foreach($sources as$id=>$entry){
        if(isset($raw[$id]))continue;
        $old=(string)($entry['assignment_id']??'');if($old===''||isset($grouped[$old])||!empty($entry['group_id'])||!preg_match('/^'.preg_quote($old,'/').'_([1-9][0-9]*)$/D',$id,$m))continue;
        $matches=$byBase[tte_exam_batch_base_assignment($old)]??[];if(count($matches)!==1)continue;
        $a=$matches[0];$target=(string)$a['id'].'_'.$m[1];
        $override=(array)(($data['period_overrides']??[])[$a['id']]??($data['period_overrides']??[])[$old]??[]);
        if(array_key_exists('periods',$override)&&(int)$m[1]>(int)round(max(0,(float)$override['periods'])))continue;
        if($target===$id||!isset($raw[$target])||isset($sources[$target])||!tte_exam_batch_same_assignment($entry,$raw[$target]))continue;
        $aliases[$id]=$target;$assignmentAliases[$id]=[$old,(string)$a['id']];$claims[$target][]=$id;
    }
    foreach($claims as$ids)if(count($ids)>1)foreach($ids as$id)unset($aliases[$id]);
    // Project constraints for validation only. Stored IDs, settings and PCCM are never rewritten.
    foreach($aliases as$id=>$target){
        [$oldAssignment,$newAssignment]=$assignmentAliases[$id];$trial=$checkData;$conflict=false;
        foreach(['double_lessons'=>[$oldAssignment,$newAssignment],'fixed_lessons'=>[$id,$target],'room_assignments'=>[$id,$target]]as$key=>[$oldKey,$newKey]){
            if($oldKey===$newKey||!array_key_exists($oldKey,(array)($trial[$key]??[])))continue;
            if(array_key_exists($newKey,(array)($trial[$key]??[]))&&$trial[$key][$newKey]!==$trial[$key][$oldKey]){$conflict=true;break;}
            $trial[$key][$newKey]=$trial[$key][$oldKey];
        }
        if($conflict){unset($aliases[$id]);continue;}$checkData=$trial;
    }
    $activities=array_column(ttb_apply_lesson_rules(ttb_activities($assignments,$checkData['groups']),$checkData),null,'id');
    foreach($aliases as$id=>$target){$activities[$id]=$activities[$target];$activities[$id]['id']=$id;$activities[$id]['assignment_id']=$sources[$id]['assignment_id'];}
    foreach($sources as$id=>$entry)if(isset($activities[$id])&&!tte_exam_batch_same_assignment($entry,$activities[$id])){unset($activities[$id],$aliases[$id]);}
    return ['activities'=>$activities,'aliases'=>$aliases,'data'=>$checkData];
}
function tte_exam_batch_activities(array $data,array $assignments,array $plan):array{
    return tte_exam_batch_context($data,$assignments,$plan)['activities'];
}
function tte_exam_batch_errors(array $data,array $assignments,array $plan,?array $context=null):array{
    $context=$context??tte_exam_batch_context($data,$assignments,$plan);$check=$plan;
    foreach(['entries'=>'activity_id','unplaced'=>'id']as$list=>$key)foreach($check[$list]as&$entry){$id=(string)($entry[$key]??'');if(isset($context['aliases'][$id]))$entry[$key]=$context['aliases'][$id];}unset($entry);
    return ttb_ai_errors($context['data'],$assignments,$check);
}
/** Fill only the selected exam's inventory deficit, in memory, from current authorized weekly activities. */
function tte_exam_batch_complete_pool(array $data,array $assignments,array $plan,array $rule):array{
    $context=tte_exam_batch_context($data,$assignments,$plan);$seen=[];$blocked=[];$need=array_fill_keys($rule['classes'],(int)$rule['period_to']-(int)$rule['period_from']+1);
    foreach(['entries'=>'activity_id','unplaced'=>'id']as$list=>$key)foreach($plan[$list]as$entry){
        $id=(string)($entry[$key]??'');$seen[$context['aliases'][$id]??$id]=true;
        if(($entry['subject']??'')!==$rule['subject'])continue;
        foreach((array)($entry['classes']??[])as$class)if(array_key_exists($class,$need)){
            if(!isset($context['activities'][$id]))$blocked[$class]=true;else $need[$class]--;
        }
    }
    // Current explicit weekly limits take precedence; otherwise preserve a stricter legacy limit.
    $catalogAssignments=$assignments;
    foreach($catalogAssignments as&$a){
        $id=(string)$a['id'];$cap=(float)$a['periods'];$limits=(array)($data['period_overrides']??[]);
        if(isset($limits[$id])&&array_key_exists('periods',$limits[$id]))$cap=min($cap,max(0,(float)$limits[$id]['periods']));
        else foreach($limits as$oldId=>$limit)if(tte_exam_batch_base_assignment((string)$oldId)===tte_exam_batch_base_assignment($id)&&array_key_exists('periods',(array)$limit))$cap=min($cap,max(0,(float)$limit['periods']));
        $a['periods']=$cap;
    }unset($a);
    $catalog=ttb_apply_lesson_rules(ttb_activities($catalogAssignments,$context['data']['groups']),$context['data']);$units=[];
    foreach($catalog as$a){$key=!empty($a['pair_id'])?'pair:'.$a['pair_id']:'lesson:'.$a['id'];$units[$key][]=$a;}
    uasort($units,fn($a,$b)=>count($b)<=>count($a));$added=[];
    foreach($units as$unit){
        if(!empty($unit[0]['pair_id'])&&count($unit)!==2)continue;
        $missing=[];$credits=[];
        foreach($unit as$a){
            if($a['subject']!==$rule['subject']||array_diff($a['classes'],$rule['classes']))continue 2;
            if(isset($seen[$a['id']]))continue;
            $missing[]=$a;foreach($a['classes']as$class)$credits[$class]=($credits[$class]??0)+1;
        }
        if(!$missing)continue;
        foreach($credits as$class=>$n)if(isset($blocked[$class])||($need[$class]??0)<$n)continue 2;
        foreach($missing as$a){$plan['unplaced'][]=$a;$added[]=$a;$seen[$a['id']]=true;}
        foreach($credits as$class=>$n)$need[$class]-=$n;
    }
    return [$plan,$added];
}
function tte_exam_batch_lesson(array $entry,bool $placed=true):string{
    return ($entry['subject']??'Môn chưa rõ').' · '.implode('+',(array)($entry['classes']??[])).' · '.($entry['teacher']??'').' · '.($placed?ttb_ai_slot_text($entry):'Chưa xếp');
}
function tte_exam_batch_slot_error(array $data,array $plan,array $activity,?array $placed,array $slot):string{
    $where=ttb_ai_slot_text($slot);
    if(!empty($placed['locked'])&&ttb_ai_slot_text($placed)!==$where)return 'Tiết đã khóa tại '.ttb_ai_slot_text($placed).', không thể chuyển sang '.$where;
    $error=ttb_plan_slot_error($plan,(int)$slot['day'],$slot['session']);
    if($error!=='')return $where.': '.$error;
    $error=ttb_manual_slot_error($data,$activity,(int)$slot['day'],$slot['session'],(int)$slot['period']);
    if($error==='')return '';
    $busy=ttb_ai_busy_reason($data,$activity,ttb_slot_key((int)$slot['day'],$slot['session'],(int)$slot['period']));
    if($busy!=='')return $busy;
    if(str_contains($error,'cố định'))return $error.' Vị trí khai báo: Thứ '.($activity['fixed_day']??'').' · '.($activity['fixed_session']??'').' · tiết '.($activity['fixed_period']??'');
    if($error==='Môn học không được xếp vào buổi này.')return 'Ràng buộc môn '.$activity['subject'].' chỉ cho buổi '.$activity['allowed_session'].', nhưng giờ kiểm tra là '.$where;
    if(str_contains($error,'khoảng'))return $where.': '.$error.' Khoảng tiết của môn: '.($activity['allowed_period_from']?:1).'–'.($activity['allowed_period_to']?:'cuối buổi');
    return $where.': '.$error;
}
function tte_exam_batch_validate(array $data,array $assignments,array $before,array $after,array $rule):array{
    [$before,$added]=tte_exam_batch_complete_pool($data,$assignments,$before,$rule);
    if(ttb_ai_transition_errors($before,$after))throw new RuntimeException('Đề xuất làm thay đổi danh sách tiết hoặc tiết đã khóa.');
    $old=array_column($before['entries'],null,'activity_id');$pending=array_column($before['unplaced'],null,'id');$seen=[];
    $context=tte_exam_batch_context($data,$assignments,$before);$activities=$context['activities'];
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
    $newEntries=array_column($after['entries'],null,'activity_id');
    foreach($added as$entry)if(!isset($newEntries[$entry['id']])||!ttb_exam_matches($rule,$newEntries[$entry['id']]))throw new RuntimeException('Tiết bổ sung phải được xếp đúng giờ kiểm tra đã xem trước.');
    foreach($rule['classes']as$class)for($p=$rule['period_from'];$p<=$rule['period_to'];$p++){
        $hits=array_filter($after['entries'],fn($e)=>in_array($class,$e['classes'],true)&&ttb_exam_matches($rule,$e)&&(int)$e['period']===$p);
        if(count($hits)!==1)throw new RuntimeException('Chưa xếp đủ môn kiểm tra cho lớp '.$class.' tại tiết '.$p.'.');
    }
    $errors=tte_exam_batch_errors($data,$assignments,$after,$context);
    $new=array_diff($errors,tte_exam_batch_errors($data,$assignments,$before,$context));
    if($new)throw new RuntimeException('Chưa thể xếp đồng loạt: '.implode('; ',array_slice(array_values($new),0,3)));
    return $errors;
}
function tte_exam_batch_preview(array $post,array $data,array $assignments,string $csrf):array{
    $plan=tte_ai_context($post,$data,$assignments,$csrf);$rule=tte_exam_batch_rule($data,(string)($post['exam_id']??''));
    $original=$plan;[$plan,$added]=tte_exam_batch_complete_pool($data,$assignments,$plan,$rule);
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
    $slotError=static fn(string $id,array $slot):string=>tte_exam_batch_slot_error($data,$plan,$activities[$id],$placed[$id]??null,$slot);
    $canMove=static fn(string $id,array $slot):bool=>$slotError($id,$slot)==='';
    $deadline=microtime(true)+6;$nodes=0;$attempts=0;$lastReason='';
    $tick=static function()use(&$nodes,$deadline):void{if(++$nodes>15000||microtime(true)>$deadline)throw new RuntimeException('Chưa tìm được cách xếp trong thời gian giới hạn. Hãy giải phóng thêm ô hoặc thu hẹp số lớp rồi xem trước lại; lịch chưa thay đổi.');};
    $choices=[];
    foreach($rule['classes']as$class){
        $available=[];$excluded=[];
        foreach($units as$key=>$ids){
            $first=$activities[$ids[0]];
            if($first['subject']!==$rule['subject']||!in_array($class,$first['classes'],true))continue;
            if(count($ids)>2||(!empty($first['pair_id'])&&count($ids)!==2)){$excluded['pair']='Cặp tiết chưa đủ trong phương án: '.$first['subject'].' · '.implode('+',$first['classes']);continue;}
            foreach($ids as$id){
                if($activities[$id]['subject']!==$rule['subject']||!in_array($class,$activities[$id]['classes'],true))continue 2;
                if(array_diff($activities[$id]['classes'],$rule['classes'])){$excluded['group']='Tiết ghép có lớp ngoài phạm vi kiểm tra: '.implode('+',$activities[$id]['classes']).'. Hãy chọn đủ các lớp của tiết ghép';continue 2;}
            }
            $available[$key]=$ids;
        }
        // Keep already correct lessons first, then use unplaced lessons before moving others.
        uasort($available,static function($a,$b)use($placed,$rule){
            $rank=static function($ids)use($placed,$rule){$r=0;foreach($ids as$id)$r+=isset($placed[$id])?(ttb_exam_matches($rule,$placed[$id])?0:20):10;return $r;};
            return $rank($a)<=>$rank($b)?:strcmp(implode('|',$a),implode('|',$b));
        });
        $options=[];$rejected=[];
        $pack=function(int $period,array $used,array $entries)use(&$pack,&$options,&$rejected,$available,$rule,$slotError,$move,$tick,$placed):void{
            $tick();if(count($options)>=12)return;
            if($period>$rule['period_to']){$options[]=$entries;return;}
            foreach($available as$key=>$ids){
                if(isset($used[$key])||$period+count($ids)-1>$rule['period_to'])continue;
                $orders=count($ids)===2?[$ids,array_reverse($ids)]:[$ids];
                $cost=static function(array $order)use($placed,$rule,$period):int{$cost=0;foreach($order as$i=>$id)if(!isset($placed[$id])||(int)$placed[$id]['day']!==(int)$rule['day']||$placed[$id]['session']!==$rule['session']||(int)$placed[$id]['period']!==$period+$i)$cost++;return $cost;};
                usort($orders,fn($a,$b)=>$cost($a)<=>$cost($b));
                foreach($orders as$order){
                    $next=$entries;
                    foreach($order as$i=>$id){$slot=['day'=>$rule['day'],'session'=>$rule['session'],'period'=>$period+$i];$error=$slotError($id,$slot);if($error!==''){$rejected[$error]=true;continue 2;}$next[$id]=$move($id,$slot);}
                    $pack($period+count($ids),$used+[$key=>true],$next);
                }
            }
        };
        $pack((int)$rule['period_from'],[],[]);
        if(!$options){
            if($rejected)throw new RuntimeException('Lớp '.$class.' · '.$rule['subject'].': '.implode('; ',array_slice(array_keys($rejected),0,3)).'. Chưa đổi lịch.');
            $unresolved=[];foreach($sources as$id=>$source)if(!isset($activities[$id])&&($source['subject']??'')===$rule['subject']&&in_array($class,(array)($source['classes']??[]),true))$unresolved[]=tte_exam_batch_lesson($source,isset($placed[$id]));
            if($unresolved)throw new RuntimeException('Lớp '.$class.': chưa đủ tiết kiểm tra khớp phân công hiện tại. Đang giữ nguyên: '.implode('; ',array_slice($unresolved,0,3)).'. Hãy đối chiếu phân công và phương án; chưa đổi lịch.');
            $count=array_sum(array_map('count',$available));$needed=$rule['period_to']-$rule['period_from']+1;
            $detail=$excluded?implode('; ',$excluded):'Có '.$count.' tiết phù hợp để ghép thành khối '.$needed.' tiết liên tiếp; cặp 2 tiết phải được giữ đủ cả hai';
            throw new RuntimeException('Lớp '.$class.' · '.$rule['subject'].': '.$detail.'. Hãy đối chiếu số tiết và khoảng kiểm tra; chưa đổi lịch.');
        }
        $choices[]=$options;
    }
    $baselineEntries=array_map(fn($e)=>array_merge($e,$activities[$e['activity_id']]??[]),$plan['entries']);
    $baseline=array_merge(ttb_validate_entries($baselineEntries,array_values($activities),$data),ttb_subject_constraint_errors($data,$baselineEntries));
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
        foreach($choices[$index]as$option){
            // A grouped activity must be placed once, at the same position for every member class.
            foreach($option as$id=>$entry)foreach($exam as$otherId=>$other){
                $sameSlot=ttb_ai_slot_text($entry)===ttb_ai_slot_text($other);
                if(($id===$otherId&&!$sameSlot)||($id!==$otherId&&$sameSlot&&array_intersect($entry['classes'],$other['classes'])))continue 3;
            }
            $result=$combine($index+1,$exam+$option);if($result)return $result;
        }return null;
    };
    $candidate=$combine(0,[]);
    if(!$candidate)throw new RuntimeException(($lastReason?:'Chưa tìm được ô hợp lệ để chuyển các môn đang chiếm giờ kiểm tra.').' Hãy giải phóng ô hoặc điều chỉnh ràng buộc rồi xem trước lại; lịch chưa thay đổi.');
    $changes=ttb_ai_changes($original,$candidate);
    return ['token'=>bin2hex(random_bytes(24)),'created_at'=>time(),'workspace'=>$data['_workspace_id'],'plan_id'=>$plan['id'],'fingerprint'=>ttb_ai_fingerprint($data,$assignments,$original),'exam_id'=>$rule['id'],'candidate'=>$candidate,'changes'=>$changes,'preserved'=>$preserved,'added'=>$added,'class_count'=>count($rule['classes']),'exam_count'=>count($rule['classes'])*($rule['period_to']-$rule['period_from']+1),'unplaced_before'=>count($original['unplaced']),'unplaced_after'=>count($candidate['unplaced'])];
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

