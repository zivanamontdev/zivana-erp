<?php
/** Developer CLI; production uses the transactional browser workflow. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('ROOT_PATH',dirname(__DIR__));define('APP_PATH',ROOT_PATH.'/app');define('CONFIG_PATH',ROOT_PATH.'/config');
require CONFIG_PATH.'/config.php';require APP_PATH.'/core/Database.php';
foreach(['PilotDataImport','RasStudentWorkbook','WaliKelas','RasWorkbookSync'] as $class)require APP_PATH.'/models/'.$class.'.php';
$file=$argv[1]??'';if(!is_file($file))throw new RuntimeException('Usage: php database/sync-ras-teachers.php workbook.xlsx [--apply] [--sql=PRIVATE_PATH] [--credentials=PRIVATE_PATH] [--audit=PRIVATE_PATH]');
$db=Database::getInstance();$p=RasWorkbookSync::teachers($db,$file);
if($p['transfers'] && (in_array('--apply',$argv,true) || count(array_filter($argv,fn($a)=>str_starts_with($a,'--sql=')))))throw new RuntimeException('Ada transfer sesi PIC: gunakan sinkronisasi browser agar pemilik sesi dan audit dipindahkan atomik.');
foreach(array_slice($argv,2) as $arg){
 $f=null;$data=null;
 if(str_starts_with($arg,'--sql=')){$f=substr($arg,6);$data="-- Private account/mapping patch; backup and review first. Existing passwords are preserved.\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n".implode("\n",$p['sql'])."\nCOMMIT;\n";}
 if(str_starts_with($arg,'--credentials=')){$f=substr($arg,14);$data=json_encode($p['accounts'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);}
 if(str_starts_with($arg,'--audit=')){$f=substr($arg,8);$data="-- Private read-only mapping review.\n".implode("\nUNION ALL\n",$p['audit']).";\n";}
 if($f!==null){file_put_contents($f,$data);chmod($f,0600);}
}
if(in_array('--apply',$argv,true)){$db->beginTransaction();try{foreach($p['sql'] as $sql)$db->exec($sql);$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}$p['report']['applied']=true;}
echo json_encode($p['report'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;
