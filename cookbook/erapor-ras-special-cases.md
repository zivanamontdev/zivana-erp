# Perbaikan kasus khusus RAS setelah upgrade awal

## Deployment dan migrasi
Patch ini **tidak menambah tabel/kolom/seed atau migrasi SQL**. Struktur versi sesi yang sudah terpasang (26 migrasi, 8 rubrik) dipakai kembali. Deploy kode lengkap terbaru; jangan jalankan bootstrap/reset data atau mengulang 81 upgrade yang sudah selesai.

UI maintenance tetap `/sistem/ras-v2`: Superadmin aktif, `ERAPOR_API_ENABLED=false`, token `ERAPOR_RAS_V2_TOKEN` baru minimal 32 karakter, CSRF, alasan wajib, preview 15 menit, fingerprint dan konfirmasi `BUAT VERSI RAS`. Backup database/PDF dan hentikan pengisian/persetujuan sebelum maintenance. Tidak ada perubahan dari GET dan tidak ada persetujuan otomatis. Tutup kembali dengan API=true dan hapus token.

## Operasi eksplisit baru
| Operasi | Sumber / kelas | Target | Batasan |
|---|---|---|---|
| `UPGRADE_RAS_PPI` | RAS V1, Ranting, PPI terpisah | RAS V2 | PPI harus BELUM_DIAJUKAN; metadata pengajuan kosong dan belum memiliki persetujuan/PDF. Snapshot pemisahan, isian beserta pencatat/waktu, flags pemisahan tetap. |
| `RECONCILE_PUCUK` | RAS V1 umum yang terikat ke kelas Pucuk | RAS Pucuk V1, 43 indikator + narasi | Hanya indikator dengan kalimat tujuan tepat sama yang dipetakan. Ada 5 kecocokan dari kedua seed resmi; indikator terkait tetapi lebih luas/sempit tidak disimpulkan sama. Narasi dibawa. PAI/PPI/Ummi/BING tidak direset. |
| `RESET_RAS_V2` | RAS V2, Ranting | Versi RAS V2 baru, 0/86 | Mengosongkan RAS dan narasi pada versi baru saja, bukan PAI/PPI/Ummi/BING. Dokumen wajib selain RAS harus sudah lengkap. Cakupan reset testing harus dikonfirmasi pemilik data terlebih dahulu. |
| `RECONCILE_REGULAR` | RAS V2 ABK, Ranting; profil sudah Regular; PPI kosong/terpisah/belum diajukan | RAS V2 Regular tanpa PPI | Semua nilai dan narasi dibawa, bukan reset. PPI dan bukti lama hanya pada arsip; pengganti perlu review baru. Lihat `cookbook/erapor-condition-reconciliation.md`. |
| `RESET_AUXILIARY_V2` | Draft Ranting/Ganjil hasil `RESET_RAS_V2`, belum masuk persetujuan | RAS identik, Agama/Ummi/BING/PPI kosong | Bukan Reset RAS; tidak menambahkan PPI ke Regular. Menolak bukti persetujuan/PDF/pengajuan. Lihat `cookbook/erapor-auxiliary-reset.md`. |

`RESET_PACKAGE_V2` adalah tambahan eksplisit untuk draft yang sama ketika pemilik data juga meminta RAS/narasi dikosongkan: seluruh paket RAS (RAS, Agama, Ummi, BING, PPI) kosong pada satu pengganti, **RTS tidak disentuh**. Bukan menjalankan dua reset berurutan. Lihat `cookbook/erapor-package-reset.md`.

Operasi lama `UPGRADE_RAS` dan `RESET_RAS` tidak diperluas diam-diam: tetap menolak Pucuk, PPI terpisah, dan sumber V2. Arah target, level kelas, rubrik sumber, semester Ganjil, kepemilikan/PIC, kondisi periode dan hash rubrik diperiksa ulang dalam transaksi.

Lineage database tetap memakai enum generik `UPGRADE_RAS`/`RESET_RAS`, sementara identitas operasi khusus beserta source/target dan pemetaan dicatat di `rencana_json.operation`. Ini sengaja tidak mengubah enum/schema lama. Hasil UI menampilkan operasi yang benar-benar diminta.

Nilai 0 tetap nilai yang sah. Isian yang tidak bisa dipetakan tidak dihapus dari sumber: sesi, semua grade dan narasi lama, log, persetujuan, tanda tangan dan PDF menjadi arsip. Tidak menyalin bukti persetujuan ke versi baru. PPI yang sudah diajukan atau diterbitkan tidak dipindahkan ke versi baru; memerlukan rekonsiliasi terpisah.

Untuk PPI yang belum diajukan, baris pengajuan (termasuk snapshot pemisahan dan waktu asal) disalin ke versi baru, log baru mencatat pemeliharaan tersebut; seluruh log asal tetap pada arsip. Fingerprint kini mencakup empat tabel workflow PPI agar perubahan status, snapshot atau bukti membatalkan preview. Submit pada arsip selalu dinonaktifkan.

## Hal yang bukan migrasi
- `Sisa PPI` bukan otomatis kesalahan sistem. Pastikan periode yang dilihat, PIC berwenang dan kelengkapan aktual. Jangan menyalin PPI dari periode lain tanpa keputusan sekolah.
- Siswa yang belum terdaftar memerlukan identitas, kelas/level, PIC, jenis kelamin dan kondisi Regular/ABK yang dikonfirmasi. Nama/panggilan saja tidak cukup untuk membuat atau menimpa identitas lama.
- Jangan menyamakan dua siswa berdasarkan kemiripan nama. Cocokkan ID, nama lengkap, nama panggilan, kelas, dan penugasan PIC; jangan menimpa identitas lama untuk murid baru.
- RAS Pucuk tidak otomatis menjadi pengganti RTS umum. Rubrik RTS Pucuk baru memerlukan spesifikasi tersendiri dari sekolah.
- Status spreadsheet merupakan laporan yang harus dicocokkan dengan live; jangan menjalankan ulang upgrade untuk sesi yang sudah V2 atau Pucuk yang sudah benar.

## Verifikasi
- 51 uji policy: target/level/semester/pemisahan eksplisit, nilai 0, kecocokan tujuan dan input tidak valid.
- 28 uji integrasi MySQL klon: PPI terpisah dengan isian nyata, snapshot dan pencatat/waktu; penolakan metadata pengajuan, persetujuan/PDF yang sudah ada; stale fingerprint; rollback; replay; Pucuk dengan 5 nilai 0 dan narasi; V2 reset eksplisit, rantai versi, satu sesi aktif, dan PAI tetap.
- 29 uji markup preview, termasuk target Pucuk 43 dan batas reset RAS saja; layout 390/1280 tanpa overflow.
- Regresi versi 76, revisi isian 29, PPI legacy 79 dengan fixture RTS ABK dalam database disposable terpisah; database lokal utama tidak diisi ulang atau direset.

Sesudah deployment, preview setiap kasus dengan data terkini. Produksi hanya diubah setelah scope reset/identitas yang belum jelas disetujui dan maintenance aktif. Verifikasi nilai/arsip melalui API setelah API dinyalakan kembali.
