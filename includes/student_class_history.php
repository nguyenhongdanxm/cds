<?php
/** Effective-dated class membership; embedded in the existing student raw_json. */
function csdl_class_today(): string { return (new DateTimeImmutable('today',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d'); }
function csdl_class_date(string $date): bool {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Asia/Ho_Chi_Minh'));
    return $d && $d->format('Y-m-d')===$date && $date>='2000-01-01' && $date<='2100-12-31';
}
function csdl_class_version(array $student): string { return hash('sha256',json_encode([$student['id']??'', $student['class_history']??[], $student['class_history_cancellations']??[], $student['class_id']??''],JSON_UNESCAPED_UNICODE)); }
function csdl_student_class_on(array $student,string $date): array {
    $history=(array)($student['class_history']??[]);
    if(!$history)return $student;
    $first=$history[0];$id=$first['from_id'];$name=$first['from_name'];
    foreach($history as $event){if($event['effective_date']>$date)break;$id=$event['to_id'];$name=$event['to_name'];}
    $student['class_id']=$id;$student['class_name']=$name;return $student;
}
function csdl_student_class_plan(array $student,array $target,string $date,string $reason='',string $actor=''): array {
    if(!csdl_class_date($date))throw new RuntimeException('Ngày hiệu lực chuyển lớp không hợp lệ.');
    if(empty($target['id'])||empty($target['active']))throw new RuntimeException('Lớp đến không tồn tại hoặc đã ngừng hoạt động.');
    if(!empty($student['admission_date'])&&$date<$student['admission_date'])throw new RuntimeException('Ngày chuyển không được trước ngày nhập trường.');
    if(!empty($student['departure_date'])&&$date>$student['departure_date'])throw new RuntimeException('Ngày chuyển không được sau ngày rời trường.');
    $history=(array)($student['class_history']??[]);$last=$history?end($history):null;
    if($last&&$date<=$last['effective_date'])throw new RuntimeException('Ngày chuyển mới phải sau lần chuyển gần nhất ('.$last['effective_date'].').');
    $from=$last?['id'=>$last['to_id'],'name'=>$last['to_name']]:['id'=>$student['class_id']??'','name'=>$student['class_name']??''];
    if($from['id']===$target['id'])throw new RuntimeException('Lớp đến trùng lớp đang theo học hoặc đã lên lịch.');
    $history[]=['from_id'=>$from['id'],'from_name'=>$from['name'],'to_id'=>$target['id'],'to_name'=>$target['name'],'effective_date'=>$date,'reason'=>mb_substr(trim($reason),0,500),'by'=>$actor,'recorded_at'=>date('c')];
    $student['class_history']=$history;return csdl_student_class_on($student,csdl_class_today());
}
/** Hủy lịch chuyển lớp cuối cùng khi ngày hiệu lực chưa đến; giữ dấu vết kiểm tra. */
function csdl_student_class_cancel_future(array $student,string $actor=''): array {
    $history=(array)($student['class_history']??[]);
    $last=$history?end($history):null;
    if(!is_array($last)||!csdl_class_date((string)($last['effective_date']??''))||$last['effective_date']<=csdl_class_today()){
        throw new RuntimeException('Chỉ được hủy lịch chuyển lớp cuối cùng chưa đến ngày hiệu lực.');
    }
    array_pop($history);
    $student['class_history']=$history;
    $student['class_history_cancellations'][]=[
        'effective_date'=>$last['effective_date'],
        'from_id'=>$last['from_id']??'',
        'from_name'=>$last['from_name']??'',
        'to_id'=>$last['to_id']??'',
        'to_name'=>$last['to_name']??'',
        'reason'=>$last['reason']??'',
        'cancelled_at'=>(new DateTimeImmutable('now',new DateTimeZone('Asia/Ho_Chi_Minh')))->format(DateTimeInterface::ATOM),
        'cancelled_by'=>$actor,
    ];
    return csdl_student_class_on($student,csdl_class_today());
}
function csdl_student_class_period(array $student,string $from,string $to): array {
    $dates=[$from];foreach((array)($student['class_history']??[])as$event)if($event['effective_date']>$from&&$event['effective_date']<=$to)$dates[]=$event['effective_date'];
    $rows=[];foreach($dates as$date){$row=csdl_student_class_on($student,$date);$rows[$row['class_id']??$row['class_name']??'']=$row;}return array_values($rows);
}
function csdl_student_in_class_on(array $student,string $class,string $date): bool {
    return empty($student['class_history']) || (csdl_student_class_on($student,$date)['class_name']??'')===$class;
}
