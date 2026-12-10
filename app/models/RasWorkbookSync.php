<?php
/** Shared non-destructive workbook planner. SQL is server-generated, never client-supplied. */
final class RasWorkbookSync
{
 public static function students(PDO $db,string $path): array
 {
$source=RasStudentWorkbook::rows($path);$sql=[];$report=['changes'=>[],'source_sha256'=>hash_file('sha256',$path),'rows'=>count($source['students']),'new'=>0,'updated'=>0,'unchanged'=>0,'fields'=>[],'warnings'=>$source['warnings']];
$q=fn($v)=>$v===null?'NULL':$db->quote((string)$v);
$year=(int)$db->query('SELECT id FROM tahun_ajaran WHERE is_active=1')->fetchColumn();if(!$year)throw new RuntimeException('Tahun ajaran aktif belum tersedia.');
$existing=[];foreach($db->query('SELECT * FROM murid') as $m){$key=RasStudentWorkbook::key($m['nama_lengkap']);if(isset($existing[$key]))throw new RuntimeException('Nama murid duplikat pada database: '.$m['nama_lengkap']);$existing[$key]=$m;}
$staff=$db->query('SELECT k.id,k.nama FROM karyawan k JOIN users u ON u.karyawan_id=k.id WHERE k.is_active=1 AND u.is_active=1')->fetchAll(PDO::FETCH_ASSOC);
$teacher=function($name)use($staff){$base=explode(',',$name)[0];$base=RasStudentWorkbook::key($base);$found=[];foreach($staff as $s){$n=RasStudentWorkbook::key(explode(',',$s['nama'])[0]);if($n===$base || $n===$base.' m' || ($base==='nur fathirah rahma' && $n==='nur fathirah rahmah'))$found[$s['id']]=true;}return count($found)===1?(int)array_key_first($found):null;};
$classes=[];
foreach($source['students'] as $row){
 $d=$row['data'];$key=RasStudentWorkbook::key($d['nama_lengkap']);$old=$existing[$key]??null;
 $classWhere='tahun_ajaran_id=(SELECT id FROM tahun_ajaran WHERE is_active=1) AND level_kelas='.$q($row['level']).' AND nama_kelas='.$q($row['kelas']);
 $classSelect='(SELECT id FROM kelas WHERE '.$classWhere.')';
 $ck=$row['level'].' '.$row['kelas'];if(!isset($classes[$ck])){$classes[$ck]=true;$sql[]='INSERT INTO kelas(tahun_ajaran_id,level_kelas,nama_kelas) SELECT (SELECT id FROM tahun_ajaran WHERE is_active=1),'.$q($row['level']).','.$q($row['kelas']).' WHERE NOT EXISTS(SELECT 1 FROM kelas WHERE '.$classWhere.');';}
 // Match name, not workbook row number/database ID; never erase values absent from source.
 $where='LOWER(TRIM(nama_lengkap))=LOWER('.$q($d['nama_lengkap']).')';
 $fields=array_keys($d);$insert=$d;$insert['nama_panggilan']=explode(' ',$d['nama_lengkap'])[0];
 $sql[]='INSERT INTO murid(`'.implode('`,`',array_keys($insert)).'`,kelas_id) SELECT '.implode(',',array_map($q,array_values($insert))).','.$classSelect.' WHERE NOT EXISTS(SELECT 1 FROM murid WHERE '.$where.');';
 $set=[];$changed=false;
 foreach($d as $col=>$v){if($col==='nama_lengkap')continue;$set[]='`'.$col.'`='.$q($v);if($old && (string)($old[$col]??'')!==(string)$v){$report['fields'][$col]=($report['fields'][$col]??0)+1;$report['changes'][]=['name'=>$d['nama_lengkap'],'field'=>$col,'old'=>$old[$col]??'','new'=>$v];$changed=true;}}
 $sql[]='UPDATE murid SET '.implode(',',$set).' WHERE '.$where.';';
 if(!$old){$report['new']++;$report['changes'][]=['name'=>$d['nama_lengkap'],'field'=>'Murid baru','old'=>'','new'=>$row['level'].' '.$row['kelas']];}elseif($changed)$report['updated']++;else $report['unchanged']++;
 // Existing classes/teacher assignments are intentionally not replaced: sessions retain their original identity.
 $pic=$teacher($row['pic']);
 if($old){
  $cl=$db->query('SELECT level_kelas,nama_kelas FROM kelas WHERE id='.(int)$old['kelas_id'])->fetch(PDO::FETCH_ASSOC);
  if(!$cl || $cl['level_kelas']!==$row['level'] || $cl['nama_kelas']!==$row['kelas'])$report['warnings'][]=$d['nama_lengkap'].': kelas berbeda; harus tanpa sesi rapor sebelum dapat diselaraskan.';
  $assigned=$db->query('SELECT guru_id FROM kelas_guru_murid WHERE murid_id='.(int)$old['id'])->fetchColumn();
  if($assigned && $pic && (int)$assigned!==$pic)$report['warnings'][]=$d['nama_lengkap'].': PIC berbeda; kepemilikan sesi ikut ditransfer melalui sinkronisasi browser.';
 }
 if($pic){
  $name=$db->query('SELECT nama FROM karyawan WHERE id='.$pic)->fetchColumn();
  $sql[]='INSERT INTO kelas_guru_murid(kelas_id,guru_id,murid_id) SELECT m.kelas_id,k.id,m.id FROM murid m JOIN karyawan k ON k.nama='.$q($name).' AND k.is_active=1 WHERE LOWER(TRIM(m.nama_lengkap))=LOWER('.$q($d['nama_lengkap']).') AND m.kelas_id='.$classSelect.' AND NOT EXISTS(SELECT 1 FROM kelas_guru_murid a WHERE a.murid_id=m.id);';
 }else $report['warnings'][]=$d['nama_lengkap'].': guru PIC tidak ditemukan/ambigu: '.$row['pic'];
}

return ["sql"=>$sql,"report"=>$report];
 }
 public static function teachers(PDO $db,string $path): array
 {
$source=RasStudentWorkbook::rows($path);
$quote=fn($v)=>$db->quote((string)$v);
$base=function($v){$b=RasStudentWorkbook::key(explode(',',$v)[0]);return match($b){'putri nurul afivah m'=>'putri nurul afivah','nur fathirah rahma'=>'nur fathirah rahmah',default=>$b};};
$names=[];$walis=[];
foreach($source['students'] as $s){foreach(['wali','pic'] as $key){$b=$base($s[$key]);$names[$b]=$s[$key];if($key==='wali')$walis[$b]=true;}}
$report=['changes'=>[],'teachers'=>count($names),'accounts_created'=>0,'mapping_changes'=>0,'class_changes'=>0,'wali_changes'=>0,'session_transfers'=>0,'students'=>count($source['students'])];
$staff=[];
foreach($db->query('SELECT k.id,k.nama,u.id AS user_id,u.email,u.is_active AS user_active,k.is_active,j.nama AS jabatan,j.is_active AS job_active FROM karyawan k LEFT JOIN users u ON u.karyawan_id=k.id JOIN jabatan j ON j.id=k.jabatan_id') as $r){$b=$base($r['nama']);if(isset($names[$b])){if(isset($staff[$b]))throw new RuntimeException('Ambiguous teacher identity: '.$names[$b]);$staff[$b]=$r;}}
$sql=[];$accounts=[];$audit=[];$seenClasses=[];$transfers=[];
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
 if(!$r || !$r['user_id']){$report['accounts_created']++;$report['changes'][]='Akun baru: '.$name.' — '.$email;}
 if(!$r || !$r['user_id'])$accounts[]=['name'=>$name,'email'=>$email,'existing_locally'=>(bool)($r['user_id']??false),'password_if_created_in_production'=>$password];
}
foreach($source['students'] as $s){
 $d=$s['data'];$q=$db->prepare('SELECT m.id,m.kelas_id,a.guru_id FROM murid m LEFT JOIN kelas_guru_murid a ON a.murid_id=m.id WHERE LOWER(TRIM(m.nama_lengkap))=LOWER(?)');$q->execute([$d['nama_lengkap']]);$ms=$q->fetchAll(PDO::FETCH_ASSOC);if(count($ms)>1)throw new RuntimeException('Nama murid ambigu: '.$d['nama_lengkap']);$m=$ms[0]??['id'=>0,'kelas_id'=>0,'guru_id'=>0];
 $p=$staff[$base($s['pic'])];$w=$staff[$base($s['wali'])];
 $classWhere='tahun_ajaran_id=(SELECT id FROM tahun_ajaran WHERE is_active=1) AND level_kelas='.$quote($s['level']).' AND nama_kelas='.$quote($s['kelas']);
 $c=$db->query('SELECT id FROM kelas WHERE '.$classWhere)->fetchAll(PDO::FETCH_COLUMN);if(count($c)>1)throw new RuntimeException('Kelas tidak unik: '.$d['nama_lengkap']);$c=$c?:[0];
 $classChanged=!(int)$m['id'] || (int)$c[0]!== (int)$m['kelas_id'];
 if($classChanged)$report['class_changes']++;
 $changed=$classChanged || !isset($p['id']) || (int)$m['guru_id']!==(int)$p['id'];
 $sessions=$db->query('SELECT id,guru_user_id,status,kelas_id FROM erapor_sesi WHERE murid_id='.(int)$m['id'].' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
 if($classChanged && $sessions)throw new RuntimeException('Kelas berubah pada murid bersesi; rekonsiliasi kelas tetap terpisah: '.$d['nama_lengkap']);
 foreach($sessions as $session){
  if((int)$session['kelas_id']!==(int)$m['kelas_id'])throw new RuntimeException('Sesi historis memiliki kelas berbeda; perlu audit akses: '.$d['nama_lengkap']);
  if(!isset($p['user_id']) || (int)$session['guru_user_id']!==(int)$p['user_id']){
   $transfers[]=['id'=>(int)$session['id'],'from'=>(int)$session['guru_user_id'],'identity'=>$p['identity'],'status'=>$session['status']];
   $report['session_transfers']++;$report['changes'][]=$d['nama_lengkap'].': transfer PIC sesi #'.$session['id'].' ('.$session['status'].') → '.$s['pic'];
  }
 }
 if($changed){$report['mapping_changes']++;$report['changes'][]=$d['nama_lengkap'].': PIC → '.$s['pic'].'; kelas → '.$s['level'].' '.$s['kelas'];}
 $kid='(SELECT id FROM karyawan WHERE '.$p['identity'].')';
 $mid='(SELECT id FROM (SELECT DISTINCT id FROM murid WHERE LOWER(TRIM(nama_lengkap))=LOWER('.$quote($d['nama_lengkap']).')) AS source_student)';
 $cid='(SELECT id FROM kelas WHERE '.$classWhere.')';
 // Do not move ownership of an existing report. SQL skips conflicts; verify postflight before reopening access.
 $sql[]='UPDATE murid SET kelas_id='.$cid.' WHERE id='.$mid.' AND kelas_id<>'.$cid.' AND NOT EXISTS(SELECT 1 FROM erapor_sesi WHERE murid_id='.$mid.');';
 $sql[]='INSERT INTO kelas_guru_murid(kelas_id,guru_id,murid_id) SELECT '.$cid.','.$kid.',m.id FROM murid m WHERE m.id='.$mid.' AND m.kelas_id='.$cid.' AND NOT EXISTS(SELECT 1 FROM kelas_guru_murid a WHERE a.murid_id=m.id);';
 $sql[]='UPDATE kelas_guru_murid SET guru_id='.$kid.',kelas_id='.$cid.' WHERE murid_id='.$mid.' AND (kelas_id<>'.$cid.' OR guru_id<>'.$kid.');';
 $wu='(SELECT u.id FROM users u JOIN karyawan k ON k.id=u.karyawan_id WHERE '.str_replace('nama,','k.nama,',$w['identity']).' AND u.is_active=1 AND k.is_active=1)';
 $audit[]='SELECT '.$quote($d['nama_lengkap']).' AS murid,'.$quote($s['pic']).' AS pic_excel,(SELECT k.nama FROM kelas_guru_murid a JOIN karyawan k ON k.id=a.guru_id WHERE a.murid_id='.$mid.') AS pic_sekarang,'.$quote($s['level'].' '.$s['kelas']).' AS kelas_excel,(SELECT CONCAT(k.level_kelas,\' \',k.nama_kelas) FROM murid m JOIN kelas k ON k.id=m.kelas_id WHERE m.id='.$mid.') AS kelas_sekarang,(SELECT COUNT(*) FROM erapor_sesi WHERE murid_id='.$mid.') AS jumlah_sesi';
 $current=WaliKelas::forKelas($db,(int)$c[0]);if(!isset($seenClasses[$classWhere]) && (!$current || !isset($w['user_id']) || (int)$current['user_id']!==(int)$w['user_id'])){$report['wali_changes']++;$report['changes'][]='Wali '.$s['level'].' '.$s['kelas'].' → '.$s['wali'];}
 $seenClasses[$classWhere]=true;
 $sql[]='INSERT INTO erapor_wali_kelas(kelas_id,user_id,ditetapkan_oleh) VALUES('.$cid.','.$wu.',NULL) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id);';
}

return ["sql"=>$sql,"report"=>$report,"accounts"=>$accounts,"audit"=>$audit,"transfers"=>$transfers];
 }
}
