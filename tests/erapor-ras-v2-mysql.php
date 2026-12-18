<?php
require_once __DIR__.'/support/mysql-clone.php';
/** Local clone only: never changes the source database or activates V2. */
if(PHP_SAPI!=='cli'||!in_array('--run',$argv,true)){echo "Use --run against local pilot.\n";exit(1);}
define('ROOT_PATH',dirname(__DIR__));define('APP_PATH',ROOT_PATH.'/app');define('CONFIG_PATH',ROOT_PATH.'/config');define('BASE_PATH','');
require CONFIG_PATH.'/config.php';spl_autoload_register(function($c){foreach(['core','models'] as $d){$p=APP_PATH.'/'.$d.'/'.$c.'.php';if(is_file($p)){require $p;return;}}});
if(!in_array(DB_HOST,['localhost','127.0.0.1','::1'],true))throw new RuntimeException('Local only');
$db=Database::getInstance();$source=$db->query('SELECT DATABASE()')->fetchColumn();$name='zivana_ras_v2_test_'.bin2hex(random_bytes(5));$db->exec("CREATE DATABASE `$name`");$n=0;$ok=function($v,$m)use(&$n){if(!$v)throw new RuntimeException($m);$n++;};
try{
 foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t){$db->exec("CREATE TABLE `$name`.`$t` LIKE `$t`");eraporCopyCloneRows($db,$source,$name,$t);}$db->exec("USE `$name`");
 $fp=new ReflectionMethod(EraporRtsSeed::class,'fingerprint');$old=[];foreach($db->query('SELECT id FROM erapor_rubrik')->fetchAll(PDO::FETCH_COLUMN) as $id)$old[$id]=$fp->invoke(null,$db,(int)$id);
 $tables=[];$seedTables=['erapor_rubrik','erapor_rubrik_bagian','erapor_rubrik_periode','erapor_rubrik_penandatangan','erapor_skala_nilai','erapor_rubrik_area','erapor_rubrik_sub_area','erapor_rubrik_grup','erapor_rubrik_indikator','erapor_seed_history'];
 foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t)if(!in_array($t,$seedTables,true))$tables[$t]=hash('sha256',serialize($db->query("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_ASSOC)));
 $seed=EraporRasSeed::load(ROOT_PATH.'/database/seeds/rubrik_ras_v2_seed.json');$ok(in_array(EraporRasSeed::apply($db,$seed),['seeded','already_seeded'],true),'new rubric inserted or verified unchanged');$ok(EraporRasSeed::apply($db,$seed)==='already_seeded','idempotent');
 foreach($old as $id=>$hash)$ok($fp->invoke(null,$db,(int)$id)===$hash,'existing rubric fingerprint preserved');
 foreach($tables as $t=>$hash)$ok(hash('sha256',serialize($db->query("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_ASSOC)))===$hash,'existing table unchanged: '.$t);
 $ok((int)$db->query("SELECT COUNT(*) FROM erapor_rubrik_indikator i JOIN erapor_rubrik_sub_area s ON s.id=i.sub_area_id JOIN erapor_rubrik_area a ON a.id=s.area_id JOIN erapor_rubrik r ON r.id=a.rubrik_id WHERE r.kode='RAS_MONTESSORI_V2'")->fetchColumn()===85,'85 stored indicators');
 echo "PASS: $n V2 local clone seed/preservation checks.\n";
}finally{if($db->inTransaction())$db->rollBack();$db->exec("USE `$source`");$db->exec("DROP DATABASE `$name`");}
