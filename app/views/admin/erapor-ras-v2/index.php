<?php require VIEW_PATH.'/layouts/shell-header.php';$preview=$_SESSION['ras_v2_preview']??null;$pick=$_GET['session_id']??'';$pick=is_string($pick)&&ctype_digit($pick)?(int)$pick:'';$pickMode=($_GET['mode']??'')==='RESET_RAS'?'RESET_RAS':'UPGRADE_RAS'; ?>
<section style="padding:20px;background:white;border:1px solid #ddd;border-radius:12px;max-width:1000px;overflow-wrap:anywhere">
<h2>Pembaruan RAS V2 / Reset RAS saja</h2>
<p>Backup dahulu. Pucuk tidak diubah. Operasi ini membuat sesi pengganti; sesi, nilai, persetujuan, dan PDF lama tetap menjadi arsip. PAI, Ummi, BING, serta PPI disalin beserta pencatat/waktunya, bukan dikosongkan.</p>
<p><strong>Versi pengganti harus diajukan dan diperiksa kembali.</strong> Persetujuan lama tetap milik versi lama, bukan dipalsukan sebagai persetujuan versi baru.</p>
<?php if($error): ?><p role="alert" style="padding:16px;border:2px solid #b71c1c;background:#fff0f0"><?= e($error) ?> Tidak ada perubahan sesi disimpan.</p><?php endif; ?>
<?php if($result && $result['applied']): ?>
<h3>Versi pengganti berhasil dibuat</h3><p>Sesi lama #<?= (int)$result['previous'] ?> tetap tersimpan. Sesi aktif baru <strong>#<?= (int)$result['id'] ?></strong>. Mode: <?= e($result['mode']) ?>.</p>
<?php elseif($result): $row=$result['row'];$counts=$result['plan']['counts']; ?>
<h3>Preview — belum ada perubahan</h3>
<p><strong><?= e($row['nama_lengkap']) ?></strong> · sesi #<?= (int)$row['id'] ?> · <?= e($row['level_kelas'].' '.$row['nama_kelas']) ?> · status <?= e($row['status']) ?></p>
<?php if($preview['mode']==='RESET_RAS'): ?><p style="padding:12px;background:#fff3cd"><strong>RAS dan narasi versi pengganti akan kosong: 0/86.</strong> Nilai lama tetap di arsip. Dokumen selain RAS tidak direset.</p>
<?php else: ?><p>Calon nilai disalin: <?= (int)$counts['copied'] ?>; indikator baru kosong: <?= (int)$counts['new'] ?>; matematika perlu dinilai ulang: <?= (int)$counts['review'] ?>; konflik: <?= (int)$counts['conflict'] ?>. Narasi lama dipertahankan.</p><?php endif; ?>
<?php if($preview['mode']==='UPGRADE_RAS' && $counts['conflict']): ?><p><strong>Nilai ganda berbeda tidak dipilih otomatis.</strong> Kedua sumber tetap di arsip; indikator gabungan baru kosong untuk dinilai kembali guru.</p><?php endif; ?>
<p>Rencana hanya berlaku 15 menit dan diperiksa ulang terhadap fingerprint database saat dijalankan. Tidak ada persetujuan atau penerbitan otomatis.</p>
<?php endif; ?>
<form method="POST" autocomplete="off">
<input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
<?= uiField('token','Token Maintenance RAS',['type'=>'password','variant'=>'form','required'=>true]) ?>
<?= uiField('session_id','ID Sesi Lama',['type'=>'number','variant'=>'form','required'=>true,'value'=>$preview['sid']??$pick]) ?>
<label for="ras-v2-mode">Operasi</label><select id="ras-v2-mode" name="mode" style="display:block;width:100%;margin:8px 0 16px;padding:12px">
<option value="UPGRADE_RAS" <?= ($preview['mode']??$pickMode)==='UPGRADE_RAS'?'selected':'' ?>>Upgrade RAS belum terbit — bawa nilai yang cocok</option>
<option value="RESET_RAS" <?= ($preview['mode']??$pickMode)==='RESET_RAS'?'selected':'' ?>>Reset RAS saja — arsip lama, buat RAS baru kosong</option>
</select>
<label for="ras-v2-reason">Alasan (wajib)</label><textarea id="ras-v2-reason" name="reason" required maxlength="5000" rows="3" style="display:block;width:100%;box-sizing:border-box;margin:8px 0 16px"><?= e($preview['reason']??'') ?></textarea>
<?= uiField('confirmation','Konfirmasi',['variant'=>'form','placeholder'=>'BUAT VERSI RAS']) ?>
<div style="display:flex;flex-wrap:wrap;gap:12px"><?= uiButton('Periksa','outline',['type'=>'submit','attributes'=>['name'=>'action','value'=>'check']]) ?>
<?php if($preview): ?><?= uiButton('Buat Versi Pengganti','primary',['type'=>'submit','attributes'=>['name'=>'action','value'=>'apply']]) ?><?php endif; ?></div>
</form>
<?php if($sessions): ?><h3>Sesi RAS V1 yang masih aktif (maksimal 500)</h3><p>Daftar ini hanya-baca. Pilih satu sesi lalu Periksa. Jangan memilih Reset RAS untuk murid lain tanpa persetujuan sekolah.</p><div class="data-table-wrapper"><table class="data-table"><thead><tr><th>Sesi</th><th>Murid</th><th>Kelas / Periode</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>
<?php foreach($sessions as $item):$suggested=$item['status']==='SELESAI'?'RESET_RAS':'UPGRADE_RAS'; ?><tr><td>#<?= (int)$item['id'] ?></td><td><?= e($item['nama_lengkap']) ?></td><td><?= e($item['nama_kelas'].' · '.$item['periode']) ?></td><td><?= e($item['status']) ?></td><td><a href="<?= BASE_PATH ?>/sistem/ras-v2?session_id=<?= (int)$item['id'] ?>&amp;mode=<?= e($suggested) ?>">Siapkan pemeriksaan</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<p>Setelah selesai, hapus ERAPOR_RAS_V2_TOKEN dan kembalikan ERAPOR_API_ENABLED=true. Jangan gunakan Reset Data global.</p>
</section>
<?php require VIEW_PATH.'/layouts/shell-footer.php'; ?>
