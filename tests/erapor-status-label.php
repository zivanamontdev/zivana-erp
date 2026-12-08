<?php
// Label status sesi untuk guru: MENUNGGU_TTD dengan semua tahap disetujui bukan lagi "Menunggu Persetujuan".
require __DIR__.'/../app/models/EraporStatusLabel.php';
$n=0; $check=function(bool $ok,string $m) use (&$n){ if(!$ok) throw new RuntimeException($m); $n++; };
[$l,$t]=EraporStatusLabel::teacher('MENUNGGU_TTD',2,4); $check($l==='Menunggu Persetujuan (2/4)' && $t==='pending','sebagian disetujui menampilkan hitungan tahap');
[$l,$t]=EraporStatusLabel::teacher('MENUNGGU_TTD',0,4); $check($l==='Menunggu Persetujuan (0/4)','belum ada yang menyetujui');
[$l,$t]=EraporStatusLabel::teacher('MENUNGGU_TTD',4,4); $check($l==='Disetujui · Menunggu Terbit' && $t==='success' && !str_contains($l,'Menunggu Persetujuan'),'semua tahap disetujui bukan "Menunggu Persetujuan"');
[$l]=EraporStatusLabel::teacher('MENUNGGU_TTD',0,0); $check($l==='Menunggu Persetujuan','tanpa data tahap tidak menampilkan hitungan atau klaim disetujui');
[$l,$t]=EraporStatusLabel::teacher('SELESAI',4,4); $check($l==='Rapor telah terbit' && $t==='success','terbit');
[$l]=EraporStatusLabel::teacher('BELUM_DIISI',0,0); $check($l==='Belum diisi','belum diisi');
[$l]=EraporStatusLabel::teacher('TELAH_DIISI',0,0); $check($l==='Telah diisi','telah diisi');
[$l]=EraporStatusLabel::teacher('ASING',0,0); $check($l==='Perlu pemeriksaan','status asing tidak ditebak');
$check(EraporStatusLabel::READY==='Disetujui · Menunggu Terbit','satu teks siap terbit dipakai bersama');
require __DIR__.'/../app/models/EraporOverview.php';
$check(EraporOverview::STATUS['SIAP_TERBIT'][0]===EraporStatusLabel::READY,'ringkasan Superadmin memakai teks yang sama');
echo "PASS: $n status label checks.\n";
