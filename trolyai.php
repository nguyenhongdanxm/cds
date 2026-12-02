<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/ai_service.php';
require_once __DIR__.'/includes/ai_document_templates.php';
require_module('trolyai','view');
$user=(array)(current_user()??[]);
$isAdmin=($user['role']??'')==='admin';
$assistants=cds_ai_assistants();
$available=array_filter($assistants, static fn($a)=>can_perm((string)$a['permission']));
if(empty($_SESSION['ai_csrf']))$_SESSION['ai_csrf']=bin2hex(random_bytes(24));
if(empty($_SESSION['trolyai_workspace_csrf']))$_SESSION['trolyai_workspace_csrf']=bin2hex(random_bytes(24));
$settings=cds_ai_settings();
$providers=cds_ai_active_providers($settings);
$templateList=cds_ai_selectable_templates();
$navigation=[
    ['chat','bi-chat-left-dots','Trợ lý AI'],
    ['tasks','bi-kanban','Công việc'],
    ['notes','bi-journal-text','Ghi chú & bộ nhớ'],
    ['history','bi-clock-history','Lịch sử hội thoại'],
    ['connections','bi-plug','Kết nối tài khoản'],
    ['skills','bi-grid','Kho kỹ năng'],
];
?><!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="same-origin"><title>TrolyAI Workspace – <?=e(SCHOOL_SHORT)?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?=e(BASE_URL)?>assets/trolyai-workspace.css?v=20261202-2" rel="stylesheet"></head>
<body class="tw-body">
<div class="tw-layout">
<aside class="tw-sidebar" aria-label="Điều hướng TrolyAI">
<a class="tw-logo" href="<?=e(BASE_URL)?>trolyai.php"><i class="bi bi-stars"></i><span><strong>TrolyAI</strong><small>Không gian làm việc AI · CDS</small></span></a>
<div><div class="tw-label">KHÔNG GIAN LÀM VIỆC</div><nav class="tw-side-nav">
<?php foreach($navigation as $n):?><button type="button" class="tw-nav<?=$n[0]==='chat'?' active':''?>" data-tab="<?=e($n[0])?>" aria-controls="tw-panel-<?=e($n[0])?>"><i class="bi <?=e($n[1])?>"></i><?=e($n[2])?></button><?php endforeach;?>
</nav></div>
<div class="tw-side-bottom">
<a href="<?=e(BASE_URL)?>"><i class="bi bi-grid"></i> Quay lại CDS</a>
<a href="<?=e(BASE_URL)?>trolyai_legacy.php"><i class="bi bi-gear"></i> Giao diện và mẫu cũ</a>
<?php if($isAdmin):?><a href="<?=e(BASE_URL)?>trolyai_legacy.php?settings=1"><i class="bi bi-cpu"></i> Cài đặt mô hình AI</a><?php endif;?>
</div>
</aside>
<main class="tw-main">
<div class="tw-top"><div class="tw-crumb">CDS / <strong>TrolyAI Workspace</strong></div><div class="tw-pill"><i class="bi bi-shield-check"></i> Đăng nhập chung CDS · <?=e((string)($user['name']??$user['full_name']??$user['username']??'Người dùng'))?></div></div>
<?php show_flash();?>
<section id="tw-panel-chat" class="tw-panel active" aria-label="Trợ lý AI">
<div class="tw-hero"><div><h1>Hôm nay bạn muốn làm gì?</h1><p>Giao việc cho trợ lý AI, soạn văn bản, phân tích dữ liệu CDS và quản lý tài liệu trong một không gian thống nhất.</p></div><i class="bi bi-stars tw-hero-icon"></i></div>
<div class="tw-grid">
<button class="tw-quick" type="button" data-quick="vanban" data-task="draft"><i class="bi bi-file-earmark-word"></i><strong>Soạn văn bản</strong><span>Tạo kế hoạch, báo cáo, công văn</span></button>
<button class="tw-quick" type="button" data-quick="vanban" data-task="standardize"><i class="bi bi-file-check"></i><strong>Chuẩn hóa Nghị định 30</strong><span>Rà soát thể thức và nội dung</span></button>
<button class="tw-quick" type="button" data-quick="dulieu" data-task="ask"><i class="bi bi-bar-chart-line"></i><strong>Phân tích dữ liệu CDS</strong><span>Theo quyền tài khoản và thời gian</span></button>
<button class="tw-quick" type="button" data-quick="phaply"><i class="bi bi-bank"></i><strong>Pháp lý giáo dục</strong><span>Đối chiếu các văn bản được cung cấp</span></button>
<button class="tw-quick" type="button" data-quick="dayhoc"><i class="bi bi-mortarboard"></i><strong>Giảng dạy</strong><span>Kế hoạch bài dạy và câu hỏi</span></button>
<button class="tw-quick" type="button" data-open-tab="tasks"><i class="bi bi-kanban"></i><strong>Quản lý công việc</strong><span>Ghi việc cần làm và đánh dấu hoàn thành</span></button>
</div>
<?php if(!$available):?><div class="tw-alert">Tài khoản chưa được cấp quyền sử dụng trợ lý AI. Hãy liên hệ quản trị CDS.</div><?php else:?>
<div class="tw-work"><div class="tw-card"><div class="tw-card-head"><h2><i class="bi bi-chat-square-dots"></i> Giao nhiệm vụ cho AI</h2><span class="tw-tag"><?=!empty($settings['enabled'])?'Đã bật hệ thống AI':'AI chưa bật'?></span></div><div class="tw-card-body">
<div class="tw-field"><span>Trợ lý</span><select id="aiAssistant"><?php foreach($available as $key=>$a):?><option value="<?=e($key)?>"><?=e($a['title'])?></option><?php endforeach;?></select></div>
<div class="tw-field"><span>Nhiệm vụ</span><select id="aiTask"></select></div>
<div class="tw-field"><span>Mô hình AI</span><select id="aiRequestProvider"><option value="">Mặc định hệ thống</option><?php foreach($providers as $key=>$p):?><option value="<?=e($key)?>"><?=e($p['label'])?></option><?php endforeach;?></select></div>
<div class="tw-field" id="tw-template-wrap" hidden><span>Mẫu văn bản</span><select id="aiTemplate"><option value="">Tự nhận diện loại văn bản</option><?php foreach($templateList as $t):?><option value="<?=e((string)($t['id']??''))?>"><?=e((string)($t['type_label']??'').': '.(string)($t['name']??''))?></option><?php endforeach;?></select></div>
<div class="tw-field" id="tw-data-wrap" hidden><div class="tw-info">Dữ liệu lấy theo quyền CDS, không ghi/sửa dữ liệu nguồn. Tối đa 93 ngày mỗi lần.</div><span>Nguồn dữ liệu</span>
<select id="aiDataSource"><option value="all">Tất cả nguồn được cấp quyền</option>
<?php require_once __DIR__.'/includes/ai_school_data.php';foreach(cds_ai_data_sources() as $key=>$source):?><option value="<?=e($key)?>"><?=e($source['label'])?></option><?php endforeach;?></select>
<div class="tw-date-grid" style="margin-top:12px"><label class="tw-field"><span>Từ ngày</span><input type="date" id="aiDataFrom" value="<?=e(date('Y-m-01'))?>"></label><label class="tw-field"><span>Đến ngày</span><input type="date" id="aiDataTo" value="<?=e(date('Y-m-d'))?>"></label></div>
<label class="tw-field"><span>Lớp</span><select id="aiDataClass"><option value="">Tất cả lớp được xem</option><?php require_once __DIR__.'/includes/csdl_store.php';$scope=cds_ai_data_scope();foreach(cds_ai_data_classes() as $class):$name=(string)($class['name']??'');if($scope!==null&&!in_array($name,$scope,true))continue;?><option value="<?=e($name)?>"><?=e($name)?></option><?php endforeach;?></select></label>
</div>
<label class="tw-field"><span>Yêu cầu</span><textarea id="aiInput" placeholder="Ví dụ: Soạn kế hoạch kiểm tra chuyên môn theo nội dung sau..."></textarea></label>
<label class="tw-field" id="tw-reference-wrap"><span>Nội dung đối chiếu (không bắt buộc)</span><textarea id="aiReference" class="short" placeholder="Dán văn bản chỉ đạo, căn cứ hoặc ghi chú..."></textarea></label>
<label class="tw-field" id="tw-source-wrap"><span>Văn bản chính (DOCX, TXT, MD; tối đa 8 MB)</span><input type="file" id="aiSourceFile" accept=".docx,.txt,.md"></label>
<label class="tw-field" id="tw-files-wrap"><span>Tệp tham chiếu (DOCX, TXT, MD)</span><input type="file" id="aiReferenceFiles" multiple accept=".docx,.txt,.md"></label>
<div class="tw-row"><button class="tw-action" id="aiSubmit" type="button"><i class="bi bi-stars"></i> Thực hiện</button><span id="aiStatus" class="tw-help" role="status"></span></div>
</div></div>
<div class="tw-card"><div class="tw-card-head"><h2><i class="bi bi-file-text"></i> Kết quả</h2><div class="tw-row"><button id="tw-save-result" type="button" class="tw-ghost" disabled>Lưu lịch sử</button><button id="aiCopy" type="button" class="tw-ghost" disabled>Sao chép</button><button id="aiDownload" type="button" class="tw-ghost" disabled>Tải Word</button></div></div>
<div class="tw-output empty" id="aiResult"><div><i class="bi bi-chat-left-text" style="font-size:35px"></i><p>Kết quả sẽ xuất hiện ở đây. Vui lòng kiểm tra trước khi sử dụng.</p></div></div></div>
</div>
<?php endif;?>
</section>
<section id="tw-panel-tasks" class="tw-panel" aria-label="Quản lý công việc">
<h1 class="tw-section-title">Công việc của tôi</h1><p class="tw-section-sub">Danh sách cá nhân được lưu trên máy chủ theo tài khoản CDS, không tự động giao việc cho hệ thống khác.</p>
<div class="tw-card"><div class="tw-card-body"><form id="tw-task-form" class="tw-row"><input id="tw-task-title" maxlength="180" required placeholder="Nhập công việc cần thực hiện..." aria-label="Công việc mới" style="flex:1;min-width:180px;padding:12px;border:1px solid #cbd5e1;border-radius:10px"><button class="tw-action">Thêm công việc</button></form><div class="tw-list" id="tw-task-list" style="margin-top:18px"></div></div></div>
</section>
<section id="tw-panel-notes" class="tw-panel" aria-label="Ghi chú">
<h1 class="tw-section-title">Ghi chú & bộ nhớ cá nhân</h1><p class="tw-section-sub">Lưu ghi chú của riêng anh/chị. Có thể chọn từng ghi chú để đưa vào yêu cầu AI.</p>
<div class="tw-work"><div class="tw-card"><div class="tw-card-head"><h2>Ghi chú mới</h2></div><div class="tw-card-body"><form id="tw-note-form"><label class="tw-field"><span>Tiêu đề</span><input required maxlength="180" id="tw-note-title"></label><label class="tw-field"><span>Nội dung</span><textarea required maxlength="12000" id="tw-note-body"></textarea></label><button class="tw-action">Lưu ghi chú</button></form></div></div><div class="tw-card"><div class="tw-card-head"><h2>Ghi chú đã lưu</h2></div><div class="tw-card-body"><div id="tw-note-list" class="tw-list"></div></div></div></div>
</section>
<section id="tw-panel-history" class="tw-panel"><h1 class="tw-section-title">Lịch sử hội thoại</h1><p class="tw-section-sub">Lưu tối đa 15 kết quả theo tài khoản khi bạn chủ động chọn lưu.</p><div class="tw-card"><div class="tw-card-body"><div id="tw-history-list" class="tw-list"></div></div></div></section>
<section id="tw-panel-connections" class="tw-panel" aria-label="Kết nối">
<h1 class="tw-section-title">Kết nối & ủy quyền</h1><p class="tw-section-sub">Chỉ hiển thị chức năng đã được phát triển. Cấu hình không đồng nghĩa với kết nối thành công.</p>
<div class="tw-grid">
<div class="tw-integration"><i class="bi bi-google"></i><div><h3>Google Drive</h3><p>Kho lưu trữ dùng chung của CDS. Kết nối OAuth cá nhân và biên tập Docs/Sheets/Slides chưa có trong Workspace này.</p><span class="tw-tag pending">Tích hợp một phần</span><?php if($isAdmin):?><p><a href="<?=e(BASE_URL)?>drive_settings.php">Cài đặt Drive</a></p><?php endif;?></div></div>
<div class="tw-integration"><i class="bi bi-inboxes"></i><div><h3>VNPT iOffice</h3><p>CDS đã có két lưu tài khoản mã hóa cho quản trị. Chưa có bộ quét/đồng bộ tự động được xác minh.</p><span class="tw-tag pending">Chưa đồng bộ tự động</span><?php if($isAdmin):?><p><a href="<?=e(BASE_URL)?>ioffice_settings.php">Quản lý tài khoản</a></p><?php endif;?></div></div>
<div class="tw-integration"><i class="bi bi-cpu"></i><div><h3>Nền tảng AI</h3><p>Cấu hình nhà cung cấp và mô hình AI được tái sử dụng từ CDS.</p><span class="tw-tag ready">Sử dụng API hiện có</span><?php if($isAdmin):?><p><a href="<?=e(BASE_URL)?>trolyai_legacy.php?settings=1">Thiết lập API</a></p><?php endif;?></div></div>
</div>
</section>
<section id="tw-panel-skills" class="tw-panel" aria-label="Kho kỹ năng">
<h1 class="tw-section-title">Kho kỹ năng</h1><p class="tw-section-sub">Các tác vụ AI hiện có được nhóm theo nghiệp vụ. Hệ thống cài và chạy Skills ZIP tự động chưa được triển khai.</p>
<div class="tw-grid"><?php foreach($available as $key=>$a):?><button type="button" class="tw-quick" data-quick="<?=e($key)?>"><i class="bi <?=e($a['icon'])?>"></i><strong><?=e($a['title'])?></strong><span><?=e($a['description'])?></span></button><?php endforeach;?></div>
<div class="tw-info">Để bảo đảm an toàn, mã Skill tải lên không được thực thi trực tiếp trên hosting. Các khả năng chạy Python, trình duyệt và tác vụ nền cần worker riêng.</div>
</section>
</main></div>
<script>window.CDS_TROLYAI={
aiCsrf:<?=json_encode((string)$_SESSION['ai_csrf'])?>,
workspaceCsrf:<?=json_encode((string)$_SESSION['trolyai_workspace_csrf'])?>,
assistants:<?=json_encode(array_map(static fn($a)=>['tasks'=>$a['task_labels']], $available),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>
};</script><script src="<?=e(BASE_URL)?>assets/trolyai-workspace.js?v=20261202-2"></script>
</body></html>
