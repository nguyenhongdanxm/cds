<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/ai_service.php';
require_once __DIR__.'/includes/ai_school_data.php';
require_once __DIR__.'/includes/ai_document_templates.php';
require_once __DIR__.'/includes/trolyai_workspace_jobs.php';
require_once __DIR__.'/includes/trolyai_workspace_catalog.php';
require_once __DIR__.'/includes/ioffice_vault.php';
require_module('trolyai','view');
$user=(array)(current_user()??[]);
$isAdmin=($user['role']??'')==='admin';
$assistants=cds_ai_assistants();
header('Cache-Control: no-store, private');
$available=array_filter($assistants, static fn($a)=>can_perm((string)$a['permission']));
$dataSources=isset($available['dulieu']) ? cds_ai_data_sources() : [];
$csdlLinks=[
    'overview'=>['csdl.overview','Tổng quan CSDL'],
    'statistics'=>['csdl.statistics','Thống kê giáo viên và học sinh'],
    'students'=>['csdl.students','Hồ sơ học sinh'],
    'teachers'=>['csdl.teachers','Hồ sơ giáo viên'],
    'classes'=>['csdl.classes','Lớp và khối'],
];
$csdlLinks=array_filter($csdlLinks, static fn($item)=>can_perm($item[0]));
$builtinSkills=$available ? cds_tw_builtin_skills($available) : [];
$skillLauncher=[
    'so-gd-cds-tao-van-ban'=>'bi-file-earmark-word',
    'the-thuc-van-ban-theo-nd30'=>'bi-file-check',
    'soan-ke-hoach-bai-day'=>'bi-mortarboard',
    'ra-de-kiem-tra'=>'bi-ui-checks-grid',
];

