<?php
require_once __DIR__.'/staff_identity.php';
/** NĐ 233: monthly workflow. Stored separately from legacy teacher evaluations. */
function se_text($value,int $limit=4000):string{if(!is_scalar($value)&&$value!==null)throw new RuntimeException('Nội dung không hợp lệ.');$s=trim((string)$value);if(strlen($s)>$limit)throw new RuntimeException('Nội dung quá dài.');return $s;}
function se_month(string $month):string{if(!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$month))throw new RuntimeException('Tháng không hợp lệ.');return $month;}
function se_date(string $date):string{$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);if(!$d||$d->format('Y-m-d')!==$date)throw new RuntimeException('Ngày không hợp lệ.');return $date;}
function se_uid(array $user):string{return (string)($user['id']??'');}
function se_readonly(array $user):bool{return ($user['role']??'')==='viewer';}
function se_admin(array $user):bool{return !se_readonly($user)&&($user['role']??'')==='admin';}
function se_defaults():array{
 $common=[['id'=>'A1','group'=>'A','name'=>'Phẩm chất chính trị, đạo đức; kỷ luật, kỷ cương','max'=>10,'guide'=>'Chấp hành chủ trương, pháp luật, phân công và nội quy; đạo đức nghề nghiệp, trung thực, đoàn kết; phòng chống tiêu cực, lãng phí; khắc phục hạn chế; kê khai tài sản khi thuộc đối tượng; báo cáo chính xác. Chấm theo mức đạt và minh chứng trong quy chế.'],['id'=>'A2','group'=>'A','name'=>'Năng lực, trách nhiệm, thái độ phục vụ và phối hợp','max'=>15,'guide'=>'Năng lực đáp ứng vị trí; cập nhật chuyên môn, ứng dụng công nghệ; trách nhiệm thực hiện công việc thường xuyên/đột xuất; ứng xử và phối hợp, phục vụ người học.'],['id'=>'A3','group'=>'A','name'=>'Đổi mới, chủ động, chịu trách nhiệm','max'=>5,'guide'=>'Chủ động xử lý công việc trong thẩm quyền; giải pháp cải tiến có kết quả; nhận trách nhiệm và sửa sai. Không bắt buộc mỗi tháng có sáng kiến/giấy khen.']];
 $regular=[['id'=>'B1','group'=>'B','name'=>'Số lượng, khối lượng nhiệm vụ','max'=>25,'guide'=>'Đối chiếu sản phẩm và khối lượng được giao/điều chỉnh đã xác nhận; công việc nhiều tháng tính theo mốc tháng, không tính trùng.'],['id'=>'B2','group'=>'B','name'=>'Chất lượng, hiệu quả sản phẩm','max'=>30,'guide'=>'Đối chiếu yêu cầu chất lượng khi giao việc và kết quả nghiệm thu; nộp tệp không đồng nghĩa chất lượng đạt.'],['id'=>'B3','group'=>'B','name'=>'Tiến độ thực hiện','max'=>15,'guide'=>'Đối chiếu ngày hoàn thành với hạn được phê duyệt; xem xét điều chỉnh và trường hợp đặc biệt theo quy chế.']];
 $manager=$regular;$manager[0]['max']=15;$manager[1]['max']=20;$manager[2]['max']=10;
 foreach([['B4','Kết quả lĩnh vực/đơn vị phụ trách',10],['B5','Tổ chức triển khai, kiểm tra và xử lý vướng mắc',10],['B6','Tập hợp, phối hợp và đoàn kết',5]]as$r)$manager[]=['id'=>$r[0],'group'=>'B','name'=>$r[1],'max'=>$r[2],'guide'=>'Đối chiếu nhiệm vụ quản lý, kết quả xác nhận và minh chứng theo quy chế, phân cấp thực tế.'];
 return ['revision'=>0,'versions'=>[],'assignments'=>[],'options'=>[],'template'=>['id'=>'draft','active'=>false,'decision'=>'','effective'=>'','profiles'=>['regular'=>array_merge($common,$regular),'manager'=>array_merge($common,$manager)]]];
}
/** Tùy chọn vận hành của trường; không thuộc bộ tiêu chí nên không tạo phiên bản mới. */
function se_options(array $config):array{return array_replace(['cycle'=>'month','year_start'=>1,'viewer_read'=>false,'short_form'=>false],is_array($config['options']??null)?$config['options']:[]);}
function se_period_end(string $month,string $cycle):string{se_month($month);if($cycle!=='quarter')return $month;return substr($month,0,5).sprintf('%02d',(int)ceil((int)substr($month,5,2)/3)*3);}
/** Các tháng mà một kỳ đánh giá bao phủ. */
function se_period_months(string $month,string $cycle):array{if($cycle!=='quarter')return[$month];$end=se_period_end($month,$cycle);$m=(int)substr($end,5,2);return array_map(fn($x)=>substr($end,0,5).sprintf('%02d',$x),[$m-2,$m-1,$m]);}
function se_period_label(string $month,string $cycle):string{return $cycle==='quarter'?'Quý '.['I','II','III','IV'][(int)substr(se_period_end($month,$cycle),5,2)/3-1].'/'.substr($month,0,4):'Tháng '.substr($month,5,2).'/'.substr($month,0,4);}
function se_next_month(string $month,int $step=1):string{return date('Y-m',strtotime($month.'-01 '.($step<0?'-':'+').abs($step).' month'));}
function se_profile_meta(array $template,string $profile):array{
 $default=['regular'=>['name'=>'Viên chức không quản lý','group'=>'Không quản lý','manager'=>false],'manager'=>['name'=>'Viên chức quản lý','group'=>'Quản lý','manager'=>true]];
 return array_replace($default[$profile]??['name'=>$profile,'group'=>$profile,'manager'=>false],$template['profile_meta'][$profile]??[]);
}
function se_metric(array $criterion):string{return (string)($criterion['metric']??(['B1'=>'quantity','B2'=>'quality','B3'=>'progress'][$criterion['id']]??''));}
/** Gợi ý điểm từ nhiệm vụ đã giao và nghiệm thu; chỉ để tham khảo, người chấm quyết định. */
function se_task_suggestions(array $record):array{
 $all=$done=$quality=$graded=$ontime=0.0;
 foreach($record['tasks']??[]as$t){if(!empty($t['cancelled'])||empty($t['assigned']))continue;$w=(float)($t['weight']??1);$all+=$w;if(empty($t['accepted']))continue;$done+=$w;if(($t['completed']??'')!==''&&$t['completed']<=$t['due'])$ontime+=$w;if(isset($t['quality_pct'])){$quality+=$w*(float)$t['quality_pct']/100;$graded+=$w;}}
 if($all<=0)return[];$rate=['quantity'=>$done/$all,'progress'=>$ontime/$all]+($graded>0?['quality'=>$quality/$graded]:[]);
 $out=[];foreach($record['criteria']as$c){$metric=se_metric($c);if($metric!==''&&isset($rate[$metric]))$out[$c['id']]=round((float)$c['max']*$rate[$metric],2);}return$out;
}
function se_version(array $config,string $month):array{
 $month=se_month($month);$last=date('Y-m-t',strtotime($month.'-01'));$valid=array_filter($config['versions']??[],fn($v)=>!empty($v['active'])&&($v['effective']??'9999')<=$last);
 usort($valid,fn($a,$b)=>strcmp($b['effective'],$a['effective'])?:((int)$b['number']<=>(int)$a['number']));$fallback=$config['template']??se_defaults()['template'];$fallback['active']=false;$fallback['id']='draft';return $valid[0]??$fallback;
}
function se_assignment(array $config,string $staffId):array{return $config['assignments'][$staffId]??['user_id'=>'','reviewer'=>'','approver'=>'','profile'=>'regular','employment'=>'vienchuc','position'=>'','external'=>false];}
function se_own(array $assignment,array $user):bool{return se_uid($user)!==''&&($assignment['user_id']??'')===se_uid($user);}
function se_can_read(array $record,array $user,array $config=[]):bool{
 $id=se_uid($user);$a=$record['assignment']??[];if(se_readonly($user))return se_options($config)['viewer_read']===true;return se_admin($user)||($id!==''&&in_array($id,[$a['user_id']??'',$a['reviewer']??'',$a['approver']??''],true));
}
function se_actor(array $record,array $user,string $role):bool{
 return !se_readonly($user)&&!se_own($record['assignment'],$user)&&se_uid($user)!==''&&($record['assignment'][$role]??'')===se_uid($user);
}
function se_blank(array $staff,string $month,array $config):array{
 $id=se_text($staff['id']??'',100);if($id==='')throw new RuntimeException('Nhân sự thiếu mã.');$a=se_assignment($config,$id);$v=se_version($config,$month);
 return ['revision'=>0,'month'=>se_month($month),'cycle'=>se_options($config)['cycle'],'staff_id'=>$id,'staff_code'=>si_code($staff),'name'=>(string)($staff['name']??''),'team'=>(string)($staff['to_chuyen_mon']??$staff['pccm_group']??''),'assignment'=>$a,'criteria_version'=>$v,'criteria'=>$v['profiles'][$a['profile']??'regular']??$v['profiles']['regular'],'status'=>'draft','tasks'=>[],'self_scores'=>[],'review_scores'=>[],'approved_scores'=>[],'evidence_notes'=>[],'sources'=>[],'strengths'=>'','limits'=>'','explanation'=>'','review_note'=>'','approval_note'=>'','history'=>[]];
}
function se_total(array $scores,array $criteria):?float{$sum=0;foreach($criteria as$c){if(!array_key_exists($c['id'],$scores)||$scores[$c['id']]===null)return null;$sum+=(float)$scores[$c['id']];}return round($sum,2);}
function se_scores($input,array $criteria,bool $required=false):array{
 if(!is_array($input))throw new RuntimeException('Điểm không hợp lệ.');$out=[];
 foreach($criteria as$c){$v=$input[$c['id']]??'';if($v===''){if($required)throw new RuntimeException('Chưa đủ căn cứ chấm: '.$c['name']);$out[$c['id']]=null;continue;}
 if(!is_scalar($v)||!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>(float)$c['max'])throw new RuntimeException('Điểm ngoài giới hạn: '.$c['name']);$out[$c['id']]=round((float)$v,2);}
 return $out;
}
function se_url($value):string{$value=se_text($value,2000);if($value!==''&&(!filter_var($value,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($value,PHP_URL_SCHEME)),['http','https'],true)))throw new RuntimeException('Minh chứng phải là liên kết http/https.');return$value;}
function se_exempt_types():array{return ['om'=>'Nghỉ ốm đau','thaisan'=>'Nghỉ thai sản','khongluong'=>'Nghỉ việc riêng không hưởng lương','chuacongtac'=>'Chưa công tác tại trường','khac'=>'Lý do khác theo quy định'];}
function se_editable(array $r):bool{return in_array($r['status'],['draft','returned'],true);}
class SeValidationException extends RuntimeException{
 public array $issues;
 public function __construct(array $issues){$this->issues=$issues;parent::__construct('Hồ sơ chưa đủ điều kiện gửi. Vui lòng bổ sung các mục được chỉ rõ bên dưới.');}
}
function se_self_editable(array $r):bool{return in_array($r['status'],['draft','returned','submitted'],true);}
function se_required_fields(array $config):array{return se_options($config)['short_form']?['task_summary']:['common_summary','task_summary','strengths','limits'];}
function se_submission_issues(array $r,array $input,array $config=[]):array{
 $issues=[];$add=function(string $field,string $label)use(&$issues){$issues[]=['field'=>$field,'label'=>$label];};
 if($r['month']>date('Y-m'))$add('#se-config-feedback','Chưa đến kỳ đánh giá này; có thể lưu nháp và gửi khi đến kỳ.');
 if(empty($r['assignment']['external'])&&(($r['assignment']['reviewer']??'')===''||($r['assignment']['approver']??'')===''))$add('#se-config-feedback','Chưa phân công người thẩm định hoặc người duyệt. Đề nghị quản trị bổ sung trong Cấu hình.');
 if(empty($r['criteria_version']['active']))$add('#se-config-feedback','Bộ tiêu chí còn dự thảo: cần quản trị kích hoạt quy chế.');
 if(($r['assignment']['employment']??'')==='hopdong'&&empty($r['assignment']['contract_basis']))$add('#se-config-feedback','Chưa có căn cứ áp dụng đánh giá cho lao động hợp đồng.');
 foreach($r['criteria']as$c){$value=$input['scores'][$c['id']]??'';$field='scores['.$c['id'].']';if($value===''||$value===null)$add($field,'Chưa chấm điểm: '.$c['id'].'. '.$c['name']);elseif(!is_scalar($value)||!is_numeric($value)||!is_finite((float)$value)||(float)$value<0||(float)$value>(float)$c['max'])$add($field,'Điểm '.$c['id'].' phải từ 0 đến '.$c['max'].'.');}
 $summary=se_form_summary($r);foreach(['common_summary','task_summary','strengths','limits']as$field)if(array_key_exists($field,$input))$summary[$field]=se_text($input[$field],in_array($field,['common_summary','task_summary'],true)?12000:4000);
 if(($input['form_schema']??'')==='2'||($r['form_schema']??1)===2){foreach(array_intersect_key(['common_summary'=>'Kết quả theo tiêu chí chung (30 điểm)','task_summary'=>'Kết quả thực hiện nhiệm vụ (70 điểm)','strengths'=>'Ưu điểm','limits'=>'Hạn chế và hướng khắc phục (ghi rõ nếu không có)'],array_flip(se_required_fields($config)))as$field=>$label)if(trim($summary[$field])==='')$add($field,'Cần bổ sung: '.$label.'.');}
 else foreach($r['criteria']as$c)if(trim((string)($input['evidence'][$c['id']]??$r['evidence_notes'][$c['id']]??''))==='')$add('evidence['.$c['id'].']','Cần căn cứ/giải trình cho tiêu chí '.$c['id'].'.');
 if(!$r['tasks']&&trim($summary['task_summary'])===''&&trim((string)($input['explanation']??$r['explanation']??''))==='')$add('task_summary','Chưa có kết quả nhiệm vụ; bổ sung công việc hoặc giải trình trường hợp đặc biệt.');
 foreach($r['tasks']as$t)if(empty($t['cancelled'])&&empty($t['assigned']))$add('#se-task-feedback','Nhiệm vụ tự đề xuất chưa được xác nhận: '.$t['title'].'.');
 return array_values($issues);
}
function se_transition(array $record,array $user,string $action,array $input,array $sources=[],array $config=[]):array{
 if(se_readonly($user)||se_uid($user)==='')throw new RuntimeException('Tài khoản chỉ xem không được cập nhật.');
 if(!se_can_read($record,$user,$config))throw new RuntimeException('Hồ sơ ngoài phạm vi được giao.');
 if((string)($input['revision']??'')!==(string)$record['revision'])throw new RuntimeException('Hồ sơ đã thay đổi. Hãy tải lại trước khi lưu.');
 $old=$record;$own=se_own($record['assignment'],$user);$review=se_actor($record,$user,'reviewer');$approve=se_actor($record,$user,'approver');
 if($record['status']==='locked'&&$action!=='reopen')throw new RuntimeException('Kỳ đã khóa, không thể chỉnh sửa.');
 $reason=se_text($input['reason']??'');
 if($record['status']==='exempt'&&$action!=='unexempt')throw new RuntimeException('Kỳ này đang ghi nhận nghỉ theo chế độ.');
 if($action==='apply_config'){
  if(!se_admin($user)||!se_editable($record)||$reason===''||!$config)throw new RuntimeException('Chỉ quản trị được cập nhật cấu hình hồ sơ nháp với lý do.');
  $v=se_version($config,$record['month']);$record['assignment']=se_assignment($config,$record['staff_id']);$record['criteria_version']=$v;$record['criteria']=$v['profiles'][$record['assignment']['profile']]??$v['profiles']['regular'];$shape=fn($rows)=>array_map(fn($c)=>[$c['id'],$c['group'],$c['name'],(float)$c['max']],$rows);if($shape($record['criteria'])!==$shape($old['criteria']))$record['self_scores']=[];$record['review_scores']=[];$record['approved_scores']=[];
 }elseif($action==='reassign'){
  // Chỉ đổi người phụ trách; điểm, tiêu chí và nội dung giữ nguyên.
  if(!se_admin($user)||$reason===''||!$config)throw new RuntimeException('Chỉ quản trị được đổi người phụ trách, cần lý do.');
  $next=se_assignment($config,$record['staff_id']);if(($next['profile']??'regular')!==($record['assignment']['profile']??'regular'))throw new RuntimeException('Mẫu tiêu chí đã đổi; dùng Cập nhật cấu hình cho hồ sơ nháp.');$record['assignment']=$next;
 }elseif($action==='copy_previous'){
  if(!$own||!se_self_editable($record))throw new RuntimeException('Chỉ cá nhân được chép nội dung kỳ trước khi hồ sơ đang mở.');if(!$sources)throw new RuntimeException('Kỳ trước chưa có nội dung để chép.');
  $previous=se_form_summary($sources);foreach(['common_summary','task_summary','strengths','limits']as$field)if(trim((string)($record[$field]??''))==='')$record[$field]=$previous[$field];$record['form_schema']=2;
 }elseif($action==='exempt'){
  $type=se_text($input['exempt_type']??'',30);if(!($review||$approve||(se_admin($user)&&!$own))||!in_array($record['status'],['draft','returned','submitted'],true))throw new RuntimeException('Chỉ người phụ trách hoặc quản trị ghi nhận nghỉ theo chế độ khi hồ sơ đang mở.');
  if(!isset(se_exempt_types()[$type])||$reason==='')throw new RuntimeException('Chọn loại nghỉ và ghi căn cứ.');$record['exempt_type']=$type;$record['exempt_note']=$reason;$record['status']='exempt';
 }elseif($action==='unexempt'){
  if(!($review||$approve||(se_admin($user)&&!$own))||$record['status']!=='exempt'||$reason==='')throw new RuntimeException('Cần đúng người phụ trách và lý do.');unset($record['exempt_type'],$record['exempt_note']);$record['status']='draft';
 }elseif($action==='external_result'){
  // Hồ sơ thuộc cấp trên: chỉ ghi lại kết quả đã có văn bản, không thay thẩm quyền.
  if(empty($record['assignment']['external'])||!($approve||(se_admin($user)&&!$own))||!in_array($record['status'],['submitted','reviewed'],true))throw new RuntimeException('Chỉ người được giao hoặc quản trị ghi kết quả của cấp có thẩm quyền ngoài trường.');
  $decision=se_text($input['decision']??'',500);if($decision==='')throw new RuntimeException('Cần số/ngày văn bản của cấp có thẩm quyền.');
  $record['approved_scores']=se_scores($input['scores']??[],$record['criteria'],true);$record['external_decision']=$decision;$record['approval_note']=trim('Theo '.$decision.'. '.$reason);$record['status']='locked';$record['locked_at']=date('c');$record['locked_by']=se_uid($user);
 }elseif($action==='task_adjust'){
  if(!($review||$approve)||!se_editable($record)||$reason==='')throw new RuntimeException('Chỉ người phụ trách điều chỉnh nhiệm vụ đang mở, cần lý do.');
  $id=se_text($input['task_id']??'',100);if(!isset($record['tasks'][$id]))throw new RuntimeException('Nhiệm vụ không tồn tại.');
  $t=&$record['tasks'][$id];if(!empty($input['cancel'])){$t['cancelled']=true;}else{$t['product']=se_text($input['product']??'',2000);$t['quality']=se_text($input['quality']??'',2000);$t['due']=se_date(se_text($input['due']??'',10));if(!in_array(substr($t['due'],0,7),se_period_months($record['month'],$record['cycle']??'month'),true)||$t['product']===''||$t['quality']==='')throw new RuntimeException('Cần sản phẩm, chất lượng và mốc trong tháng.');$t['accepted']=false;unset($t['acceptance'],$t['accepted_by'],$t['quality_pct']);}$t['adjustment']=$reason;unset($t);
 }elseif($action==='task_add'){
  if(!(($own&&se_self_editable($record))||(($review||$approve)&&se_editable($record))))throw new RuntimeException('Không thể thêm nhiệm vụ ở bước này.');
  $title=se_text($input['title']??'',500);$product=se_text($input['product']??'',2000);$quality=se_text($input['quality']??'',2000);if($title===''||$product===''||$quality==='')throw new RuntimeException('Cần tên nhiệm vụ, sản phẩm và yêu cầu chất lượng.');
  $due=se_date(se_text($input['due']??'',10));if(!in_array(substr($due,0,7),se_period_months($record['month'],$record['cycle']??'month'),true))throw new RuntimeException('Hạn/mốc sản phẩm phải thuộc kỳ đang đánh giá.');
  $weight=$input['weight']??1;if(!is_numeric($weight)||!is_finite((float)$weight)||(float)$weight<=0||(float)$weight>1000)throw new RuntimeException('Khối lượng không hợp lệ.');
  $id=bin2hex(random_bytes(10));$record['tasks'][$id]=['id'=>$id,'title'=>$title,'product'=>$product,'quality'=>$quality,'due'=>$due,'weight'=>(float)$weight,'assigned'=>$review||$approve,'created_by'=>se_uid($user),'result'=>'','url'=>'','completed'=>'','accepted'=>false];
 }elseif($action==='task_result'){
  if(!$own||!se_self_editable($record))throw new RuntimeException('Chỉ cá nhân cập nhật kết quả khi hồ sơ đang mở.');$id=se_text($input['task_id']??'',100);if(!isset($record['tasks'][$id])||!empty($record['tasks'][$id]['cancelled']))throw new RuntimeException('Không tìm thấy nhiệm vụ đang áp dụng.');
  $task=&$record['tasks'][$id];$result=se_text($input['result']??'');$url=se_url($input['url']??'');$completed=se_text($input['completed']??'',10);if($completed!=='')se_date($completed);
  if(($task['result']??'')!==$result||($task['url']??'')!==$url||($task['completed']??'')!==$completed){$task['accepted']=false;unset($task['accepted_by'],$task['acceptance'],$task['quality_pct']);}
  $task['result']=$result;$task['url']=$url;$task['completed']=$completed;unset($task);
 }elseif($action==='task_accept'){
  if(!($review||$approve)||!in_array($record['status'],['draft','returned','submitted'],true))throw new RuntimeException('Không có quyền xác nhận nhiệm vụ ở bước này.');$id=se_text($input['task_id']??'',100);if(!isset($record['tasks'][$id])||!empty($record['tasks'][$id]['cancelled']))throw new RuntimeException('Không tìm thấy nhiệm vụ đang áp dụng.');if($reason==='')throw new RuntimeException('Cần nhận xét xác nhận/nghiệm thu.');
  $task=&$record['tasks'][$id];$task['assigned']=true;if(!empty($input['accept_result'])){if($task['result']===''||$task['completed']==='')throw new RuntimeException('Chưa có kết quả và ngày hoàn thành để nghiệm thu.');$task['accepted']=true;$pct=$input['quality_pct']??'100';if(!is_numeric($pct)||(float)$pct<0||(float)$pct>100)throw new RuntimeException('Mức chất lượng phải từ 0 đến 100%.');$task['quality_pct']=(float)$pct;$task['accepted_by']=se_uid($user);$task['acceptance']=$reason;}unset($task);
 }elseif(in_array($action,['save_self','submit'],true)){
  if(!$own||!se_self_editable($record))throw new RuntimeException('Hồ sơ đã hoàn tất thẩm định; cần được trả bổ sung để sửa.');
  if($action==='submit'){ $issues=se_submission_issues($record,$input,$config);if($issues)throw new SeValidationException($issues);}
  $record['self_scores']=se_scores($input['scores']??[],$record['criteria'],$action==='submit');
  $record['strengths']=se_text($input['strengths']??'');$record['limits']=se_text($input['limits']??'');$record['explanation']=se_text($input['explanation']??'');
  foreach($record['criteria']as$c)$record['evidence_notes'][$c['id']]=se_text($input['evidence'][$c['id']]??($record['evidence_notes'][$c['id']]??''),2000);
  foreach(['common_summary','task_summary']as$field)if(array_key_exists($field,$input))$record[$field]=se_text($input[$field],12000);
  if(($input['form_schema']??'')==='2')$record['form_schema']=2;
  if($action==='submit'){
   if(empty($record['criteria_version']['active']))throw new RuntimeException('Bộ tiêu chí còn dự thảo. Cần kích hoạt quy chế trước khi gửi.');
   if(($record['assignment']['employment']??'')==='hopdong'&&empty($record['assignment']['contract_basis']))throw new RuntimeException('Chưa có căn cứ áp dụng đánh giá cho lao động hợp đồng.');
   $summary=se_form_summary($record);
   if(($record['form_schema']??1)===2){
    foreach(se_required_fields($config)as$field)if(trim($summary[$field])==='')throw new RuntimeException('Cần hoàn thiện kết quả tiêu chí chung, kết quả nhiệm vụ, ưu điểm và hạn chế (ghi rõ nếu không có).');
   }else{foreach($record['criteria']as$c)if($record['evidence_notes'][$c['id']]==='')throw new RuntimeException('Cần căn cứ/giải trình cho từng tiêu chí.');}
   if(!$record['tasks']&&$record['explanation']===''&&trim($summary['task_summary'])==='')throw new RuntimeException('Chưa có nhiệm vụ; cần bổ sung hoặc giải trình trường hợp đặc biệt.');
   foreach($record['tasks']as$t)if(empty($t['cancelled'])&&empty($t['assigned']))throw new RuntimeException('Nhiệm vụ tự đề xuất chưa được người phụ trách xác nhận.');
   $record['review_scores']=[];$record['approved_scores']=[];$record['review_note']='';$record['approval_note']='';$record['status']='submitted';
  }
 }elseif($action==='review_comment'){
  if(!$review||!in_array($record['status'],['submitted','reviewed'],true))throw new RuntimeException('Chỉ người thẩm định được giao được ghi nhận xét khi hồ sơ đang thẩm định/chờ duyệt.');
  if($reason==='')throw new RuntimeException('Hãy nhập nội dung nhận xét thẩm định.');
  $record['review_comments'][]=['at'=>date('c'),'user_id'=>se_uid($user),'name'=>se_text($user['name']??'',200),'revision'=>$record['revision'],'text'=>$reason];
 }elseif($action==='review'){
  if(!$review||$record['status']!=='submitted')throw new RuntimeException('Chỉ người thẩm định được giao được xử lý hồ sơ đã gửi.');
  if($reason==='')throw new RuntimeException('Cần nhận xét thẩm định và lý do điều chỉnh điểm (nếu có).');$record['review_scores']=se_scores($input['scores']??[],$record['criteria'],true);$record['review_note']=$reason;$record['status']='reviewed';
 }elseif($action==='approve'){
  if(!$approve||$record['status']!=='reviewed'||!empty($record['assignment']['external']))throw new RuntimeException('Chưa đủ điều kiện/thẩm quyền phê duyệt.');
  if($reason==='')throw new RuntimeException('Cần ý kiến phê duyệt.');$record['approved_scores']=se_scores($input['scores']??[],$record['criteria'],true);$record['approval_note']=$reason;$record['status']='locked';$record['locked_at']=date('c');$record['locked_by']=se_uid($user);
 }elseif($action==='return'){
  if(!(($review&&$record['status']==='submitted')||($approve&&$record['status']==='reviewed'))||$reason==='')throw new RuntimeException('Cần đúng người xử lý và lý do trả bổ sung.');$record['status']='returned';$record['return_reason']=$reason;
 }elseif($action==='reopen'){
  if(!($approve||(!empty($record['assignment']['external'])&&se_admin($user)&&!$own))||$record['status']!=='locked'||$reason==='')throw new RuntimeException('Chỉ người phê duyệt được mở lại với lý do.');$snapshot=$old;unset($snapshot['closed_versions'],$snapshot['history'],$snapshot['task_history']);$record['closed_versions'][]=$snapshot;$record['approved_scores']=[];$record['approval_note']='';unset($record['locked_at'],$record['locked_by']);$record['status']='returned';$record['return_reason']=$reason;
 }elseif($action==='sync'){
  if(!(($own&&se_self_editable($record))||(($review||$approve)&&se_editable($record))))throw new RuntimeException('Chỉ cập nhật minh chứng khi hồ sơ đang mở.');$record['sources']=$sources;$record['sources_at']=date('c');
 }else throw new RuntimeException('Thao tác không hợp lệ.');
 if($old['status']==='submitted'&&$own&&in_array($action,['save_self','task_result','task_add','sync','copy_previous'],true))$record['status']='draft';
 if(str_starts_with($action,'task_')){$taskId=(string)($input['task_id']??$id??'');$record['task_history'][]=['at'=>date('c'),'by'=>se_uid($user),'action'=>$action,'reason'=>$reason,'before'=>$old['tasks'][$taskId]??null,'after'=>$record['tasks'][$taskId]??null];}
 $record['revision']++;$record['updated_at']=date('c');
 // Lịch sử chỉ giữ phần thực sự thay đổi, để tệp tháng không phình theo mỗi lần lưu.
 $entry=['at'=>date('c'),'user_id'=>se_uid($user),'name'=>se_text($user['name']??'',200),'action'=>$action,'from'=>$old['status'],'to'=>$record['status'],'reason'=>$reason];
 if($old['criteria_version']['id']!==$record['criteria_version']['id'])$entry+=['config_before'=>$old['criteria_version']['id'],'config_after'=>$record['criteria_version']['id']];
 if($old['assignment']!==$record['assignment'])$entry+=['assignment_before'=>$old['assignment'],'assignment_after'=>$record['assignment']];
 $formBefore=se_form_summary($old);$formAfter=se_form_summary($record);$changed=array_filter($formBefore,fn($value,$key)=>$value!==$formAfter[$key]&&$value!=='',ARRAY_FILTER_USE_BOTH);if($changed)$entry['form_before']=$changed;
 foreach(['self','review','approved']as$stage)if($old[$stage.'_scores']!==$record[$stage.'_scores']){$entry['before'][$stage]=$old[$stage.'_scores'];$entry['after'][$stage]=$record[$stage.'_scores'];}
 $record['history'][]=$entry;
 return$record;
}
function se_config_guard(array $old,array $user,array $input):void{
 if(!se_admin($user))throw new RuntimeException('Chỉ quản trị được cấu hình; quyền duyệt cấp riêng.');if(empty($input['config_complete']))throw new RuntimeException('Biểu mẫu chưa gửi đủ; hãy kiểm tra giới hạn nhập liệu máy chủ và thử lại.');if((string)($input['revision']??'')!==(string)($old['revision']??0))throw new RuntimeException('Cấu hình đã thay đổi, hãy tải lại.');
}
/** Bộ tiêu chí: thêm, bỏ, đổi tên tiêu chí; thêm mẫu theo nhóm nhiệm vụ. Mỗi lần lưu là một phiên bản. */
function se_configure(array $old,array $user,array $input):array{
 se_config_guard($old,$user,$input);$new=$old;$template=$old['template'];$profiles=$meta=[];
 foreach($template['profiles']as$pid=>$rows){
  $info=se_profile_meta($template,(string)$pid);$posted=is_array($input['criteria'][$pid]??null)?$input['criteria'][$pid]:[];
  if(!empty($input['profile_drop'][$pid])){if(in_array($pid,['regular','manager'],true))throw new RuntimeException('Không bỏ được hai mẫu cơ bản.');foreach($old['assignments']??[]as$a)if(($a['profile']??'')===$pid)throw new RuntimeException('Mẫu “'.$info['name'].'” đang được dùng; hãy đổi mẫu cho nhân sự trước.');continue;}
  $info['name']=se_text($input['profile_name'][$pid]??$info['name'],200);$info['group']=se_text($input['profile_group'][$pid]??$info['group'],200);if($info['name']===''||$info['group']==='')throw new RuntimeException('Cần tên mẫu và nhóm tính tỷ lệ.');
  if($posted){$known=array_column($rows,null,'id');$used=[];$next=[];foreach($posted as$row){$name=se_text($row['name']??'',300);if($name===''||!empty($row['drop']))continue;$group=($row['group']??'')==='A'?'A':'B';$cid=(string)($row['id']??'');if($cid!==''&&!isset($known[$cid]))throw new RuntimeException('Tiêu chí không hợp lệ.');
    $max=$row['max']??'';if(!is_numeric($max)||!is_finite((float)$max)||(float)$max<=0||(float)$max>100)throw new RuntimeException('Điểm tối đa của “'.$name.'” phải lớn hơn 0.');$guide=se_text($row['guide']??'',6000);if($guide==='')throw new RuntimeException('Cần hướng dẫn chấm cho “'.$name.'”.');$metric=(string)($row['metric']??'');
    $next[]=['id'=>$cid!==''&&$cid[0]===$group?$cid:'','group'=>$group,'name'=>$name,'max'=>(float)$max,'guide'=>$guide,'metric'=>in_array($metric,['quantity','quality','progress'],true)?$metric:''];}
   foreach($next as$c)if($c['id']!=='')$used[$c['id']]=true;foreach($next as&$c)if($c['id']===''){$n=1;while(isset($used[$c['group'].$n])||isset($known[$c['group'].$n]))$n++;$c['id']=$c['group'].$n;$used[$c['id']]=true;}unset($c);usort($next,fn($a,$b)=>strnatcmp($a['id'],$b['id']));$rows=$next;}
  $totals=['A'=>0,'B'=>0];foreach($rows as$c)$totals[$c['group']]+=(float)$c['max'];if(abs($totals['A']-30)>.001||abs($totals['B']-70)>.001)throw new RuntimeException('Mẫu “'.$info['name'].'” phải đủ 30 điểm chung và 70 điểm nhiệm vụ; đang là '.$totals['A'].' và '.$totals['B'].'.');
  $profiles[$pid]=$rows;$meta[$pid]=$info;
 }
 $added=se_text($input['new_profile_name']??'',200);if($added!==''){$from=(string)($input['new_profile_from']??'regular');if(!isset($profiles[$from]))$from='regular';$pid='p'.bin2hex(random_bytes(4));$profiles[$pid]=$profiles[$from];$meta[$pid]=['name'=>$added,'group'=>$added,'manager'=>$meta[$from]['manager']];}
 $template['profiles']=$profiles;$template['profile_meta']=$meta;
 $template['decision']=se_text($input['decision']??'',500);$template['effective']=se_text($input['effective']??'',10);$template['active']=!empty($input['activate']);
 if($template['effective']!=='')se_date($template['effective']);if($template['active']&&($template['decision']===''||$template['effective']===''))throw new RuntimeException('Cần số/ngày quyết định, căn cứ và ngày hiệu lực trước khi kích hoạt.');
 $template['number']=count($old['versions']??[])+1;$template['id']='v'.$template['number'].'_'.bin2hex(random_bytes(4));$template['at']=date('c');$template['by']=se_uid($user);$new['template']=$template;$new['versions'][]=$template;$new['revision']=($old['revision']??0)+1;return$new;
}
function se_configure_options(array $old,array $user,array $input):array{
 se_config_guard($old,$user,$input);$start=(int)($input['year_start']??1);if($start<1||$start>12)throw new RuntimeException('Tháng bắt đầu năm đánh giá không hợp lệ.');
 $old['options']=['cycle'=>($input['cycle']??'')==='quarter'?'quarter':'month','year_start'=>$start,'viewer_read'=>!empty($input['viewer_read']),'short_form'=>!empty($input['short_form'])];$old['revision']=($old['revision']??0)+1;return$old;
}
/** Chỉ các dòng có trong biểu mẫu được đổi; dòng không gửi lên giữ nguyên. */
function se_configure_assignments(array $old,array $user,array $input,array $staff,array $users):array{
 se_config_guard($old,$user,$input);$new=$old;$validUsers=[];foreach($users as$u)if(($u['active']??true)&&($u['role']??'')!=='viewer')$validUsers[(string)$u['id']]=true;
 $assigned=$before=$after=[];
 foreach($staff as$s){$id=(string)$s['id'];$current=se_assignment($old,$id);$posted=isset($input['assignments'][$id]);$r=$posted&&is_array($input['assignments'][$id])?$input['assignments'][$id]:$current;$a=[];
  foreach(['user_id','reviewer','approver']as$key){$a[$key]=se_text($r[$key]??'',100);if($posted&&$a[$key]!==''&&!isset($validUsers[$a[$key]]))throw new RuntimeException('Tài khoản phân quyền không hợp lệ: '.($s['name']??$id).'.');}
  if($a['user_id']!==''&&isset($assigned[$a['user_id']]))throw new RuntimeException('Một tài khoản chỉ liên kết một nhân sự: '.($s['name']??$id).'.');if($a['user_id']!=='')$assigned[$a['user_id']]=true;
  if($a['user_id']!==''&&in_array($a['user_id'],[$a['reviewer'],$a['approver']],true))throw new RuntimeException('Không được tự thẩm định/phê duyệt hồ sơ của mình: '.($s['name']??$id).'.');
  $a['staff_code']=si_code($s);$profile=(string)($r['profile']??'regular');$a['profile']=isset($old['template']['profiles'][$profile])?$profile:'regular';$a['employment']=($r['employment']??'')==='hopdong'?'hopdong':'vienchuc';$a['contract_basis']=se_text($r['contract_basis']??'',500);$a['position']=se_text($r['position']??'',200);$a['external']=!empty($r['external']);
  if($a!=array_replace($a,array_intersect_key($current,$a),['staff_code'=>$a['staff_code'],'contract_basis'=>(string)($current['contract_basis']??'')])){$before[$id]=$current;$after[$id]=$a;}$new['assignments'][$id]=$a;
 }
 if($after)$new['assignment_history'][]=['at'=>date('c'),'by'=>se_uid($user),'before'=>$before,'after'=>$after];$new['revision']=($old['revision']??0)+1;return$new;
}
function se_assign_team(array $old,array $user,array $input,array $staff,array $users):array{
 $team=se_text($input['team']??'',300);$rows=[];foreach($staff as$s){if($team!=='*'&&te_teacher_team($s)!==$team)continue;$id=(string)$s['id'];$a=se_assignment($old,$id);foreach(['reviewer','approver']as$key){$value=(string)($input[$key]??'');if($value!==''&&$value!==$a['user_id'])$a[$key]=$value;}$profile=(string)($input['profile']??'');if($profile!=='')$a['profile']=$profile;$rows[$id]=$a;}
 if(!$rows)throw new RuntimeException('Chọn tổ/bộ phận có nhân sự.');return se_configure_assignments($old,$user,['assignments'=>$rows]+$input,$staff,$users);
}
function se_path(string $month):string{return DATA_PATH.'/staff_evaluation/month-'.se_month($month).'.json';}
function se_config():array{$v=load_json(DATA_PATH.'/staff_evaluation/config.json',se_defaults());return array_replace(se_defaults(),is_array($v)?$v:[]);}
function se_update(string $file,callable $fn,array $default):void{
 $dir=dirname($file);if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))throw new RuntimeException('Không tạo được kho hồ sơ.');
 $deny=$dir.'/.htaccess';if(!is_file($deny)&&file_put_contents($deny,"Require all denied\nDeny from all\n",LOCK_EX)===false)throw new RuntimeException('Không bảo vệ được kho hồ sơ, chưa lưu dữ liệu.');
 $error=null;$ok=cds_json_update($file,function($current)use($fn,&$error){try{return$fn($current);}catch(Throwable$e){$error=$e;return false;}},$default);if($error)throw$error;if(!$ok)throw new RuntimeException('Không lưu được dữ liệu. Hãy tải lại và thử lại.');
}
function se_source_rows(array $staff,string $month,array $roster):array{
 $sources=[];$identityIndex=si_index($roster);
 $groups=['Dự giờ'=>te_observations(),'Kiểm tra hồ sơ'=>te_file_checks(),'Thi đua'=>load_json(DATA_PATH.'/thidua.json',[])['records']??[]];
 foreach($groups as$type=>$rows)foreach($rows as$row){
  if($type==='Thi đua'&&!in_array($row['type']??'',['teacher_attendance','teacher_achievement'],true))continue;
  $date=(string)($row['date']??$row['start_date']??$row['from_date']??'');$end=(string)($row['to_date']??$date);$from=$month.'-01';$to=date('Y-m-t',strtotime($from));if($date===''||$date>$to||$end<$from)continue;
  $matched=si_match($row,(string)$staff['id'],$identityIndex);if($matched==='')continue;
  $sources[]=['id'=>(string)($row['id']??hash('sha256',json_encode($row))),'type'=>$type,'date'=>$date,'label'=>se_text($row['title']??$row['content']??$row['rating']??$row['status']??$type,6000),'matched'=>$matched,'staff_code'=>si_code($staff),'url'=>$type==='Dự giờ'?'/chuyenmon/dugio.php':($type==='Kiểm tra hồ sơ'?'/chuyenmon/kiemtrahoso.php':'/thidua.php')];
 }return$sources;
}

