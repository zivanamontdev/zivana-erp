<?php
/** Developer CLI; production uses /sistem/sinkronisasi-ras. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('ROOT_PATH',dirname(__DIR__));define('APP_PATH',ROOT_PATH.'/app');define('CONFIG_PATH',ROOT_PATH.'/config');
require CONFIG_PATH.'/config.php';require APP_PATH.'/core/Database.php';
foreach(['PilotDataImport','RasStudentWorkbook','RasWorkbookSync'] as $class)require APP_PATH.'/models/'.$class.'.php';
$file=$argv[1]??'';if(!is_file($file))throw new RuntimeException('Usage: php database/sync-ras-students.php workbook.xlsx [--apply] [--sql=PRIVATE_PATH]');
$db=Database::getInstance();$p=RasWorkbookSync::students($db,$file);
foreach(array_slice($argv,2) as $arg)if(str_starts_with($arg,'--sql=')){$f=substr($arg,6);file_put_contents($f,"-- Private master data; backup and review before import.\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n".implode("\n",$p['sql'])."\nCOMMIT;\n");chmod($f,0600);}
if(in_array('--apply',$argv,true)){$db->beginTransaction();try{foreach($p['sql'] as $sql)$db->exec($sql);$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}$p['report']['applied']=true;}
echo json_encode($p['report'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;
