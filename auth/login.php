<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

if (current_user()) {
    redirect('dashboard/index.php');
}

$error    = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $username = trim((string)($_POST['username'] ?? ''));
    [$ok, $error] = attempt_login($username, (string)($_POST['password'] ?? ''));
    if ($ok) {
        redirect('dashboard/index.php');
    }
}

$info = flash_get();
if (isset($_GET['out'])) {
    $info[] = ['type' => 'success', 'msg' => 'Anda telah keluar dari sistem.'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/logo-mark.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/responsive.css')) ?>">
</head>
<body class="auth-body">
<div class="auth">
    <aside class="auth-brand">
        <div class="auth-brand-inner">
            <div class="brand-row"><span class="logo-mark lg"><img src="<?= e(asset('img/logo-mark.png')) ?>" alt="" width="52" height="52"></span><span class="brand-name">PKLynk</span></div>
            <h1>Satu tempat untuk semua kendala PKL.</h1>
            <p>Hubungkan siswa, guru pembimbing, sekolah, dan dunia industri dalam satu helpdesk yang terstruktur dan terlacak.</p>
            <ul class="auth-points">
                <li><?= icon('check', 18) ?> Laporkan kendala dan pantau statusnya</li>
                <li><?= icon('check', 18) ?> Komunikasi terpusat, tidak tercecer di chat</li>
                <li><?= icon('check', 18) ?> Penanganan sesuai batas waktu (SLA)</li>
            </ul>
        </div>
        <div class="auth-brand-foot"><?= e(APP_SCHOOL) ?></div>
    </aside>

    <section class="auth-panel">
        <div class="auth-card">
            <img class="auth-logo" src="<?= e(asset('img/logo-main.png')) ?>" alt="Logo CRM Helpdesk PKLynk" width="700" height="556">
            <h2>Masuk ke akun Anda</h2>
            <p class="text-muted">Gunakan username atau email yang terdaftar.</p>

            <?php foreach ($info as $f):
                $type = in_array($f['type'], ['success', 'info'], true) ? $f['type'] : 'info'; ?>
                <div class="alert alert-<?= $type ?>" role="status"><?= icon($type === 'success' ? 'success' : 'alert', 18) ?><span><?= e($f['msg']) ?></span></div>
            <?php endforeach; ?>
            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div>
            <?php endif; ?>

            <form method="post" action="" autocomplete="on" novalidate>
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="username">Username atau Email</label>
                    <input class="input" type="text" id="username" name="username" value="<?= e($username) ?>"
                           autocomplete="username" autofocus required>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-group">
                        <input class="input" type="password" id="password" name="password"
                               autocomplete="current-password" required>
                        <button class="input-addon" type="button" data-toggle-password="password">Tampilkan</button>
                    </div>
                </div>
                <button class="btn btn-primary btn-block btn-lg" type="submit">Masuk</button>
            </form>

            <?php if (APP_DEBUG): ?>
                <details class="demo-box">
                    <summary>Akun demo (mode pengembangan)</summary>
                    <table class="table compact">
                        <thead><tr><th>Role</th><th>Username</th></tr></thead>
                        <tbody>
                            <tr><td>Admin</td><td><code>admin</code></td></tr>
                            <tr><td>Guru</td><td><code>guru.siti</code></td></tr>
                            <tr><td>Siswa</td><td><code>siswa.andi</code></td></tr>
                            <tr><td>Mentor DUDI</td><td><code>mentor.hendra</code></td></tr>
                        </tbody>
                    </table>
                    <p class="text-muted small">Password semua akun: <code>Pklynk@2026</code></p>
                </details>
            <?php endif; ?>
        </div>
    </section>
</div>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
