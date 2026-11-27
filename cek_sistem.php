<?php
declare(strict_types=1);
/**
 * Pemeriksaan lingkungan (hanya aktif saat APP_DEBUG = true).
 * Buka: http://localhost/pklynk-helpdesk/cek_sistem.php
 */
require_once __DIR__ . '/config/config.php';
if (!APP_DEBUG) {
    http_response_code(404);
    exit('Tidak ditemukan.');
}

$toBytes = static function (string $v): int {
    $v = trim($v);
    $n = (int)$v;
    return match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
};

$checks = [];
$add = static function (string $name, bool $ok, string $detail, bool $warn = false) use (&$checks): void {
    $checks[] = [$name, $ok ? 'ok' : ($warn ? 'warn' : 'fail'), $detail];
};

$add('Versi PHP ≥ 8.0', PHP_VERSION_ID >= 80000, 'Terpasang ' . PHP_VERSION);
foreach (['pdo_mysql', 'mbstring', 'fileinfo', 'session'] as $ext) {
    $add('Ekstensi ' . $ext, extension_loaded($ext), extension_loaded($ext) ? 'Aktif' : 'Belum aktif — aktifkan di php.ini');
}

$dbOk = false;
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $dbOk = true;
    $add('Koneksi database', true, 'Terhubung ke ' . DB_NAME);
    $n = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
    $add('Jumlah tabel (harus 17)', $n === 17, $n . ' tabel ditemukan');
    $u = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $add('Data pengguna', $u > 0, $u . ' akun');
} catch (Throwable $e) {
    $add('Koneksi database', false, 'Gagal: ' . $e->getMessage());
}

$up = __DIR__ . '/uploads';
$add('Folder uploads dapat ditulis', is_dir($up) && is_writable($up), $up);
$add('uploads/.htaccess ada', is_file($up . '/.htaccess'), 'Melindungi lampiran dari akses langsung');
$add('BASE_URL sesuai folder', str_ends_with(str_replace('\\', '/', __DIR__), BASE_URL) || BASE_URL === '', 'BASE_URL = "' . BASE_URL . '"', true);

$post = $toBytes((string)ini_get('post_max_size'));
$upl  = $toBytes((string)ini_get('upload_max_filesize'));
$need = 3 * 5 * 1048576;
$add('upload_max_filesize ≥ 5 MB', $upl >= 5 * 1048576, ini_get('upload_max_filesize'));
$add('post_max_size ≥ 16 MB (3 file × 5 MB)', $post >= $need, ini_get('post_max_size') . ($post >= $need ? '' : ' — naikkan agar unggah 3 lampiran tidak gagal'), true);
$add('Mode debug dimatikan', false, 'APP_DEBUG = true. Ubah ke false di config/config.php sebelum dipakai sungguhan.', true);
$add('Koneksi HTTPS', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'Wajib HTTPS saat dipublikasikan ke internet', true);
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cek Sistem · <?= htmlspecialchars(APP_NAME) ?></title>
<style>
body{font-family:system-ui,Segoe UI,Roboto,sans-serif;background:#f4f7fb;color:#1e293b;margin:0;padding:32px 16px}
.box{max-width:760px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;box-shadow:0 1px 3px rgba(15,23,42,.08)}
h1{margin:0 0 4px;font-size:22px} p{color:#64748b;margin:0 0 18px}
table{width:100%;border-collapse:collapse;font-size:14px} td{padding:10px 8px;border-bottom:1px solid #f1f5f9;vertical-align:top}
.tag{display:inline-block;min-width:64px;text-align:center;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:700}
.ok{background:#dcfce7;color:#166534}.warn{background:#fef3c7;color:#92400e}.fail{background:#fee2e2;color:#991b1b}
small{color:#64748b}
</style></head><body><div class="box">
<h1>Cek Sistem PKLynk Helpdesk</h1>
<p>Halaman ini hanya muncul saat APP_DEBUG = true. Hapus file ini saat aplikasi dipublikasikan.</p>
<table>
<?php foreach ($checks as [$name, $status, $detail]): ?>
<tr><td><span class="tag <?= $status ?>"><?= ['ok' => 'OK', 'warn' => 'CEK', 'fail' => 'GAGAL'][$status] ?></span></td>
<td><strong><?= htmlspecialchars($name) ?></strong><br><small><?= htmlspecialchars($detail) ?></small></td></tr>
<?php endforeach; ?>
</table></div></body></html>
