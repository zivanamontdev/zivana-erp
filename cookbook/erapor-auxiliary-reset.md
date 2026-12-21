# Reset Agama, Ummi, BING, PPI setelah reset RAS V2

Operasi **RESET_AUXILIARY_V2** pada `/sistem/ras-v2` hanya untuk melanjutkan draft versi yang sebelumnya dibuat dengan **RESET_RAS_V2**. Bukan reset RAS, reset data global, perubahan Regular/ABK, atau penghapusan arsip. Tidak memerlukan migrasi/seed SQL baru.

Jika RAS/narasi juga diminta kosong, **jangan jalankan operasi ini lebih dulu**. Gunakan satu operasi `RESET_PACKAGE_V2` sesuai `cookbook/erapor-package-reset.md`; RTS tetap tidak disentuh.

## Scope dan batas aman
- RAS V2, kelas Ranting, Akhir/Ganjil, masih BELUM_DIISI atau TELAH_DIISI; profil harus cocok dengan snapshot kondisi dan penugasan PIC/kelas tetap valid.
- Harus ada lineage masuk RESET_RAS_V2; tidak berlaku pada sesi awal, versi rekonsiliasi lain, atau pengulangan reset pendukung otomatis.
- Pada versi baru: seluruh tabel nilai/catatan Agama, Ummi (termasuk flag PRA TK dan seluruh tes), BING, serta PPI kosong. Tidak hanya mengubah angka progress.
- Seluruh nilai RAS 0–4, termasuk matematika dan nilai 0, serta narasi disalin identik beserta akun/waktu asal. RAS yang sejak awal kosong tetap kosong; tidak diisi otomatis.
- Paket dokumen dan kondisi tidak berubah. Murid Regular tidak ditambahkan PPI. PPI pada murid ABK tetap terikat tetapi isian baru kosong.
- Source, nilai, pencatat/waktu, audit lama tetap di arsip. Tidak menyalin persetujuan, pengajuan PPI, tanda tangan atau PDF.
- Tolak sesi yang sudah masuk persetujuan/terbit/revisi aktif, memiliki tahap/snapshot/artifact persetujuan utama/PPI, atau metadata pengajuan/pengesahan PPI—even bila flag status draft tidak konsisten.
- Versi baru draft; hak mengisi RAS yang sudah terbuka tetap tersedia dan dokumen pendukung dibuka untuk pengisian ulang, termasuk setelah tenggat. Grant berhenti ketika sesi masuk tahap terkunci; arsip tidak dapat ditulis.

Mode enum ledger tetap UPGRADE_RAS (jalur salin RAS identik), sedangkan `rencana_json.operation=RESET_AUXILIARY_V2` dan `document_reset` merekam scope sebenarnya. Jangan membaca mode enum saja sebagai tujuan bisnis. Log sesi baru: `VERSI_RESET_PENDUKUNG_DIBUAT`.

## Penerapan production
1. Konfirmasi siswa, periode, sumber aktif, scope empat dokumen dan RAS yang harus dipertahankan. Simpan snapshot privat terbaru. Jangan mengikutsertakan Falisha atau siswa lain.
2. Deploy kode lengkap terbaru, backup database/artifact, dan jeda pengisian/persetujuan/publikasi.
3. Gunakan token maintenance RAS baru >=32 karakter, Superadmin aktif, CSRF; set ERAPOR_API_ENABLED=false hanya selama maintenance. Menu eRapor sementara hilang/tertutup selama false—bukan data terhapus.
4. Pilih RESET_AUXILIARY_V2, ID sumber aktif yang disetujui, dan alasan. Periksa preview nama/kelas/periode/operasi; abort bila identitas/status berubah atau ada bukti persetujuan/pengajuan.
5. Apply satu kali dengan konfirmasi BUAT VERSI RAS, fingerprint dan batas preview 15 menit. Jurnal intent dan hasil privat. Jika respons tidak pasti, jangan retry apply; baca lineage dahulu.
6. Kembalikan API=true dan hapus token maintenance sebelum postflight. Guru menggunakan link sesi aktif baru, bukan tab lama; jangan memuat ulang jika masih ada perubahan lokal yang belum tersimpan tanpa koordinasi.
7. Bandingkan RAS/narasi dan pencatat/waktu persis dengan snapshot; semua tabel auxiliary baru harus kosong; PAI/PPI progress wajib 0; Ummi/BING opsional dapat tampil 0/0 (bukan kehilangan rubrik). Pastikan arsip utuh/terkunci, kondisi dan paket tepat, satu slot aktif, persetujuan baru kosong, dan form auxiliary kembali dapat diisi.

## Pengujian
Suite MySQL disposable meliputi dua kondisi ABK/Regular: source setelah reset RAS, RAS penuh dengan nilai 0 dan narasi Unicode, RAS kosong, PPI penuh, nilai/catatan BING dan semua empat storage Ummi, reset tabel fisik, akun/waktu RAS identik, source immutable, tidak menambah PPI Regular, re-entry serta save PAI/PPI sesudah tenggat, grant berhenti saat terkunci, stale fingerprint, aktor salah, source bukan hasil reset RAS, status submitted/published, artefak PPI, replay/pengulangan, rollback terlambat, serta satu sesi aktif.

Test baru, policy/UI dan regresi versi/revisi/rekonsiliasi dijalankan lokal. Suite PPI legacy tersendiri membutuhkan fixture RTS ABK; tidak boleh membuat/mengubah fixture pada database utama untuk memenuhi precondition itu.
