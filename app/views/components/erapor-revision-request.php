<?php if(!empty($revisionRequestDocs)): ?>
<?php ob_start(); ?>
<form method="POST" action="<?= e($revisionRequestUrl) ?>">
<input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
<p>Pilih bagian yang perlu diperbaiki. Hanya bagian ini dibuka untuk guru, termasuk setelah tenggat. Persetujuan lama tetap tersimpan sebagai riwayat versi sebelumnya.</p>
<?php foreach($revisionRequestDocs as $doc): ?><p><label><input type="checkbox" name="documents[]" value="<?= (int)$doc['id'] ?>"<?= count($revisionRequestDocs)===1?' checked':'' ?>> <?= e($doc['nama']??$doc['jenis_dokumen']) ?></label></p><?php endforeach; ?>
<?= uiField('note','Catatan revisi (wajib)',['type'=>'textarea','variant'=>'form','required'=>true,'inputAttributes'=>['maxlength'=>5000,'rows'=>4]]) ?>
<div class="modal-actions"><?= uiButton('Batal','outline',['attributes'=>['data-modal-close'=>true]]) ?><?= uiButton('Kirim Permintaan Revisi','primary',['type'=>'submit']) ?></div>
</form>
<?php echo uiModal('content-revision-request','Minta Revisi',ob_get_clean()); ?>
<?php endif; ?>
