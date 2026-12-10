# Pergantian Admin — lokal teruji, production lewat UI

## Target
- Nur Sahayana, S.Pd. — `nur.sahayana@sekolahzivanamontessori.sch.id` — Jabatan/Role Admin.
- Alima Kaltsum, S.E. — `alima.kaltsum@sekolahzivanamontessori.sch.id` — Jabatan/Role Admin.
- Akun Rahmawati Syam dinonaktifkan, bukan dihapus/diubah identitasnya, untuk mempertahankan atribusi riwayat tindakan lama. Akun lama tidak dapat login atau meneruskan sesi yang sudah terbuka.

Email tersebut dipakai untuk pengujian lokal dan diusulkan untuk production. Tidak ada password production baru yang ditetapkan oleh pengujian lokal. Jangan memakai password lokal di production.

## Hasil uji lokal
Kedua akun dibuat melalui POST halaman Karyawan (controller aplikasi, CSRF, validasi password, jabatan Admin yang memetakan role Admin). Login dan halaman Data Sekolah, Manajemen Murid dan Karyawan berhasil. Akses khusus Superadmin tetap ditolak sesuai RBAC yang berlaku; akun ini bukan penyetuju rapor otomatis. Tampilan desktop/mobile diperiksa.

Rahmawati dinonaktifkan melalui aksi aplikasi. Login baru ditolak dan sesi lamanya diputus pada request berikutnya. Hash seluruh tabel selain users/karyawan sebelum/sesudah identik: izin role, murid, PIC/wali, nilai, persetujuan, log lama, TTD, dan artefak PDF tidak berubah.

## Production: tidak perlu deployment/migrasi baru
1. Backup database dahulu. Login sebagai **Superadmin**.
2. Buka **Karyawan → Daftar Karyawan → Tambah Karyawan**.
3. Buat Nur Sahayana dengan nama/email target di atas, pilih **Jabatan Admin**, isi password baru yang kuat dan konfirmasinya. Buat Alima dengan cara yang sama. Gunakan password berbeda untuk masing-masing akun dan bagikan secara privat.
4. Uji login kedua akun di jendela privat, pastikan nama serta akses Admin sesuai. Jangan mengubah role Jabatan Admin atau menambah izin hanya untuk meniru Superadmin.
5. Kembali sebagai Superadmin, cari **Rahmawati Syam**, menu titik tiga → **Nonaktifkan Karyawan** → konfirmasi. Jangan pilih Hapus atau sekadar mengganti namanya.
6. Verifikasi dua akun baru Aktif dan Rahmawati Nonaktif; pilih filter status Aktif untuk melihat daftar pengguna yang masih bertugas. Pastikan akun lama tidak dapat login.
7. Sesudah production selesai, perbarui file credentials privat: keluarkan Rahmawati dari daftar aktif dan masukkan kedua admin dengan email production sebenarnya. Simpan password baru secara aman; password akun lain tidak berubah.

Tidak perlu token ENV, halaman migrasi/sinkronisasi RAS, SQL, SSH, atau Docker di server. Jangan menggunakan Reset Data untuk pergantian karyawan.
