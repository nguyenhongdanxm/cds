<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/ai_service.php';
require_once __DIR__.'/includes/ai_document_templates.php';
require_once __DIR__.'/includes/trolyai_workspace_jobs.php';
require_module('trolyai','view');
$user=(array)(current_user()??[]);
$isAdmin=($user['role']??'')==='admin';
$assistants=cds_ai_assistants();
header('Cache-Control: no-store, private');
$available=array_filter($assistants, static fn($a)=>can_perm((string)$a['permission']));
if(empty($_SESSION['ai_csrf']))$_SESSION['ai_csrf']=bin2hex(random_bytes(24));
if(empty($_SESSION['trolyai_workspace_csrf']))$_SESSION['trolyai_workspace_csrf']=bin2hex(random_bytes(24));
$settings=cds_ai_settings();
$providers=cds_ai_active_providers($settings);
$templateList=cds_ai_selectable_templates();
$drive=cds_drive_settings();
$canPublishDoc=$isAdmin && isset($available['vanban']) && !empty($drive['enabled']) && cds_drive_folder('documents',$drive)!=='';
$workerReady=cds_tw_worker_ready() && !empty($settings['enabled']);
$requestedAssistant=is_string($_GET['assistant']??null)?$_GET['assistant']:'';
$navigation=[
    ['chat','bi-chat-left-dots','Trợ lý AI'],
    ['tasks','bi-kanban','Công việc'],
    ['notes','bi-journal-text','Ghi chú & tài liệu'],
    ['history','bi-clock-history','Lịch sử hội thoại'],
    ['jobs','bi-hourglass-split','Tác vụ nền'],
    ['connections','bi-plug','Kết nối tài khoản'],
    ['skills','bi-grid','Kho kỹ năng'],
];
?><!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="same-origin"><title>TrolyAI Workspace – <?=e(SCHOOL_SHORT)?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?=e(BASE_URL)?>assets/trolyai-workspace.css?v=20261202-3" rel="stylesheet"></head>
<body class="tw-body">
<div class="tw-layout">
<aside class="tw-sidebar" aria-label="Điều hướng TrolyAI">
<a class="tw-logo" href="<?=e(BASE_URL)?>trolyai.php"><i class="bi bi-stars"></i><span><strong>TrolyAI</strong><small>Không gian làm việc AI · CDS</small></span></a>
<div><div class="tw-label">KHÔNG GIAN LÀM VIỆC</div><nav class="tw-side-nav">
<?php foreach($navigation as $n): if(!$available && in_array($n[0], ['tasks','notes','history','jobs','skills'], true)) continue; ?><button type="button" class="tw-nav<?=$n[0]==='chat'?' active':''?>" data-tab="<?=e($n[0])?>" aria-controls="tw-panel-<?=e($n[0])?>"><i class="bi <?=e($n[1])?>"></i><?=e($n[2])?></button><?php endforeach;?>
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
<?php if($available): ?><button class="tw-quick" type="button" data-open-tab="tasks"><i class="bi bi-kanban"></i><strong>Quản lý công việc</strong><span>Ghi việc cần làm và đánh dấu hoàn thành</span></button><?php endif;?>
</div>
<?php if(!$available):?><div class="tw-alert">Tài khoản chưa được cấp quyền sử dụng trợ lý AI. Hãy liên hệ quản trị CDS.</div><?php else:?>
<div class="tw-work"><div class="tw-card"><div class="tw-card-head"><h2><i class="bi bi-chat-square-dots"></i> Giao nhiệm vụ cho AI</h2><span class="tw-tag"><?=!empty($settings['enabled'])?'Đã bật hệ thống AI':'AI chưa bật'?></span></div><div class="tw-card-body">
<div class="tw-field"><span>Trợ lý</span><select id="aiAssistant"><?php foreach($available as $key=>$a):?><option value="<?=e($key)?>" <?=$key===$requestedAssistant?'selected':''?>><?=e($a['title'])?></option><?php endforeach;?></select></div>
<div class="tw-field"><span>Nhiệm vụ</span><select id="aiTask"></select></div>
<div class="tw-field"><span>Mô hình AI</span><select id="aiRequestProvider"><option value="">Mặc định hệ thống</option><?php foreach($providers as $key=>$p):?><option value="<?=e($key)?>"><?=e($p['label'])?></option><?php endforeach;?></select></div>
<div class="tw-field" id="tw-template-wrap" hidden><span>Mẫu văn bản</span><select id="aiTemplate"><option value="">Tự nhận diện loại văn bản</option><?php foreach($templateList as $t):?><option value="<?=e((string)($t['id']??''))?>"><?=e((string)($t['type_label']??'').': '.(string)($t['name']??''))?></option><?php endforeach;?></select></div>
<div class="tw-field" id="tw-data-wrap" hidden><div class="tw-info">Dữ liệu lấy theo quyền CDS, không ghi/sửa dữ liệu nguồn. Tối đa 93 ngày mỗi lần.</div><span>Nguồn dữ liệu</span>
<select id="aiDataSource"><option value="all">Tất cả nguồn được cấp quyền</option>
<?php require_once __DIR__.'/includes/ai_school_data.php';foreach(cds_ai_data_sources() as $key=>$source):?><option value="<?=e($key)?>"><?=e($source['label'])?></option><?php endforeach;?></select>
<div class="tw-date-grid" style="margin-top:12px"><label class="tw-field"><span>Từ ngày</span><input type="date" id="aiDataFrom" value="<?=e(date('Y-m-01'))?>"></label><label class="tw-field"><span>Đến ngày</span><input type="date" id="aiDataTo" value="<?=e(date('Y-m-d'))?>"></label></div>
<label class="tw-field"><span>Lớp</span><select id="aiDataClass"><option value="">Tất cả lớp được xem</option><?php require_once __DIR__.'/includes/csdl_store.php';$scope=cds_ai_data_scope();foreach(cds_ai_data_classes() as $class):$name=(string)($class['name']??'');if($scope!==null&&!in_array($name,$scope,true))continue;?><option value="<?=e($name)?>"><?=e($name)?></option><?php endforeach;?></select></label>
</div>
<label class="tw-field"><span>Yêu cầu</span><textarea maxlength="12000" id="aiInput" placeholder="Ví dụ: Soạn kế hoạch kiểm tra chuyên môn theo nội dung sau..."></textarea></label>
<label class="tw-field" id="tw-reference-wrap"><span>Nội dung đối chiếu (không bắt buộc)</span><textarea id="aiReference" class="short" placeholder="Dán văn bản chỉ đạo, căn cứ hoặc ghi chú..."></textarea></label>
<label class="tw-field" id="tw-source-wrap"><span>Văn bản chính (DOCX, TXT, MD; tối đa 8 MB)</span><input type="file" id="aiSourceFile" accept=".docx,.txt,.md"></label>
<label class="tw-field" id="tw-files-wrap"><span>Tệp tham chiếu (DOCX, TXT, MD)</span><input type="file" id="aiReferenceFiles" multiple accept=".docx,.txt,.md"></label>
<div id="tw-context" class="tw-info" hidden><span id="tw-context-label"></span> <button class="tw-ghost" type="button" id="tw-clear-context">Bỏ ngữ cảnh</button></div>
<div class="tw-row"><button id="tw-dictate" class="tw-ghost" type="button" hidden>Nhập giọng nói</button><button class="tw-action" id="aiSubmit" type="button"><i class="bi bi-stars"></i> Thực hiện</button><?php if($workerReady): ?><button id="tw-queue-job" type="button" class="tw-ghost" hidden>Chạy nền</button><?php endif; ?><span id="aiStatus" class="tw-help" role="status"></span></div>
</div></div>
<div class="tw-card"><div class="tw-card-head"><h2><i class="bi bi-file-text"></i> Kết quả</h2><div class="tw-row"><button id="tw-follow-up" type="button" class="tw-ghost" disabled>Hỏi tiếp</button><button id="tw-save-result" type="button" class="tw-ghost" disabled>Lưu lịch sử</button><button id="tw-save-note" type="button" class="tw-ghost" disabled>Lưu tài liệu</button><button id="tw-speak" type="button" class="tw-ghost" hidden disabled>Nghe</button><button id="aiCopy" type="button" class="tw-ghost" disabled>Sao chép</button><button id="aiDownload" type="button" class="tw-ghost" disabled>Tải Word</button></div></div>
<div class="tw-output empty" id="aiResult"><div><i class="bi bi-chat-left-text" style="font-size:35px"></i><p>Kết quả sẽ xuất hiện ở đây. Vui lòng kiểm tra trước khi sử dụng.</p></div></div></div>
</div>
<div class="tw-card tw-result-editor" id="tw-editor" hidden><div class="tw-card-body">
<label class="tw-field"><span>Biên tập kết quả trước khi lưu</span><textarea id="tw-result-input" maxlength="24000" rows="10"></textarea></label>
<?php if($canPublishDoc): ?>
<form id="tw-drive-form" hidden><label class="tw-field"><span>Tên Google Docs</span><input name="title" maxlength="120" required></label>
<div class="tw-row"><button class="tw-ghost">Tạo Google Docs trong Drive dùng chung</button><a id="tw-drive-link" rel="noopener noreferrer" target="_blank" hidden>Mở tài liệu</a></div>
</form>
<?php endif; ?>
</div></div>
<?php endif;?>
</section>
<?php if ($available): ?>
<section id="tw-panel-tasks" class="tw-panel" aria-label="Quản lý công việc">
<h1 class="tw-section-title">Công việc của tôi</h1>
<div class="tw-card"><div class="tw-card-body">
<form id="tw-task-form">
<div class="tw-date-grid">
<label class="tw-field"><span>Tên công việc</span><input name="title" maxlength="180" required></label>
<label class="tw-field"><span>Số văn bản</span><input name="reference_number" maxlength="90"></label>
<label class="tw-field"><span>Hạn xử lý</span><input name="due_date" type="date"></label>
<label class="tw-field"><span>Ưu tiên</span><select name="priority"><option value="normal">Bình thường</option><option value="high">Cao</option></select></label>
</div>
<label class="tw-field"><span>Chi tiết</span><textarea name="details" class="short" maxlength="6000"></textarea></label>
<div class="tw-row"><button class="tw-action">Thêm công việc</button><button data-cancel-edit class="tw-ghost" type="button" hidden>Hủy sửa</button></div>
</form>
<details class="tw-import-tasks"><summary>Nhập danh sách công việc từ CSV</summary>
<p class="tw-help">Dùng CSV UTF-8 có cột Tên công việc. Có thể thêm Số văn bản, Hạn xử lý, Chi tiết. Dùng ngày YYYY-MM-DD hoặc DD/MM/YYYY.</p>
<form id="tw-task-import">
<label class="tw-field"><span>Tệp CSV (tối đa 256 KB, 100 công việc)</span><input type="file" name="csv" accept=".csv" required></label>
<button class="tw-ghost">Nhập vào công việc cá nhân</button>
</form></details>
<div class="tw-toolbar">
<label class="tw-field"><span>Tìm công việc</span><input id="tw-task-search" type="search" placeholder="Tên, số văn bản, nội dung"></label>
<label class="tw-field"><span>Trạng thái</span><select id="tw-task-filter"><option value="all">Tất cả</option><option value="open">Đang thực hiện</option><option value="late">Quá hạn</option><option value="done">Đã hoàn thành</option></select></label>
<button type="button" id="tw-calendar" class="tw-ghost">Tải lịch (.ics)</button>
</div><div class="tw-list" id="tw-task-list"></div>
</div></div>
</section>
<section id="tw-panel-notes" class="tw-panel" aria-label="Ghi chú và tài liệu">
<h1 class="tw-section-title">Ghi chú &amp; tài liệu cá nhân</h1>
<div class="tw-work"><div class="tw-card"><div class="tw-card-body"><form id="tw-note-form">
<label class="tw-field"><span>Tiêu đề</span><input required maxlength="180" name="title"></label>
<label class="tw-field"><span>Nội dung</span><textarea required maxlength="12000" name="content"></textarea></label>
<div class="tw-row"><button class="tw-action">Lưu ghi chú</button><button data-cancel-edit class="tw-ghost" type="button" hidden>Hủy sửa</button></div>
</form></div></div><div class="tw-card"><div class="tw-card-body">
<label class="tw-field"><span>Tìm trong ghi chú và tài liệu</span><input id="tw-note-search" type="search"></label>
<div id="tw-note-list" class="tw-list"></div></div></div></div>
</section>
<section id="tw-panel-jobs" class="tw-panel" aria-label="Tác vụ nền">
<h1 class="tw-section-title">Tác vụ nền</h1>
<p class="tw-section-sub"><?=$workerReady ? 'Có thể đóng trang sau khi gửi. Mở lại mục này để xem kết quả.' : 'Dịch vụ chạy nền chưa sẵn sàng trên máy chủ.'?></p>
<div class="tw-card"><div class="tw-card-body"><div id="tw-job-list" class="tw-list"></div></div></div>
</section>
<section id="tw-panel-history" class="tw-panel" aria-label="Lịch sử hội thoại"><h1 class="tw-section-title">Lịch sử hội thoại</h1><p class="tw-section-sub">Lưu tối đa 15 kết quả khi bạn chọn lưu.</p><div class="tw-card"><div class="tw-card-body">
<label class="tw-field"><span>Tìm trong hội thoại đã lưu</span><input id="tw-history-search" type="search"></label><div id="tw-history-list" class="tw-list"></div></div></div></section>
<?php endif;?>
<section id="tw-panel-connections" class="tw-panel" aria-label="Kết nối">
<h1 class="tw-section-title">Kết nối & ủy quyền</h1><p class="tw-section-sub">Chỉ hiển thị chức năng đã được phát triển. Cấu hình không đồng nghĩa với kết nối thành công.</p>
<div class="tw-grid">
<div class="tw-integration"><i class="bi bi-google"></i><div><h3>Google Drive</h3><p>Quản trị viên có thể tạo Google Docs từ kết quả soạn văn bản khi kho Drive dùng chung của CDS có thư mục Văn bản.</p><span class="tw-tag <?=$canPublishDoc?'ready':'pending'?>"><?=$canPublishDoc?'Đã cấu hình thư mục Văn bản':'Kho Drive dùng chung'?></span><?php if($isAdmin):?><p><a href="<?=e(BASE_URL)?>drive_settings.php">Cài đặt Drive</a></p><?php endif;?></div></div>
<div class="tw-integration"><i class="bi bi-inboxes"></i><div><h3>VNPT iOffice</h3><p>Quản trị viên có thể quản lý tài khoản đã mã hóa. Có thể dùng tệp CSV để nhập danh sách văn bản vào Công việc.</p><span class="tw-tag pending">Chưa đồng bộ tự động</span><?php if($isAdmin):?><p><a href="<?=e(BASE_URL)?>ioffice_settings.php">Quản lý tài khoản</a></p><?php endif;?></div></div>
<div class="tw-integration"><i class="bi bi-cpu"></i><div><h3>Nền tảng AI</h3><p>Cấu hình nhà cung cấp và mô hình AI được tái sử dụng từ CDS.</p><span class="tw-tag ready">Sử dụng API hiện có</span><?php if($isAdmin):?><p><a href="<?=e(BASE_URL)?>trolyai_legacy.php?settings=1">Thiết lập API</a></p><?php endif;?></div></div>
</div>
</section>
<section id="tw-panel-skills" class="tw-panel" aria-label="Kho kỹ năng">
<h1 class="tw-section-title">Kho kỹ năng</h1>
<div class="tw-grid"><?php foreach($available as $key=>$a):?><button type="button" class="tw-quick" data-quick="<?=e($key)?>"><i class="bi <?=e($a['icon'])?>"></i><strong><?=e($a['title'])?></strong><span><?=e($a['description'])?></span></button><?php endforeach;?></div>
<?php if ($available): ?>
<div class="tw-work"><div class="tw-card"><div class="tw-card-body">
<form id="tw-skill-form">
<label class="tw-field"><span>Tên kỹ năng cá nhân</span><input required maxlength="180" name="title"></label>
<label class="tw-field"><span>Hướng dẫn nghiệp vụ cho AI</span><textarea required maxlength="6000" name="content"></textarea></label>
<div class="tw-row"><button class="tw-action">Lưu kỹ năng</button><button data-cancel-edit class="tw-ghost" type="button" hidden>Hủy sửa</button></div>
</form>
<form id="tw-skill-import">
<label class="tw-field"><span>Nhập hướng dẫn từ SKILL.md hoặc ZIP (tối đa 1 MB)</span><input name="skill" type="file" accept=".md,.zip" required></label>
<button class="tw-ghost">Nhập kỹ năng</button>
</form></div></div>
<div class="tw-card"><div class="tw-card-body"><div id="tw-skill-list" class="tw-list"></div></div></div></div>
<?php endif;?>
</section>
</main></div>
<script>window.CDS_TROLYAI={
today:<?=json_encode((new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d'))?>,
aiCsrf:<?=json_encode((string)$_SESSION['ai_csrf'])?>,
workspaceCsrf:<?=json_encode((string)$_SESSION['trolyai_workspace_csrf'])?>,
assistants:<?=json_encode(array_map(static fn($a)=>['tasks'=>$a['task_labels']], $available),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>
};</script><script src="<?=e(BASE_URL)?>assets/trolyai-workspace.js?v=20261202-3"></script>
</body></html>
