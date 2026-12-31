<?php
require_once __DIR__.'/form_profile.php';
// Only included after login and staff-scope checks in thidua_danhgia.php.
if(!defined('SE_MONTH_PRINT_CONTEXT')||!isset($record)){http_response_code(404);exit;}
$summary=se_form_summary($record);$locked=($record['status']??'')==='locked';$points=[];foreach(['self_scores','review_scores','approved_scores']as$stage)$points[$stage]=se_group_points($record,$stage);
$people=['review'=>['name'=>'','at'=>''],'approve'=>['name'=>'','at'=>'']];foreach($record['history']??[]as$event)if(isset($people[$event['action']??'']))$people[$event['action']]=['name'=>$event['name'],'at'=>$event['at']];
$school=cds_form_school_name();
function se_print_value($value):string{return $value===null?'Chưa đủ căn cứ':seh($value);}
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Phiếu đánh giá <?=seh($record['month'].' · '.$record['name'])?></title><link rel="stylesheet" href="/assets/staff-evaluation-print.css"></head><body>
<div class="print-toolbar"><a href="<?=seh(se_link(['view'=>'month']))?>">← Về phiếu tháng</a><button type="button" onclick="window.print()">In / Lưu PDF</button></div>
<article class="monthly-paper"><div class="paper-header"><strong><?=seh($school)?><br>__________</strong><strong>CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM<br>Độc lập - Tự do - Hạnh phúc<br>________________</strong></div>
<h1>PHIẾU THEO DÕI, ĐÁNH GIÁ VIÊN CHỨC</h1><p class="center"><?=seh(se_period_label($record['month'],$record['cycle']??'month'))?></p><p class="center draft"><?=$locked?'ĐÃ DUYỆT':'DỰ THẢO / CHƯA PHÊ DUYỆT'?></p>
<p>Họ và tên: <strong><?=seh($record['name'])?></strong></p><p>Chức vụ, chức danh: <?=seh($record['assignment']['position']??'')?></p><p>Đơn vị công tác: <?=seh($school)?>; Tổ/bộ phận: <?=seh($record['team'])?></p>
<h2>I. KẾT QUẢ THEO DÕI, ĐÁNH GIÁ TRONG KỲ</h2>
<h3>1. Kết quả theo dõi, đánh giá theo tiêu chí chung (tối đa 30 điểm):</h3><div class="narrative"><?=nl2br(seh($summary['common_summary']?:'Chưa có nội dung.'))?></div>
<h3>2. Kết quả theo dõi, đánh giá theo tiêu chí kết quả thực hiện nhiệm vụ (tối đa 70 điểm):</h3><div class="narrative"><?=nl2br(seh($summary['task_summary']?:'Chưa có nội dung.'))?></div>
<h3>3. Tổng điểm theo dõi, đánh giá trong kỳ:</h3><table class="group-points"><thead><tr><th>Nội dung</th><th>Tối đa</th><th>Tự đánh giá</th><th>Thẩm định</th><th>Được duyệt</th></tr></thead><tbody><?php foreach(['A'=>['Tiêu chí chung',30],'B'=>['Kết quả thực hiện nhiệm vụ',70],'total'=>['Tổng điểm',100]]as$key=>$meta):?><tr><td><?=seh($meta[0])?></td><td><?=seh($meta[1])?></td><?php foreach($points as$stage=>$p):?><td><?=se_print_value($stage==='approved_scores'&&!$locked?null:$p[$key])?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table>
<h3>4. Ưu điểm:</h3><div class="narrative"><?=nl2br(seh($summary['strengths']?:'Chưa có nội dung.'))?></div><h3>5. Hạn chế và hướng khắc phục:</h3><div class="narrative"><?=nl2br(seh($summary['limits']?:'Chưa có nội dung.'))?></div>
<?php if(trim($record['explanation']??'')!==''):?><p><strong>Giải trình, trường hợp đặc biệt:</strong><br><?=nl2br(seh($record['explanation']))?></p><?php endif;?>
<h2>II. NHẬN XÉT, XÁC NHẬN KẾT QUẢ ĐÁNH GIÁ</h2><p><strong>Ý kiến thẩm định:</strong> <?=nl2br(seh($record['review_note']?:'Chưa thẩm định.'))?></p><p><strong>Ý kiến của người có thẩm quyền đánh giá:</strong> <?=nl2br(seh($locked?($record['approval_note']??''):'Chưa phê duyệt.'))?></p>
<div class="signatures"><div>……, ngày …… tháng …… năm ……<br><strong>NGƯỜI TỰ ĐÁNH GIÁ</strong><br><em>(Ký, ghi rõ họ tên)</em><p><?=seh($record['name'])?></p></div><div>……, ngày …… tháng …… năm ……<br><strong>NGƯỜI CÓ THẨM QUYỀN ĐÁNH GIÁ</strong><br><em>(Ký, ghi rõ họ tên)</em><p><?=seh($locked?$people['approve']['name']:'')?></p></div></div>
<div class="record-note">Biểu mẫu theo dõi định kỳ của đơn vị, dùng làm căn cứ tổng hợp phiếu năm theo Phụ lục II Nghị định 233/2026/NĐ-CP; không thay thế phiếu xếp loại chất lượng hằng năm. Bộ tiêu chí: <?=seh($record['criteria_version']['id'])?>. Căn cứ: <?=seh($record['criteria_version']['decision']?:'Chưa kích hoạt quy chế')?>. Mã nhân sự: <?=seh($record['staff_code']??'Chưa khai mã trong CSDL')?>. Bản ghi: <?=seh($record['revision'])?><?php if($locked):?>. Duyệt lúc: <?=seh($record['locked_at']??'')?><?php endif;?>.</div>
<details class="criterion-detail"><summary>Bảng điểm chi tiết theo bộ tiêu chí áp dụng</summary><table><thead><tr><th>Tiêu chí</th><th>Tối đa</th><th>Tự đánh giá</th><th>Thẩm định</th><th>Duyệt</th></tr></thead><tbody><?php foreach($record['criteria']as$c):?><tr><td><?=seh($c['id'].'. '.$c['name'])?></td><td><?=seh($c['max'])?></td><?php foreach(['self_scores','review_scores','approved_scores']as$stage):?><td><?=se_print_value($stage==='approved_scores'&&!$locked?null:($record[$stage][$c['id']]??null))?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></details>
</article></body></html>
