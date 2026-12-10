# Pembaruan master murid dari Excel (lokal dulu)

Sumber privat: `Data Piloting E-Rapor Zivana.xlsx`, SHA256 `d26d776e57a4676e5c3abd3b2eed2af20bffd9fd1f2a19c81edf7e9dc2773596`.

## Hasil lokal 10 Desember 2026
- Sheet RTS: 9 contoh murid; sudah tersedia dari bootstrap lama.
- Sheet DAFTAR MURID RAS: 123 murid (76 Reguler, 47 ABK), termasuk 9 contoh RTS. Dipakai sebagai sumber master terkini. ABK+S1/S2 menjadi ABK.
- Sheet3: catatan pekerjaan ibu, tanpa judul/struktur lengkap dan beberapa ejaan berbeda; tidak menjadi sumber impor otomatis.
- Sebelum impor: 9 murid asli + 1 murid sintetis uji Pucuk. Hasil: tambah 114, ubah 7, tetap 2. Perubahan pada 9 murid lama: jumlah saudara 3 baris, representasi status kondisi 5 baris (sebagian tumpang tindih). Data orang tua/alamat 114 murid baru ikut masuk.
- Sesudah impor: 123 murid sumber + 1 sintetis lokal, 124 penugasan. Sembilan akun shadow ditambahkan hanya di lokal memakai password lokal; tidak ada reset password production.
- Dibanding PDF sumber lama `Data Piloting E-Rapor Zivana - DAFTAR MURID RAS.pdf`: satu murid pada baris nomor 41 berubah dari ABK menjadi REG. Jadi komposisi sumber berubah dari 75 Reguler/48 ABK ke 76 Reguler/47 ABK. Ini perubahan master; paket/snapshot sesi lama tidak dikonversi otomatis.
- Satu penugasan PIC yang sebelumnya kosong kini terisi pada sumber baru dan lokal (rincian ada di laporan privat).
- Jalankan ulang: 0 tambah/ubah, 123 tetap.
- Wali kelas Pucuk lokal dipasang Nurrahma. Alur/TTD dan snapshot sesi tidak diubah oleh importer.

## Data bermasalah yang sengaja dilewati
- Satu murid pada nomor 79: NISN 11 digit (bukan 10). Jangan potong/tebak nomornya.
- Enam baris Flamboyan: nama ibu dan pekerjaan ayah tampak tertukar (nomor 118–123 pada sheet RAS). Dua kolom itu tidak diimpor; kolom lain tetap masuk.
- Nilai kosong Excel tidak menghapus nilai database.
- Status Dalam Keluarga tidak memiliki kolom tersendiri pada schema sekarang; tidak dipaksakan ke kolom lain.
- Importer tidak mengganti kelas/PIC yang sudah ada, agar sesi/penugasan yang sedang berjalan tidak berubah tanpa rekonsiliasi. Selisih dilaporkan. PIC kosong diisi bila guru aktif ditemukan.

## Perintah lokal
```
# dry-run (default)
docker compose --env-file docker/compose.env exec -T web php database/sync-ras-students.php '/var/www/html/Data Piloting E-Rapor Zivana.xlsx'
# apply dan ekspor patch SQL privat
docker compose --env-file docker/compose.env exec -T web php database/sync-ras-students.php '/var/www/html/Data Piloting E-Rapor Zivana.xlsx' --apply --sql=/var/www/html/docker/out/update-ras-private.sql
```
SQL berisi data pribadi: jangan dikomit, jangan taruh di public, jangan kirim ke repositori. SQL memakai nama murid/kelas/guru, bukan ID lokal. Selalu cek target dan backup terlebih dahulu. CLI hanya untuk workbook versi ini (123 murid), bukan importer umum.

## Setelah deploy di Hostinger (tanpa SSH)
**Belum ada perubahan production oleh pekerjaan ini.** Jumlah tambah/ubah lokal bukan jumlah perubahan production: production sebelumnya sudah punya 123 murid. Perbandingan langsung dengan database production tetap perlu sebelum apply.

1. Backup database production via phpMyAdmin (SQL), serta arsip PDF terbit. Lakukan dalam jendela maintenance agar perubahan staf tidak tertimpa.
2. Deploy kode terbaru. Untuk pembaruan master murid ini tidak ada migrasi struktur baru.
3. Pastikan migrasi `20261022_murid_data_opsional.sql` sudah pernah diterapkan. Di production sebelumnya sudah diterapkan; **jangan jalankan ulang atau jalankan bootstrap --fresh**.
4. Sebelum impor, bandingkan patch privat dengan ekspor tabel `murid`, `kelas`, `kelas_guru_murid`, dan guru production terbaru. Verifikasi nama unik dan hanya satu tahun ajaran aktif. Jangan memakai hasil perbandingan lokal sebagai bukti keadaan production.
5. Setelah review tersebut, impor `docker/out/update-ras-private.sql` melalui phpMyAdmin ke database production yang benar. SQL bertransaksi dan bisa diulang tanpa duplikasi; mengisi nilai sumber non-kosong, mempertahankan field ambigu, tidak menghapus murid, tidak mengganti penugasan lama dan tidak menyentuh nilai/approval/TTD/PDF. Jika error: rollback dan periksa, jangan lanjutkan sebagian.
6. Verifikasi 123 nama sumber, data pribadi, PIC yang sebelumnya kosong, serta dashboard beberapa guru. Semua PIC/wali yang sudah ada tetap perlu dicocokkan dengan workbook. Guru belum ditemukan tidak otomatis dibuat di production.
7. Untuk fitur RAS Pucuk yang ikut deployment: masih perlu seed `rubrik_ras_pucuk_seed.json` menggunakan `EraporRasSeed::apply`; ini impor rubrik, bukan migrasi tabel. Siapkan jalur admin sementara yang aman, atau patch seed SQL terpisah, lalu hapus alat sementara. **Jangan memakai SQL master murid sebagai pengganti seed rubrik.** Draf Pucuk lama (mis. sesi Aidyn) tidak dikonversi otomatis; rekonsiliasi harus terpisah.
8. Watermark baru tidak memerlukan migrasi atau perubahan PDF yang sudah terbit.

## Pengujian
`tests/ras-student-workbook.php` memakai workbook sintetis, tidak memasukkan data anak ke repo. Regresi importer lama, dashboard guru, dan penugasan lulus. Dashboard guru desktop/mobile diperiksa di lokal setelah impor.
