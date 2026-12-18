<?php
require __DIR__.'/../app/models/EraporRtsSeed.php';
require __DIR__.'/../app/models/EraporRasSeed.php';
require __DIR__.'/../app/models/EraporRasV2Plan.php';
$n=0;$ok=static function(bool $v,string $m)use(&$n){if(!$v)throw new RuntimeException($m);$n++;};
$old=EraporRasSeed::load(__DIR__.'/../database/seeds/rubrik_ras_seed.json');$new=EraporRasSeed::load(__DIR__.'/../database/seeds/rubrik_ras_v2_seed.json');
$values=[];foreach($old['area'] as $a)foreach($a['sub_area'] as $s)foreach($s['indikator'] as $i)$values[$i['kode']]=4;
$before=serialize([$old,$values]);$p=EraporRasV2Plan::build($old,$new,$values,'Ranting');
$ok(count($p['items'])===85,'85 indicators');$ok($p['counts']===['copied'=>59,'new'=>24,'empty'=>0,'review'=>2,'conflict'=>0],'24 new, two broadened math competencies require review');$ok(serialize([$old,$values])===$before,'source values and seed unchanged');$ok($p['apply_allowed']===false,'mapping is read-only, never a reset permission');
$parent='ras_sosial_emosional__menyebutkan_nama_orang_tua';$alias='ras_sosial_emosional__menyebutkan_nama_orangtua';
$find=static fn($plan)=>array_values(array_filter($plan['items'],static fn($i)=>$i['target_code']==='ras_v2_sosial_emosional__menyebutkan_nama_orang_tua'))[0];
$ok($find($p)['candidate']===4 && count($find($p)['sources'])===2,'matching aliases collapse, both sources retained');
$values[$alias]=3;$p=EraporRasV2Plan::build($old,$new,$values,'Ranting');$ok($find($p)['state']==='conflict' && $find($p)['candidate']===null,'different values never silently choose max');
$values[$parent]=2;$p=EraporRasV2Plan::build($old,$new,$values,'Ranting');$ok($find($p)['state']==='conflict','second conflict pattern remains blocked');
$values[$parent]=0;$values[$alias]=null;$p=EraporRasV2Plan::build($old,$new,$values,'Ranting');$ok($find($p)['candidate']===0,'explicit Belum Dikenalkan is not empty');
$p=EraporRasV2Plan::build($old,$new,[],'Ranting');$ok($p['counts']['copied']===0 && $p['counts']['new']===24,'empty input is never autofilled with zero');
foreach(['Pucuk','Tunas',''] as $level){try{EraporRasV2Plan::build($old,$new,[],$level);throw new RuntimeException('Unexpected level accepted');}catch(DomainException $e){$ok(true,'only Ranting allowed');}}
foreach([5,-1,'4',false] as $bad){try{EraporRasV2Plan::build($old,$new,[$parent=>$bad],'Ranting');throw new RuntimeException('Invalid value accepted');}catch(DomainException $e){$ok(true,'invalid grade denied');}}
$codes=[];$labels=[];foreach($new['area'] as $a)foreach($a['sub_area'] as $s)foreach($s['indikator'] as $i){$codes[]=$i['kode'];$labels[]=preg_replace('/\s+/u','',strtolower($i['tujuan']));}
$ok(count(array_unique($labels))===85,'no normalized duplicate labels');$ok(!array_intersect(array_keys($values),$codes),'global indicator codes do not collide with V1');
$config=require __DIR__.'/../config/erapor-package.php';$ras=array_values(array_filter($config,static fn($r)=>$r['jenis']==='RAS'))[0];$ok($ras['kode']==='RAS_MONTESSORI_V2' && $ras['kode_level']['Pucuk']==='RAS_PUCUK_V1','new sessions select V2 while Pucuk remains separate');
echo "PASS: $n RAS V2 preparation/mapping checks.\n";
