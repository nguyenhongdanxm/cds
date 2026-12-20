<?php
/** The real hosting copier runs only against a disposable directory. No live endpoints or databases. */
$repo=dirname(__DIR__);$tmp=sys_get_temp_dir().'/cds-timetable-deploy-'.bin2hex(random_bytes(8));$target=$tmp.'/public';
$sentinels=[
 'data/timetable_builder.json'=>'{"active_plan":"keep-existing-draft","plans":[{"id":"keep-existing-draft","entries":[{"subject":"Toán","period":2}]}]}',
 'data/timetable_builder_week_existing.json'=>'{"exam_sessions":[{"enabled":true,"subject":"Ngữ văn"}],"plans":[{"id":"week-plan"}]}',
 'chuyenmon/data/assignments.json'=>'[{"teacher":"Existing teacher","class":"9A","periods":4}]',
 'chuyenmon/data/timetables.json'=>'[{"id":"published-week","active":true,"slots":[{"period":3}]}]',
 'data/users.json'=>'existing accounts',
 'uploads/evidence.txt'=>'existing uploaded evidence',
 'includes/database.conf'=>'existing private connection'
];
foreach($sentinels as$path=>$bytes){$dir=dirname($target.'/'.$path);if(!is_dir($dir))mkdir($dir,0750,true);file_put_contents($target.'/'.$path,$bytes);}
$files=['tkb_xep.php','tkb_editor.php','tkb_constraints.php','tkb_publish.php','tkb_exam.php',
 'includes/timetable_builder.php','includes/timetable_builder_store.php','includes/timetable_slot_validation.php',
 'includes/timetable_ai.php','includes/timetable_ai_language.php','includes/timetable_editor_ai.php',
 'includes/timetable_editor_assist.php','includes/timetable_editor_ai_panel.php',
 'includes/timetable_exam_config.php','includes/timetable_exam_panel.php','includes/timetable_exam_batch.php',
 'assets/timetable-workbench.js','assets/timetable-workbench.css','assets/timetable-editor-ai.js','assets/timetable-editor-controls.js'];
try{
 $env=getenv();$env['CDS_DEPLOY_PATH']=$target;$env['CDS_INSTANCE_CONFIG']=$tmp.'/no-instance.json';$env['CDS_DEPLOY_CONFIG']=$tmp.'/no-deploy.json';
 $process=proc_open([PHP_BINARY,$repo.'/tools/deploy_cds.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,$repo,$env);
 if(!is_resource($process))throw new RuntimeException('Cannot start isolated hosting deployment');
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
 if(proc_close($process)!==0||!str_contains($out,'CDS_DEPLOY_OK'))throw new RuntimeException('Deployment failed: '.$out.$err);
 foreach($files as$path)if(!is_file($target.'/'.$path)||hash_file('sha256',$repo.'/'.$path)!==hash_file('sha256',$target.'/'.$path))throw new RuntimeException('Missing/stale timetable deployment file: '.$path);
 // Follow the actual exam form action in the deployed UI, where the reported 404 occurred.
 preg_match_all('/<form\\b[^>]*action="([^"]+)"/',file_get_contents($target.'/includes/timetable_exam_panel.php'),$matches);
 if(!$matches[1])throw new RuntimeException('No deployed exam form to verify');
 foreach($matches[1]as$action){$path=parse_url($action,PHP_URL_PATH);if(!is_string($path)||!str_starts_with($path,'/')||!is_file($target.$path))throw new RuntimeException('Deployed exam form points to missing endpoint: '.$action);}
 foreach($sentinels as$path=>$bytes)if(file_get_contents($target.'/'.$path)!==$bytes)throw new RuntimeException('Existing school data overwritten: '.$path);
 $shell=file_get_contents($repo.'/tools/deploy_cpanel.sh');
 foreach(['tkb_xep.php','tkb_editor.php','tkb_constraints.php','tkb_publish.php','tkb_exam.php']as$path)if(!preg_match('/\\/bin\\/cp[^\\n]*\\b'.preg_quote($path,'/').'\\b/',$shell))throw new RuntimeException('Legacy shell deploy omits timetable endpoint: '.$path);
 foreach(['tkb_exam.php','includes/timetable_exam_config.php','includes/timetable_exam_panel.php']as$path)if(!str_contains(file_get_contents($repo.'/.cpanel.yml'),'-l '.$path))throw new RuntimeException('Missing cPanel lint: '.$path);
 echo "PASS: actual hosting copier deploys exam form target, timetable pages and dependencies byte-for-byte; draft schedules, exam rules, PCCM, published schedules, users, uploads and connection remain unchanged\n";
}finally{
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($it as$file)$file->isDir()&&!$file->isLink()?rmdir($file->getPathname()):unlink($file->getPathname());rmdir($tmp);
}

