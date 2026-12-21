<?php
// Synthetic maintenance previews; no database and no production writes.
define('ROOT_PATH',dirname(__DIR__));define('VIEW_PATH',ROOT_PATH.'/app/views');define('BASE_PATH','');$_SESSION=['csrf_token'=>'fixture-token'];$_GET=[];
class RoleMiddleware{public function check(...$args):bool{return true;}}
require ROOT_PATH.'/app/helpers/functions.php';require ROOT_PATH.'/app/helpers/ui.php';require ROOT_PATH.'/app/models/EraporRasSeed.php';require ROOT_PATH.'/app/models/EraporRasV2Plan.php';require ROOT_PATH.'/app/models/EraporRasReplacementPolicy.php';
$source=file_get_contents(VIEW_PATH.'/admin/erapor-ras-v2/index.php');$source=str_replace(["require VIEW_PATH.'/layouts/shell-header.php';","require VIEW_PATH.'/layouts/shell-footer.php';"],'',$source);$n=0;$ok=function($v,$m)use(&$n){if(!$v)throw new RuntimeException($m);$n++;};
foreach(EraporRasReplacementPolicy::OPERATIONS as$code=>$op){
 $case=$code;$_SESSION['ras_v2_preview']=['mode'=>$code,'sid'=>41,'reason'=>'Reviewed fixture'];$plan=EraporRasReplacementPolicy::plan($code,[]);$result=['row'=>['id'=>41,'nama_lengkap'=>'Murid Uji <script>','level_kelas'=>$op['level'],'nama_kelas'=>'Kelas Uji','status'=>'BELUM_DIISI','periode_nama'=>'Ganjil 2026/2027'],'plan'=>$plan,'applied'=>false];$error=null;$sessions=[['id'=>41,'nama_lengkap'=>'Murid Uji','level_kelas'=>$op['level'],'nama_kelas'=>'Kelas Uji','periode'=>'Rapor Ganjil','status'=>'BELUM_DIISI','ppi_terpisah'=>(int)$op['separate']]];
 ob_start();eval('?>'.$source);$html=ob_get_clean();$ok(str_contains($html,'Target: '.$op['target']),'correct explicit target');$ok(str_contains($html,'Murid Uji &lt;script&gt;'),'student escaped');$ok(substr_count($html,'<option value=')===8,'all and only approved operations');$ok(str_contains($html,'BUAT VERSI RAS'),'explicit confirmation retained');$ok(str_contains($html,'Ganjil 2026/2027'),'period visible before confirmation');
 if($op['mode']==='RESET_RAS')$ok(str_contains($html,'0/86')&&str_contains($html,'RAS dan narasi versi pengganti'),'reset scope visible');
 if($op['separate']&&empty($op['regular']))$ok(str_contains($html,'PPI tetap terpisah dan belum diajukan'),'separate PPI preserved notice');
 if(!empty($op['regular'])){$ok(str_contains($html,'Paket pengganti Regular, tanpa PPI.')&&!str_contains($html,'PPI tetap terpisah dan belum diajukan.'),'Regular preview does not promise to copy PPI');$regularSnapshot=$html;}
 if(!empty($op['clear_ras'])){$ok(str_contains($html,'Seluruh paket RAS versi pengganti akan kosong: RAS dan narasi, Agama, Ummi, BING, serta PPI.')&&str_contains($html,'RTS tidak disentuh.'),'whole RAS package reset excludes RTS');$ok(!str_contains($html,'Dokumen selain RAS tidak direset.'),'no misleading RAS-only promise');$packageSnapshot=$html;}
 if(!empty($op['reset_auxiliary'])&&empty($op['clear_ras'])){$ok(str_contains($html,'Agama, Ummi, BING dan PPI pada versi pengganti akan kosong.')&&str_contains($html,'Bukan Reset RAS'),'auxiliary-only reset scope prominent');$ok(str_contains($html,'tidak menambahkan PPI untuk murid Regular'),'no fabricated PPI');$auxiliarySnapshot=$html;}
 if($case==='RECONCILE_PUCUK'){$ok(str_contains($html,'43 indikator + narasi'),'Pucuk not V2');$snapshot=$html;}
}
if(in_array('--snapshot',$argv??[],true)){
 if(!is_dir(ROOT_PATH.'/docker/out'))mkdir(ROOT_PATH.'/docker/out',0700,true);$css='';foreach(['tokens','components','app-shell']as$c)$css.='<link rel="stylesheet" href="http://localhost:8000/assets/css/'.$c.'.css">';
 file_put_contents(ROOT_PATH.'/docker/out/ras-package-reset-maintenance-ui.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$css.'<style>'.colorCssVariables().'</style></head><body>'.$packageSnapshot.'</body></html>');
 file_put_contents(ROOT_PATH.'/docker/out/ras-auxiliary-reset-maintenance-ui.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$css.'<style>'.colorCssVariables().'</style></head><body>'.$auxiliarySnapshot.'</body></html>');
 file_put_contents(ROOT_PATH.'/docker/out/ras-regular-maintenance-ui.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$css.'<style>'.colorCssVariables().'</style></head><body>'.$regularSnapshot.'</body></html>');
 file_put_contents(ROOT_PATH.'/docker/out/ras-special-maintenance-ui.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$css.'<style>'.colorCssVariables().'</style></head><body>'.$snapshot.'</body></html>');
}
echo "PASS: $n special maintenance UI checks.\n";
