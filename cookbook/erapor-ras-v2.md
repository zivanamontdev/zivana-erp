# RAS V2 dan penggantian/reset RAS saja

## Cakupan
- RAS umum baru: **85 indikator + 1 narasi wajib (86 isian)**. Agama/Moral 8, Motorik 18 (7 kasar/11 halus), Kognitif 17, Bahasa 19, Sosem 17, Seni 6.
- 24 indikator baru; penjumlahan/pengurangan diperluas redaksinya; dua indikator nama orang tua menjadi satu.
- Pucuk tetap `RAS_PUCUK_V1` (43 indikator + narasi). Upgrade Ranting biasa tetap menolak Pucuk. Perbaikan Pucuk lama hanya melalui operasi eksplisit `RECONCILE_PUCUK`, bukan otomatis; lihat `cookbook/erapor-ras-special-cases.md`.
- `RAS_MONTESSORI_V1` tidak diedit/dihapus. Sesi baru memakai V2 setelah seed terpasang; sesi V1 lama tetap V1 sampai diperiksa dan dipindahkan secara eksplisit.

## Dua operasi berbeda
### UPGRADE_RAS — bawa nilai, bukan reset
Untuk RAS V1 Ganjil Ranting yang **belum terbit**, termasuk pengajuan menunggu persetujuan:
- Sesi lama diarsipkan; dibuat sesi aktif pengganti dengan RAS V2.
- Nilai indikator yang tidak berubah, narasi, dan semua dokumen selain RAS dipertahankan, termasuk pencatat dan waktu aslinya.
- 24 indikator baru kosong, bukan otomatis diberi simbol `-` (Belum Dikenalkan).
- Dua indikator matematika yang cakupannya diperluas tidak diberi nilai otomatis; nilai lama tetap sebagai referensi di arsip.
- Indikator nama orang tua: jika sama/hanya satu terisi, nilainya dibawa. Jika berbeda, calon nilai baru kosong untuk ditinjau guru; kedua nilai lama tetap tersimpan. Tidak memilih nilai tertinggi otomatis.
- Untuk sumber draft/belum diajukan, dokumen lain tetap dapat diisi menurut izin/tenggat semula. Untuk sumber yang sudah diajukan, hanya RAS yang dibuka; dokumen wajib lain harus sudah lengkap.

### RESET_RAS — kosongkan RAS pada versi pengganti saja
Untuk sesi V1 yang dipilih eksplisit, termasuk yang **sudah terbit**:
- RAS **dan narasinya** pada sesi pengganti mulai **0/86**.
- PAI, Ummi, BING, PPI **tidak direset**: disalin lengkap beserta pencatat/waktu.
- Sesi lama, nilai, receipt, audit, snapshot persetujuan, PDF, objek R2, dan distribusi lamanya tidak dihapus/ditimpa.
- Hanya RAS dapat diedit. Pilihan penyertaan PPI oleh PIC juga tetap seperti sumber. Perubahan dokumen lain berikutnya harus melalui permintaan revisi pemeriksa yang berwenang, bukan lewat reset ini.
- Dokumen wajib selain RAS harus lengkap sebelum reset, supaya guru tidak terjebak dengan dokumen kosong yang terkunci.

**Kedua mode:** sesi pengganti adalah pengajuan baru dan memerlukan pemeriksaan/persetujuan baru. Persetujuan versi lama tidak disalin seolah mengesahkan nilai baru. Setelah ditinjau lengkap, Kepsek menyiapkan PDF baru lalu menerbitkannya lewat alur biasa. Tidak ada persetujuan atau penerbitan otomatis oleh maintenance.

## Versi dan batas keamanan
Migrasi `20261025_erapor_session_versions.sql` mempertahankan semua ID lama:
- Menambahkan `versi`, `diarsipkan_pada`, serta generated column `slot_aktif` pada `erapor_sesi`.
- Satu operasi ALTER yang direview mengganti UNIQUE lama dengan UNIQUE per versi **dan UNIQUE satu sesi aktif per murid/periode**. Bukan allowlist ALTER/DROP umum.
- `erapor_sesi_pengganti` merekam hubungan asal/pengganti, pelaku, mode, alasan, dan pemetaan nilai.
- Tidak mengganti FK dokumen lama. Nilai/narasi V1 tetap terikat ke sesi-dokumen lama; RAS pengganti mempunyai dokumen V2 sendiri.
- Dashboard, overview, factory dan antrean memilih sesi aktif. Arsip tidak bisa diedit, difinalisasi, dimintakan revisi, disetujui atau diterbitkan ulang. Bagikan ke Orang Tua untuk arsip dinonaktifkan; tautan lama yang belum kedaluwarsa tetap mengacu PDF lama, tidak dialihkan ke nilai baru.
- URL pengisian lama otomatis menuju sesi aktif. Arsip guru tetap dapat diakses dengan `?arsip=1`; Superadmin memiliki tombol Arsip sebelumnya pada rekap Rapor Murid. Halaman pengisian tidak menampilkan judul besar “Pengisian Rapor” atau pemberitahuan reset/pembaruan versi. Metadata, bukti dan izin edit tetap utuh; pemberitahuan Minta Revisi yang aktif tetap ditampilkan.
- Izin mengisi RAS pengganti berlaku meskipun tenggat lewat, hanya selama draft/belum dikirim. Tidak membuka periode untuk semua orang.
- Satu sumber hanya satu pengganti; apply ulang/replay ditolak. Operasi lama tetap hanya V1 → V2. Reset V2 hanya lewat `RESET_RAS_V2` yang dipilih eksplisit, tetap RAS+narasi saja.
- Upgrade biasa menolak Pucuk dan PPI terpisah. Operasi khusus `RECONCILE_PUCUK` dan `UPGRADE_RAS_PPI` memiliki validasi tersendiri; PPI yang sudah diajukan/berbukti tetap ditolak. Semua operasi menolak semester Genap, revisi aktif, PIC/kelas berubah, rubrik drift, atau RAS tahunan yang telah dipakai semester lain. Jangan memaksa SQL.
- Operasi per sesi: advisory lock bersama autosave, row lock, fingerprint, READ COMMITTED, transaksi dan rollback. Preview berlaku 15 menit dan hanya untuk akun yang membuatnya. Tidak ada apply otomatis dari GET.

