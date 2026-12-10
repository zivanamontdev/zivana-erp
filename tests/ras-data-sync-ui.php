<?php
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/controllers/RasDataSyncController.php');$job=file_get_contents($root.'/app/models/RasWorkbookSyncJob.php');$view=file_get_contents($root.'/app/views/admin/ras-data-sync/index.php');$config=file_get_contents($root.'/config/config.php');$routes=file_get_contents($root.'/routes/web.php');
$n=0;$check=function($ok)use(&$n){if(!$ok)throw new RuntimeException('Workbook sync safety contract failed');$n++;};
foreach(['RAS_DATA_SYNC_TOKEN','Superadmin','hash_equals','is_uploaded_file','SINKRONKAN DATA','ras_sync_preview','Cache-Control: no-store','X-Robots-Tag: noindex'] as $s)$check(str_contains($controller,$s));
foreach(['ERAPOR_API_ENABLED','GET_LOCK','FOR UPDATE','beginTransaction','rollBack','commit','fingerprint','accounts_created','mapping_changes','class_changes','wali_changes'] as $s)$check(str_contains($job,$s));
foreach(['csrf_token','multipart/form-data','fingerprint','Jalankan Sinkronisasi','Periksa'] as $s)$check(str_contains($view,$s));
$check(str_contains($routes,"'/sistem/sinkronisasi-ras'"));$check(str_contains($config,"'RAS_DATA_SYNC_TOKEN'"));
foreach(['TRANSFER_PIC:','allowTransfers','Transfer PIC sesi memerlukan Superadmin aktif','session_transfers'] as $s)$check(str_contains($job,$s));
$check(str_contains($view,'transfer_confirmation'));
$check(!str_contains($controller,'DataResetSeeder') && !str_contains($job,'DataResetSeeder'));
$check(!preg_match('/\b(shell_exec|passthru|proc_open|exec)\s*\(/',$controller));
echo "PASS: $n browser workbook sync safety/UI contracts.\n";
