<?php
if (!function_exists('e')) {
    function e(mixed $value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
}
require __DIR__.'/../app/models/EraporPackagePdfRenderer.php';

$assertions=0;
$check=static function(bool $condition,string $message) use (&$assertions): void {
    if (!$condition) throw new RuntimeException($message);
    $assertions++;
};
$student=['nama_lengkap'=>'<Nama Murid>','nama_panggilan'=>'Ananda','nisn'=>'123','tempat_lahir'=>'Makassar',
    'tanggal_lahir'=>'2020-01-01','nama_kelas'=>'Ranting Akasia','usia'=>'6 tahun'];
$package=['student'=>$student,'period'=>['jenis'=>'TENGAH','label'=>'Tengah Semester Ganjil','tahun_label'=>'2025/2026','semester_label'=>'GANJIL'],
    'school'=>['snapshot'=>['nama_komersial'=>'TK Zivana'],'logo_data_uri'=>'']];
$signers=[
    ['peran'=>'GURU_KELAS','jabatan_cetak'=>'Guru Kelas','posisi_cetak'=>'kiri','urutan'=>1],
    ['peran'=>'KEPALA_SEKOLAH','jabatan_cetak'=>'Kepala Sekolah','posisi_cetak'=>'tengah','urutan'=>2],
];
$emptySignature=['signers'=>[],'tempat'=>'','tanggal'=>null];

$signatureBlock=new ReflectionMethod(EraporPackagePdfRenderer::class,'signatureBlock');
$signatureHtml=$signatureBlock->invoke(null,$package,[
    'signers'=>[
        ['peran'=>'KOORDINATOR_BING','jabatan_cetak'=>'English Coordinator','posisi_cetak'=>'kiri','urutan'=>1],
        ['peran'=>'GURU_KELAS','jabatan_cetak'=>'English Teacher','posisi_cetak'=>'kanan','urutan'=>2],
        ['peran'=>'KEPALA_SEKOLAH','jabatan_cetak'=>'Principal','posisi_cetak'=>'tengah','urutan'=>3],
    ],
], 'Pengesahan Rapor', ['signers'=>[
    'GURU_KELAS'=>['nama'=>'Wali Kelas','ttd_data_uri'=>'data:image/png;base64,d2FsaQ=='],
    'KOORDINATOR_BING'=>['nama'=>'Koordinator Inggris','ttd_data_uri'=>null],
    'KEPALA_SEKOLAH'=>['nama'=>'Kepala Sekolah','ttd_data_uri'=>null],
], 'tempat'=>'Makassar','tanggal'=>'1 Oktober 2026']);
$check(str_contains($signatureHtml,'Guru Wali Kelas') && !str_contains($signatureHtml,'English Teacher') && str_contains($signatureHtml,'Wali Kelas'),
    'Right slot is always "Guru Wali Kelas" (no "English Teacher"); class-mapped teacher signature stays visible');
$check(str_contains($signatureHtml,'English Coordinator') && str_contains($signatureHtml,'Principal')
    && str_contains($signatureHtml,'Orang Tua Siswa'),'Coordinator, principal, and parent receipt slots remain visible');

// Label slot wali seragam di semua jenis rapor; Ummi (tanpa slot wali di rubrik) mendapat slot itu di kanan.
$waliSigner=['GURU_KELAS'=>['nama'=>'Wali Uji','ttd_data_uri'=>null],'KEPALA_SEKOLAH'=>['nama'=>'Kepala Uji','ttd_data_uri'=>null],'KOORDINATOR_QURAN'=>['nama'=>'Koordinator Uji','ttd_data_uri'=>null]];
$rubricSigners=[
    'RTS'=>[['peran'=>'KEPALA_SEKOLAH','jabatan_cetak'=>'Kepala Sekolah','urutan'=>1],['peran'=>'GURU_KELAS','jabatan_cetak'=>'Guru Kelas {nama_kelas}','urutan'=>2]],
    'AGAMA'=>[['peran'=>'KEPALA_SEKOLAH','jabatan_cetak'=>'Kepala TK','urutan'=>1],['peran'=>'GURU_KELAS','jabatan_cetak'=>'Guru Kelas','urutan'=>2]],
    'PPI'=>[['peran'=>'KEPALA_SEKOLAH','jabatan_cetak'=>'Kepala TK','prefiks'=>'Mengetahui,','urutan'=>1],['peran'=>'GURU_KELAS','jabatan_cetak'=>'Guru Kelas','urutan'=>2]],
    'UMMI'=>[['peran'=>'KEPALA_SEKOLAH','jabatan_cetak'=>'Kepala TK','urutan'=>1],['peran'=>'KOORDINATOR_QURAN','jabatan_cetak'=>'Koordinator Al-Quran','urutan'=>2]],
    'BING'=>[['peran'=>'KOORDINATOR_BING','jabatan_cetak'=>'English Coordinator','posisi_cetak'=>'kiri','urutan'=>1],['peran'=>'GURU_KELAS','jabatan_cetak'=>'English Teacher','posisi_cetak'=>'kanan','urutan'=>2],['peran'=>'KEPALA_SEKOLAH','jabatan_cetak'=>'Principal','posisi_cetak'=>'tengah','urutan'=>3]],
];
foreach ($rubricSigners as $type=>$rows) {
    $h=$signatureBlock->invoke(null,$package,['jenis_dokumen'=>$type,'signers'=>$rows],'',['signers'=>$waliSigner,'tempat'=>'Makassar','tanggal'=>'1 Oktober 2026']);
    $check(str_contains($h,'Guru Wali Kelas') && !str_contains($h,'English Teacher') && !str_contains($h,'Guru Kelas Ranting') && !preg_match('/>Guru Kelas</',$h),'Slot kanan "Guru Wali Kelas" pada '.$type);
    $check(str_contains($h,'Wali Uji') && strpos($h,'Guru Wali Kelas')>strpos($h,'Kepala'),'Wali Kelas di kanan setelah Kepala Sekolah pada '.$type);
}
$hu=$signatureBlock->invoke(null,$package,['jenis_dokumen'=>'UMMI','signers'=>$rubricSigners['UMMI']],'',['signers'=>$waliSigner,'tempat'=>'Makassar','tanggal'=>'1 Oktober 2026']);
$check(strpos($hu,'Koordinator Al-Quran')<strpos($hu,'Kepala TK') && strpos($hu,'Kepala TK')<strpos($hu,'Guru Wali Kelas') && !str_contains($hu,'Orang Tua Siswa'),'Ummi: koordinator kiri, kepala tengah, wali kanan, tanpa slot orang tua (keputusan lama)');
$hp=$signatureBlock->invoke(null,$package,['jenis_dokumen'=>'PPI','signers'=>$rubricSigners['PPI']],'',['signers'=>$waliSigner,'tempat'=>'Makassar','tanggal'=>'1 Oktober 2026']);
$check(strpos($hp,'Orang Tua Siswa')<strpos($hp,'Kepala TK') && str_contains($hp,'Mengetahui,'),'PPI: orang tua kiri dan prefiks Mengetahui tetap');

$dualHtml=$signatureBlock->invoke(null,$package,[
    'signers'=>[
        ['peran'=>'KOORDINATOR_BING','jabatan_cetak'=>'English Coordinator','posisi_cetak'=>'kiri','urutan'=>1],
        ['peran'=>'GURU_KELAS','jabatan_cetak'=>'English Teacher','posisi_cetak'=>'kanan','urutan'=>2],
    ],
], '', ['signers'=>[
    'GURU_KELAS'=>['nama'=>'Guru Dua Peran','ttd_data_uri'=>'data:image/png;base64,d2FsaQ=='],
    'KOORDINATOR_BING'=>['nama'=>'Guru Dua Peran','ttd_data_uri'=>'data:image/png;base64,d2FsaQ=='],
]]);
$check(substr_count($dualHtml,'Guru Dua Peran')===2 && substr_count($dualHtml,'data:image/png;base64,d2FsaQ==')===2,
    'The same person signs in both role slots; signatures are not deduplicated by name');
foreach (['BELUM_DIISI'=>false,'TELAH_DIISI'=>false,'MENUNGGU_TTD'=>true,'SELESAI'=>true] as $state=>$marked) {
    $check(EraporPackagePdfRenderer::watermarkEnabled(['session'=>['status'=>$state],'draft'=>true])===$marked,
        'Watermark follows Finalisasi status rather than approval or draft flag: '.$state);
}
$check(!EraporPackagePdfRenderer::watermarkEnabled(['session'=>['status'=>'SELESAI'],'template'=>true]),'Blank curriculum templates do not receive a finalization watermark');

$bing=new ReflectionMethod(EraporPackagePdfRenderer::class,'bing');
$bingHtml=$bing->invoke(null,$package,[
    'jenis_dokumen'=>'BING','nama'=>'Bahasa Inggris','judul_cetak'=>'Statement of Result','signers'=>$signers,
    'signature_current'=>$emptySignature,'period_values'=>['CURRENT'=>[]],
    'form'=>['definitions'=>[
        'scale'=>[],'comments'=>[],
        'items'=>[
            ['id'=>1,'grup'=>null,'penanda_cetak'=>'','label_cetak'=>'Attendance'],
            ['id'=>2,'grup'=>'Speaking Test Result','penanda_cetak'=>'a.','label_cetak'=>'Grammar'],
            ['id'=>3,'grup'=>'Speaking Test Result','penanda_cetak'=>'b.','label_cetak'=>'Pronunciation'],
            ['id'=>4,'grup'=>'Speaking Test Result','penanda_cetak'=>'c.','label_cetak'=>'Communication'],
        ],
    ]],
]);
$check(substr_count($bingHtml,'Speaking Test Result')===1,'BING group heading appears once for its contiguous indicators');
$check(str_contains($bingHtml,'&lt;Nama Murid&gt;') && !str_contains($bingHtml,'<Nama Murid>'),'PDF identity text is escaped');
$check(!str_contains($bingHtml,'Acknowledged by') && !str_contains($bingHtml,'Student&#039;s Parent')
    && !str_contains($bingHtml,'Orang Tua Siswa'),'BING has no parent receipt slot in preview/print');

$agama=new ReflectionMethod(EraporPackagePdfRenderer::class,'agama');
$agamaDoc=[
    'jenis_dokumen'=>'AGAMA','nama'=>'Agama','judul_cetak'=>'Rapor Agama','signers'=>$signers,
    'signature_current'=>$emptySignature,'period_values'=>['TENGAH_GANJIL'=>['nilai:1'=>'TALQIN'],'TENGAH_GENAP'=>['nilai:2'=>'TADIB']],
    'form'=>['definitions'=>['scopes'=>[['id'=>1,'nomor_romawi'=>'I','nama'=>'AQIDAH']],
        'subscopes'=>[['id'=>1,'huruf'=>null,'nama'=>null,'implisit'=>1]],'stages'=>[]]],
    'all_items'=>[
        ['id'=>1,'semester'=>'GANJIL','lingkup_id'=>1,'sub_id'=>1,'nomor'=>1,'teks'=>'Capaian ganjil'],
        ['id'=>2,'semester'=>'GENAP','lingkup_id'=>1,'sub_id'=>1,'nomor'=>1,'teks'=>'Capaian genap'],
    ],
    'item_names'=>[],'narrative'=>'Narasi murid',
];
$agamaHtml=$agama->invoke(null,$package,$agamaDoc);
$ganjil=strpos($agamaHtml,'CAPAIAN SEMESTER GANJIL');
$genap=strpos($agamaHtml,'CAPAIAN SEMESTER GENAP');
$check($ganjil!==false && $genap!==false && $ganjil<$genap,'Agama prints semester sections in Ganjil then Genap order');
$check(substr_count($agamaHtml,'CAPAIAN SEMESTER GANJIL')===1 && substr_count($agamaHtml,'CAPAIAN SEMESTER GENAP')===1,
    'Agama prints one section heading per semester');
$check(!str_contains($agamaHtml,'AKHIR SEMESTER') && str_contains($agamaHtml,'agama-wide'),'Agama hides Akhir Semester columns and widens the table before RAS exists');
$ganjilOnly=$agamaDoc; $ganjilOnly['period_values']=['TENGAH_GANJIL'=>['nilai:1'=>'TALQIN']];
$ganjilOnlyHtml=$agama->invoke(null,$package,$ganjilOnly);
$check(str_contains($ganjilOnlyHtml,'CAPAIAN SEMESTER GANJIL') && !str_contains($ganjilOnlyHtml,'CAPAIAN SEMESTER GENAP'),'Agama hides Capaian Semester Genap until genap is filled');
$withRas=$agamaDoc; $withRas['period_values']['AKHIR_GANJIL']=['nilai:1'=>'TADIB'];
$withRasHtml=$agama->invoke(null,$package,$withRas);
$check(str_contains($withRasHtml,'AKHIR SEMESTER') && !str_contains($withRasHtml,'agama-wide'),'Agama prints Akhir Semester columns once RAS is filled');
$check(str_contains($agamaHtml,'<p class="signature-title">Pengesahan Rapor Agama Islam</p>') && !str_contains($agamaHtml,'signature-identity'),'Signature block uses a centered title without the report header when it stays on the page');
$withDash=$agamaDoc; $withDash['period_values']['TENGAH_GANJIL']['nilai:1']='-';
$withDashHtml=$agama->invoke(null,$package,$withDash);
$check(str_contains($withDashHtml,'<th rowspan="2">-</th>')
    && str_contains($withDashHtml,'<td class="grade agama-grade"><img src="data:image/svg+xml;base64,'), 'Agama no-note dash is visible in the printed assessment');

$rts=new ReflectionMethod(EraporPackagePdfRenderer::class,'rts');
$rtsDoc=['jenis_dokumen'=>'RTS','nama'=>'RTS','judul_cetak'=>'RTS','signers'=>$signers,'period_values'=>[],
    'form'=>['definitions'=>['scale'=>[],'areas'=>[],'subareas'=>[],'groups'=>[],'items'=>[]]],
    'signature_periods'=>['GANJIL'=>$emptySignature]];
$rtsHtml=$rts->invoke(null,$package,$rtsDoc);
$check(substr_count($rtsHtml,'signature-block')===1 && str_contains($rtsHtml,'Pengesahan Tengah Semester Ganjil<'),'RTS prints only the Ganjil signature block before TS Genap exists');
$check(str_contains($rtsHtml,'Mengetahui,<br>Orang Tua Siswa'),'Non-BING signature caption remains Indonesian');
$rtsDoc['signature_periods']['GENAP']=$emptySignature;
$rtsHtml=$rts->invoke(null,$package,$rtsDoc);
$check(substr_count($rtsHtml,'signature-block')===1 && str_contains($rtsHtml,'Pengesahan Tengah Semester Ganjil dan Genap'),'RTS merges Ganjil and Genap into one signature block');

$ummi=new ReflectionMethod(EraporPackagePdfRenderer::class,'ummi');
$ummiBase=[
    'jenis_dokumen'=>'UMMI','nama'=>'Ummi','judul_cetak'=>'Rapor Ummi','signers'=>$signers,
    'signature_current'=>$emptySignature,'period_values'=>[],'tests'=>[],'items'=>[],'show_pra_tk'=>false,
    'form'=>['definitions'=>['scale'=>[],'volumes'=>[],'items'=>[]]],
];
$emptyUmmiHtml=$ummi->invoke(null,$package,$ummiBase);
$check(!str_contains($emptyUmmiHtml,'Orang Tua Siswa'),'Ummi has no parent receipt slot');
$check(str_contains($agamaHtml,'Orang Tua Siswa'),'Agama retains its parent receipt slot');
foreach (['RTS','AGAMA','UMMI','BING','PPI'] as $type) {
    $doc=['jenis_dokumen'=>$type,'signers'=>array_merge($signers,[
        ['peran'=>'ORANG_TUA','jabatan_cetak'=>'Parent','posisi_cetak'=>'kiri','urutan'=>0],
    ])];
    $html=$signatureBlock->invoke(null,$package,$doc,'Pengesahan',[
        'signers'=>['KEPALA_SEKOLAH'=>['nama'=>'Kepala Uji','ttd_data_uri'=>'data:image/png;base64,dGVzdA==']],
    ]);
    $parent=in_array($type,['RTS','AGAMA','PPI'],true);
    $check(substr_count($html,'Orang Tua Siswa')===(int)$parent,'Parent slot policy for '.$type);
    $check(!str_contains($html,'<br>Parent'),'Rubric parent role never creates a duplicate slot for '.$type);
    $check(str_contains($html,'Kepala Uji') && str_contains($html,'max-height:108pt'),'Principal retains enlarged signature for '.$type);
    $check(str_contains($html,'width:'.($type==='PPI'?'148.63':($parent?'161.86':'180')).'pt;'),'Signature width respects actual column geometry for '.$type);
}
$check(EraporPackagePdfRenderer::version()==='erapor-print-v11','New renders have a new version; historical artifacts stay immutable');
// Dompdf stretches explicit width + max-height. Both final dimensions must be proportional.
foreach (['tall'=>[180,480],'wide'=>[640,150],'small'=>[64,40],'square'=>[360,360]] as $shape=>[$w,$h]) {
    $image=imagecreatetruecolor($w,$h);ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);
    foreach (['GURU_KELAS'=>90,'KEPALA_SEKOLAH'=>108] as $role=>$heightLimit) {
        $html=$signatureBlock->invoke(null,$package,['jenis_dokumen'=>'PPI','signers'=>$signers],'',[
            'signers'=>[$role=>['nama'=>'Penandatangan','ttd_data_uri'=>'data:image/png;base64,'.base64_encode($png)]],
        ]);
        preg_match('/style="width:([0-9.]+)pt;height:([0-9.]+)pt"/',$html,$size);
        $width=(float)($size[1] ?? 0);$height=(float)($size[2] ?? 0);
        $check($width>0 && $height>0 && abs($width/$height-$w/$h)<.002,'Aspect ratio preserved: '.$shape.' '.$role);
        $check($width<=148.63 && $height<=$heightLimit,'Image stays inside PPI column/height: '.$shape.' '.$role);
        if ($shape==='small') $check($width>$w,'Small uploaded signatures are enlarged rather than left at native size: '.$role);
    }
}
$emptyTestTable=substr($emptyUmmiHtml,strpos($emptyUmmiHtml,'<h2>TES KENAIKAN JILID</h2>'));
$emptyTestTable=substr($emptyTestTable,0,strpos($emptyTestTable,'</table>')+8);
preg_match('~<tbody>(.*?)</tbody>~s',$emptyTestTable,$emptyTestBody);
$check(substr_count($emptyTestBody[1] ?? '', '<tr')===2 && substr_count($emptyTestBody[1] ?? '', 'test-placeholder-row')===2
    && substr_count($emptyTestBody[1] ?? '', '>—</td>')===8,'Empty Ummi tests print two placeholder rows without becoming stored test values');

