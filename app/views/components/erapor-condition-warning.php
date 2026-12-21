<?php $conditionMismatch=$form['condition_mismatch']??null; ?>
<?php if($conditionMismatch): ?>
<p class="erapor-session-notice" role="status" data-erapor-condition-warning>
<strong>Kondisi profil dan paket rapor berbeda.</strong>
Profil murid: <?= e($conditionMismatch['profile']) ?>; paket sesi ini: <?= e($conditionMismatch['session']) ?>.
Hubungi Admin untuk rekonsiliasi paket. Perubahan profil tidak mengubah nilai, paket, atau riwayat rapor lama secara otomatis.
</p>
<?php endif; ?>
