<?php require VIEW_PATH.'/layouts/shell-header.php';$preview=$_SESSION['ras_v2_preview']??null;$pick=$_GET['session_id']??'';$pick=is_string($pick)&&ctype_digit($pick)?(int)$pick:'';$candidateMode=$_GET['mode']??'';$pickMode=is_string($candidateMode)&&isset(EraporRasReplacementPolicy::OPERATIONS[$candidateMode])?$candidateMode:'UPGRADE_RAS'; ?>
<section style="padding:20px;background:white;border:1px solid #ddd;border-radius:12px;max-width:1000px;overflow-wrap:anywhere">
<h2>Perbaikan Rubrik / Versi RAS</h2>
<p>Backup dahulu. Pucuk hanya dapat diperbaiki melalui operasi khusus, bukan upgrade Ranting. Operasi ini membuat sesi pengganti; sesi, nilai, persetujuan, dan PDF lama tetap menjadi arsip. Pada operasi biasa, PAI, Ummi, BING dan dokumen yang dipertahankan disalin beserta pencatat/waktunya. Pengecualian: operasi eksplisit Reset Agama/Ummi/BING/PPI mengosongkan hanya dokumen pendukung pada versi baru; RAS dan narasinya dipertahankan. Operasi Reset Seluruh Paket RAS V2 mengosongkan RAS/narasi dan dokumen pendukung sekaligus; RTS tetap tidak disentuh. Khusus rekonsiliasi ke Regular, PPI kosong tetap pada arsip dan tidak dibawa ke paket aktif.</p>
<p><strong>Versi pengganti harus diajukan dan diperiksa kembali.</strong> Persetujuan lama tetap milik versi lama, bukan dipalsukan sebagai persetujuan versi baru.</p>
<?php if($error): ?><p role="alert" style="padding:16px;border:2px solid #b71c1c;background:#fff0f0"><?= e($error) ?> Tidak ada perubahan sesi disimpan.</p><?php endif; ?>
<?php if($result && $result['applied']): ?>
<h3>Versi pengganti berhasil dibuat</h3><p>Sesi lama #<?= (int)$result['previous'] ?> tetap tersimpan. Sesi aktif baru <strong>#<?= (int)$result['id'] ?></strong>. Mode: <?= e($result['mode']) ?>.</p>
<?php elseif($result): $row=$result['row'];$counts=$result['plan']['counts'];$operation=EraporRasReplacementPolicy::operation($preview['mode']);$total=count($result['plan']['items'])+1; ?>
<p><strong>Target: <?= e($result['plan']['target']) ?> — <?= $total-1 ?> indikator + narasi.</strong></p>
<?php if(!empty($operation['clear_ras'])): ?><p style="padding:12px;background:#fff3cd"><strong>Seluruh paket RAS versi pengganti akan kosong: RAS dan narasi, Agama, Ummi, BING, serta PPI.</strong> <strong>RTS tidak disentuh.</strong> Hanya dokumen yang sudah ada dalam paket; tidak menambahkan PPI untuk murid Regular. Satu versi pengganti per murid, bukan dua reset berurutan. Nilai dan bukti lama tetap di arsip terkunci. Semua dokumen paket baru dapat diisi ulang; tidak ada persetujuan otomatis.</p><?php endif; ?>
<?php if(!empty($operation['reset_auxiliary'])&&empty($operation['clear_ras'])): ?><p style="padding:12px;background:#fff3cd"><strong>Agama, Ummi, BING dan PPI pada versi pengganti akan kosong.</strong> Hanya dokumen yang sudah ada dalam paket; tidak menambahkan PPI untuk murid Regular. Semua nilai RAS (termasuk 0) dan narasinya tetap, beserta pencatat/waktu asal. RAS tetap bisa diisi seperti sebelumnya; dokumen pendukung dibuka untuk pengisian ulang, termasuk bila periode sudah ditutup. Sesi lama menjadi arsip terkunci. Bukan Reset RAS dan tidak menyalin persetujuan.</p><?php endif; ?>
<?php if(!empty($operation['regular'])): ?><p style="padding:12px;background:#fff3cd"><strong>Paket pengganti Regular, tanpa PPI.</strong> Semua nilai RAS dan narasi dibawa, bukan direset. PPI kosong serta bukti persetujuan lama tetap pada arsip; tidak disalin ke versi baru. Versi pengganti harus diajukan dan diperiksa kembali.</p><?php endif; ?>
<?php if($operation['separate']&&empty($operation['regular'])): ?><p><strong>PPI tetap terpisah dan belum diajukan.</strong> Isian dan snapshot pemisahan dibawa; persetujuan/PDF tidak disalin atau dibuat otomatis.</p><?php endif; ?>
<h3>Preview — belum ada perubahan</h3>
<p><strong><?= e($row['nama_lengkap']) ?></strong> · sesi #<?= (int)$row['id'] ?> · <?= e($row['level_kelas'].' '.$row['nama_kelas']) ?> · status <?= e($row['status']) ?></p>
<?php if(!empty($row['periode_nama'])): ?><p>Periode: <strong><?= e($row['periode_nama']) ?></strong></p><?php endif; ?>
<?php if($operation['mode']==='RESET_RAS'): ?><p style="padding:12px;background:#fff3cd"><strong>RAS dan narasi versi pengganti akan kosong: 0/<?= $total ?>.</strong> Nilai lama tetap di arsip. <?= !empty($operation['reset_auxiliary'])?'Dokumen pendukung paket RAS juga direset; RTS tidak disentuh.':'Dokumen selain RAS tidak direset.' ?></p>
<?php else: ?><p>Calon nilai disalin: <?= (int)$counts['copied'] ?>; indikator baru kosong: <?= (int)$counts['new'] ?>; matematika perlu dinilai ulang: <?= (int)$counts['review'] ?>; konflik: <?= (int)$counts['conflict'] ?>; indikator sumber belum terisi: <?= (int)$counts['empty'] ?>. Narasi lama dipertahankan.</p><?php endif; ?>
<?php if($operation['mode']==='UPGRADE_RAS' && $counts['conflict']): ?><p><strong>Nilai ganda berbeda tidak dipilih otomatis.</strong> Kedua sumber tetap di arsip; indikator gabungan baru kosong untuk dinilai kembali guru.</p><?php endif; ?>
<p>Rencana hanya berlaku 15 menit dan diperiksa ulang terhadap fingerprint database saat dijalankan. Tidak ada persetujuan atau penerbitan otomatis.</p>
<?php endif; ?>
<form method="POST" autocomplete="off">
<input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
<?= uiField('token','Token Maintenance RAS',['type'=>'password','variant'=>'form','required'=>true]) ?>
<?= uiField('session_id','ID Sesi Lama',['type'=>'number','variant'=>'form','required'=>true,'value'=>$preview['sid']??$pick]) ?>
<label for="ras-v2-mode">Operasi</label><select id="ras-v2-mode" name="mode" style="display:block;width:100%;margin:8px 0 16px;padding:12px">
<?php foreach(EraporRasReplacementPolicy::OPERATIONS as $code=>$policy): ?><option value="<?= e($code) ?>" <?= ($preview['mode']??$pickMode)===$code?'selected':'' ?>><?= e($policy['label']) ?></option><?php endforeach; ?>
</select>
<label for="ras-v2-reason">Alasan (wajib)</label><textarea id="ras-v2-reason" name="reason" required maxlength="5000" rows="3" style="display:block;width:100%;box-sizing:border-box;margin:8px 0 16px"><?= e($preview['reason']??'') ?></textarea>
<?= uiField('confirmation','Konfirmasi',['variant'=>'form','placeholder'=>'BUAT VERSI RAS']) ?>
<div style="display:flex;flex-wrap:wrap;gap:12px"><?= uiButton('Periksa','outline',['type'=>'submit','attributes'=>['name'=>'action','value'=>'check']]) ?>
<?php if($preview): ?><?= uiButton('Buat Versi Pengganti','primary',['type'=>'submit','attributes'=>['name'=>'action','value'=>'apply']]) ?><?php endif; ?></div>
</form>
<?php if($sessions): ?><h3>Sesi RAS V1 yang masih aktif (maksimal 500)</h3><p>Daftar ini hanya-baca. Pilih satu sesi lalu Periksa. Jangan memilih Reset RAS untuk murid lain tanpa persetujuan sekolah.</p><div class="data-table-wrapper"><table class="data-table"><thead><tr><th>Sesi</th><th>Murid</th><th>Kelas / Periode</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>
<?php foreach($sessions as $item):$suggested=$item['level_kelas']==='Pucuk'?'RECONCILE_PUCUK':(!empty($item['ppi_terpisah'])?'UPGRADE_RAS_PPI':($item['status']==='SELESAI'?'RESET_RAS':'UPGRADE_RAS')); ?><tr><td>#<?= (int)$item['id'] ?></td><td><?= e($item['nama_lengkap']) ?></td><td><?= e($item['nama_kelas'].' · '.$item['periode']) ?></td><td><?= e($item['status']) ?></td><td><a href="<?= BASE_PATH ?>/sistem/ras-v2?session_id=<?= (int)$item['id'] ?>&amp;mode=<?= e($suggested) ?>">Siapkan pemeriksaan</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<p>Setelah selesai, hapus ERAPOR_RAS_V2_TOKEN dan kembalikan ERAPOR_API_ENABLED=true. Jangan gunakan Reset Data global.</p>
</section>
<?php require VIEW_PATH.'/layouts/shell-footer.php'; ?>
