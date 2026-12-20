<?php
if(!function_exists('e')){function e(mixed $v): string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}}
require __DIR__.'/../app/models/EraporPackagePdfRenderer.php';
$n=0;$ok=function($v,$m)use(&$n){if(!$v)throw new RuntimeException($m);$n++;};
$city=new ReflectionMethod(EraporPackagePdfRenderer::class,'signatureCity');
foreach([
 'Makassar'=>'Makassar',
 'Kota Makassar, Sulawesi Selatan 90231'=>'Makassar',
 'Jl. Contoh No. 7, Kota Bandung, Jawa Barat'=>'Bandung',
 'Kab. Gowa 92111'=>'Gowa',
 'Komp. Contoh Blok A4 No. 1'=>'Makassar',
 'Jalan Contoh Panjang'=>'Makassar',
 'Perum Anggrek Indah'=>'Makassar',
 'Tangerang Selatan'=>'Tangerang Selatan',
 ''=>'Makassar',
 '<script>bad</script>'=>'Makassar',
] as $input=>$expected)$ok($city->invoke(null,$input)===$expected,'city-only location: '.$input);
$signature=new ReflectionMethod(EraporPackagePdfRenderer::class,'signatureBlock');
foreach(['RTS','RAS','AGAMA','UMMI','BING','PPI'] as $kind)foreach(['Ganjil','Genap'] as $semester){
 $block=['tempat'=>'Komp. Contoh Blok A4 No. 1','tanggal'=>'21 Desember 2026','signers'=>[]];$before=serialize($block);
 $d=['jenis_dokumen'=>$kind,'signers'=>[['peran'=>'KEPALA_SEKOLAH','jabatan_cetak'=>'Kepala Sekolah','urutan'=>1],['peran'=>'GURU_KELAS','jabatan_cetak'=>'Guru Kelas','urutan'=>2]]];
 $html=$signature->invoke(null,[],$d,'Pengesahan '.$semester,$block);
 $ok(str_contains($html,'Makassar, 21 Desember 2026')&&!str_contains($html,'Komp.')&&!str_contains($html,'Blok'),'all signature sections use city only: '.$kind.' '.$semester);
 $ok(serialize($block)===$before,'signer snapshot remains unchanged');
}
$text=new ReflectionMethod(EraporPackagePdfRenderer::class,'text');
$raw="\u{FEFF}\tPencapaian <anak>\u{00A0}sesuai harapan.\r\nBaris kedua.\u{200B}\x00";$before=$raw;
$out=$text->invoke(null,$raw);$ok($out==="Pencapaian &lt;anak&gt; sesuai harapan.<br>\nBaris kedua.",'paste artifacts removed only while rendering; line breaks and escaping preserved');$ok($raw===$before,'original narrative is never changed');
$arabic="بِسْمِ\u{200C}الله\u{200D}";$ok($text->invoke(null,$arabic)===$arabic,'Arabic diacritics and shaping joiners retained');
$ok($text->invoke(null,'Pencapaian perkembangan anak. Semangat!')==='Pencapaian perkembangan anak. Semangat!','ordinary ASCII narrative stays identical');
echo "PASS: $n city-only signature and print-text cleanup checks.\n";
