<?php
/** Pure preparation: no storage access or changes to lesson positions. */
require_once __DIR__.'/timetable_editor_ai.php';
function tte_exam_prepare(array $post,array $data,array $assignments,string $csrf):array{
    tte_ai_context($post,$data,$assignments,$csrf);
    $rules=array_values((array)($data['exam_sessions']??[]));$operation=$post['exam_action']??'';
    if($operation==='add'){
        if(($post['confirm_exam']??'')!=='1')throw new RuntimeException('Hãy xác nhận đây là buổi kiểm tra đồng loạt, không phải phân công coi thi.');
        $subject=$post['exam_subject']??null;$knownSubjects=array_values(array_unique(array_column($assignments,'subject')));
        if(!is_string($subject)||!in_array($subject,$knownSubjects,true))throw new RuntimeException('Môn kiểm tra không thuộc phân công hiện tại.');
        $day=filter_var($post['exam_day']??null,FILTER_VALIDATE_INT);$session=$post['exam_session']??'';
        $from=filter_var($post['exam_from']??null,FILTER_VALIDATE_INT);$to=filter_var($post['exam_to']??null,FILTER_VALIDATE_INT);
        if(!in_array($day,(array)$data['settings']['days'],true)||!in_array($session,['Sáng','Chiều'],true))throw new RuntimeException('Thứ hoặc buổi kiểm tra không hợp lệ.');
        $max=(int)$data['settings'][$session==='Sáng'?'morning_periods':'afternoon_periods'];
        if($from===false||$to===false||$from<1||$to<$from||$to>$max||$to>8)throw new RuntimeException('Khoảng tiết kiểm tra không thuộc buổi đã chọn.');
        $classes=$post['exam_classes']??[];
        if(!is_array($classes)||count($classes)>200||count(array_filter($classes,'is_string'))!==count($classes))throw new RuntimeException('Danh sách lớp không hợp lệ.');
        $classes=array_values(array_unique($classes));sort($classes,SORT_NATURAL);
        $allowed=array_column(array_filter($assignments,fn($a)=>$a['subject']===$subject),'class');
        if(count($classes)<2||array_diff($classes,$allowed))throw new RuntimeException('Chọn ít nhất hai lớp có phân công môn kiểm tra.');
        $rule=['enabled'=>true,'subject'=>$subject,'day'=>$day,'session'=>$session,'period_from'=>$from,'period_to'=>$to,'classes'=>$classes];
        $rule['id']=hash('sha256',json_encode($rule,JSON_UNESCAPED_UNICODE));
        $rules=array_values(array_filter($rules,fn($r)=>($r['id']??'')!==$rule['id']));
        if(count($rules)>=20)throw new RuntimeException('Tối đa 20 cấu hình kiểm tra trong một phiên bản tuần.');
        $rules[]=$rule;
    }elseif($operation==='delete'){
        $id=$post['exam_id']??'';if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/',$id))throw new RuntimeException('Cấu hình kiểm tra không hợp lệ.');
        $rules=array_values(array_filter($rules,fn($r)=>($r['id']??'')!==$id));
        if(count($rules)===count((array)($data['exam_sessions']??[])))throw new RuntimeException('Cấu hình đã được thay đổi. Hãy tải lại trang.');
    }else throw new RuntimeException('Thao tác kiểm tra không hợp lệ.');
    $copy=$data;$copy['exam_sessions']=$rules;
    foreach($copy['plans']as$i=>$plan){
        $entries=(array)($plan['entries']??[]);
        foreach($entries as$j=>$a)foreach(array_slice($entries,$j+1)as$b)if(($a['teacher']??'')===($b['teacher']??'')&&ttb_exam_overlap_allowed($data,$a,$b)&&!ttb_exam_overlap_allowed($copy,$a,$b))throw new RuntimeException('Chưa tắt chế độ: vẫn còn các lớp kiểm tra cùng giờ dùng ngoại lệ này. Hãy chuyển các tiết đó trước.');
        $before=ttb_ai_errors($data,$assignments,$plan);$after=ttb_ai_errors($copy,$assignments,$plan);
        if(array_diff($after,$before))throw new RuntimeException('Chưa tắt chế độ: lịch còn tiết chỉ hợp lệ trong buổi kiểm tra. Hãy chuyển các tiết đó trước.');
        $copy['plans'][$i]['errors']=$after;
    }
    return $copy;
}
