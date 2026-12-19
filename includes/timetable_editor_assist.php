<?php
/** Context and deterministic commands. Produces intents only; existing preview/apply validates them. */
function tte_assist_context(array $post,array $assignments,array $plan): array {
    $scope=$post['ai_scope']??'screen';
    if(!in_array($scope,['screen','school'],true))throw new RuntimeException('Phạm vi trợ lý không hợp lệ.');
    $view=[];
    if($scope==='screen'){
        $mode=$post['ai_view_mode']??'';
        if($mode==='class'&&($post['ai_view_class']??'')!=='')$view=ttb_ai_selector(['class'=>$post['ai_view_class']],$assignments);
        if($mode==='teacher'&&($post['ai_view_teacher']??'')!=='')$view=ttb_ai_selector(['teacher'=>$post['ai_view_teacher']],$assignments);
    }
    $selected=null;$id=$post['ai_selected_id']??'';
    if(!is_string($id))throw new RuntimeException('Tiết đang chọn không hợp lệ.');
    if($id!==''){
        foreach($plan['entries']??[]as $entry)if(($entry['activity_id']??'')===$id&&ttb_ai_entry_matches($entry,$view)){$selected=$entry;break;}
        if(!$selected)throw new RuntimeException('Tiết đã chọn không còn trong phạm vi đang xem. Hãy chọn lại.');
    }
    return ['selector'=>$view,'selected'=>$selected];
}
function tte_assist_scope(string $suffix,array $view,array $assignments): array {
    $suffix=trim($suffix);
    if($suffix==='')return $view;
    if($suffix==='toan truong')return [];
    if(preg_match('/^lop (.+)$/',$suffix,$m))return ttb_ai_selector(['class'=>$m[1]],$assignments);
    if(preg_match('/^(?:giao vien|gv|co|thay) (.+)$/',$suffix,$m))return ttb_ai_selector(['teacher'=>$m[1]],$assignments);
    throw new RuntimeException('Hãy ghi rõ lớp, giáo viên hoặc toàn trường.');
}
function tte_assist_interpret(string $text,array $post,array $assignments,array $plan): array {
    $context=tte_assist_context($post,$assignments,$plan);$view=$context['selector'];
    $normal=trim(ttb_ai_normalize($text)," .!?\t\r\n");
    if(preg_match('/^(?:hay )?(?:kiem tra(?: loi)?(?: tkb| lich| thoi khoa bieu)?|chan doan(?: tkb| lich)?)$/',$normal))return ['action'=>'check'];
    if(preg_match('/^(?:hay )?(?:xep|sap xep)(?: cac)? tiet(?: con)? (?:thieu|chua xep|chua sap)(?:(?: cho| cua)? (lop .+|(?:giao vien|gv|co|thay) .+|toan truong))?$/',$normal,$m)){
        $selector=tte_assist_scope($m[1]??'',$view,$assignments);
        return ['action'=>'fill','scope'=>$selector?'selection':'school','selector'=>$selector];
    }
    if(preg_match('/^(?:hay )?(?:giam (?:cac )?tiet trong(?: giua buoi)?|gom tiet)(?:(?: cho| cua)? ((?:giao vien|gv|co|thay) .+|toan truong))?$/',$normal,$m)){
        $selector=tte_assist_scope($m[1]??'',$view,$assignments);
        if(isset($selector['class']))throw new RuntimeException('Giảm tiết trống cần chọn GV trong chế độ GV ↔ Lớp, hoặc ghi rõ “Giảm tiết trống cho giáo viên [họ tên]” / “cho toàn trường”.');
        return ['action'=>'optimize_gaps','scope'=>$selector?'selection':'school','selector'=>$selector];
    }
    if(preg_match('/^chuyen tiet ([1-8]) (sang|chieu) thu ([2-7]) (?:sang|qua|den) tiet ([1-8]) (sang|chieu) thu ([2-7])$/',$normal,$m)){
        if(!$view)throw new RuntimeException('Hãy chọn một lớp/GV, hoặc ghi rõ lớp/GV trong yêu cầu chuyển tiết.');
        return ['action'=>'move','selector'=>$view+['period'=>(int)$m[1],'session'=>$m[2]==='sang'?'Sáng':'Chiều','day'=>(int)$m[3]],'target'=>['period'=>(int)$m[4],'session'=>$m[5]==='sang'?'Sáng':'Chiều','day'=>(int)$m[6]]];
    }
    if(preg_match('/^chuyen tiet nay (?:sang|qua|den) tiet ([1-8]) (sang|chieu) thu ([2-7])$/',$normal,$m)){
        $entry=$context['selected'];if(!$entry)throw new RuntimeException('Hãy bấm chọn tiết trên bảng trước khi dùng “tiết này”.');
        if(count($entry['classes']??[])!==1)throw new RuntimeException('Tiết ghép nhiều lớp cần dùng Chuyển lịch theo phạm vi.');
        return ['action'=>'move','selector'=>['class'=>$entry['classes'][0],'teacher'=>$entry['teacher'],'subject'=>$entry['subject'],'day'=>(int)$entry['day'],'session'=>$entry['session'],'period'=>(int)$entry['period']],'target'=>['period'=>(int)$m[1],'session'=>$m[2]==='sang'?'Sáng':'Chiều','day'=>(int)$m[3]]];
    }
    // Pass bounded current context to the provider; never execute provider text as code.
    $intent=ttb_ai_interpret($text,$assignments,['selector'=>$view,'selected'=>$context['selected']?array_intersect_key($context['selected'],array_flip(['subject','classes','teacher','day','session','period'])):null]);
    if(in_array($intent['action']??'',['move','swap','fill','optimize_gaps'],true)&&is_array($intent['selector']??[])){
        $selector=ttb_ai_selector($intent['selector']??[],$assignments);
        $explicitSchool=str_contains($normal,'toan truong');
        if(!$explicitSchool&&!isset($selector['class'])&&!isset($selector['teacher']))$intent['selector']=$selector+$view;
    }
    return $intent;
}
