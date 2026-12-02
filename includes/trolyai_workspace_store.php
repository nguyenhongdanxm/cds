<?php
/**
 * Personal TrolyAI workspace. Does not read or modify CDS school records.
 * Stored under the existing data/ directory, blocked by the CDS .htaccess.
 */
function cds_tw_empty(): array {
    return ['version'=>1, 'tasks'=>[], 'notes'=>[], 'history'=>[]];
}
function cds_tw_text($value, int $limit, string $label): string {
    if (!is_string($value)) throw new InvalidArgumentException($label.' không hợp lệ.');
    $value=trim($value);
    if (function_exists('mb_strlen') ? mb_strlen($value,'UTF-8')>$limit : strlen($value)>$limit*4)
        throw new InvalidArgumentException($label.' quá dài.');
    return $value;
}
function cds_tw_apply(array $state,string $action,array $p): array {
    $state=array_merge(cds_tw_empty(),$state);
    $state['tasks']=array_values(array_filter((array)$state['tasks'],'is_array'));
    $state['notes']=array_values(array_filter((array)$state['notes'],'is_array'));
    $state['history']=array_values(array_filter((array)$state['history'],'is_array'));
    if ($action==='list') return $state;
    $id=cds_tw_text($p['id']??'',80,'Mã mục');
    if ($action==='task.create') {
        $title=cds_tw_text($p['title']??'',180,'Tên công việc');
        if ($title==='') throw new InvalidArgumentException('Hãy nhập tên công việc.');
        if (count($state['tasks'])>=150) throw new InvalidArgumentException('Đã đạt giới hạn 150 công việc.');
        array_unshift($state['tasks'],[
            'id'=>bin2hex(random_bytes(12)), 'title'=>$title,
            'status'=>'open', 'created_at'=>gmdate('c'), 'updated_at'=>gmdate('c'),
        ]);
    } elseif ($action==='task.update' || $action==='task.delete') {
        $found=false;
        foreach($state['tasks'] as $i=>$task) {
            if (!hash_equals((string)($task['id']??''),$id)) continue;
            $found=true;
            if ($action==='task.delete') array_splice($state['tasks'],$i,1);
            else {
                $status=(string)($p['status']??'');
                if (!in_array($status,['open','done'],true)) throw new InvalidArgumentException('Trạng thái không hợp lệ.');
                $state['tasks'][$i]['status']=$status;
                $state['tasks'][$i]['updated_at']=gmdate('c');
            }
            break;
        }
        if (!$found) throw new InvalidArgumentException('Không tìm thấy công việc.');
    } elseif ($action==='note.create') {
        $title=cds_tw_text($p['title']??'',180,'Tiêu đề ghi chú');
        $body=cds_tw_text($p['content']??'',12000,'Nội dung ghi chú');
        if ($title===''||$body==='') throw new InvalidArgumentException('Nhập tiêu đề và nội dung ghi chú.');
        if (count($state['notes'])>=100) throw new InvalidArgumentException('Đã đạt giới hạn 100 ghi chú.');
        array_unshift($state['notes'],['id'=>bin2hex(random_bytes(12)),'title'=>$title,
            'content'=>$body,'created_at'=>gmdate('c')]);
     } elseif ($action==='history.create') {
        $prompt=cds_tw_text($p['prompt']??'',12000,'Yêu cầu');
        $answer=cds_tw_text($p['answer']??'',24000,'Kết quả');
        if($prompt===''||$answer==='') throw new InvalidArgumentException('Thiếu nội dung hội thoại.');
        array_unshift($state['history'],['id'=>bin2hex(random_bytes(12)),'prompt'=>$prompt,'answer'=>$answer,'created_at'=>gmdate('c')]);
        $state['history']=array_slice($state['history'],0,15);
    } elseif ($action==='history.delete') {
        $state['history']=array_values(array_filter($state['history'],static fn($h)=>($h['id']??'')!==$id));
    } elseif ($action==='note.delete') {
        $found=false;
        foreach($state['notes'] as $i=>$note) if(hash_equals((string)($note['id']??''),$id)){
            array_splice($state['notes'],$i,1);$found=true;break;
        }
        if(!$found) throw new InvalidArgumentException('Không tìm thấy ghi chú.');
    } else throw new InvalidArgumentException('Tác vụ không được hỗ trợ.');
    return $state;
}
function cds_tw_run(array $user,string $action,array $p): array {
    $identity=trim((string)($user['id']??''));
    if ($identity==='') $identity=trim((string)($user['username']??''));
    if ($identity==='') throw new RuntimeException('Không xác định được tài khoản CDS.');
    if (!defined('DATA_PATH')) throw new RuntimeException('Chưa cấu hình kho dữ liệu.');
    $dir=DATA_PATH.'/trolyai_workspace';
    if (!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir)) throw new RuntimeException('Không tạo được kho riêng.');
    $path=$dir.'/'.hash('sha256','cds-trolyai-v1:'.$identity).'.json';
    $fp=@fopen($path,'c+');
    if (!$fp) throw new RuntimeException('Không mở được kho dữ liệu.');
    try {
        if (!flock($fp,LOCK_EX)) throw new RuntimeException('Không khóa được kho dữ liệu.');
        rewind($fp);$raw=stream_get_contents($fp,1048577);
        if ($raw===false || strlen($raw)>1048576) throw new RuntimeException('Kho dữ liệu vượt giới hạn an toàn.');
        $state=$raw!==''?json_decode($raw,true):cds_tw_empty();
        if(!is_array($state)) throw new RuntimeException('Kho dữ liệu không hợp lệ; không ghi đè.');
        $state=cds_tw_apply($state,$action,$p);
        if($action!=='list'){
            $serialized=json_encode($state,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            if(strlen($serialized)>1048576) throw new InvalidArgumentException('Kho dữ liệu vượt 1 MB.');
            rewind($fp);ftruncate($fp,0);
            if(fwrite($fp,$serialized)!==strlen($serialized)) throw new RuntimeException('Không ghi đủ dữ liệu.');
            fflush($fp);
        }
        flock($fp,LOCK_UN);
        return $state;
    } finally { fclose($fp); }
}
