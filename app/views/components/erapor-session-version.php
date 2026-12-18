<?php $sv=$form['session_version']??null;if($sv):$oldVersion=(bool)($form['archived']??false); ?>
<section role="status" style="margin:16px 0;padding:16px;border:1px solid #d89400;border-radius:10px;background:#fff8e7;overflow-wrap:anywhere">
<?php if($oldVersion): ?>
<strong>Arsip rapor versi sebelumnya — hanya dapat dilihat.</strong>
<p>Nilai, persetujuan, dan PDF versi ini tetap tersimpan. Pengisian dilanjutkan pada <a href="<?= BASE_PATH ?>/portal-guru/sesi/<?= (int)$sv['sesi_id'] ?>">sesi pengganti #<?= (int)$sv['sesi_id'] ?></a>.</p>
<?php else: ?>
<strong><?= $sv['mode']==='RESET_RAS'?'RAS baru untuk diisi ulang':'Pembaruan RAS ke 85 indikator' ?></strong>
<?php if($sv['mode']==='RESET_RAS'): ?><p>RAS dan narasinya dikosongkan pada versi ini. Hanya RAS yang dibuka; PAI, Ummi, BING, dan PPI dipertahankan.</p>
<?php else: ?><p>Nilai yang cocok dan narasi dipertahankan. Indikator baru, penjumlahan/pengurangan, serta indikator gabungan yang nilainya berbeda harus dinilai guru. Dokumen lain tidak direset dan mengikuti izin/tenggat semula.</p><?php endif; ?>
<p>Setelah lengkap, selesaikan dan ajukan rapor pengganti untuk pemeriksaan baru. Bukti persetujuan sebelumnya tetap milik <a href="<?= BASE_PATH ?>/portal-guru/sesi/<?= (int)$sv['sesi_sebelumnya_id'] ?>?arsip=1">arsip sesi #<?= (int)$sv['sesi_sebelumnya_id'] ?></a>.</p>
<?php endif; ?>
</section>
<?php endif; ?>
