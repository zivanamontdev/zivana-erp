# Deploy dan sinkronisasi RAS lewat browser (Hostinger, tanpa SSH)

**Ini alur utama pengganti instruksi impor SQL manual pada update-data-ras.md.** Docker/CLI hanya dipakai pengembang untuk pengujian lokal, bukan di server production.

## Persiapan
1. Backup database via phpMyAdmin Export, dan simpan arsip PDF. Pilih waktu maintenance: tidak ada guru/admin yang sedang mengubah data.
2. Deploy kode terbaru secara manual/panel Hostinger, termasuk `database/seeds/` dan `assets/`. Jangan unggah credentials, Excel privat, folder docker, dump atau file SQL privat ke area publik.
3. Edit `.env` ERP melalui File Manager (bukan `.env` domain/aplikasi lain). Pertahankan kredensial database production.

## A. Migrasi/seed rubrik, termasuk Pucuk

**Jika Periksa berhenti dengan `Untracked migration target already exists: erapor_ras_narasi`:** tabel RAS sudah ada tetapi ledger migrasinya belum tercatat. Jangan menghapus tabel/ledger, menjalankan CREATE ulang, atau melewati preflight.

Setelah deploy kode perbaikan, tetap di `/sistem/migrasi-erapor` dengan API false dan token migrasi aktif:
1. Buka bagian **Rekonsiliasi RAS lama**.
2. Masukkan token, klik **Periksa RAS Lama**. Tidak ada perubahan; pemeriksaan mencakup kolom/default, engine/collation, primary key, foreign key dan referensi narasi. Pemeriksaan biasa harus menunjukkan tepat benturan RAS ini, bukan masalah ledger lain.
3. Hanya bila pemeriksaan berhasil dan backup tersedia: masukkan token lagi, ketik `DAFTARKAN MIGRASI RAS`, klik **Daftarkan Migrasi RAS Lama**.
4. Ini hanya menambah entri ledger `20261023_erapor_ras` dengan checksum file resmi. Tidak menjalankan DDL atau mengubah narasi/nilai/approval/PDF. Kegagalan pemeriksaan tetap memblokir; kirim hasilnya untuk audit manual.
5. Kembali ke **Periksa** biasa, lalu **Jalankan Migrasi** untuk seed Pucuk. Pendaftaran ulang ditolak karena tidak diperlukan.

```
ERAPOR_API_ENABLED=false
ERAPOR_MIGRATION_TOKEN=<token acak tersendiri minimal 32 karakter>
```
Login Superadmin, buka `/sistem/migrasi-erapor`, masukkan token, **Periksa**, kemudian **Jalankan Migrasi** hanya jika pemeriksaan lolos. Installer terbaru mencakup RAS standar dan `RAS_PUCUK_V1`. Jika STOP: simpan output, jangan menghapus ledger atau mengulang manual. Hapus `ERAPOR_MIGRATION_TOKEN` setelah sukses; API tetap false selama langkah B.

Tidak perlu menjalankan bootstrap, Docker, atau PHP CLI di server. Installer tidak mengonversi paket sesi Pucuk lama. Jangan memakai `/sistem/reset-data`: halaman tersebut menghapus data operasional.

## B. Sinkronisasi master murid, akun guru, PIC dan wali
Tambahkan token **berbeda** ke `.env`:
```
RAS_DATA_SYNC_TOKEN=<token acak tersendiri minimal 32 karakter>
```
1. Tetap login Superadmin. Buka `/sistem/sinkronisasi-ras`.
2. Masukkan token dan unggah `Data Piloting E-Rapor Zivana.xlsx`. Klik **Periksa**. Ini read-only: tidak membuat akun atau menyimpan data.
3. Tinjau jumlah murid/guru, rincian perubahan, dan peringatan. Versi workbook ini diharapkan 123 murid, 23 guru; jangan mengharapkan jumlah akun baru sama dengan lokal. Identitas guru ambigu, role salah/nonaktif, email bertabrakan, atau perubahan kelas pada murid bersesi akan memblokir proses. Perubahan PIC kini menampilkan daftar serta jumlah sesi lama yang akan ditransfer; jangan menghapus sesi rapor.
4. Pilih ulang **file yang sama**, masukkan ulang token, ketik `SINKRONKAN DATA`. Jika ada transfer PIC sesi lama, tinjau daftarnya lalu centang persetujuan transfer. Klik **Jalankan Sinkronisasi** sekali. Bila file/database berubah sejak Periksa, harus Periksa ulang.
5. Semua perubahan master/akun/mapping dalam satu transaksi. Akun lama tidak direset. Akun baru memakai password acak; nama/email/password awal ditampilkan **hanya pada hasil sukses**. Simpan saat itu di credentials privat dan bagikan aman kepada pemilik akun. Halaman GET berikutnya tidak menampilkan ulang password; gunakan reset admin bila hasil hilang.
6. Jika gagal, transaksi di-rollback. Simpan pesan; jangan menebak atau mengimpor SQL sebagian. File Excel hanya dibaca dari temporary upload PHP, tidak disalin ke public/server permanen.
7. Lakukan Periksa ulang: idealnya 0 perubahan (peringatan data bermasalah boleh tetap ada). Verifikasi PIC/wali, login beberapa guru termasuk Shadow, dan pastikan akses murid guru lain ditolak.