$oneUmmi=$ummiBase;
$oneUmmi['tests']=['TENGAH'=>[['urutan'=>1,'tanggal_tes'=>'2026-09-01','jilid'=>'I','nilai'=>'B']]];
$oneUmmiHtml=$ummi->invoke(null,$package,$oneUmmi);
$oneTestTable=substr($oneUmmiHtml,strpos($oneUmmiHtml,'<h2>TES KENAIKAN JILID</h2>'));
$oneTestTable=substr($oneTestTable,0,strpos($oneTestTable,'</table>')+8);
$check(substr_count($oneTestTable,'<tr class="test-placeholder-row">')===1
    && str_contains($oneTestTable,'2026-09-01'),'One Ummi test prints one data row and pads to the two-row minimum');

$manyUmmi=$ummiBase;
$manyUmmi['tests']=['TENGAH'=>[
    ['urutan'=>1,'tanggal_tes'=>'2026-09-01','jilid'=>'I','nilai'=>'B'],
    ['urutan'=>2,'tanggal_tes'=>'2026-09-05','jilid'=>'I','nilai'=>'A'],
    ['urutan'=>3,'tanggal_tes'=>'2026-09-09','jilid'=>'II','nilai'=>'A+'],
]];
$manyUmmiHtml=$ummi->invoke(null,$package,$manyUmmi);
$manyTestTable=substr($manyUmmiHtml,strpos($manyUmmiHtml,'<h2>TES KENAIKAN JILID</h2>'));
$manyTestTable=substr($manyTestTable,0,strpos($manyTestTable,'</table>')+8);
$check(substr_count($manyTestTable,'<tr class="test-placeholder-row">')===0
    && substr_count($manyTestTable,'2026-09-')===3
    && str_contains($manyTestTable,'2026-09-09'),'Ummi prints every recorded test without truncating to the two-row baseline');

echo "PASS: $assertions PDF renderer structure checks.\n";
