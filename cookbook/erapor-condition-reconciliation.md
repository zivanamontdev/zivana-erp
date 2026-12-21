# Rekonsiliasi profil Regular dan paket RAS ABK

## Masalah dan prinsip
Kondisi pada `murid.status_kondisi` adalah profil saat ini; `erapor_sesi.kondisi` merupakan snapshot paket penilaian. Mengubah profil tidak boleh diam-diam menghapus PPI, mengubah nilai atau menimpa bukti persetujuan/PDF yang sudah ada.

Read model kini membandingkan keduanya dan menampilkan peringatan operasional pada pengisian guru serta badge pada monitor Superadmin. Arsip tetap dibaca sesuai snapshot historis tanpa peringatan aktif. Peringatan bukan izin untuk mengubah rapor terbit; paket terbit tetap memerlukan penanganan tersendiri. Tidak ada mutasi dari GET.

## Operasi eksplisit `RECONCILE_REGULAR`
Tersedia pada `/sistem/ras-v2`, memakai guard Superadmin/token/CSRF/preview/konfirmasi yang sama. **Bukan Reset RAS.**

Cakupan rilis ini sengaja sempit:
- RAS Ganjil kelas Ranting, sumber `RAS_MONTESSORI_V2`, kondisi sesi ABK.
- Profil murid sudah Regular; PIC/kelas masih sesuai dan aktif.
- PPI terpisah, belum diajukan, tidak ada metadata pengajuan, persetujuan atau PDF PPI.
- Tidak ada baris isian PPI, termasuk baris kosong. Jika ada data, jangan menghapusnya untuk melewati guard; lakukan rekonsiliasi terpisah.
- Tidak ada revisi aktif; bukan rapor berstatus SELESAI; tidak dipakai lintas semester; seluruh validasi paket/seed/fingerprint tetap berlaku.

Hasil:
1. Sesi ABK lama diarsipkan tanpa mengubah nilai, narasi, log, PPI, bukti persetujuan maupun PDF lamanya.
2. Sesi aktif pengganti berkondisi Regular dengan flags PPI nonaktif dan tanpa binding PPI.
3. Semua indikator RAS V2 dibawa identik, termasuk matematika dan nilai 0; narasi dibawa persis. PAI/Ummi/BING beserta pencatat dan waktu tidak direset.
4. Tidak ada isian/workflow/persetujuan/PDF PPI dibuat di sesi baru. Bukti PPI lama hanya pada arsip.
5. Status baru BELUM_DIISI, tanpa salinan persetujuan. Bila data asal lengkap, PIC dapat langsung menandai selesai/mengajukan kembali tanpa mengetik ulang nilai. Tahap pemeriksaan baru tidak disetujui otomatis.

Lineage tetap menggunakan enum generik `UPGRADE_RAS`; audit JSON merekam `operation=RECONCILE_REGULAR` dan `condition_reconciliation` (ABK → Regular, PPI dikeluarkan dari paket aktif saja). Tidak mengubah enum atau schema.

## Pencegahan
Semua operasi maintenance kini memeriksa kondisi master di preview dan kembali di dalam transaksi. Operasi biasa menolak kondisi profil/sesi yang berbeda, supaya paket ABK tidak disalin lagi saat profil sudah Regular. Master disertakan dalam fingerprint dan dikunci bersama PIC/kelas pada apply. Tidak ada rekonsiliasi otomatis melalui penyimpanan profil.

Sesi baru yang benar-benar belum pernah dibuat tetap memakai profil terkini melalui factory biasa. Versi lama tidak diubah hanya karena kondisi profil berubah setelah penilaian, terutama laporan historis/terbit.

## Deployment tanpa SSH
**Tidak perlu migrasi SQL/seed baru.** Gunakan schema versi sesi yang sudah terpasang; jangan gunakan bootstrap atau reset global.

1. Deploy seluruh kode terbaru.
2. Backup database dan artefak, minta guru menunggu autosave selesai, hentikan pengisian/persetujuan/penerbitan sementara.
3. Aktifkan API=false dan token maintenance baru; jangan memakai token migrasi di halaman ini.
4. Pilih `RECONCILE_REGULAR`, sumber yang disetujui, alasan, lalu Periksa. Pastikan profil Regular, sumber ABK, target Regular tanpa PPI, dan semua nilai dibawa.
5. Ketik `BUAT VERSI RAS`, apply hanya kasus tersebut. Jika validasi gagal, jangan memaksa atau mencoba Reset RAS.
6. API=true, hapus token, verifikasi arsip, 85 indikator/narasi identik, PAI/Ummi/BING identik, PPI tidak ada di paket aktif, kondisi Regular, satu versi aktif, dan persetujuan lama hanya pada sumber.

## Uji
- MySQL disposable dengan FK nyata: perubahan profil melalui service asli tanpa mutasi sesi, sumber dengan satu persetujuan Quran asli, penolakan master belum Regular, actor salah, PPI berisi/submitted/ber-PDF, laporan terbit, stale identity, rollback, replay.
- Seluruh 85 nilai (termasuk 17 nilai 0), narasi multiline, dokumen lain, pencatat/waktu, snapshot PPI dan bukti persetujuan asal tetap utuh; paket baru Regular 4 dokumen, tanpa PPI, lengkap 124 isian dan siap diajukan ulang.
- Write PPI/ubah pilihan PPI pada versi Regular ditolak; factory memilih versi baru; review baru tidak mewarisi keputusan. PDF Regular nyata berhasil dirender tanpa PPI.
- Warning aktif, tidak muncul pada arsip/kondisi cocok, escaping, indikator di monitor Admin, serta layout desktop/mobile diuji.
