<?php
if(!defined('ROOT_PATH'))define('ROOT_PATH',dirname(__DIR__));
require ROOT_PATH.'/app/models/EraporPackagePlan.php';require ROOT_PATH.'/app/models/EraporRasSeed.php';require ROOT_PATH.'/app/models/EraporRasV2Plan.php';require ROOT_PATH.'/app/models/EraporRasReplacementPolicy.php';
$n=0;$ok=function($v,$m)use(&$n){if(!$v)throw new RuntimeException($m);$n++;};$reject=function($f)use($ok){try{$f();}catch(DomainException){$ok(true,'rejected');return;}throw new RuntimeException('Unsafe policy accepted');};
$values=[];$old=EraporRasReplacementPolicy::seed('RAS_MONTESSORI_V1');foreach($old['area']as$a)foreach($a['sub_area']as$s)foreach($s['indikator']as$i)$values[$i['kode']]=0;
$p=EraporRasReplacementPolicy::plan('RECONCILE_PUCUK',$values);$ok(count($p['items'])===43,'Pucuk target 43');$ok($p['counts']['copied']===5&&$p['counts']['new']===38,'only five exactly identical competencies mapped');$ok(count(array_filter($p['items'],fn($x)=>$x['candidate']===0))===5,'zero retained');$ok($p['apply_allowed']===false,'planner read-only');
foreach($p['items']as$i)if($i['state']==='copied')$ok(count($i['sources'])===1,'unambiguous exact source');
foreach([null,1,2,3,4]as$value){$v=$values;$v['ras_nilai_agama_dan_moral__menyapa_dan_membalas_salam']=$value;$plan=EraporRasReplacementPolicy::plan('RECONCILE_PUCUK',$v);$i=array_values(array_filter($plan['items'],fn($x)=>$x['label']==='Menyapa dan membalas salam'))[0];$ok($i['candidate']===$value,'nullable scale preserved');}
$reject(fn()=>EraporRasReplacementPolicy::plan('RECONCILE_PUCUK',['unknown'=>4]));$reject(fn()=>EraporRasReplacementPolicy::plan('RECONCILE_PUCUK',['ras_nilai_agama_dan_moral__menyapa_dan_membalas_salam'=>'4']));$reject(fn()=>EraporRasReplacementPolicy::operation('anything'));
foreach(EraporRasReplacementPolicy::OPERATIONS as$op=>$policy){
 $s=['jenis'=>'AKHIR','semester'=>'GANJIL','status'=>'BELUM_DIISI','kondisi'=>'ABK','ppi_terpisah'=>(int)$policy['separate']];$master=!empty($policy['regular'])?'Reguler':null;
 EraporRasReplacementPolicy::assertContext($policy,$s,$policy['level'],$master);$ok(true,'explicit matching context');
 $reject(fn()=>EraporRasReplacementPolicy::assertContext($policy,$s,$policy['level']==='Pucuk'?'Ranting':'Pucuk',$master));
 $s['ppi_terpisah']=(int)!$policy['separate'];$reject(fn()=>EraporRasReplacementPolicy::assertContext($policy,$s,$policy['level'],$master));$s['ppi_terpisah']=(int)$policy['separate'];
 $s['semester']='GENAP';$reject(fn()=>EraporRasReplacementPolicy::assertContext($policy,$s,$policy['level'],$master));
}
$p=EraporRasReplacementPolicy::plan('RESET_RAS_V2',[]);$ok(count($p['items'])===85&&$p['counts']['copied']===0,'explicit V2 reset plan');$ok(EraporRasReplacementPolicy::operation('RESET_RAS')['source']==='RAS_MONTESSORI_V1','legacy reset never implicitly resets V2');$p=EraporRasReplacementPolicy::plan('UPGRADE_RAS_PPI',$values);$ok($p['preserve_separate_ppi']&&$p['target']==='RAS_MONTESSORI_V2','explicit separate PPI operation');
$regular=EraporRasReplacementPolicy::operation('RECONCILE_REGULAR');$session=['jenis'=>'AKHIR','semester'=>'GANJIL','status'=>'MENUNGGU_TTD','kondisi'=>'ABK','ppi_terpisah'=>1];
foreach([null,'ABK','unknown']as$master)$reject(fn()=>EraporRasReplacementPolicy::assertContext($regular,$session,'Ranting',$master));
$session['kondisi']='Regular';$reject(fn()=>EraporRasReplacementPolicy::assertContext($regular,$session,'Ranting','Reguler'));$session['kondisi']='ABK';$reject(fn()=>EraporRasReplacementPolicy::assertContext(EraporRasReplacementPolicy::operation('UPGRADE_RAS_PPI'),$session,'Ranting','Reguler'));
$v=[];$seed=EraporRasReplacementPolicy::seed('RAS_MONTESSORI_V2');foreach($seed['area']as$a)foreach($a['sub_area']as$s)foreach($s['indikator']as$i)$v[$i['kode']]=0;
$p=EraporRasReplacementPolicy::plan('RECONCILE_REGULAR',$v);$ok($p['counts']['copied']===85&&$p['counts']['new']===0&&$p['counts']['review']===0,'Regular reconciliation copies all 85, including mathematics/zeros');$ok(!$p['preserve_separate_ppi']&&$p['condition_reconciliation']['removed_active_documents']===['PPI'],'PPI kept only in archive');
$aux=EraporRasReplacementPolicy::operation('RESET_AUXILIARY_V2');$p=EraporRasReplacementPolicy::plan('RESET_AUXILIARY_V2',$v);$ok($p['counts']['copied']===85&&$p['document_reset']['preserve']===['RAS'],'auxiliary reset retains every zero grade, no remapping');$ok($p['document_reset']['clear']===['AGAMA','UMMI','BING','PPI']&&!$p['preserve_separate_ppi'],'explicit bounded reset scope');
foreach(['MENUNGGU_TTD','SELESAI']as$status){$s=['jenis'=>'AKHIR','semester'=>'GANJIL','status'=>$status,'kondisi'=>'ABK','ppi_terpisah'=>0];$reject(fn()=>EraporRasReplacementPolicy::assertContext($aux,$s,'Ranting','ABK'));}
echo "PASS: $n explicit RAS replacement policy checks.\n";