if(empty($_SESSION['ai_csrf']))$_SESSION['ai_csrf']=bin2hex(random_bytes(24));
if(empty($_SESSION['trolyai_workspace_csrf']))$_SESSION['trolyai_workspace_csrf']=bin2hex(random_bytes(24));
$settings=cds_ai_settings();
$providers=cds_ai_active_providers($settings);
$templateList=cds_ai_selectable_templates();
$drive=cds_drive_settings();
$canPublishDoc=$isAdmin && isset($available['vanban']) && !empty($drive['enabled']) && cds_drive_folder('documents',$drive)!=='';
$externalAccounts=cds_external_accounts();
$workerReady=cds_tw_worker_ready() && !empty($settings['enabled']);
$requestedAssistant=is_string($_GET['assistant']??null)?$_GET['assistant']:'';
$navigation=[
    ['chat','bi-chat-left-dots','Trợ lý AI'],
    ['skills','bi-grid','Kho kỹ năng'],
    ['tasks','bi-kanban','Công việc'],
    ['notes','bi-journal-text','Ghi chú & tài liệu'],
    ['history','bi-clock-history','Lịch sử hội thoại'],
    ['jobs','bi-hourglass-split','Tác vụ nền'],
    ['connections','bi-plug','Kết nối tài khoản'],
];
?><!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="same-origin"><title>TrolyAI Workspace – <?=e(SCHOOL_SHORT)?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?=e(BASE_URL)?>assets/trolyai-workspace.css?v=20261203-3" rel="stylesheet"></head>
<body class="tw-body">
<div class="tw-layout">
<aside class="tw-sidebar" aria-label="Điều hướng TrolyAI">
<a class="tw-logo" href="<?=e(BASE_URL)?>trolyai.php"><i class="bi bi-stars"></i><span><strong>TrolyAI</strong><small>Không gian làm việc AI · CDS</small></span></a>
<div><div class="tw-label">KHÔNG GIAN LÀM VIỆC</div><nav class="tw-side-nav">
<?php foreach($navigation as $n): if(!$available && in_array($n[0], ['tasks','notes','history','jobs','skills'], true)) continue; ?><button type="button" class="tw-nav<?=$n[0]==='chat'?' active':''?>" data-tab="<?=e($n[0])?>" aria-controls="tw-panel-<?=e($n[0])?>"><i class="bi <?=e($n[1])?>"></i><?=e($n[2])?></button><?php endforeach;?>
</nav></div>
<div class="tw-side-bottom">
<a href="<?=e(BASE_URL)?>"><i class="bi bi-grid"></i> Quay lại CDS</a>
<?php if($isAdmin):?><a href="<?=e(BASE_URL)?>trolyai_legacy.php?settings=1"><i class="bi bi-cpu"></i> Cài đặt mô hình AI</a><?php endif;?>
</div>
</aside>
<main class="tw-main">
<div class="tw-top"><div class="tw-crumb">CDS / <strong>TrolyAI Workspace</strong></div><div class="tw-pill"><i class="bi bi-shield-check"></i> Đăng nhập chung CDS · <?=e((string)($user['name']??$user['full_name']??$user['username']??'Người dùng'))?></div></div>
<?php show_flash();?>
<section id="tw-panel-chat" class="tw-panel active" aria-label="Trợ lý AI">
<div class="tw-hero"><div>
<h1>Trợ lý công việc nhà trường</h1>
<p>Soạn văn bản, chuẩn bị bài dạy và xử lý hồ sơ bằng kỹ năng theo từng nghiệp vụ.</p>
</div><?php if($builtinSkills): ?><button class="tw-ghost" type="button" data-open-tab="skills">Mở kho <?=count($builtinSkills)?> kỹ năng</button><?php endif; ?></div>
<?php if($available): ?>
<div class="tw-grid">
<?php foreach($skillLauncher as $id=>$icon): $skill=$builtinSkills[$id]; if($skill['assistant']==='') continue; ?>
<button class="tw-quick" type="button" data-builtin-skill="<?=e($id)?>"><i class="bi <?=e($icon)?>" aria-hidden="true"></i><strong><?=e($skill['title'])?></strong><span><?=e($skill['description'])?></span></button>
<?php endforeach; ?>
<?php if($dataSources): ?><button class="tw-quick" type="button" data-quick="dulieu" data-task="ask"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><strong>Phân tích dữ liệu CDS</strong><span>Tra cứu theo nguồn, lớp và thời gian</span></button><?php endif; ?>
<button class="tw-quick" type="button" data-open-tab="tasks"><i class="bi bi-kanban" aria-hidden="true"></i><strong>Quản lý công việc</strong><span>Theo dõi thời hạn và tiến độ xử lý</span></button>
</div>
<?php endif; ?>
<?php if(!$available):?><div class="tw-alert">Tài khoản chưa được cấp quyền sử dụng trợ lý AI. Hãy liên hệ quản trị CDS.</div><?php else:?>
<div class="tw-work"><div class="tw-card"><div class="tw-card-head"><h2><i class="bi bi-chat-square-dots"></i> Giao nhiệm vụ cho AI</h2><span class="tw-tag"><?=!empty($settings['enabled'])?'Đã bật hệ thống AI':'AI chưa bật'?></span></div><div class="tw-card-body">
<div class="tw-field"><span>Trợ lý</span><select id="aiAssistant"><?php foreach($available as $key=>$a):?><option value="<?=e($key)?>" <?=$key===$requestedAssistant?'selected':''?>><?=e($a['title'])?></option><?php endforeach;?></select></div>
<div class="tw-field"><span>Nhiệm vụ</span><select id="aiTask"></select></div>
<div class="tw-field"><span>Mô hình AI</span><select id="aiRequestProvider"><option value="">Mặc định hệ thống</option><?php foreach($providers as $key=>$p):?><option value="<?=e($key)?>"><?=e($p['label'])?></option><?php endforeach;?></select></div>
<div class="tw-field" id="tw-template-wrap" hidden><span>Mẫu văn bản</span><select id="aiTemplate"><option value="">Tự nhận diện loại văn bản</option><?php foreach($templateList as $t):?><option value="<?=e((string)($t['id']??''))?>"><?=e((string)($t['type_label']??'').': '.(string)($t['name']??''))?></option><?php endforeach;?></select></div>
<div class="tw-field" id="tw-data-wrap" hidden><div class="tw-info"><?=$dataSources?'Dữ liệu tổng hợp theo quyền CDS. Chọn khoảng thời gian tối đa 93 ngày.':'Tài khoản chưa có nguồn hoặc lớp được cấp quyền phân tích.'?></div><span>Nguồn dữ liệu</span>
<select id="aiDataSource"><option value="all">Tất cả nguồn được cấp quyền</option>
<?php foreach($dataSources as $key=>$source):?><option value="<?=e($key)?>"><?=e($source['label'])?></option><?php endforeach;?></select>
<div class="tw-date-grid" style="margin-top:12px"><label class="tw-field"><span>Từ ngày</span><input type="date" id="aiDataFrom" value="<?=e(date('Y-m-01'))?>"></label><label class="tw-field"><span>Đến ngày</span><input type="date" id="aiDataTo" value="<?=e(date('Y-m-d'))?>"></label></div>
<label class="tw-field"><span>Lớp</span><select id="aiDataClass"><option value="">Tất cả lớp được xem</option><?php $scope=cds_ai_data_scope();foreach($dataSources ? cds_ai_data_classes() : [] as $class):$name=(string)($class['name']??'');if($scope!==null&&!in_array($name,$scope,true))continue;?><option value="<?=e($name)?>"><?=e($name)?></option><?php endforeach;?></select></label>
<?php if($dataSources): ?><button id="tw-data-preview" class="tw-ghost" type="button">Xem số liệu CDS</button><div id="tw-data-results" class="tw-data-results" aria-live="polite" hidden></div><?php endif; ?>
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
<details class="tw-import-tasks" id="tw-import-tasks"><summary>Nhập danh sách công việc từ CSV</summary>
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
<h1 class="tw-section-title">Kết nối và thao tác</h1>
<div class="tw-grid">
<div class="tw-integration"><i class="bi bi-database" aria-hidden="true"></i><div>
<h3>CSDL nhà trường</h3>
<?php if($dataSources || $csdlLinks): ?>
<p>Dùng tài khoản CDS hiện tại. Quyền xem nguồn và phạm vi lớp do quản trị CDS cấp.</p>
<div class="tw-row">
<?php if($dataSources): ?><button class="tw-ghost" type="button" data-quick="dulieu" data-task="overview">Xem và phân tích số liệu</button><?php endif; ?>
<?php foreach($csdlLinks as $tab=>[, $label]): ?><a class="tw-ghost" href="<?=e(BASE_URL.'csdl.php?tab='.$tab)?>"><?=e($label)?></a><?php endforeach; ?>
</div>
<?php else: ?><p>Tài khoản chưa được cấp quyền truy cập CSDL từ Workspace.</p><?php endif; ?>
</div></div>
<div class="tw-integration"><i class="bi bi-inboxes" aria-hidden="true"></i><div>
<h3>VNPT iOffice</h3>
<p>Đăng nhập tại cổng VNPT. Danh sách công việc có thể đưa vào CDS qua CSV.</p>
<p><span class="tw-tag pending">Chưa kết nối trực tiếp</span></p>
<div class="tw-row">
<a class="tw-ghost" href="<?=e($externalAccounts['ioffice']['url'])?>" target="_blank" rel="noopener noreferrer">Mở cổng VNPT iOffice</a>
<?php if($isAdmin): ?><a class="tw-ghost" href="<?=e(BASE_URL)?>ioffice_settings.php#ioffice">Cấu hình tài khoản iOffice</a><?php endif; ?>
<?php if($available): ?><button class="tw-ghost" type="button" id="tw-ioffice-import">Nhập danh sách CSV</button><?php endif; ?>
<?php if(!empty($builtinSkills['ioffice-vanban-den']['assistant'])): ?><button class="tw-ghost" type="button" data-builtin-skill="ioffice-vanban-den">Tóm tắt văn bản đến</button><?php endif; ?>
</div></div></div>
<div class="tw-integration"><i class="bi bi-building" aria-hidden="true"></i><div>
<h3>CSDL ngành giáo dục Tuyên Quang</h3>
<p><span class="tw-tag pending">Chưa kết nối trực tiếp</span></p>
<div class="tw-row">
<a class="tw-ghost" href="<?=e($externalAccounts['csdl-nganh']['url'])?>" target="_blank" rel="noopener noreferrer">Mở CSDL ngành</a>
<?php if($isAdmin): ?><a class="tw-ghost" href="<?=e(BASE_URL)?>ioffice_settings.php#csdl-nganh">Cấu hình tài khoản CSDL ngành</a><?php endif; ?>
</div></div></div>
<div class="tw-integration"><i class="bi bi-google" aria-hidden="true"></i><div><h3>Google Drive</h3><p>Quản trị viên có thể tạo Google Docs từ kết quả soạn văn bản khi kho Drive dùng chung của CDS có thư mục Văn bản.</p><span class="tw-tag <?=$canPublishDoc?'ready':'pending'?>"><?=$canPublishDoc?'Đã cấu hình thư mục Văn bản':'Kho Drive dùng chung'?></span><?php if($isAdmin):?><p><a href="<?=e(BASE_URL)?>drive_settings.php">Cài đặt Drive</a></p><?php endif;?></div></div>
<div class="tw-integration"><i class="bi bi-cpu"></i><div><h3>Nền tảng AI</h3><p>Cấu hình nhà cung cấp và mô hình AI được tái sử dụng từ CDS.</p><span class="tw-tag ready">Sử dụng API hiện có</span><?php if($isAdmin):?><p><a href="<?=e(BASE_URL)?>trolyai_legacy.php?settings=1">Thiết lập API</a></p><?php endif;?></div></div>
</div>
</section>
<?php if($available): ?>
<section id="tw-panel-skills" class="tw-panel" aria-label="Kho kỹ năng">
<div class="tw-skills-header"><div><h1 class="tw-section-title">Kho kỹ năng nhà trường</h1><p class="tw-section-sub">Chọn một kỹ năng để nạp quy trình vào yêu cầu gửi cho trợ lý AI.</p></div><button class="tw-ghost" type="button" data-open-tab="chat">Về trợ lý AI</button></div>
<div class="tw-card tw-skill-controls">
<label class="tw-field"><span>Tìm kỹ năng</span><input id="tw-builtin-search" type="search" placeholder="Ví dụ Nghị định 30, ra đề, iOffice"></label>
<label class="tw-field"><span>Nhóm nghiệp vụ</span><select id="tw-builtin-group"><option value="">Tất cả</option><?php foreach(cds_tw_skill_groups() as $id=>$label): ?><option value="<?=e($id)?>"><?=e($label)?></option><?php endforeach; ?></select></label>
<p id="tw-builtin-count" class="tw-section-sub" role="status"><?=count($builtinSkills)?> kỹ năng</p>
</div>
<div id="tw-builtin-list" class="tw-skill-grid">
<?php foreach($builtinSkills as $id=>$skill): ?>
<article class="tw-card tw-skill-card" data-skill-card="<?=e($id)?>">
<span class="tw-skill-group"><?=e($skill['group_label'])?></span>
<h2><?=e($skill['title'])?></h2>
<p><?=e($skill['description'])?></p>
<details><summary>Xem quy trình</summary><div class="tw-skill-content"><?=e($skill['content'])?></div></details>
<button class="tw-ghost" type="button" data-builtin-skill="<?=e($id)?>"<?= $skill['assistant'] === '' ? ' disabled' : '' ?>><?= $skill['assistant'] === '' ? 'Cần quyền trợ lý phù hợp' : 'Dùng cho AI' ?></button>
</article>
<?php endforeach; ?>
</div>
<p id="tw-builtin-empty" class="tw-section-sub" hidden>Không tìm thấy kỹ năng phù hợp.</p>
<details class="tw-card tw-personal-skills" id="tw-personal-skills">
<summary>Kỹ năng cá nhân · Tạo và nhập thêm</summary>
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
</details>
</section>
<?php endif; ?>
</main></div>
<script>window.CDS_TROLYAI={
today:<?=json_encode((new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d'))?>,
aiCsrf:<?=json_encode((string)$_SESSION['ai_csrf'])?>,
workspaceCsrf:<?=json_encode((string)$_SESSION['trolyai_workspace_csrf'])?>,
builtinSkills:<?=json_encode(array_map(static fn($skill)=>array_intersect_key($skill, array_flip(['title','description','group','group_label','assistant','task'])), $builtinSkills), JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>,
assistants:<?=json_encode(array_map(static fn($a)=>['tasks'=>$a['task_labels']], $available),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>
};</script><script src="<?=e(BASE_URL)?>assets/trolyai-workspace.js?v=20261203-2"></script>
</body></html>
