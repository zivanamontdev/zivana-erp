# Audit isian RAS — hanya baca

Tujuan: menelusuri akun dan waktu perubahan pada `erapor_isian_log`, metadata pencatat nilai/narasi, `erapor_sesi_log`, dan lineage versi. Bukan alat reset, perbaikan paket, persetujuan atau publikasi.

## Aktivasi
1. Deploy kode lengkap terbaru. **Tidak perlu migrasi SQL baru.** Log dan kolom metadata sudah tersedia.
2. Tambahkan `ERAPOR_ENTRY_AUDIT_TOKEN` acak baru minimal 32 karakter pada ENV production. Jangan gunakan token migrasi/reset/maintenance lain, URL, Git, atau chat untuk menaruh token.
3. **API guru boleh tetap true. Tidak perlu mengaktifkan maintenance atau menghentikan pengisian seluruh sekolah.** Jika menelusuri satu kasus aktif, koordinasikan agar akun terkait tidak mengubah sesi itu sementara bukti dicocokkan.
4. Superadmin aktif membuka `/sistem/audit-isian-erapor`, memasukkan token dan ID sesi, lalu **Baca Log**. POST menggunakan CSRF. GET hanya formulir, tidak membaca laporan sensitif berdasarkan parameter URL.
5. Untuk pemeriksa terotorisasi, POST yang sama dapat memilih `format=json`; autentikasi, role, token dan CSRF tetap wajib. Tidak ada endpoint apply/reset.
6. Simpan hasil privat. Setelah selesai, hapus token; halaman kembali 404. Jangan mengganti ERAPOR_API_ENABLED atau memakai DATA_RESET_TOKEN untuk audit ini.

## Bukti dan batas interpretasi
- Read-only transaction REPEATABLE READ memberi snapshot konsisten tanpa memanggil factory, writer, sinkronisasi, renderer, atau penerbitan. Seluruh query data SELECT; tidak ada DDL atau perubahan business data.
- Aktor di log berasal dari sesi autentikasi saat penyimpanan aplikasi. Metadata current menunjukkan akun pencatat terakhir per indikator/narasi.
- Laporan menampilkan nama/role akun **saat ini**, bukan snapshot identitas manusia saat kejadian. Akun bersama atau akun yang dipakai orang lain tidak dapat diatribusikan kepada satu manusia hanya dari data ini.
- TIMESTAMP dibaca bersama UNIX_TIMESTAMP dan ditampilkan eksplisit sebagai WITA +08:00; zona waktu koneksi/database disertakan. Jangan menafsirkan string waktu mentah sebagai WITA tanpa konversi.
- Baris log memiliki resolusi detik. Pola perubahan bersamaan tidak membuktikan satu request/batch, klik manual, autofill, atau testing terprogram. IP, perangkat, request-id dan jenis interaksi tidak tersedia pada log lama.
- Isi narasi, nilai before/after mentah, password, signature bytes dan lokasi R2 **tidak diekspor**. Hanya transisi NULL, panjang teks, kunci bidang, akun dan waktu yang ditampilkan. Tujuannya investigasi perubahan, bukan menyebarkan isian anak.
- Log maksimum 5.000 perubahan RAS dan 1.000 log sesi; bila terlampaui, berhenti dengan error, bukan memotong bukti diam-diam. Perlu ekspor DB terarah jika lebih besar.
- Penyalinan nilai lewat maintenance dapat mempertahankan waktu/penulis lama dan tidak melalui log autosave. Cocokkan mode/lineage terlebih dahulu; jangan menganggap semua metadata sebelum pembuatan versi merupakan anomali.

## Keamanan dan uji
- Default token kosong → 404. Active Superadmin diperiksa ulang pada model, bukan hanya UI. Tidak tersedia untuk guru atau anonymous.
- Semua input scalar, ID tervalidasi/bound, token dibandingkan hash_equals, response no-store/noindex/no-referrer/nosniff/deny-frame. Token tidak direfleksikan ke output atau error log.
- Uji MySQL disposable membandingkan fingerprint semua tabel sebelum/sesudah baca sukses/ditolak: tidak berubah. Mencakup reset aktual, autosave dan draft, aktor berbeda dari pembuat versi, NULL → isi, metadata narasi tanpa isi, timestamp, role inactive/unauthorized, overflow dan cleanup transaksi.
- Uji markup/security memastikan token/CSRF, escaping, tidak ada kontrol apply/reset dan pembatasan atribusi manusia terlihat.

Jika perlu membedakan browser/perangkat atau request secara pasti, gunakan access log hosting yang sudah ada dan korelasikan waktunya secara terotorisasi. Jangan menambahkan asumsi asal manusia atau mereset lagi sebelum fakta dan scope perubahan jelas.
