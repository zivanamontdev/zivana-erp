# Persiapan RAS Montessori V2 — BELUM DIAKTIFKAN

Status: seed dan pemetaan read-only diuji lokal. Bukan rilis migrasi/reset dan tidak boleh dianggap telah memperbaiki sesi production.

## Isi
- Seed baru `database/seeds/rubrik_ras_v2_seed.json`: 85 indikator + 1 narasi wajib.
- Area: Agama/Moral 8, Motorik 18 (kasar 7, halus 11), Kognitif 17, Bahasa 19, Sosem 17, Seni 6.
- 24 indikator baru, dua perbaikan redaksi matematika, satu konsolidasi duplikasi nama orang tua.
- Skala, model tahunan dua semester, narasi, dan peran pengesahan tetap mengikuti RAS sebelumnya.
- Kode indikator memakai `ras_v2_` agar tidak berbenturan dengan UNIQUE kode indikator V1.
- V1 dan Pucuk tidak diubah. V2 sengaja belum didaftarkan dalam installer dan konfigurasi paket; sesi lama maupun baru tetap menggunakan konfigurasi berjalan.

## Pemetaan calon nilai
`EraporRasV2Plan::build` tidak memiliki operasi database dan selalu mengembalikan `apply_allowed=false`.
- Indikator tidak berubah: calon nilai disalin, termasuk nilai eksplisit 0 (Belum Dikenalkan).
- Indikator baru: kosong/null, tidak otomatis 0.
- Penjumlahan/pengurangan yang cakupannya diperluas: nilai lama sebagai referensi, calon nilai kosong dan perlu penilaian ulang.
- Dua indikator nama orang tua: sumber lama keduanya dipertahankan dalam rencana; bila sama atau hanya satu terisi, calon nilai tersebut dipakai. Bila berbeda, tandai konflik tanpa memilih nilai tertinggi.
- Hanya level Ranting yang diterima; Pucuk lama dengan rubrik umum pun ditolak. Narasi, kontribusi, receipt, snapshot approval dan PDF harus ditangani implementasi rekonsiliasi selanjutnya, bukan oleh pemetaan nilai murni ini.

## Batas tahap ini
Belum ada halaman apply production, reset, penarikan pengajuan, penggantian rapor terbit, perubahan constraint sesi, atau perpindahan dokumen/rubrik sesi. Jangan memindahkan FK atau mengganti `rubrik_id` manual: nilai/narasi terikat ke pivot sesi-dokumen, dan satu murid-periode masih dibatasi UNIQUE.

Sebelum implementasi operasi tersebut, sekolah perlu menentukan:
1. Reset dua anak yang diminta hanya RAS atau seluruh paket termasuk PAI/PPI.
2. Persetujuan untuk menyimpan rapor yang sudah terbit sebagai arsip immutable dan membuat versi pengganti, bukan menghapusnya.
3. Apakah tambahan hanya untuk Ranting; Pucuk tetap terpisah sampai ada konfirmasi eksplisit.

Sesudah keputusan: desain arsip/versi yang menjaga semua bukti dan PDF, preview per-sesi beserta konflik, token maintenance khusus Superadmin, CSRF, fingerprint, penguncian/transaksi, konfirmasi eksplisit, uji rollback dan desktop/mobile, baru deployment. Tidak menggunakan Reset Data global.

## Tes lokal
```
php tests/erapor-ras-v2.php
php tests/erapor-ras-renderer.php --v2
php tests/erapor-ras-v2-mysql.php --run
```
MySQL hanya localhost dan database klon sementara, selalu dibuang setelah tes. Tes memastikan seed idempoten, seluruh fingerprint rubrik lama dan semua tabel non-seed (nilai, penugasan, persetujuan, PDF, dll.) tetap identik. Renderer juga membuat PDF nyata dengan 85 indikator.
