# Panduan Pengujian Manual PKLynk Helpdesk

Centang setiap skenario setelah hasilnya sesuai. Password semua akun demo: `Pklynk@2026`.
Gunakan jendela privat/browser berbeda untuk masuk sebagai dua pengguna sekaligus.

## A. Autentikasi

- [ ] Login dengan password salah → muncul pesan umum "Username/email atau password salah".
- [ ] Gagal 5 kali berturut-turut → muncul pesan terkunci 15 menit.
- [ ] Login benar → masuk ke Dashboard; menu sidebar sesuai role.
- [ ] Menu **Keluar** → kembali ke login; tombol Back tidak membuka halaman terlindungi.
- [ ] Buka `dashboard/index.php` tanpa login → diarahkan ke login.
- [ ] Profil Saya: ubah nama, ubah password (salah password lama ditolak).

## B. Tiket (siswa → guru → admin)

1. [ ] `siswa.andi`: Buat Tiket dengan kategori "Absensi / Jurnal" → prioritas terisi otomatis, nomor `TKT-YYYYMMDD-000N`.
2. [ ] Lampirkan 1 PDF dan 1 JPG → tampil di detail tiket dan bisa diunduh.
3. [ ] Unggah file `.exe` atau file > 5 MB → ditolak dengan pesan jelas, tiket tidak dibuat.
4. [ ] `guru.siti`: tiket tersebut muncul (otomatis ditugaskan) dan ada notifikasi di bel.
5. [ ] Guru membalas → status Open berubah menjadi In Progress; "Respons pertama" terisi.
6. [ ] Guru menulis **catatan internal** → `siswa.andi` tidak melihatnya.
7. [ ] Guru mengubah status ke Resolved → `siswa.andi` melihat tombol Tutup Tiket / Buka Kembali.
8. [ ] Siswa membalas pada tiket Resolved → tiket terbuka kembali (Open).
9. [ ] Ubah prioritas oleh guru → batas SLA dihitung ulang.
10. [ ] `admin`: ubah penanggung jawab tiket ke guru lain → guru tersebut menerima notifikasi.

## C. Pembatasan akses data

- [ ] `siswa.nadia` tidak dapat membuka tiket milik Andi (URL langsung → "Tiket tidak ditemukan").
- [ ] `guru.budi` tidak melihat tiket siswa bimbingan `guru.siti`.
- [ ] `mentor.hendra` hanya melihat tiket DUDI PT Juahn Indonesia.
- [ ] Siswa membuka `crm/contacts.php` dan `reports/index.php` → "Akses ditolak".
- [ ] Salin URL unduhan lampiran milik tiket lain → "File tidak ditemukan".
- [ ] Akses `uploads/namafile.pdf` langsung lewat URL → ditolak (403).

## D. CRM (guru dan admin)

- [ ] `guru.siti`: tambah kontak baru, catat interaksi WhatsApp tertaut ke tiket.
- [ ] Tombol WhatsApp pada profil kontak membuka `wa.me/62…` dengan nomor benar.
- [ ] Guru tidak bisa mengubah/menghapus kontak yang dibuat admin; admin bisa.
- [ ] Hapus interaksi → hilang dari riwayat dan dashboard.

## E. Dashboard dan grafik

- [ ] Empat kartu status cocok dengan jumlah di Daftar Tiket (klik kartu → filter terbuka).
- [ ] Empat grafik tampil; matikan internet → muncul pesan, sisa halaman tetap normal.
- [ ] Angka siswa (hanya tiketnya) berbeda dari admin (semua tiket).

## F. Administrasi (admin)

- [ ] Tambah pengguna siswa baru (NIS unik) → bisa login dengan password awal.
- [ ] NIS / username / email ganda ditolak.
- [ ] Nonaktifkan akun → pengguna yang sedang login langsung terlempar; tidak bisa login lagi.
- [ ] Admin tidak bisa menonaktifkan akunnya sendiri.
- [ ] Siswa & Penempatan: atur DUDI, guru, mentor; mentor dari DUDI berbeda ditolak.
- [ ] Siswa baru yang sudah ditempatkan membuat tiket → otomatis ditugaskan ke guru pembimbingnya.
- [ ] Kategori: tambah/ubah/nonaktifkan; kategori nonaktif hilang dari form Buat Tiket.
- [ ] SLA: ubah jam, nilai tidak valid (0, 9999, selesai < respons) ditolak.
- [ ] DUDI: tambah, ubah, nonaktifkan; nama ganda ditolak.

## G. Laporan

- [ ] Ubah rentang tanggal → angka ringkasan dan tabel berubah.
- [ ] Rentang terbalik (dari > sampai) otomatis ditukar.
- [ ] Ekspor CSV → file terbuka di Excel dengan huruf benar dan kolom terpisah.
- [ ] Isi CSV mengikuti filter yang sama dengan halaman laporan.
- [ ] Guru hanya mendapat data cakupannya di laporan dan CSV.
- [ ] Cetak / PDF → sidebar dan tombol tidak ikut tercetak.

## H. Tampilan

- [ ] Lebar ponsel (~375px): sidebar berupa panel geser, tabel dapat digulir, form satu kolom.
- [ ] Tidak ada teks "Warning" atau "Notice" PHP di halaman mana pun.
