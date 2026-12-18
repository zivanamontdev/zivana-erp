# Minta Revisi Isian — alur reversal terbatas

## Aturan yang disepakati
- Koordinator Inggris: BING saja.
- Koordinator Agama: PAI dan/atau Ummi yang dipilih dan memang disertakan.
- Wali/Kepsek: RTS/RAS dan PPI saja. Tidak mengubah BING/PAI/Ummi.
- Satu revisi aktif per sesi; tombol hanya pada giliran pemeriksa yang masih menunggu keputusan. Catatan wajib, maksimal 5000 karakter; pilih dokumen yang direvisi.
- Guru PIC melihat semua bagian, tetapi hanya dokumen yang dipilih dapat diedit, termasuk setelah tenggat periode. Server mengunci dokumen lainnya dan memeriksa PIC/kelas aktif, bukan sekadar menonaktifkan input.
- Guru memakai **Kirim Ulang Revisi** (bukan Finalisasi ulang). Autosave dikosongkan dulu; isian wajib harus lengkap. Rapor opsional yang direvisi tidak boleh dikosongkan seluruhnya karena cakupan persetujuannya sudah terkunci.
- Setelah dikirim, editor kembali terkunci. Hasil kembali kepada akun peminta yang sama dan tahap yang sama, tanpa mengulang persetujuan di bawahnya.
- Peminta bisa menyetujui atau meminta perbaikan lagi. Permintaan lama menjadi SUPERSEDED; versi/isian sebelum-sesudah dan catatannya tetap tersimpan.
- Untuk revisi oleh Kepala Sekolah, persetujuan terakhir Kepsek mengesahkan versi terbaru dan mewakili tingkat sebelumnya. Snapshot persetujuan lama tetap bukti versi yang diperiksa saat itu; tidak diubah seolah menyetujui nilai baru.
- Revisi dibuat sebelum keputusan akhir/PDF resmi disiapkan. Rapor yang sudah memiliki PDF resmi/terbit tidak dibuka paksa. Ini bukan fitur revisi desain PDF.

## Status dan bukti
Status sesi utama tidak di-reset ke BELUM_DIISI. Tiket revisi terpisah: OPEN (guru mengerjakan), RETURNED (menunggu peminta), CLOSED (disetujui peminta), SUPERSEDED (peminta meminta perbaikan lagi).

Migrasi aditif `database/migrations/20261024_erapor_content_revision.sql` membuat:
- `erapor_revisi_isian`: peminta, PIC, tahap, jenis pengajuan, catatan, status, waktu, referensi bukti persetujuan sebelumnya.
- `erapor_revisi_dokumen`: daftar dokumen yang dibuka, snapshot nilai sebelum dan sesudah.
- `erapor_revisi_log`: pelaku dan peristiwa permintaan/kirim ulang/persetujuan/perbaikan ulang.

Tidak menghapus/mengosongkan nilai, tidak mereset persetujuan sah, dan tidak menimpa PDF lama. Versi sebelum-sesudah adalah data privat database, bukan file Git/public. Penguncian transaksi memakai advisory lock yang sama dengan autosave dan session row lock. Keputusan/penerbitan/pengubahan alur lain diblokir selama tiket aktif; setelah RETURNED hanya peminta dapat memutuskan.

PPI terpisah memiliki permintaan dan pengesahan tersendiri pada halaman tinjauan PPI. Revisi PPI tidak membuka rapor utama yang sudah terbit; yang dibuka hanya PPI yang belum memiliki PDF resmi. PPI gabungan tetap mengikuti permintaan tahap rapor utama.

Dashboard guru menampilkan revisi aktif dari **semua periode**, termasuk data lama, agar permintaan tidak tersembunyi oleh filter periode saat ini. Antrean pemeriksa membedakan menunggu guru dan revisi siap ditinjau.

## Deployment Hostinger — tanpa SSH/Docker
1. Backup database dan arsip PDF. Pilih waktu maintenance; hentikan pengisian.
2. Lewat File Manager `.env` ERP, atur:
```
ERAPOR_API_ENABLED=false
ERAPOR_MIGRATION_TOKEN=<token acak baru minimal 32 karakter>
```
3. Deploy kode terbaru, termasuk file migrasi/seed resmi. Jangan unggah file Excel/credentials/dump privat.
4. Login Superadmin → `/sistem/migrasi-erapor` → token → **Periksa** → hanya jika lolos, **Jalankan Migrasi**. Target installer terkini 26/26 migrasi, 8 rubrik, 4 tahap konfigurasi (termasuk RAS V2; lihat `erapor-ras-v2.md` untuk penggantian versi/reset RAS saja). Installer menjalankan hanya migrasi yang belum tercatat; seed lama idempoten.
5. Jika STOP: simpan output, jangan menghapus ledger/tabel atau menjalankan bootstrap/reset. Tidak perlu SQL manual.
6. Setelah berhasil hapus `ERAPOR_MIGRATION_TOKEN`, kembalikan `ERAPOR_API_ENABLED=true`.
7. Uji satu sesi belum terbit: Minta Revisi → guru hanya dapat mengedit dokumen yang diminta → Kirim Ulang → peminta menyetujui → lanjut tahap berikutnya. Pastikan bukti tahap sebelumnya tetap ada.

Tidak perlu token runtime baru atau perubahan permission/akun. Menggunakan izin persetujuan yang sudah ada plus penugasan tahap aktual; Superadmin pemantau tidak otomatis berhak meminta revisi.

## Data lama
Setelah migrasi, sesi lama yang masih menunggu keputusan bisa langsung memakai alur ini; tidak perlu menghapus nilai, mengulang pengajuan, atau backfill persetujuan. Saat permintaan pertama dibuat, nilai dan referensi bukti lama disalin ke histori revisi baru.

Kondisi yang memerlukan audit/rekonsiliasi manual: PIC atau kelas historis sudah berubah/nonaktif, paket/snapshot tidak konsisten, peminta sudah tidak aktif/penugasannya dicabut, atau PDF resmi sudah tersedia. Sistem berhenti, bukan memaksa penggantian bukti. Transfer PIC via sinkronisasi ditolak selama revisi aktif. Jangan menggunakan Reset Data untuk migrasi ini.

Rekonsiliasi dokumen opsional kosong yang lama tetap menggunakan prosedur `erapor-optional-approval.md`; alat tersebut tidak boleh berjalan saat revisi aktif.

## Pengujian lokal
- `tests/erapor-content-revision.php`: kompatibilitas sebelum migrasi, kontrak allowlist dan penguncian.
- `tests/erapor-content-revision-mysql.php --run`: klon pilot lokal sementara; Inggris, PAI, Ummi, Wali, Kepala, PPI terpisah, batas dokumen, tenggat 2030, penolakan mengosongkan isian wajib, permintaan berulang, rollback, bukti Wali/koordinator tetap identik, dan persetujuan terakhir menyiapkan PDF tanpa mengulang tahap.
- HTTP browser pada klon: autosave bagian yang diizinkan berhasil, POST bagian lain 409, kirim ulang, permintaan ulang, persetujuan peminta, lalu editor terkunci lagi.
- Desktop/mobile diperiksa: hanya BING aktif saat diminta, bagian lainnya 0 input aktif; tidak overflow horizontal. Klon dan perubahan ENV uji dibersihkan setelah pengujian.
- Tidak meminta revisi, mengubah nilai atau menyetujui rapor pada production selama implementasi.
