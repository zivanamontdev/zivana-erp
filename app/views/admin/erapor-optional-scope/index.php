<?php require VIEW_PATH.'/layouts/shell-header.php'; ?>
<section style="padding:24px;background:white;border:1px solid #ddd;border-radius:12px;max-width:1000px">
<h2>Perbaiki cakupan rapor opsional</h2>
<p>Backup database dahulu. Atur ERAPOR_API_ENABLED=false. Hanya untuk sesi menunggu persetujuan yang belum memiliki bukti persetujuan atau PDF. Tidak menghapus nilai dan tidak menyetujui otomatis.</p>
<?php if($error): ?><p role="alert" style="background:#fff0f0;padding:16px;border:2px solid #c62828"><?= e($error) ?> Tidak ada perubahan disimpan.</p><?php endif; ?>
<?php if($result): ?><h3><?= $result['applied']?'Rekonsiliasi berhasil':'Hasil Periksa — tanpa perubahan' ?></h3><p>Sesi #<?= (int)$result['session'] ?> — <?= e($result['student']) ?></p><p>Alur sebelumnya: <?= e(implode(' → ',$result['before_stages'])) ?></p><p>Dokumen kosong dikeluarkan dari tinjauan: <?= e(implode(', ',$result['excluded'])?:'Tidak ada') ?></p><p>Alur: <?= e(implode(' → ',$result['stages'])) ?></p><?php endif; ?>
<form method="POST" autocomplete="off">
<input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
<input type="hidden" name="fingerprint" value="<?= e($result&&!$result['applied']?$result['fingerprint']:'') ?>">
<?= uiField('token','Token Rekonsiliasi',['type'=>'password','variant'=>'form','required'=>true]) ?>
<?= uiField('session_id','ID Sesi',['type'=>'number','variant'=>'form','required'=>true,'value'=>$result['session']??'52']) ?>
<?= uiField('confirmation','Konfirmasi',['variant'=>'form','placeholder'=>'PERBAIKI CAKUPAN']) ?>
<?= uiButton('Periksa','outline',['type'=>'submit','attributes'=>['name'=>'mode','value'=>'check']]) ?>
<?php if($result&&!$result['applied']): ?><?= uiButton('Jalankan Rekonsiliasi','primary',['type'=>'submit','attributes'=>['name'=>'mode','value'=>'apply']]) ?><?php endif; ?>
</form><p>Setelah selesai: hapus ERAPOR_OPTIONAL_SCOPE_TOKEN dan kembalikan ERAPOR_API_ENABLED=true.</p>
</section>
<?php require VIEW_PATH.'/layouts/shell-footer.php'; ?>
