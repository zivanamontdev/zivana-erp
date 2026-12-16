<?php $revisionDocLabels=['BING'=>'Bahasa Inggris','AGAMA'=>'PAI','UMMI'=>'Ummi','RAS'=>'RAS','RTS'=>'RTS','PPI'=>'PPI'];$revisionStageLabels=['KOORDINATOR_BING'=>'Koordinator Bahasa Inggris','KOORDINATOR_QURAN'=>'Koordinator Agama','WALI_KELAS'=>'Wali Kelas','KEPALA_SEKOLAH'=>'Kepala Sekolah'];$revisionStatusLabels=['OPEN'=>'Perlu Revisi','RETURNED'=>'Dikirim Ulang','CLOSED'=>'Disetujui Peminta','SUPERSEDED'=>'Diminta Perbaikan Lagi']; ?>
<?php if(!empty($revision)): ?>
<section class="erapor-session-notice" role="status" style="padding:16px;border:2px solid #e39b25;border-radius:10px;margin:16px 0">
<strong><?= $revision['status']==='OPEN'?'Perlu Revisi — menunggu perbaikan guru':'Revisi dikirim — menunggu pemeriksaan ulang' ?></strong>
<p>Peminta: <?= e($revision['peminta_nama']?:$revision['tahap_kode']) ?> · <?= e($revision['jenis']==='MAIN'?'Rapor Utama':'PPI Terpisah') ?> · Revisi #<?= (int)$revision['id'] ?></p>
<p style="white-space:pre-wrap"><?= e($revision['catatan']) ?></p>
<p>Bagian: <?= e(implode(', ',array_map(fn($d)=>$revisionDocLabels[$d['jenis_dokumen']]??$d['jenis_dokumen'],$revision['documents']))) ?>. Bagian lain tetap terkunci. Setelah dikirim, kembali ke peminta revisi; tidak mengulang dari awal.</p>
<?php if(!empty($revisionTeacher) && $revision['status']==='OPEN'): ?><?= uiButton('Kirim Ulang Revisi','primary',['attributes'=>['data-erapor-revision-submit'=>true]]) ?><?php endif; ?>
</section>
<?php endif; ?>
<?php if(!empty($revisionHistory)): ?><details style="margin:16px 0"><summary>Riwayat Revisi Isian (<?= count($revisionHistory) ?>)</summary><p>Persetujuan sebelumnya tetap menjadi bukti versi yang diperiksa saat itu. Persetujuan akhir Kepala Sekolah mengesahkan versi revisi terbaru tanpa mengulang tahap di bawahnya.</p><ul><?php foreach($revisionHistory as $record): ?><li>#<?= (int)$record['id'] ?> · <?= e($revisionStageLabels[$record['tahap_kode']]??$record['tahap_kode']) ?> · <?= e($revisionStatusLabels[$record['status']]??$record['status']) ?> · <?= e($record['catatan']) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
