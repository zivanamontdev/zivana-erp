<?php
require_once __DIR__.'/support/mysql-clone.php';
/** Opt-in integration on a disposable LOCAL clone. php tests/erapor-optional-scope-mysql.php --run */
if(PHP_SAPI!=='cli'||!in_array('--run',$argv,true)){echo "Use --run against local pilot database only.\n";exit(1);}
define('ROOT_PATH',dirname(__DIR__));define('APP_PATH',ROOT_PATH.'/app');define('CONFIG_PATH',ROOT_PATH.'/config');define('BASE_PATH','');putenv('ERAPOR_API_ENABLED=false');
require CONFIG_PATH.'/config.php';require ROOT_PATH.'/vendor/autoload.php';require APP_PATH.'/helpers/functions.php';
spl_autoload_register(function($c){foreach(['core','models','middleware'] as $d){$p=APP_PATH.'/'.$d.'/'.$c.'.php';if(is_file($p)){require $p;return;}}});
if(!in_array(DB_HOST,['localhost','127.0.0.1','::1'],true))throw new RuntimeException('Local only');
$db=Database::getInstance();$name='zivana_optional_test_'.bin2hex(random_bytes(5));$db->exec("CREATE DATABASE $name");$n=0;$ok=function($v,$label)use(&$n){if(!$v)throw new RuntimeException($label);$n++;};
try{
 foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t){$db->exec("CREATE TABLE $name.`$t` LIKE `$t`");eraporCopyCloneRows($db,DB_NAME,$name,$t);}
 $db->exec("USE $name");$s=$db->query("SELECT * FROM erapor_sesi WHERE id=1 AND kondisi='Regular'")->fetch(PDO::FETCH_ASSOC);if(!$s)throw new RuntimeException('Requires local regular pilot draft #1');$sid=(int)$s['id'];$actor=(int)$s['guru_user_id'];
 $admin=(int)$db->query("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.nama='Superadmin' AND u.is_active=1 LIMIT 1")->fetchColumn();
 $q=$db->prepare('SELECT d.id,d.rubrik_id,r.jenis_dokumen FROM erapor_sesi_dokumen sd JOIN erapor_dokumen d ON d.id=sd.dokumen_id JOIN erapor_rubrik r ON r.id=d.rubrik_id WHERE sd.sesi_id=? ORDER BY sd.urutan');$q->execute([$sid]);$docs=$q->fetchAll(PDO::FETCH_ASSOC);$byType=array_column($docs,null,'jenis_dokumen');
 $a=$byType['AGAMA'];$db->exec('INSERT IGNORE INTO erapor_agama_belum_dikenalkan(sesi_id,dokumen_id,rubrik_id,item_id,diisi_oleh) SELECT '.$sid.','.$a['id'].','.$a['rubrik_id'].',i.id,'.$actor.' FROM erapor_agama_item i JOIN erapor_agama_sub su ON su.id=i.sub_id JOIN erapor_agama_lingkup l ON l.id=su.lingkup_id WHERE l.rubrik_id='.$a['rubrik_id']." AND i.semester='".$s['semester']."' AND i.aktif=1");
 $db->exec('INSERT IGNORE INTO erapor_agama_catatan(sesi_id,dokumen_id,rubrik_id,lingkup_id,isi,diisi_oleh) SELECT '.$sid.','.$a['id'].','.$a['rubrik_id'].",id,'Synthetic narrative',".$actor.' FROM erapor_agama_lingkup WHERE rubrik_id='.$a['rubrik_id'].' AND catatan_wajib=1 ORDER BY urutan LIMIT 1');
 $selected=EraporOptionalApprovalScope::filter($db,$s,$docs);$ok(array_column($selected,'jenis_dokumen')===['RAS','AGAMA'],'Empty optional excluded, mandatory retained');
 $u=$byType['UMMI'];$db->exec('INSERT IGNORE INTO erapor_ummi_periode(sesi_id,dokumen_id,rubrik_id,mulai_pra_tk,diisi_oleh) VALUES('.$sid.','.$u['id'].','.$u['rubrik_id'].',0,'.$actor.')');
 $ok(count(EraporOptionalApprovalScope::filter($db,$s,$docs))===2,'Ummi level initialization alone is not use');
 $b=$byType['BING'];$comment=(int)$db->query('SELECT id FROM erapor_bing_komentar WHERE rubrik_id='.$b['rubrik_id'].' LIMIT 1')->fetchColumn();
 $db->prepare('INSERT INTO erapor_bing_isian(sesi_id,dokumen_id,rubrik_id,komentar_id,isi,diisi_oleh) VALUES(?,?,?,?,?,?)')->execute([$sid,$b['id'],$b['rubrik_id'],$comment,'  ',$actor]);
 $ok(count(EraporOptionalApprovalScope::filter($db,$s,$docs))===2,'Whitespace is empty');
 $db->exec("UPDATE erapor_bing_isian SET isi='Synthetic comment' WHERE sesi_id=$sid");$ok(count(EraporOptionalApprovalScope::filter($db,$s,$docs))===3,'Partial English is included, not silently skipped');$db->exec("DELETE FROM erapor_bing_isian WHERE sesi_id=$sid");
 $db->prepare('INSERT INTO erapor_ummi_catatan(sesi_id,dokumen_id,rubrik_id,isi,diisi_oleh) VALUES(?,?,?,?,?)')->execute([$sid,$u['id'],$u['rubrik_id'],'Synthetic note',$actor]);$ok(count(EraporOptionalApprovalScope::filter($db,$s,$docs))===3,'Ummi note alone included');$db->exec("DELETE FROM erapor_ummi_catatan WHERE sesi_id=$sid");
 $flows=$db->query('SELECT * FROM erapor_alur_penyetuju')->fetchAll(PDO::FETCH_ASSOC);$scopes=$db->query('SELECT * FROM erapor_alur_dokumen')->fetchAll(PDO::FETCH_ASSOC);$plan=EraporApprovalPlan::build($docs,$flows,$scopes);
 foreach($plan as $r){$db->prepare('INSERT INTO erapor_sesi_penyetuju(sesi_id,penyetuju_id,kode,label,urutan,cakupan,status) VALUES(?,?,?,?,?,?,?)')->execute([$sid,$r['penyetuju_id'],$r['kode'],$r['label'],$r['urutan'],$r['cakupan'],'MENUNGGU']);$id=$db->lastInsertId();foreach($r['dokumen_ids'] as $did)$db->prepare('INSERT INTO erapor_sesi_penyetuju_dokumen(sesi_penyetuju_id,sesi_id,dokumen_id) VALUES(?,?,?)')->execute([$id,$sid,$did]);}
 $db->exec("UPDATE erapor_sesi SET status='MENUNGGU_TTD' WHERE id=$sid");
 $p=EraporOptionalScopeRepair::run($db,$sid,$admin);$ok($p['excluded']===['UMMI','BING'],'Legacy preview exclusions');$ok(count($p['stages'])===3,'PAI coordinator still required');
 try{EraporOptionalScopeRepair::run($db,$sid,$admin,true,'bad');throw new LogicException('Stale preview accepted');}catch(DomainException $e){$ok(true,'Stale rejected');}
 $protected=[];foreach(['erapor_rts_nilai','erapor_rts_belum_dikenalkan','erapor_ras_narasi','erapor_agama_belum_dikenalkan','erapor_agama_catatan'] as $t)$protected[$t]=$db->query("SELECT * FROM $t")->fetchAll(PDO::FETCH_ASSOC);
 EraporOptionalScopeRepair::run($db,$sid,$admin,true,$p['fingerprint']);$ok(!(int)$db->query("SELECT COUNT(*) FROM erapor_sesi_penyetuju WHERE sesi_id=$sid AND kode='KOORDINATOR_BING'")->fetchColumn(),'English waiting stage removed');
 foreach($protected as $t=>$rows)$ok($rows===$db->query("SELECT * FROM $t")->fetchAll(PDO::FETCH_ASSOC),'Grades unchanged '.$t);
 $q=$db->query("SELECT * FROM erapor_sesi_penyetuju WHERE sesi_id=$sid");$s['status']='MENUNGGU_TTD';$db->beginTransaction();EraporApprove::assertSnapshotScope($db,$s,$q->fetchAll(PDO::FETCH_ASSOC));$db->rollBack();$ok(true,'Repaired snapshot valid');
 $db->exec("UPDATE erapor_sesi_penyetuju SET status='DISETUJUI' WHERE sesi_id=$sid AND kode='KOORDINATOR_QURAN'");try{EraporOptionalScopeRepair::run($db,$sid,$admin);throw new LogicException('Approved session changed');}catch(DomainException $e){$ok(true,'Approved repair blocked');}
 $db->exec("DELETE FROM erapor_sesi_penyetuju_dokumen WHERE sesi_id=$sid");$db->exec("DELETE FROM erapor_sesi_penyetuju WHERE sesi_id=$sid");$db->exec("DELETE FROM erapor_sesi_log WHERE sesi_id=$sid");$db->exec("DELETE FROM erapor_sesi_penerimaan WHERE sesi_id=$sid");$db->exec("UPDATE erapor_sesi SET status='BELUM_DIISI' WHERE id=$sid");
 EraporConfirmFilled::confirm($db,$sid,$actor);EraporConfirmReception::confirm($db,$sid,$actor);
 $rows=$db->query("SELECT * FROM erapor_sesi_penyetuju WHERE sesi_id=$sid ORDER BY urutan,id")->fetchAll(PDO::FETCH_ASSOC);$ok(count($rows)===3 && !in_array('KOORDINATOR_BING',array_column($rows,'kode')),'New submissions skip English');$db->beginTransaction();EraporApprove::assertSnapshotScope($db,$s,$rows);$db->rollBack();$ok(true,'New snapshot validates');
 echo "PASS: $n optional approval integration checks.\n";
}finally{$db->exec('USE `'.DB_NAME.'`');$db->exec("DROP DATABASE $name");}
