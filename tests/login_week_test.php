<?php
// Pure destination tests: no account or production schedule writes.
define('BASE_URL','/school/');
require __DIR__.'/../includes/login_notice_store.php';
require __DIR__.'/../includes/weekly_work_store.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
check(cds_ln_login_next('/school/admin.php?schedule_week=2026-11-23')==='/school/admin.php','Old dashboard week removed after login');
check(cds_ln_login_next('/school/admin.php?schedule_week=2026-11-23&date=2026-11-30#weeklyWorkTitle')==='/school/admin.php?date=2026-11-30#weeklyWorkTitle','Other filters and fragment preserved');
foreach(['/school/admin.php?view=weekly_schedule&week=2026-11-23','/school/admin.php?view=profile&schedule_week=2026-11-23','/school/hoclieu.php?tab=resources','/school/admin.php','/other/admin.php?schedule_week=2026-11-23'] as $url)check(cds_ln_login_next($url)===$url,'Explicit detail/deep links retained');
foreach(['//evil.test/path','https://evil.test',"/school/admin.php\r\nX-Test: bad",['bad']] as $url)check(cds_ln_login_next($url)==='/school/admin.php','Unsafe redirect denied');
date_default_timezone_set('UTC');
check(ww_week()->format('Y-m-d')===(new DateTimeImmutable('today',new DateTimeZone('Asia/Ho_Chi_Minh')))->modify('monday this week')->format('Y-m-d'),'Dashboard defaults to school-local current week');
check(ww_week('2026-11-30')->format('Y-m-d')==='2026-11-30','Monday rollover opens new week');
check(ww_week('2026-11-29')->format('Y-m-d')==='2026-11-23','Sunday remains previous week');
check(ww_week('2027-01-01')->format('Y-m-d')==='2026-12-28','Year boundary');
echo "PASS login week: stale dashboard date removed, deep links/filters preserved, unsafe redirects denied and school-local Monday/year rollover\n";
