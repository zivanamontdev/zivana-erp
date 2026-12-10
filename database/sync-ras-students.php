<?php
/** CLI only. Default dry-run; --apply for local use, --sql=PRIVATE_PATH for phpMyAdmin. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('ROOT_PATH',dirname(__DIR__));define('APP_PATH',ROOT_PATH.'/app');define('CONFIG_PATH',ROOT_PATH.'/config');
require CONFIG_PATH.'/config.php';require APP_PATH.'/core/Database.php';require APP_PATH.'/models/PilotDataImport.php';require APP_PATH.'/models/RasStudentWorkbook.php';
$file=$argv[1]??'';if(!is_file($file))throw new RuntimeException('Usage: php database/sync-ras-students.php workbook.xlsx [--apply] [--sql=/private/path.sql]');
$db=Database::getInstance();$source=RasStudentWorkbook::rows($file);$sql=[];$report=['source_sha256'=>hash_file('sha256',$file),'rows'=>count($source['students']),'new'=>0,'updated'=>0,'unchanged'=>0,'fields'=>[],'warnings'=>$source['warnings']];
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
 foreach($d as $col=>$v){if($col==='nama_lengkap')continue;$set[]='`'.$col.'`='.$q($v);if($old && (string)($old[$col]??'')!==(string)$v){$report['fields'][$col]=($report['fields'][$col]??0)+1;$changed=true;}}
 $sql[]='UPDATE murid SET '.implode(',',$set).' WHERE '.$where.';';
 if(!$old)$report['new']++;elseif($changed)$report['updated']++;else $report['unchanged']++;
 // Existing classes/teacher assignments are intentionally not replaced: sessions retain their original identity.
 $pic=$teacher($row['pic']);
 if($old){
  $cl=$db->query('SELECT level_kelas,nama_kelas FROM kelas WHERE id='.(int)$old['kelas_id'])->fetch(PDO::FETCH_ASSOC);
  if(!$cl || $cl['level_kelas']!==$row['level'] || $cl['nama_kelas']!==$row['kelas'])$report['warnings'][]=$d['nama_lengkap'].': kelas berbeda; tidak dipindahkan otomatis.';
  $assigned=$db->query('SELECT guru_id FROM kelas_guru_murid WHERE murid_id='.(int)$old['id'])->fetchColumn();
  if($assigned && $pic && (int)$assigned!==$pic)$report['warnings'][]=$d['nama_lengkap'].': PIC berbeda; tidak diganti otomatis.';
 }
 if($pic){
  $name=$db->query('SELECT nama FROM karyawan WHERE id='.$pic)->fetchColumn();
  $sql[]='INSERT INTO kelas_guru_murid(kelas_id,guru_id,murid_id) SELECT m.kelas_id,k.id,m.id FROM murid m JOIN karyawan k ON k.nama='.$q($name).' AND k.is_active=1 WHERE LOWER(TRIM(m.nama_lengkap))=LOWER('.$q($d['nama_lengkap']).') AND m.kelas_id='.$classSelect.' AND NOT EXISTS(SELECT 1 FROM kelas_guru_murid a WHERE a.murid_id=m.id);';
 }else $report['warnings'][]=$d['nama_lengkap'].': guru PIC tidak ditemukan/ambigu: '.$row['pic'];
}
$export="-- Private pupil data. Backup first. Run only after migration 20261022_murid_data_opsional.sql.\n-- Never resets accounts, report values, signatures or approvals. Existing assignments retained.\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n".implode("\n",$sql)."\nCOMMIT;\n";
foreach(array_slice($argv,2) as $arg)if(str_starts_with($arg,'--sql=')){file_put_contents(substr($arg,6),$export);chmod(substr($arg,6),0600);}
if(in_array('--apply',$argv,true)){
 $db->beginTransaction();try{foreach($sql as $statement)$db->exec($statement);$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}
 $report['applied']=true;
}
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;