## Penutupan
- Hapus `RAS_DATA_SYNC_TOKEN` dari `.env` (halaman kembali 404).
- Pastikan `ERAPOR_MIGRATION_TOKEN` juga dihapus.
- Kembalikan `ERAPOR_API_ENABLED=true` dan uji dashboard/approval/PDF.
- **Jangan mengaktifkan DATA_RESET_TOKEN untuk pekerjaan ini.**

## Cakupan/perhatian
- Tidak menghapus murid, tidak mengubah nilai, persetujuan, profil/gambar TTD, atau PDF terbit.
- Nama dicocokkan secara konservatif; dua alias nama guru yang sudah dikenal dinormalisasi. Guru baru yang merupakan wali mendapat Guru Kelas; PIC non-wali baru mendapat Guru Shadow. Identitas ambigu atau nonaktif memerlukan review, bukan diaktifkan paksa. Sesi dengan kelas historis berbeda memerlukan audit akses kelas tersendiri; transfer PIC tidak mengubah kelas historis.
- Field kosong Excel tidak menghapus nilai lama. NISN bukan 10 digit dan dua kolom ambigu di enam baris Flamboyan dilewati, tampil sebagai peringatan.
- Transfer PIC mencakup kepemilikan sesi eRapor lama pada semua status (BELUM_DIISI, TELAH_DIISI, MENUNGGU_TTD, SELESAI), bukan hanya pivot penugasan. Master mapping, pemilik sesi, dan audit dipindahkan dalam transaksi yang sama setelah konfirmasi Superadmin. Guru lama kehilangan akses PIC; guru baru mendapat akses sesuai status/periode yang tetap berlaku. Tidak membuka kembali rapor final atau memperpanjang periode.
- Log baru `TRANSFER_PIC:<user_lama>:<user_baru>` menyimpan pelaku Superadmin di `erapor_sesi_log`, dengan status lama/baru tetap sama. Riwayat pengisi, snapshot penerimaan/TTD/persetujuan, paket rubrik dan artefak PDF tidak ditulis ulang. Butuh tabel log yang sudah ada, bukan migrasi baru. Ekspor SQL CLI tidak diizinkan jika transfer sesi diperlukan; gunakan halaman browser agar audit dan kepemilikan selalu atomik.
- Perubahan status kondisi master tidak mengonversi paket/snapshot sesi lama. RAS Pucuk baru berlaku saat membuat sesi baru; draf Pucuk lama tetap memerlukan rekonsiliasi terpisah.
- Tidak ada migrasi tabel baru untuk halaman sinkronisasi; memerlukan skema master murid opsional dan tabel wali kelas yang sudah dipakai production.
- Halaman hanya untuk Superadmin aktif dengan token ENV 32+ karakter, CSRF, konfirmasi eksplisit, fingerprint pratinjau, advisory lock serta transaksi. Respons no-store/noindex. Tidak menjalankan SQL unggahan atau mengambil TTD/link remote.

## Uji lokal
- Browser: token salah ditolak, CSRF ditolak, Guru mendapat 404, Periksa lalu apply sukses; password akun lama tidak ditampilkan.
- Fingerprint usang ditolak; password lama tetap identik.
- Database klon sementara: murid/akun hilang terdeteksi; akun baru/password acak valid; kegagalan tulis buatan me-rollback seluruh impor; menjalankan ulang idempoten. Klon dihapus setelah uji.
- Transfer PIC diuji pada empat status: akses guru baru berhasil, guru lama ditolak; nilai, snapshot penerimaan dan bytes/hash artefak PDF tetap identik. Kegagalan tulis membatalkan perubahan mapping sekaligus sesi; log transfer tercatat dan pengulangan idempoten.
- Desktop/mobile halaman diperiksa. Tidak ada perubahan production dalam pengujian ini.
