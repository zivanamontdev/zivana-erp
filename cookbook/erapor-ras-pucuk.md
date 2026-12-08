# RAS Pucuk

## Cakupan
- Jenis dokumen tetap RAS; rubrik `RAS_PUCUK_V1`, khusus `kelas.level_kelas = Pucuk` saat sesi baru dibuat.
- Sumber: RAPOR AKHIR SEMESTER PUCUK - CHECKLIST.docx dan RAPOR AKHIR PUCUK - NARASI.docx. Dokumen sumber berisi data pribadi, tidak dikomit.
- 43 indikator: Agama/Moral 3, Motorik Kasar 7, Motorik Halus 5, Kognitif 7, Bahasa 5, Sosial Emosional 11, Seni 5. Ditambah narasi wajib = 44 isian per semester.
- Empat tingkat BD/MB/BSH/BSB dan nilai 0 (-, belum dikenalkan), bukan NULL (belum diisi).
- Ganjil dan Genap memakai dokumen tahunan yang sama; Genap menampilkan nilai/narasi Ganjil sebagai referensi, bukan isian yang bisa diedit.
- RTS, Agama, Ummi, BING dan PPI tidak diubah; belum ada dokumen format Pucuk untuk bidang tersebut.
- Susunan tanda tangan tidak diubah pada pekerjaan ini (pembahasan ditunda).
- Template khusus: `/kurikulum/manajemen-template/erapor/ras-pucuk`, PDF pada `/pdf?semester=ganjil` atau `genap`. Template RAS standar tetap `/ras`.

## Instalasi
Bootstrap baru mengimpor kedua varian RAS. Basis data lama perlu impor seed resmi `database/seeds/rubrik_ras_pucuk_seed.json` lewat `EraporRasSeed::apply($db, EraporRasSeed::load($path))`. Operasi append-only/idempoten; tidak memerlukan tabel baru. Jangan menjalankan bootstrap --fresh di production.

**Belum diterapkan ke production.** Sebelum deployment, siapkan jalur impor administratif yang aman, backup, dan inventaris sesi Pucuk yang sudah ada. Sesi lama memakai paket terkunci: kode ini tidak mengonversi/menghapus nilai, persetujuan, atau PDF terbit. Rekonsiliasi sesi lama harus mendapat persetujuan tersendiri (termasuk draf Aidyn sesi 25 yang disebut pada audit sebelumnya). Jangan menganggap semua murid Pucuk otomatis berubah rubrik jika sudah punya sesi.

## Pengujian lokal
- `tests/erapor-ras-seed.php`: kedua varian, jumlah indikator, struktur, benturan kode, seed cacat.
- `tests/erapor-package-plan.php`: Pucuk Regular/ABK, Ranting tetap standar, RTS tidak berubah, seed Pucuk belum ada memblokir pembentukan paket.
- Integrasi Docker manual: sesi Pucuk 43 indikator + narasi, simpan 43/44 lalu lengkap 44/44, sesi Ranting 62 indikator, Ganjil/Genap berbagi dokumen dan referensi narasi Ganjil.
- PDF draf/template Pucuk dan RAS standar berhasil dirender; tampilan desktop dan mobile diperiksa.

Perubahan schema.sql hanya menyelaraskan instalasi baru dengan migrasi data opsional murid 20261022; tidak mengubah basis data production.