/** Shared month-to-year fields, with read-only fallback for records created before schema 2. */
function se_form_summary(array $record):array{
 $a=trim((string)($record['common_summary']??''));$b=trim((string)($record['task_summary']??''));
 $byGroup=['A'=>[],'B'=>[]];foreach($record['criteria']??[]as$c){$note=trim((string)($record['evidence_notes'][$c['id']]??''));if($note!=='')$byGroup[$c['group']][]=$c['name'].': '.$note;}
 if($a==='')$a=implode("\n",$byGroup['A']);
 if($b===''){$lines=[];foreach($record['tasks']??[]as$t)if(empty($t['cancelled']))$lines[]=$t['title'].' — Sản phẩm: '.$t['product'].'; yêu cầu chất lượng: '.$t['quality'].'; hạn: '.$t['due'].'; kết quả: '.($t['result']?:'Chưa cập nhật').'; hoàn thành: '.($t['completed']?:'Chưa xác nhận');$b=implode("\n",array_merge($byGroup['B'],$lines));}
 return ['common_summary'=>$a,'task_summary'=>$b,'strengths'=>(string)($record['strengths']??''),'limits'=>(string)($record['limits']??'')];
}
function se_group_points(array $record,string $stage):array{
 $scores=$record[$stage]??[];$groups=['A'=>[],'B'=>[]];foreach($record['criteria']??[]as$c)$groups[$c['group']][]=$c;
 return ['A'=>se_total($scores,$groups['A']),'B'=>se_total($scores,$groups['B']),'total'=>se_total($scores,$record['criteria']??[])];
}
/** Điểm năm: bình quân các kỳ đã khóa, theo số tháng mỗi kỳ bao phủ. $records: [tháng => hồ sơ] của một người. */
function se_year_points(array $records,string $from,string $to):array{
 $out=['A'=>null,'B'=>null,'total'=>null,'covered'=>0,'missing'=>[],'exempt'=>[],'sick'=>false,'used'=>[]];$sum=['A'=>0.0,'B'=>0.0,'total'=>0.0];
 for($month=$from;$month<=$to;$month=se_next_month($month)){
  $r=null;$exempt=null;foreach(array_unique([$month,se_period_end($month,'quarter')])as$key){$c=$records[$key]??null;if(!$c||!in_array($month,se_period_months($key,$c['cycle']??'month'),true))continue;if(($c['status']??'')==='locked'){$r=$c;break;}if(($c['status']??'')==='exempt')$exempt=$c;}
  $p=$r?se_group_points($r,'approved_scores'):null;
  if($p&&$p['total']!==null){foreach($sum as$k=>$v)$sum[$k]+=$p[$k];$out['covered']++;$out['used'][$r['month']]=$r['revision']??0;}
  elseif($exempt){$out['exempt'][$month]=$exempt['exempt_type']??'khac';if(in_array($exempt['exempt_type']??'',['om','thaisan'],true))$out['sick']=true;}
  else$out['missing'][]=$month;
 }
 if($out['covered'])foreach($sum as$k=>$v)$out[$k]=round($v/$out['covered'],2);return$out;
}
function se_year_summary(array $records,string $from,string $to):array{
 se_month($from);se_month($to);if($from>$to||$to>se_next_month($from,11))throw new RuntimeException('Khoảng đánh giá tối đa 12 tháng liên tiếp.');
 $points=se_year_points($records,$from,$to);$out=['months'=>[],'missing'=>$points['missing'],'exempt'=>$points['exempt'],'common_summary'=>[],'task_summary'=>[],'strengths'=>[],'limits'=>[],'points'=>['A'=>$points['A'],'B'=>$points['B'],'total'=>$points['total']],'detail'=>$points];
 ksort($records);foreach($records as$month=>$r){if(!isset($points['used'][$month]))continue;$out['months'][]=$month;foreach(se_form_summary($r)as$key=>$value)if($value!=='')$out[$key][]=se_period_label($month,$r['cycle']??'month').': '.$value;}
 return$out;
}
