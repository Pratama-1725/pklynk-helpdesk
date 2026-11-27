<?php
declare(strict_types=1);

// =====================================================================
// Konfigurasi aplikasi PKLynk Helpdesk
// =====================================================================
const APP_NAME   = 'PKLynk Helpdesk';
const APP_SCHOOL = 'SMKN 1 Kandanghaur';

// Folder aplikasi di htdocs/www. Kosongkan ('') jika dipasang di root domain.
const BASE_URL   = '/pklynk-helpdesk';

// true = tampilkan error + kotak akun demo di halaman login. Ubah ke false saat dipakai sungguhan.
const APP_DEBUG  = true;

// Database
const DB_HOST = '127.0.0.1';
const DB_NAME = 'pklynk_helpdesk';
const DB_USER = 'root';
const DB_PASS = '';

// Sesi & keamanan login
const SESSION_NAME       = 'pklynk_sid';
const SESSION_IDLE_SECS  = 1800;   // 30 menit tanpa aktivitas = otomatis keluar
const LOGIN_MAX_FAILS    = 5;      // batas gagal login
const LOGIN_LOCK_MINUTES = 15;     // lama penguncian percobaan login

date_default_timezone_set('Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
