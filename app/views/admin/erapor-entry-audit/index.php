<?php require VIEW_PATH.'/layouts/shell-header.php'; ?>
<section style="padding:20px;max-width:1100px;background:white;border:1px solid #ddd;border-radius:12px;overflow-wrap:anywhere">
<h2>Audit Isian RAS — Hanya Baca</h2>
<p>Menampilkan akun pencatat, waktu dan jejak perubahan. Tidak mereset, menyalin, mengubah nilai atau menyetujui rapor. API guru tidak perlu dinonaktifkan.</p>
<p><strong>Akun bukan bukti identitas manusia yang memakai akun tersebut.</strong> Log lama tidak mencatat perangkat/IP atau membuktikan apakah perubahan berasal dari klik manual, autofill, atau testing. Isi paragraf dan nilai before/after mentah tidak ditampilkan.</p>
<?php if($error): ?><p role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="POST" autocomplete="off">
<input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
<input type="hidden" name="format" value="html">
<?= uiField('token','Token Audit Isian',['type'=>'password','variant'=>'form','required'=>true]) ?>
<?= uiField('session_id','ID Sesi Rapor',['type'=>'number','variant'=>'form','required'=>true,'value'=>$sid]) ?>
<?= uiButton('Baca Log','primary',['type'=>'submit']) ?>
</form>
<?php if($report):$people=array_column($report['actors'],'name_current','id'); ?>
<h3><?= e($report['session']['nama_lengkap']) ?> — sesi #<?= (int)$report['session']['id'] ?></h3>
<p><?= e($report['session']['periode']) ?> · <?= e($report['ras_document']['kode']) ?></p>
<p>Terisi saat audit: <?= (int)$report['current']['score_count'] ?> indikator; narasi <?= (int)($report['current']['narrative_metadata']['characters']??0) ?> karakter.</p>
<?php if($report['incoming_version']): ?><p>Versi dibuat: <?= e($report['incoming_version']['wita']) ?> · mode <?= e($report['incoming_version']['operation']) ?> · sumber #<?= (int)$report['incoming_version']['sesi_sebelumnya_id'] ?>.</p><?php endif; ?>
<div class="data-table-wrapper"><table class="data-table"><thead><tr><th>Akun pencatat</th><th>Jumlah perubahan</th><th>Dari kosong ke terisi</th><th>Awal (WITA)</th><th>Akhir (WITA)</th></tr></thead><tbody>
<?php foreach($report['summary']['by_actor']as$row): ?><tr><td>#<?= (int)$row['actor_id'] ?> <?= e($people[$row['actor_id']]??'Akun tidak ditemukan') ?></td><td><?= (int)$row['events'] ?></td><td><?= (int)$row['empty_to_filled'] ?></td><td><?= e($row['first_wita']) ?></td><td><?= e($row['last_wita']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<details><summary>Detail bukti audit (tanpa isi paragraf)</summary><pre id="erapor-entry-audit-report" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:700px;overflow:auto"><?= e(json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)) ?></pre></details>
<?php endif; ?>
<p>Setelah audit selesai, hapus ERAPOR_ENTRY_AUDIT_TOKEN dari ENV production untuk menutup halaman ini.</p>
</section>
<?php require VIEW_PATH.'/layouts/shell-footer.php'; ?>
