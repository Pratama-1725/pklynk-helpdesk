<?php
declare(strict_types=1);

/**
 * Koneksi PDO (singleton). Selalu pakai prepared statement.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'"); // samakan dengan Asia/Jakarta
    } catch (PDOException $e) {
        error_log('[PKLynk] Koneksi DB gagal: ' . $e->getMessage());
        http_response_code(500);
        exit(APP_DEBUG
            ? 'Koneksi database gagal: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
            : 'Layanan sedang tidak tersedia. Silakan coba beberapa saat lagi.');
    }
    return $pdo;
}
