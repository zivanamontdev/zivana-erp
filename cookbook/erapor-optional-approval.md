# Persetujuan Bahasa Inggris / Ummi opsional

## Aturan baru
- Paket sesi/rubrik tidak dihapus atau diubah hash-nya.
- Saat finalisasi, BING/UMMI tanpa isian tersimpan dikeluarkan dari cakupan persetujuan seluruh tahap (koordinator, wali, kepala sekolah).
- Membuka tab, menginisialisasi level Ummi, membuat baris kosong, atau teks whitespace bukan penggunaan rapor.
- Satu nilai/narasi/catatan atau data tes yang benar-benar disimpan berarti digunakan (termasuk nilai 0 yang sah). Isian sebagian tetap masuk koordinator, tidak dilewati diam-diam.
- Koordinator BING hanya dibuat bila BING digunakan.
- Koordinator Agama tetap meninjau PAI; Ummi kosong tidak ditampilkan dalam cakupannya. PAI tetap wajib; perubahan ini tidak menjadikan PAI opsional.
- Jika tidak ada dokumen dalam cakupan suatu koordinator, tahapnya tidak dibuat. Wali dan Kepala Sekolah tetap ada.
- Finalisasi baru mencatat `CAKUPAN_OPSIONAL_V1` pada log yang sudah tersedia. Validasi snapshot memakai aturan baru hanya bila marker ada; snapshot lama tanpa marker tetap tervalidasi dengan aturan lamanya. Tidak ada migrasi tabel/SQL baru.
- Tidak mengubah rendering PDF/artefak historis atau nilai guru.

## Antrean lama: rekonsiliasi melalui browser
Deploy kode terlebih dahulu. Pengajuan baru langsung memakai aturan baru. Antrean lama **tidak diubah otomatis**.

1. Backup database. Pilih waktu maintenance; login Superadmin.
2. Lewat File Manager, atur `.env` ERP:
```
ERAPOR_API_ENABLED=false
ERAPOR_OPTIONAL_SCOPE_TOKEN=<token acak baru minimal 32 karakter>
```
3. Buka `/sistem/rapor-opsional`. Masukkan token dan ID sesi yang akan diperbaiki (contoh kasus audit: 52), klik **Periksa**. Tidak ada perubahan.
4. Tinjau nama murid, ID sesi, dokumen yang dikeluarkan dan alur sesudahnya. Untuk kasus audit: BING dan UMMI kosong dikeluarkan; alur Koordinator Agama → Wali Kelas → Kepala Sekolah karena PAI berisi nilai.
5. Masukkan token lagi, ketik `PERBAIKI CAKUPAN`, lalu **Jalankan Rekonsiliasi**.
6. Hapus `ERAPOR_OPTIONAL_SCOPE_TOKEN`; kembalikan `ERAPOR_API_ENABLED=true`.
7. Cek antrean Nur Fathirah: sesi yang BING-nya kosong tidak lagi muncul. Tinjauan Koordinator Agama hanya memuat PAI bila Ummi kosong. Jangan menyetujui kosong untuk menyiasati antrean.

Pengaman: token ENV + Superadmin aktif + CSRF + konfirmasi + fingerprint + advisory lock + transaksi. Hanya sesi MENUNGGU_TTD dengan seluruh tahap masih MENUNGGU, tanpa snapshot persetujuan atau artefak PDF. Bila sudah ada persetujuan sah/PDF atau paket wajib tidak lengkap, **STOP** dan audit manual; jangan hapus bukti atau ledger. Halaman 404 saat token dihapus. Rekonsiliasi hanya menghapus link cakupan kosong dan tahap koordinator MENUNGGU yang tidak diperlukan, tidak menghapus nilai/narasi/TTD. ID tahap lain dipertahankan. Perubahan dicatat `SCOPE_DROP_DOC`/`SCOPE_DROP_STAGE` dan marker versi pada log; tidak ada persetujuan otomatis.

## Uji
- `tests/erapor-optional-scope.php`: kontrak pengaman/versi snapshot.
- `tests/erapor-optional-scope-mysql.php --run`: klon lokal sementara; opsi kosong, whitespace, level Ummi, isian parsial BING/catatan Ummi, alur lama/baru, fingerprint, perlindungan approval sah, nilai tidak berubah. Memerlukan data pilot lokal sesi #1 lengkap RAS; melengkapi PAI sintetis hanya pada klon yang kemudian dihapus.
- Uji browser lokal: token salah, role koordinator ditolak, GET tanpa token 404, sesi draf ditolak, tidak ada tombol apply tanpa Periksa yang berhasil.
- Tidak menjalankan rekonsiliasi atau approval pada production selama implementasi.
