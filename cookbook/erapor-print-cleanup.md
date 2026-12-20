# Perbaikan cetak lokasi TTD dan karakter narasi (renderer v13)

- Lokasi pada seluruh blok pengesahan RTS, RAS, PAI, Ummi, BING dan PPI dicetak sebagai kota saja. `Kota`/`Kabupaten` dan kode pos dibuang; nama kota yang valid dipertahankan. Nilai lama yang berupa alamat jalan/kompleks memakai fallback kota sekolah Zivana: Makassar.
- Perbaikan hanya pada renderer bersama, termasuk kedua semester. Alamat Data Sekolah, tempat lahir murid, tanggal, identitas penandatangan dan snapshot persetujuan tidak diubah.
- Teks cetak mengabaikan BOM, zero-width space, kontrol ASCII tak tercetak, dan menormalkan tab/nonbreaking spaces. Paragraf/newline, escaping HTML, harakat Arab dan joiner yang diperlukan tetap dipertahankan. Isian database dan paket sumber arsip tidak ditulis ulang.
- Pemeriksaan production sesi #51 menemukan alamat kompleks pada lokasi TTD. Saat diunduh untuk audit, narasi tersimpan berupa ASCII biasa tanpa tab/karakter asing di awal/akhir; glyph bermasalah belum dapat direproduksi pada PDF yang diunduh. Pembersihan render ditambahkan sebagai pencegahan untuk teks hasil copy-paste, bukan klaim bahwa karakter tersebut pasti penyebab laporan pengguna.
- Versi renderer naik dari v12 ke v13 agar desain baru dibedakan. PDF resmi yang sudah tersimpan/terbit **tidak ditimpa**. Jika ingin memperbaiki desain artefak terbit lama, gunakan proses Revisi PDF terpisah dengan pemeriksaan dan konfirmasi, bukan regenerasi massal.
- Uji: 38 pemeriksaan lokasi/teks dan semua tipe TTD/semester; seluruh regresi; PDF nyata memakai narasi audit #51 di lokal, diperiksa secara visual dan ekstraksi teks. Data pribadi/PDF uji tidak ikut Git.

Deployment: unggah kode terbaru, muat ulang preview/unduh ulang file. Tidak perlu migrasi, reset, atau perubahan ENV. Jika glyph masih muncul, minta screenshot beserta aplikasi pembaca PDF karena file audit saat ini tidak mereproduksinya.
