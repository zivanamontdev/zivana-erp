# Reset seluruh paket RAS V2; RTS tetap utuh

Operasi **RESET_PACKAGE_V2** mengosongkan **RAS beserta narasi, Agama, Ummi, BING, dan PPI** pada satu versi pengganti per siswa. **RTS bukan target**, meskipun semester/tahun dan beberapa ID dokumen semester sama. Tidak memerlukan migrasi SQL baru.

Ini menggantikan rencana RESET_AUXILIARY_V2 jika pemilik data juga meminta RAS dikosongkan. Jangan menjalankan reset auxiliary lalu reset RAS secara berurutan. Kedua operasi berbeda dan scope/fingerprint preview tidak dapat dipertukarkan.

## Pembatasan
- Sumber harus Rapor Akhir/Ganjil Ranting, RAS_MONTESSORI_V2, draft BELUM_DIISI/TELAH_DIISI, dengan lineage masuk RESET_RAS_V2. Tolak RTS/Tengah, Genap, Pucuk, sumber yang sudah diarsipkan, dan pengulangan otomatis.
- PIC, kelas, profil/snapshot kondisi, identitas periode, seed dan paket harus tetap sesuai. Kondisi ABK/Regular tidak diubah. PPI tidak ditambahkan untuk Regular.
- Menolak revisi aktif, tahap/snapshot persetujuan utama, PDF, serta metadata pengajuan/pengesahan atau bukti persetujuan/PDF PPI. Tidak menghapus atau memindahkan bukti yang sudah diberikan.
- Scope fisik baru kosong: erapor_rts_nilai/erapor_rts_belum_dikenalkan untuk **SID RAS baru saja**, erapor_ras_narasi, dan semua storage auxiliary (termasuk flag PRA TK/tes Ummi). Tidak ada DELETE/UPDATE pada nilai source atau RTS.
- Source menjadi arsip terkunci dengan seluruh data/aktor/waktu/log/bukti tetap. Sesi pengganti satu slot aktif, draft baru, tanpa persetujuan otomatis.
- Seluruh dokumen paket baru dapat diisi kembali, termasuk saat periode sudah ditutup; grant berhenti ketika status terkunci. Label/semantik RAS-only tidak digunakan karena seluruh paket RAS dibuka.
- Mode ledger generik RESET_RAS, tetapi rencana_json.operation=RESET_PACKAGE_V2 dan document_reset mencatat scope keseluruhan. Log baru VERSI_RESET_PAKET_RAS_DIBUAT.

## Deployment dan penerapan
1. Deploy commit terbaru yang mendukung RESET_PACKAGE_V2, bukan hanya patch auxiliary sebelumnya.
2. Bekukan whitelist siswa/sumber/periode berdasarkan pembacaan terbaru; backup database/PDF, lalu jeda pengisian/persetujuan/penerbitan.
3. Maintenance `/sistem/ras-v2`: Superadmin aktif, token ERAPOR_RAS_V2_TOKEN >=32 karakter, API=false, CSRF, alasan wajib, preview 15 menit, fingerprint dan konfirmasi BUAT VERSI RAS.
4. Preview harus menunjukkan operasi seluruh paket, nama, kelas dan **periode Ganjil 2026/2027** untuk scope yang disetujui. Pastikan RTS tidak termasuk. Apply sekali per siswa, jurnal intent/hasil. Jika respons tidak pasti, jangan retry—baca lineage dulu.
5. Setelah apply, kembalikan API=true dan hapus token sebelum postflight. Menu eRapor tertutup sementara selama API=false, bukan karena datanya terhapus.
6. Verifikasi RAS 0/86/narasi kosong, Agama 0/38, PPI 0/30 bila ABK, semua tabel auxiliary baru kosong. Ummi/BING opsional dapat menunjukkan 0/0. Pastikan arsip sumber identik, hanya satu sesi aktif, serta RTS berikut nilai/metadata/log/artifact tetap sama.

## Bukti pengujian
Uji MySQL disposable menciptakan RTS nyata untuk siswa/tahun/semester yang sama dengan RAS, dengan ID dokumen Agama semester yang benar-benar sama serta nilai/catatan dan PPI berisi. Hash seluruh sesi non-target dan tabel nilainya dibandingkan sebelum/sesudah: tidak berubah. Cakupan lain: RAS 85 nilai 0–4 dan narasi Unicode, RAS kosong, ABK/Regular, storage baru benar-benar kosong, source tetap identik, permission pascatenggat, RTS ditolak sebagai target, aktor salah, replay/pengulangan, rollback terlambat dan konsistensi slot aktif. Suite auxiliary-only tetap dijalankan terpisah untuk membuktikan mode lama tidak diam-diam diperluas.
