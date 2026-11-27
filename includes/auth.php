<?php
declare(strict_types=1);

// Hash pembanding agar waktu proses login tetap sama saat user tidak ditemukan (anti user-enumeration).
const DUMMY_HASH = '$2y$10$abcdefghijklmnopqrstuvabcdefghijklmnopqrstuvwxyz01234';

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function send_security_headers(): void
{
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

/** Mulai sesi dengan cookie aman + batas waktu tidak aktif. */
function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    send_security_headers();

    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    if (isset($_SESSION['uid'], $_SESSION['last_active'])
        && time() - (int)$_SESSION['last_active'] > SESSION_IDLE_SECS) {
        $_SESSION = [];
        session_destroy();
        session_start();
        flash_set('info', 'Sesi berakhir karena tidak ada aktivitas. Silakan masuk kembali.');
    }
    if (isset($_SESSION['uid'])) {
        $_SESSION['last_active'] = time();
    }
}

function log_activity(?int $userId, string $action, ?string $detail = null): void
{
    try {
        $st = db()->prepare('INSERT INTO activity_logs (user_id, action, detail, ip_address) VALUES (?,?,?,?)');
        $st->execute([$userId, $action, $detail !== null ? mb_substr($detail, 0, 255) : null, client_ip()]);
    } catch (Throwable $e) {
        error_log('[PKLynk] log_activity gagal: ' . $e->getMessage());
    }
}

/** Data user yang sedang login (dibaca ulang dari DB agar akun nonaktif langsung terblokir). */
function current_user(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    if (empty($_SESSION['uid'])) {
        return $cache = null;
    }
    $st = db()->prepare(
        'SELECT u.id, u.name, u.username, u.email, u.phone, u.is_active, r.name AS role, r.label AS role_label
           FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?'
    );
    $st->execute([(int)$_SESSION['uid']]);
    $row = $st->fetch();
    if (!$row || !(int)$row['is_active']) {
        logout_session();
        return $cache = null;
    }
    return $cache = $row;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('auth/login.php');
    }
    return $u;
}

/** Batasi halaman untuk role tertentu, mis. require_role('admin', 'teacher'). */
function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        $pageTitle = 'Akses Ditolak';
        include __DIR__ . '/header.php';
        echo '<div class="card"><div class="empty-state">' . icon('lock', 40)
           . '<h2>Akses ditolak</h2><p>Anda tidak memiliki izin untuk membuka halaman ini.</p>'
           . '<a class="btn btn-primary" href="' . e(url('dashboard/index.php')) . '">Kembali ke Dashboard</a></div></div>';
        include __DIR__ . '/footer.php';
        exit;
    }
    return $u;
}

function login_attempts_left(string $ident, string $ip): int
{
    $st = db()->prepare(
        "SELECT COUNT(*) FROM activity_logs
          WHERE action = 'login_failed'
            AND created_at > (NOW() - INTERVAL " . (int)LOGIN_LOCK_MINUTES . " MINUTE)
            AND (ip_address = ? OR detail = ?)"
    );
    $st->execute([$ip, 'user:' . $ident]);
    return max(0, LOGIN_MAX_FAILS - (int)$st->fetchColumn());
}

/** @return array{0: bool, 1: string} [berhasil, pesan error] */
function attempt_login(string $ident, string $password): array
{
    $ident = mb_substr(mb_strtolower(trim($ident)), 0, 120);
    $ip    = client_ip();

    if ($ident === '' || $password === '') {
        return [false, 'Username/email dan password wajib diisi.'];
    }
    if (login_attempts_left($ident, $ip) <= 0) {
        return [false, 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . LOGIN_LOCK_MINUTES . ' menit.'];
    }

    $st = db()->prepare('SELECT id, password_hash, is_active FROM users WHERE username = ? OR email = ? LIMIT 1');
    $st->execute([$ident, $ident]);
    $u = $st->fetch();

    $ok = password_verify($password, $u['password_hash'] ?? DUMMY_HASH);

    if (!$u || !$ok || !(int)$u['is_active']) {
        log_activity(null, 'login_failed', 'user:' . $ident);
        $left = login_attempts_left($ident, $ip);
        $msg  = 'Username/email atau password salah.';
        if ($left <= 2) {
            $msg .= ' Sisa percobaan: ' . $left . '.';
        }
        return [false, $msg];
    }

    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }

    session_regenerate_id(true);               // cegah session fixation
    unset($_SESSION['csrf']);
    $_SESSION['uid']         = (int)$u['id'];
    $_SESSION['last_active'] = time();

    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$u['id']]);
    log_activity((int)$u['id'], 'login');
    return [true, ''];
}

function logout_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
