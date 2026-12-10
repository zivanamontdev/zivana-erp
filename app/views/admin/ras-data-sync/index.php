<?php require VIEW_PATH.'/layouts/shell-header.php'; ?>
<link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/erapor-signer-profile.css">
<section class="erapor-signer-editor" style="padding:24px;max-width:1100px;background:white;border:1px solid #ddd;border-radius:12px">
<h2>Perbarui Data dari Excel</h2>
<p>Perbarui murid, akun guru, PIC dan wali dari sheet DAFTAR MURID RAS (123 murid). Tidak menghapus data rapor atau mereset password lama. Backup database dahulu.</p>
<p><strong>Selama proses:</strong> atur <code>ERAPOR_API_ENABLED=false</code>. Jangan gunakan halaman Reset Data.</p>
<?php if($error): ?><p role="alert"><?= e($error) ?> Tidak ada perubahan yang disimpan oleh permintaan ini.</p><?php endif; ?>
<?php if($result): ?>
<h2><?= $result['applied']?'Sinkronisasi berhasil':'Hasil Periksa — belum ada perubahan' ?></h2>
<dl>
<dt>Murid sumber</dt><dd><?= (int)$result['students']['rows'] ?></dd>
<dt>Murid baru / berubah / tetap</dt><dd><?= (int)$result['students']['new'] ?> / <?= (int)$result['students']['updated'] ?> / <?= (int)$result['students']['unchanged'] ?></dd>
<dt>Guru / akun baru</dt><dd><?= (int)$result['teachers']['teachers'] ?> / <?= (int)$result['teachers']['accounts_created'] ?></dd>
<dt>Perubahan PIC / kelas / wali kelas</dt><dd><?= (int)$result['teachers']['mapping_changes'] ?> / <?= (int)$result['teachers']['class_changes'] ?> / <?= (int)$result['teachers']['wali_changes'] ?></dd>
</dl>
<?php if($result['students']['fields']): ?><h3>Kolom murid berubah</h3><ul><?php foreach($result['students']['fields'] as $field=>$count): ?><li><?= e($field) ?>: <?= (int)$count ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if($result['students']['changes']): ?><h3>Rincian perubahan murid</h3><div style="overflow-x:auto"><table><thead><tr><th>Murid</th><th>Kolom</th><th>Sebelum</th><th>Sesudah</th></tr></thead><tbody><?php foreach($result['students']['changes'] as $change): ?><tr><?php foreach(['name','field','old','new'] as $key): ?><td><?= e((string)$change[$key]) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php if($result['teachers']['changes']): ?><h3>Rincian akun dan mapping</h3><ul><?php foreach($result['teachers']['changes'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul><?php endif; ?>
<h3>Catatan data yang dilewati</h3><ul><?php foreach($result['students']['warnings'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul>
<?php if($result['applied']): ?>
<p><strong>Selesai.</strong> Hapus RAS_DATA_SYNC_TOKEN dari .env, kembalikan ERAPOR_API_ENABLED=true, lalu uji akses guru.</p>
<?php if($result['accounts']): ?><h3>Akun yang baru dibuat — simpan sekarang di tempat privat</h3><p>Password ini hanya untuk akun baru. Akun lama tetap memakai password semula.</p>
<div style="overflow-x:auto"><table><thead><tr><th>Nama</th><th>Email</th><th>Password awal</th></tr></thead><tbody><?php foreach($result['accounts'] as $a): ?><tr><td><?= e($a['name']) ?></td><td><?= e($a['email']) ?></td><td><code><?= e($a['password_if_created_in_production']) ?></code></td></tr><?php endforeach; ?></tbody></table></div>
<?php endif; endif; endif; ?>
<form method="POST" enctype="multipart/form-data" autocomplete="off" class="erapor-signer-form">
<input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
<input type="hidden" name="fingerprint" value="<?= e(($result && !$result['applied'])?$result['fingerprint']:'') ?>">
<?= uiField('token','Token Sinkronisasi',['type'=>'password','variant'=>'form','inputAttributes'=>['required'=>'required','autocomplete'=>'off']]) ?>
<p><label>File Excel .xlsx (pilih lagi setelah Periksa)<br><input style="max-width:100%" type="file" name="workbook" accept=".xlsx" required></label></p>
<?= uiField('confirmation','Konfirmasi untuk menjalankan',['variant'=>'form','placeholder'=>'SINKRONKAN DATA']) ?>
<div class="erapor-signer-actions">
<?= uiButton('Periksa','outline',['type'=>'submit','attributes'=>['name'=>'mode','value'=>'check']]) ?>
<?php if($result && !$result['applied']): ?><?= uiButton('Jalankan Sinkronisasi','primary',['type'=>'submit','attributes'=>['name'=>'mode','value'=>'apply']]) ?><?php endif; ?>
</div>
</form>
<p>Jika file/data berubah sejak Periksa, proses ditolak. Konflik PIC/kelas pada murid yang sudah memiliki sesi rapor harus ditangani terpisah.</p>
</section>
<?php require VIEW_PATH.'/layouts/shell-footer.php'; ?>