## Deployment Hostinger — tanpa SSH
1. Backup database dan arsip PDF; minta guru menunggu seluruh autosave tersimpan, lalu hentikan pengisian/persetujuan sebentar. Pastikan tidak ada penerbitan/unggah R2 lama yang masih berjalan sebelum deploy.
2. File Manager → `.env` ERP:
```
ERAPOR_API_ENABLED=false
ERAPOR_MIGRATION_TOKEN=<acak baru minimal 32 karakter>
ERAPOR_RAS_V2_TOKEN=<acak baru berbeda, minimal 32 karakter>
```
3. Deploy seluruh kode, file migrasi, dan seed resmi terbaru. Jangan upload credential, Excel, dump atau folder Docker privat.
4. Superadmin → `/sistem/migrasi-erapor` → token migrasi → **Periksa** → **Jalankan Migrasi**. Target rilis ini **26/26 migrasi, 8 rubrik, 4 konfigurasi tahap**. Jumlah tahap tiap rapor bisa 3 karena BING/Ummi kosong tidak digunakan.
5. Setelah lolos, buka **`/sistem/ras-v2`**, tetap API=false. Halaman hanya tersedia untuk Superadmin aktif dengan token khusus ≥32 karakter.
6. Pilih satu sesi lama dan mode yang sesuai; isi alasan. Masukkan token → **Periksa**. Pastikan nama, ID, kelas, status, dan dampak benar.
7. Masukkan token lagi, ketik **`BUAT VERSI RAS`**, lalu **Buat Versi Pengganti**. Catat ID sesi baru dari hasil; jangan menebak ID.
8. Ulangi hanya untuk sesi yang telah disetujui cakupannya. Daftar sesi V1 aktif membantu pemindahan bertahap; bukan tombol reset semua murid. Untuk rapor lain yang belum terbit gunakan **UPGRADE**, bukan RESET, bila ingin mempertahankan nilai RAS.
9. Setelah selesai: hapus kedua token, kembalikan `ERAPOR_API_ENABLED=true`, lalu muat ulang portal guru. Halaman maintenance harus kembali 404.
10. Verifikasi RAS 86 isian, hanya satu indikator nama orang tua, nilai PAI/PPI tetap, dan PDF arsip tetap tersedia. Guru menyelesaikan isian lalu mengajukan pengganti lewat alur biasa.

**Setelah ada versi pengganti, jangan rollback hanya ke kode lama yang belum mengenal versi sesi.** Pemulihan harus memakai kode yang memahami versi atau backup database+kode yang konsisten, dalam maintenance; bukan menghapus tabel/kolom baru.

Jika STOP/error: jangan hapus ledger, tabel, FK, nilai atau PDF. Tidak menggunakan Reset Data global/bootstrap-fresh. Sesi baru hanya menggantikan sumber setelah seluruh transaksi berhasil; kegagalan harus meninggalkan sumber tetap aktif dan utuh.

## Verifikasi lokal
- 52 skrip regresi termasuk RBAC semua rute dan kontrak pemetaan V1/V2/Pucuk.
- Uji MySQL klon: published reset, pending ABK reset, draft/submitted upgrade, nonempty PAI/PPI beserta pencatat/waktu, konflik indikator, matematika wajib ditinjau, tanggal lewat, rollback yang dipaksa, fingerprint stale, replay, satu sesi aktif, FK nyata, dan guard ledger/index drift.
- Pengisian, finalisasi, permintaan revisi pemeriksa berikutnya, persetujuan baru sampai PDF bertanda tangan baru; PDF sumber tetap identik dan capture nilai memilih versi benar meskipun dokumen PAI tahunan dipakai bersama.
- HTTP lokal: bagian non-RAS ditolak 409 dengan payload valid, RAS berhasil 200; preview/apply nyata, konfirmasi salah dan replay ditolak; guru serta API-on tidak dapat membuka maintenance.
- Browser desktop 1280 dan mobile 390: 85 kelompok radio, hanya RAS aktif pada reset, tanpa overflow horizontal. Maintenance mobile juga diperiksa.
- Klon visual/legacy dibuang dan ENV lokal dipulihkan. Production tidak direset atau disetujui selama implementasi.
