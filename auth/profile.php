<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user   = require_login();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'profile') {
        $name  = trim((string)($_POST['name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $errors['name'] = 'Nama harus 3–120 karakter.';
        }
        if (!preg_match('/^[0-9+\-\s]{0,25}$/', $phone)) {
            $errors['phone'] = 'Nomor telepon hanya boleh berisi angka, spasi, + dan -.';
        }
        if (!$errors) {
            db()->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?')
                ->execute([$name, $phone !== '' ? $phone : null, $user['id']]);
            log_activity((int)$user['id'], 'profile_update');
            flash_set('success', 'Profil berhasil diperbarui.');
            redirect('auth/profile.php');
        }
    }

    if ($action === 'password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $con = (string)($_POST['confirm_password'] ?? '');

        $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$user['id']]);
        $hash = (string)$st->fetchColumn();

        if (!password_verify($cur, $hash)) {
            $errors['current_password'] = 'Password saat ini salah.';
        }
        if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            $errors['new_password'] = 'Minimal 8 karakter dan mengandung huruf serta angka.';
        } elseif ($new === $cur) {
            $errors['new_password'] = 'Password baru tidak boleh sama dengan password lama.';
        }
        if ($new !== $con) {
            $errors['confirm_password'] = 'Konfirmasi password tidak cocok.';
        }
        if (!$errors) {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            log_activity((int)$user['id'], 'password_change');
            flash_set('success', 'Password berhasil diubah.');
            redirect('auth/profile.php');
        }
    }
}

$pageTitle = 'Profil Saya';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Profil Saya</h1>
        <p class="page-sub">Kelola data akun dan keamanan password Anda.</p>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header"><h2>Data Akun</h2></div>
        <form class="card-body" method="post" action="" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="profile">
            <div class="form-group">
                <label for="name">Nama Lengkap</label>
                <input class="input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" type="text" id="name" name="name"
                       value="<?= isset($_POST['name']) ? old('name') : e($user['name']) ?>" required>
                <?php if (isset($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="phone">No. Telepon / WhatsApp</label>
                <input class="input<?= isset($errors['phone']) ? ' is-invalid' : '' ?>" type="text" id="phone" name="phone"
                       value="<?= isset($_POST['phone']) ? old('phone') : e($user['phone'] ?? '') ?>">
                <?php if (isset($errors['phone'])): ?><div class="field-error"><?= e($errors['phone']) ?></div><?php endif; ?>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Username</label>
                    <input class="input" type="text" value="<?= e($user['username']) ?>" disabled>
                </div>
                <div class="form-group">
                    <label>Role</label>
                    <input class="input" type="text" value="<?= e($user['role_label']) ?>" disabled>
                </div>
            </div>
            <div class="form-group">
                <label>Email</label>
                <input class="input" type="text" value="<?= e($user['email']) ?>" disabled>
            </div>
            <button class="btn btn-primary" type="submit">Simpan Perubahan</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><h2>Ubah Password</h2></div>
        <form class="card-body" method="post" action="" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <div class="form-group">
                <label for="current_password">Password Saat Ini</label>
                <input class="input<?= isset($errors['current_password']) ? ' is-invalid' : '' ?>" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                <?php if (isset($errors['current_password'])): ?><div class="field-error"><?= e($errors['current_password']) ?></div><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="new_password">Password Baru</label>
                <input class="input<?= isset($errors['new_password']) ? ' is-invalid' : '' ?>" type="password" id="new_password" name="new_password" autocomplete="new-password" required>
                <div class="field-hint">Minimal 8 karakter, kombinasi huruf dan angka.</div>
                <?php if (isset($errors['new_password'])): ?><div class="field-error"><?= e($errors['new_password']) ?></div><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="confirm_password">Konfirmasi Password Baru</label>
                <input class="input<?= isset($errors['confirm_password']) ? ' is-invalid' : '' ?>" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
                <?php if (isset($errors['confirm_password'])): ?><div class="field-error"><?= e($errors['confirm_password']) ?></div><?php endif; ?>
            </div>
            <button class="btn btn-primary" type="submit">Ubah Password</button>
        </form>
    </section>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
