<?php
/** CLI only. Run student dry-run/import first. Private SQL and credentials never belong in Git. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('ROOT_PATH',dirname(__DIR__));define('APP_PATH',ROOT_PATH.'/app');define('CONFIG_PATH',ROOT_PATH.'/config');
require CONFIG_PATH.'/config.php';require APP_PATH.'/core/Database.php';require APP_PATH.'/models/PilotDataImport.php';require APP_PATH.'/models/RasStudentWorkbook.php';require APP_PATH.'/models/WaliKelas.php';
if(!is_file($argv[1]??''))throw new RuntimeException('Usage: php database/sync-ras-teachers.php workbook.xlsx [--apply] [--sql=private.sql] [--credentials=private.json]');
$db=Database::getInstance();$source=RasStudentWorkbook::rows($argv[1]);
$quote=fn($v)=>$db->quote((string)$v);
$base=function($v){$b=RasStudentWorkbook::key(explode(',',$v)[0]);return match($b){'putri nurul afivah m'=>'putri nurul afivah','nur fathirah rahma'=>'nur fathirah rahmah',default=>$b};};
$names=[];$walis=[];
foreach($source['students'] as $s){foreach(['wali','pic'] as $key){$b=$base($s[$key]);$names[$b]=$s[$key];if($key==='wali')$walis[$b]=true;}}
$report=['teachers'=>count($names),'accounts_created'=>0,'mapping_changes'=>0,'class_changes'=>0,'wali_changes'=>0,'students'=>count($source['students'])];
$staff=[];
foreach($db->query('SELECT k.id,k.nama,u.id AS user_id,u.email,u.is_active AS user_active,k.is_active,j.nama AS jabatan,j.is_active AS job_active FROM karyawan k LEFT JOIN users u ON u.karyawan_id=k.id JOIN jabatan j ON j.id=k.jabatan_id') as $r){$b=$base($r['nama']);if(isset($names[$b])){if(isset($staff[$b]))throw new RuntimeException('Ambiguous teacher identity: '.$names[$b]);$staff[$b]=$r;}}
$sql=[];$accounts=[];$audit=[];$seenClasses=[];
foreach($names as $b=>$name){
 $r=$staff[$b]??null;
 if($r && (!(int)$r['is_active'] || !(int)$r['job_active'] || ($r['user_id'] && !(int)$r['user_active']) || !in_array($r['jabatan'],['Guru Kelas','Guru Shadow'],true)))throw new RuntimeException('Guru nonaktif/role tidak sesuai, perlu review: '.$name);
 $canonical=$r['nama']??$name;
 $identity='LOWER(TRIM(SUBSTRING_INDEX(nama,\',\',1))) IN ('.$quote($b).($b==='putri nurul afivah'?','.$quote($b.' m'):'').($b==='nur fathirah rahmah'?','.$quote('nur fathirah rahma'):'').')';
 $role=isset($walis[$b])?'Guru Kelas':'Guru Shadow';
 $email=$r['email']??preg_replace('/[^a-z.]/','',str_replace(' ','.',$b)).'@sekolahzivanamontessori.sch.id';
 // Random passwords are proposed ONLY for accounts absent at import time. Existing hashes never updated.
 $password=bin2hex(random_bytes(12)).'!Za';$hash=password_hash($password,PASSWORD_DEFAULT);
 $sql[]='INSERT INTO karyawan(jabatan_id,nama,is_active) SELECT id,'.$quote($canonical).',1 FROM jabatan WHERE nama='.$quote($role).' AND is_active=1 AND NOT EXISTS(SELECT 1 FROM karyawan WHERE '.$identity.');';
 $sql[]='INSERT INTO users(karyawan_id,role_id,email,password_hash,is_active) SELECT k.id,j.role_id,'.$quote($email).','.$quote($hash).',1 FROM karyawan k JOIN jabatan j ON j.id=k.jabatan_id WHERE '.str_replace('nama,','k.nama,',$identity).' AND k.is_active=1 AND j.is_active=1 AND NOT EXISTS(SELECT 1 FROM users u WHERE u.karyawan_id=k.id);';
 $staff[$b]=['identity'=>$identity,'email'=>$email]+($r??[]);
 if(!$r || !$r['user_id'])$report['accounts_created']++;
 $accounts[]=['name'=>$name,'email'=>$email,'existing_locally'=>(bool)($r['user_id']??false),'password_if_created_in_production'=>$password];
}
foreach($source['students'] as $s){
 $d=$s['data'];$q=$db->prepare('SELECT m.id,m.kelas_id,a.guru_id FROM murid m LEFT JOIN kelas_guru_murid a ON a.murid_id=m.id WHERE LOWER(TRIM(m.nama_lengkap))=LOWER(?)');$q->execute([$d['nama_lengkap']]);$ms=$q->fetchAll(PDO::FETCH_ASSOC);if(count($ms)!==1)throw new RuntimeException('Impor master murid terlebih dahulu: '.$d['nama_lengkap']);$m=$ms[0];
 $p=$staff[$base($s['pic'])];$w=$staff[$base($s['wali'])];
 $classWhere='tahun_ajaran_id=(SELECT id FROM tahun_ajaran WHERE is_active=1) AND level_kelas='.$quote($s['level']).' AND nama_kelas='.$quote($s['kelas']);
 $c=$db->query('SELECT id FROM kelas WHERE '.$classWhere)->fetchAll(PDO::FETCH_COLUMN);if(count($c)!==1)throw new RuntimeException('Kelas tidak unik/tersedia: '.$d['nama_lengkap']);
 $classChanged=(int)$c[0]!== (int)$m['kelas_id'];
 if($classChanged)$report['class_changes']++;
 $changed=$classChanged || !isset($p['id']) || (int)$m['guru_id']!==(int)$p['id'];
 if($changed){$n=(int)$db->query('SELECT COUNT(*) FROM erapor_sesi WHERE murid_id='.(int)$m['id'])->fetchColumn();if($n)throw new RuntimeException('PIC berubah pada murid yang sudah punya sesi; rekonsiliasi terpisah: '.$d['nama_lengkap']);$report['mapping_changes']++;}
 $kid='(SELECT id FROM karyawan WHERE '.$p['identity'].')';
 $mid='(SELECT id FROM (SELECT DISTINCT id FROM murid WHERE LOWER(TRIM(nama_lengkap))=LOWER('.$quote($d['nama_lengkap']).')) AS source_student)';
 $cid='(SELECT id FROM kelas WHERE '.$classWhere.')';
 // Do not move ownership of an existing report. SQL skips conflicts; verify postflight before reopening access.
 $sql[]='UPDATE murid SET kelas_id='.$cid.' WHERE id='.$mid.' AND kelas_id<>'.$cid.' AND NOT EXISTS(SELECT 1 FROM erapor_sesi WHERE murid_id='.$mid.');';
 $sql[]='INSERT INTO kelas_guru_murid(kelas_id,guru_id,murid_id) SELECT '.$cid.','.$kid.',m.id FROM murid m WHERE m.id='.$mid.' AND m.kelas_id='.$cid.' AND NOT EXISTS(SELECT 1 FROM kelas_guru_murid a WHERE a.murid_id=m.id);';
 $sql[]='UPDATE kelas_guru_murid SET guru_id='.$kid.',kelas_id='.$cid.' WHERE murid_id='.$mid.' AND (kelas_id<>'.$cid.' OR guru_id<>'.$kid.') AND NOT EXISTS(SELECT 1 FROM erapor_sesi WHERE murid_id='.$mid.');';
 $wu='(SELECT u.id FROM users u JOIN karyawan k ON k.id=u.karyawan_id WHERE '.str_replace('nama,','k.nama,',$w['identity']).' AND u.is_active=1 AND k.is_active=1)';
 $audit[]='SELECT '.$quote($d['nama_lengkap']).' AS murid,'.$quote($s['pic']).' AS pic_excel,(SELECT k.nama FROM kelas_guru_murid a JOIN karyawan k ON k.id=a.guru_id WHERE a.murid_id='.$mid.') AS pic_sekarang,'.$quote($s['level'].' '.$s['kelas']).' AS kelas_excel,(SELECT CONCAT(k.level_kelas,\' \',k.nama_kelas) FROM murid m JOIN kelas k ON k.id=m.kelas_id WHERE m.id='.$mid.') AS kelas_sekarang,(SELECT COUNT(*) FROM erapor_sesi WHERE murid_id='.$mid.') AS jumlah_sesi';
 $current=WaliKelas::forKelas($db,(int)$c[0]);if(!isset($seenClasses[$c[0]]) && (!$current || !isset($w['user_id']) || (int)$current['user_id']!==(int)$w['user_id']))$report['wali_changes']++;
 $seenClasses[$c[0]]=true;
 $sql[]='INSERT INTO erapor_wali_kelas(kelas_id,user_id,ditetapkan_oleh) VALUES('.$cid.','.$wu.',NULL) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id);';
}
$export="-- PRIVATE: back up database; review target identities/accounts before import.\n-- Existing passwords and report snapshots are never replaced.\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n".implode("\n",$sql)."\nCOMMIT;\n";
foreach(array_slice($argv,2) as $a){if(str_starts_with($a,'--audit=')){$f=substr($a,8);file_put_contents($f,"-- Read-only mapping review before and after import. Private student data.\n".implode("\nUNION ALL\n",$audit).";\n");chmod($f,0600);}if(str_starts_with($a,'--sql=')){$f=substr($a,6);file_put_contents($f,$export);chmod($f,0600);}if(str_starts_with($a,'--credentials=')){$f=substr($a,14);file_put_contents($f,json_encode($accounts,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));chmod($f,0600);}}
if(in_array('--apply',$argv,true)){$db->beginTransaction();try{foreach($sql as $s)$db->exec($s);$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}$report['applied']=true;}
echo json_encode($report,JSON_PRETTY_PRINT),PHP_EOL;
