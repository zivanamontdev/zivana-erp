<?php
require __DIR__.'/../app/models/EraporSessionPolicy.php';require __DIR__.'/../app/models/EraporContentRevision.php';require __DIR__.'/../app/models/EraporMigrationRunner.php';
$root=dirname(__DIR__);$n=0;$ok=function($v)use(&$n){if(!$v)throw new RuntimeException('Content revision safety contract failed');$n++;};
$db=new PDO('sqlite::memory:');$s=['id'=>1,'status'=>'BELUM_DIISI'];EraporContentRevision::assertWritable($db,$s,1,1,'2026-12-19','2026-12-10');$ok(!EraporContentRevision::available($db),'No schema leaves legacy behavior unchanged');
foreach([['MENUNGGU_TTD','2026-12-10'],['BELUM_DIISI','2027-01-01']] as [$status,$today]){try{EraporContentRevision::assertWritable($db,['id'=>1,'status'=>$status],1,1,'2026-12-19',$today);throw new RuntimeException('Legacy locks bypassed');}catch(DomainException $e){$ok(true,'Legacy lock retained');}}
$p=EraporMigrationRunner::plan($root.'/database/migrations/20261024_erapor_content_revision.sql');$ok(array_keys($p['steps'])===['erapor_revisi_isian','erapor_revisi_dokumen','erapor_revisi_log']);
$src=file_get_contents($root.'/app/models/EraporContentRevision.php');foreach(['OPEN','RETURNED','CLOSED','SUPERSEDED','bukti_sebelum','MINTA_ULANG','GET_LOCK','rollBack','json_encode','KIRIM_ULANG'] as $term)$ok(str_contains($src,$term));
$ok(str_contains($src,"'KOORDINATOR_BING'=>['BING']"));$ok(str_contains($src,"'KOORDINATOR_QURAN'=>['AGAMA','UMMI']"));$ok(str_contains($src,"'WALI_KELAS','KEPALA_SEKOLAH'=>['RTS','RAS','PPI']"));$ok(!str_contains($src,"SET status='BELUM_DIISI'"));$ok(!str_contains($src,'DELETE FROM erapor_persetujuan_snapshot'));
foreach(['EraporRtsEntry','EraporAgamaEntry','EraporUmmiEntry','EraporStructuredEntry'] as $class)$ok(str_contains(file_get_contents($root.'/app/models/'.$class.'.php'),'EraporContentRevision::assertWritable'));
foreach(['app/models/EraporPublication.php','app/models/EraporDistribution.php','app/models/EraporPpiWorkflow.php'] as $file)$ok(str_contains(file_get_contents($root.'/'.$file),'EraporContentRevision::assertNoActive'));
$ui=file_get_contents($root.'/public/assets/js/erapor-session.js');foreach(['data-erapor-revision-submit','waitSaving','retryBatch','/revisi/kirim'] as $term)$ok(str_contains($ui,$term));
echo "PASS: $n scoped content revision compatibility/security contracts.\n";
