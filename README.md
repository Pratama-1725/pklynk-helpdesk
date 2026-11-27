# PKLynk Helpdesk

Sistem informasi **CRM Helpdesk** berbasis web untuk mengelola keluhan, pertanyaan, dan kendala PKL
di SMKN 1 Kandanghaur. Menghubungkan siswa, guru pembimbing, pihak sekolah (hubin), dan DUDI.

Teknologi: HTML5, CSS3, JavaScript ringan, PHP 8 (PDO), MySQL/MariaDB. Grafik memakai Chart.js (CDN).

## Kebutuhan

- PHP 8.0 atau lebih baru dengan ekstensi `pdo_mysql`, `mbstring`, `fileinfo`
- MySQL 5.7+ / MariaDB 10.4+
- XAMPP atau Laragon (Apache dengan `AllowOverride All` agar `.htaccess` berlaku)
- Koneksi internet untuk font Inter dan Chart.js (aplikasi tetap berjalan tanpa keduanya, tampilan font dan grafik saja yang berubah)

## Instalasi (XAMPP / Laragon)

1. Salin folder `pklynk-helpdesk` ke `C:\xampp\htdocs\` (XAMPP) atau `C:\laragon\www\` (Laragon).
2. Jalankan Apache dan MySQL.
3. Buka phpMyAdmin, pilih **Import**, lalu impor `database/pklynk_helpdesk.sql`.
   File ini membuat database `pklynk_helpdesk` beserta data demo.
4. Periksa `config/config.php`:
   - `BASE_URL` = nama folder aplikasi (default `/pklynk-helpdesk`)
   - `DB_USER` / `DB_PASS` sesuai MySQL Anda (default XAMPP: `root` tanpa password)
5. Buka `http://localhost/pklynk-helpdesk/cek_sistem.php` dan pastikan semua baris berstatus OK.
6. Buka `http://localhost/pklynk-helpdesk/` lalu masuk.

### Akun demo

Password semua akun: `Pklynk@2026`

| Role | Username |
|---|---|
| Admin / Hubin | `admin` |
| Guru pembimbing | `guru.siti`, `guru.budi` |
| Siswa | `siswa.andi`, `siswa.nadia`, `siswa.rizky` |
| Pembimbing industri | `mentor.hendra`, `mentor.ratna` |

Seluruh data demo adalah data contoh. Ganti password dan hapus akun demo sebelum dipakai sungguhan.

## Fitur per role

| Fitur | Admin | Guru | Siswa | Mentor DUDI |
|---|:-:|:-:|:-:|:-:|
| Dashboard + grafik (sesuai cakupan data) | ✓ | ✓ | ✓ | ✓ |
| Buat tiket, balas, lampiran | ✓ | ✓ | ✓ | ✓ |
| Ubah status & prioritas tiket | ✓ | ✓ | – | – |
| Tutup / buka kembali tiket sendiri | ✓ | ✓ | ✓ | ✓ |
| Catatan internal (tidak terlihat siswa & DUDI) | ✓ | ✓ | – | – |
| Atur penanggung jawab tiket | ✓ | – | – | – |
| CRM: kontak & riwayat interaksi | semua | miliknya + siswa bimbingan | – | – |
| Laporan & ekspor CSV | semua | cakupannya | – | – |
| Kelola pengguna, penempatan, DUDI, kategori, SLA | ✓ | – | – | – |

Cakupan data tiket: siswa melihat tiketnya sendiri; guru melihat tiket yang ditugaskan kepadanya dan tiket siswa
bimbingannya; mentor melihat tiket DUDI-nya; admin melihat semua.

## Struktur folder

```
pklynk-helpdesk/
├── index.php · cek_sistem.php
├── config/        config.php, database.php
├── includes/      init, auth, csrf, helpers, tickets, upload, crm, admin, reports,
│                  header, sidebar, footer
├── auth/          login, logout, profile
├── dashboard/     index (statistik + grafik)
├── tickets/       index, create, view, reply, update_status, download
├── crm/           contacts, contact_form, contact_view, contact_delete, interaction_save
├── admin/         users, user_form, students, student_form, companies, categories
├── reports/       index, export_csv
├── notifications/ index
├── assets/        css (style, responsive), js (app, charts), img (logo)
├── uploads/       lampiran tiket (tertutup dari akses langsung)
└── database/      pklynk_helpdesk.sql
```

## Keamanan yang diterapkan

- Prepared statement PDO di semua query; seluruh output di-escape (`e()`).
- Token CSRF di semua form yang mengubah data, termasuk logout.
- Password di-hash dengan `password_hash`; login dibatasi 5 kali gagal per 15 menit; sesi berakhir setelah 30 menit tanpa aktivitas; ID sesi diganti saat login.
- Hak akses dicek di sisi server pada setiap halaman dan setiap unduhan lampiran, bukan hanya dengan menyembunyikan menu.
- Lampiran diperiksa tipe dan isinya, disimpan dengan nama acak di folder yang tidak dapat diakses langsung, dan hanya disajikan lewat `tickets/download.php`.
- Ekspor CSV menetralkan sel berawalan `= + - @` (pencegahan CSV injection).
- Akun tidak dihapus, hanya dinonaktifkan, agar riwayat tiket tetap utuh.

## Pengaturan `php.ini` yang disarankan

```
upload_max_filesize = 8M
post_max_size       = 20M      ; tiga lampiran 5 MB = 15 MB
```

Restart Apache setelah mengubahnya.

## Pemecahan masalah

| Gejala | Penyebab & solusi |
|---|---|
| Halaman putih / error koneksi | Periksa `DB_*` di `config/config.php`, pastikan MySQL berjalan dan SQL sudah diimpor. |
| CSS atau logo tidak tampil, link 404 | `BASE_URL` tidak sama dengan nama folder aplikasi. |
| "Sesi formulir tidak valid" saat unggah lampiran | `post_max_size` terlalu kecil. Naikkan seperti di atas. |
| Grafik kosong dengan pesan koneksi | Chart.js dimuat dari CDN; periksa koneksi internet. |
| CSV tampil dalam satu kolom di Excel | Gunakan Data → From Text/CSV dan pilih pemisah titik koma. |
| Terkunci karena gagal login | Tunggu 15 menit, atau hapus baris `login_failed` di tabel `activity_logs`. |

## Sebelum dipublikasikan ke internet

1. Ubah `APP_DEBUG` menjadi `false` (mematikan tampilan error dan kotak akun demo).
2. Hapus `cek_sistem.php`.
3. Ganti password semua akun demo atau hapus akunnya; gunakan password database selain kosong.
4. Pasang HTTPS, lalu buat pengguna database khusus dengan hak terbatas pada `pklynk_helpdesk`.
5. Jadwalkan pencadangan database dan folder `uploads/`.
