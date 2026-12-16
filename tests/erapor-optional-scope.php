<?php
$root=dirname(__DIR__);$scope=file_get_contents($root.'/app/models/EraporOptionalApprovalScope.php');$repair=file_get_contents($root.'/app/models/EraporOptionalScopeRepair.php');$controller=file_get_contents($root.'/app/controllers/EraporOptionalScopeController.php');$new=file_get_contents($root.'/app/models/EraporConfirmReception.php');$validate=file_get_contents($root.'/app/models/EraporApprove.php');$n=0;
$ok=function($v)use(&$n){if(!$v)throw new RuntimeException('Optional approval safety contract failed');$n++;};
foreach(['CAKUPAN_OPSIONAL_V1','mulai_pra_tk','BING','UMMI'] as $s)$ok(str_contains($scope,$s));
$ok(str_contains($new,'EraporOptionalApprovalScope::filter'));$ok(str_contains($new,'EraporOptionalApprovalScope::EVENT'));$ok(str_contains($validate,'EraporOptionalApprovalScope::marked'));
foreach(['ERAPOR_OPTIONAL_SCOPE_TOKEN','Superadmin','hash_equals','PERBAIKI CAKUPAN','optional_scope_preview','Cache-Control: no-store'] as $s)$ok(str_contains($controller,$s));
foreach(['erapor_persetujuan_snapshot','erapor_publikasi_pdf','fingerprint','FOR UPDATE','GET_LOCK','rollBack','SCOPE_DROP_STAGE:','SCOPE_DROP_DOC:'] as $s)$ok(str_contains($repair,$s));
$ok(!preg_match('/DELETE FROM erapor_(bing|ummi|agama|rts|ras)_/',$repair));
$ok(!str_contains($repair,"SET status='DISETUJUI'"));
echo "PASS: $n optional approval routing/repair safety contracts.\n";
