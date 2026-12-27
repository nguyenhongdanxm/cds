<?php
/** Read-only explanation of the same validators used by the timetable editor. */
function tte_diagnostic_slot(array $entry):string {
    if(!isset($entry['day'],$entry['session'],$entry['period']))return 'Chưa xếp';
    return ((int)$entry['day']===8?'Chủ nhật':'Thứ '.(int)$entry['day']).' · '.$entry['session'].' · Tiết '.(int)$entry['period'];
}
function tte_diagnostic_model(array $data,array $plan,array $activities):array {
    $rules=[];foreach($activities as $a)$rules[(string)$a['id']]=$a;
    $entries=[];foreach((array)($plan['entries']??[])as $e)$entries[]=array_merge($rules[(string)($e['activity_id']??'')]??[],$e);
    $pending=[];foreach((array)($plan['unplaced']??[])as $e){$id=(string)($e['id']??$e['activity_id']??'');$pending[]=array_merge($rules[$id]??[],$e,['activity_id'=>$id]);}
    $live=array_merge(ttb_validate_entries($entries,$activities,$data),ttb_subject_constraint_errors($data,$entries));
    $contexts=[];
    $put=static function(string $message,string $kind,array $rows,string $advice,string $panel)use(&$contexts):void{
        if(!isset($contexts[$message]))$contexts[$message]=['kind'=>$kind,'lessons'=>[],'advice'=>$advice,'panel'=>$panel];
        foreach($rows as $row){$key=(string)($row['activity_id']??$row['id']??'').'|'.tte_diagnostic_slot($row);$contexts[$message]['lessons'][$key]=$row;}
    };
    $pairs=[];foreach($entries as $e)if(!empty($e['pair_id']))$pairs[(string)$e['pair_id']][]=$e;
    foreach($pairs as $id=>$rows){
        $incomplete=count($rows)!==2;
        $split=!$incomplete&&($rows[0]['day']!==$rows[1]['day']||$rows[0]['session']!==$rows[1]['session']||abs((int)$rows[0]['period']-(int)$rows[1]['period'])!==1);
        if(!$incomplete&&!$split)continue;
        $message=$incomplete?'Cặp tiết liền nhau chưa đủ: '.$id:'Hai tiết bắt buộc liền nhau đã bị tách: '.$rows[0]['subject'].' '.implode('+',(array)$rows[0]['classes']);
        foreach($pending as $e)if(($e['pair_id']??'')===$id)$rows[]=$e;
        $put($message,'pair',$rows,$incomplete?'Đối chiếu kho Tiết chưa sắp và Khối lượng để xếp đủ hai tiết của cặp vào cùng buổi, liền nhau. Không tăng số tiết nếu phân công đã đủ.':'Đưa hai tiết được liệt kê về cùng ngày, cùng buổi và hai vị trí liền nhau. Có thể đưa cả hai về kho chưa sắp rồi xếp lại; kiểm tra tiết cố định trước. Nếu không cần cặp liền, điều chỉnh đúng phân công ở Ràng buộc.','double');
    }
    $classes=[];$teachers=[];$rooms=[];
    foreach($entries as $e){
        $slot=ttb_slot_key((int)$e['day'],(string)$e['session'],(int)$e['period']);
        foreach((array)($e['classes']??[])as $cn)$classes[$cn.'|'.$slot][]=$e;
        $teachers[(string)($e['teacher']??'').'|'.$slot][]=$e;
        $room=ttb_entry_room($data,$e);if($room!=='')$rooms[$room.'|'.$slot][]=$e;
        $rule=$rules[(string)($e['activity_id']??'')]??[];
        $label=(string)($e['subject']??'').' '.implode('+',(array)($e['classes']??[]));
        if(!empty($rule['fixed_day']))$put('Tiết cố định đã bị chuyển sai vị trí: '.$label,'fixed',[$e],'Đưa tiết về vị trí cố định đã khai báo: '.tte_diagnostic_slot(['day'=>$rule['fixed_day'],'session'=>$rule['fixed_session']?:$e['session'],'period'=>$rule['fixed_period']?:$e['period']]).'. Nếu lịch cố định thay đổi, sửa tại Ràng buộc → Tiết giảng.','fixed');
        $key=['day'=>(int)$e['day'],'session'=>(string)$e['session'],'period'=>(int)$e['period'],'key'=>$slot];
        if(ttb_slot_unavailable($data,$e,$key)){
            $message='Ô bận/không học: '.$label.' · '.($e['teacher']??'').' tại '.tte_diagnostic_slot($e);$live[]=$message;
            $put($message,'busy',[$e],'Chuyển tiết sang ô được phép; đối chiếu cả Giáo viên/lớp bận và Ngày, buổi học ở đúng phạm vi trường, khối hoặc lớp.','calendar');
        }
        if(!empty($plan['manual_mode'])&&!in_array($e['day'].'|'.$e['session'],(array)($plan['manual_open_sessions']??[]),true)){
            $message='Tiết nằm trong buổi không học của phương án thủ công: '.$label.' · '.tte_diagnostic_slot($e);$live[]=$message;
            $put($message,'busy',[$e],'Chuyển sang buổi đã mở trong phương án này, hoặc kiểm tra và mở đúng buổi thực tế có học trước khi xếp.','calendar');
        }
        $window=(!empty($e['allowed_session'])&&$e['session']!==$e['allowed_session'])||(!empty($e['allowed_period_from'])&&(int)$e['period']<(int)$e['allowed_period_from'])||(!empty($e['allowed_period_to'])&&(int)$e['period']>(int)$e['allowed_period_to']);
        if($window){$message='Ngoài khung được phép của môn: '.$label.' · '.tte_diagnostic_slot($e);$live[]=$message;$put($message,'subject',[$e],'Chuyển về buổi và khoảng tiết được phép, hoặc đối chiếu cấu hình tại Ràng buộc → Môn học.','subject');}
        foreach((array)($e['sequence_rules']??[])as $sequence){
            $message='Thứ tự môn '.implode(' → ',(array)($sequence['subjects']??[])).' chưa đúng';$related=[];
            foreach($entries as $other)foreach((array)($other['sequence_rules']??[])as $r)if(($r['id']??'')===($sequence['id']??'')&&array_intersect((array)($sequence['classes']??[]),(array)($other['classes']??[])))$related[]=$other;
            $put($message,'sequence',$related,'Sắp lại các môn theo thứ tự hiển thị trong thông báo; kiểm tra đúng phạm vi lớp/khối của quy tắc trước khi thay đổi.','sequence');
        }
    }
    foreach(['class'=>$classes,'teacher'=>$teachers,'room'=>$rooms]as $kind=>$groups)foreach($groups as $rows){
        if(count($rows)<2)continue;$e=$rows[0];$slot=ttb_slot_key((int)$e['day'],(string)$e['session'],(int)$e['period']);
        if($kind==='class'){foreach((array)$e['classes']as $cn){$same=array_values(array_filter($rows,fn($r)=>in_array($cn,(array)$r['classes'],true)));if(count($same)>1)$put('Trùng lớp '.$cn.' tại '.$slot,'class',$same,'Lớp có nhiều tiết trong cùng ô. Chuyển một tiết sang ô trống hợp lệ hoặc đổi chỗ; đối chiếu giáo viên và phòng của cả hai tiết.','class');}}
        elseif($kind==='teacher')$put('Trùng giáo viên '.$e['teacher'].' tại '.$slot,'teacher',$rows,'Chuyển một tiết sang giờ giáo viên rảnh hoặc đổi chỗ phù hợp. Nếu đây là kiểm tra đồng loạt, chỉ khai báo ngoại lệ đúng môn, buổi và lớp; vẫn phải bố trí coi thi riêng.','availability');
        else $put('Trùng phòng '.ttb_entry_room($data,$e).' tại '.str_replace('|',' · ',$slot),'room',$rows,'Đổi phòng phù hợp hoặc chuyển một tiết sang giờ phòng rảnh. Kiểm tra lại phòng của tất cả lớp ghép.','room');
    }
    foreach($entries as $e)foreach((array)($e['classes']??[])as $cn){
        $limits=ttb_subject_limits($data,(string)$e['subject']);$related=array_values(array_filter($entries,fn($r)=>($r['subject']??'')===$e['subject']&&in_array($cn,(array)($r['classes']??[]),true)));
        foreach(['daily'=>'tiết/ngày','session'=>'tiết/buổi']as $limit=>$unit)$put('Vượt '.$limits[$limit].' '.$unit.': '.$e['subject'].' lớp '.$cn,'subject',$related,'Phân bố bớt tiết môn này sang ngày hoặc buổi khác; đối chiếu giới hạn môn và ngoại lệ đã được duyệt tại Ràng buộc → Môn học.','subject');
    }
    $issues=[];
    foreach(array_values(array_unique($live))as $message){
        $item=$contexts[$message]??['kind'=>'other','lessons'=>[],'advice'=>'Đối chiếu nội dung với Ràng buộc và phương án hiện tại. Nếu lỗi thiếu tiết, xem cả kho Tiết chưa sắp và Khối lượng; chưa có đủ thông tin để đề xuất vị trí cụ thể.','panel'=>'summary'];
        $item['message']=preg_replace_callback('/ tại (\d+)(?:\|| · )(Sáng|Chiều)(?:\|| · )(\d+)$/u',static fn($m)=>' tại '.tte_diagnostic_slot(['day'=>(int)$m[1],'session'=>$m[2],'period'=>(int)$m[3]]),$message);$item['id']='issue-'.substr(hash('sha256',$message),0,16);$item['lessons']=array_values($item['lessons']);$item['classes']=[];$item['teachers']=[];
        foreach($item['lessons']as $row){$item['classes']=array_merge($item['classes'],(array)($row['classes']??[]));$item['teachers'][]=(string)($row['teacher']??'');}
        $item['classes']=array_values(array_unique($item['classes']));$item['teachers']=array_values(array_filter(array_unique($item['teachers'])));
        if($item['kind']==='pair'&&str_starts_with($message,'Cặp tiết liền nhau chưa đủ: '))$item['message']='Cặp tiết liền nhau chưa đủ: '.($item['lessons'][0]['subject']??'Môn học').' '.implode('+',$item['classes']);
        $issues[]=$item;
    }
    return ['issues'=>$issues,'cached'=>array_values(array_diff(array_unique((array)($plan['errors']??[])),array_unique($live))),'placed'=>count($entries),'unplaced'=>count($pending)];
}
