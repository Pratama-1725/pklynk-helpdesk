# Deploy PKLynk Helpdesk ke InfinityFree (gratis)

Isi paket:
- `htdocs/` : semua file aplikasi, upload isinya ke folder `htdocs` di hosting.
- `pklynk_helpdesk.sql` : database, di-import lewat phpMyAdmin (JANGAN di-upload ke htdocs).

## 1. Buat akun hosting
1. Daftar di https://www.infinityfree.com lalu klik **Create Account**.
2. Pilih **subdomain gratis**, misal `pklynk` + `.infinityfreeapp.com`.
3. Catat **password hosting** (dipakai juga untuk MySQL).

## 2. Buat database
1. Control Panel (tombol **Control Panel** / vPanel) > **MySQL Databases**.
2. Isi nama `pklynk` > Create. Nama lengkapnya jadi `if0_XXXXXXXX_pklynk`.
3. Buka halaman akun di client area > **MySQL Details**, catat:
   Hostname (`sqlXXX.infinityfree.com`), Username (`if0_XXXXXXXX`), Password.

## 3. Import database
1. MySQL Databases > klik **Admin** (phpMyAdmin) di database tadi.
2. Pastikan database `if0_XXXXXXXX_pklynk` terpilih di sidebar kiri.
3. Tab **Import** > pilih `pklynk_helpdesk.sql` > **Go / Import**.
4. Harus muncul 17 tabel.

## 4. Isi config
Edit `htdocs/config/config.php` (bisa sebelum upload, atau lewat File Manager setelah upload):

```php
const DB_HOST = 'sqlXXX.infinityfree.com';
const DB_NAME = 'if0_XXXXXXXX_pklynk';
const DB_USER = 'if0_XXXXXXXX';
const DB_PASS = 'password-hosting-lu';
```

`BASE_URL` sudah `''` (aplikasi di root domain), jangan diubah.

## 5. Upload file
- **File Manager** (client area > Online File Manager): masuk folder `htdocs`, hapus file bawaan
  (`index2.html` dsb), upload ISI folder `htdocs/` dari paket ini (bukan foldernya).
  Paling gampang: upload zip lalu klik kanan > Extract.
- Atau **FileZilla** pakai data FTP di client area > FTP Details.
- Pastikan file `.htaccess` ikut ter-upload (di folder config, database, includes, uploads).

Struktur akhir di hosting:
```
htdocs/
├── index.php
├── admin/ assets/ auth/ config/ crm/ dashboard/ includes/ ...
└── uploads/
```

## 6. Cek
1. Tunggu subdomain aktif (biasanya beberapa menit, maksimal 72 jam).
2. Buka `https://pklynk.infinityfreeapp.com/cek_sistem.php`, semua harus hijau.
3. Buka `https://pklynk.infinityfreeapp.com/`, login pakai akun demo
   (password semua akun: `Pklynk@2026`).

## 7. SSL (https)
Client area > **SSL Certificates** > pilih domain > tunggu verifikasi > Install.
Subdomain infinityfreeapp.com biasanya sudah otomatis bisa https.

## Setelah demo selesai
Ubah `APP_DEBUG = false` di `config/config.php` supaya pesan error dan kotak akun demo tidak tampil
ke publik, dan `cek_sistem.php` otomatis mati.

## Kalau error
| Gejala | Penyebab |
|---|---|
| "Koneksi database gagal: Access denied" | DB_USER / DB_PASS salah |
| "Unknown database" | DB_NAME salah (harus lengkap dengan prefix `if0_...`) |
| "getaddrinfo failed" / host tidak ketemu | DB_HOST masih `127.0.0.1` / `localhost` |
| Import SQL error "#1044 Access denied ... database" | Belum memilih database di sidebar sebelum Import |
| CSS / link berantakan | Aplikasi ditaruh di subfolder, set `BASE_URL = '/nama-folder'` |
| 403 Forbidden di halaman utama | Yang di-upload foldernya, bukan isinya |
