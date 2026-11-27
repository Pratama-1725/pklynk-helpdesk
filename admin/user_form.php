<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$admin = require_role('admin');
$id    = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$u     = null;

if ($id > 0) {
    $st = db()->prepare(
        'SELECT u.*, r.name AS role_name, r.label AS role_label,
                sp.nis, sp.class_name, sp.major_id AS s_major, tp.nip, tp.major_id AS t_major,
                mp.company_id AS m_company, mp.position
           FROM users u JOIN roles r ON r.id = u.role_id
      LEFT JOIN student_profiles sp ON sp.user_id = u.id
      LEFT JOIN teacher_profiles tp ON tp.user_id = u.id
      LEFT JOIN mentor_profiles  mp ON mp.user_id = u.id
          WHERE u.id = ?'
    );
    $st->execute([$id]);
    $u = $st->fetch() ?: null;
    if (!$u) {
        abort_page(404, 'Pengguna tidak ditemukan', 'Akun tidak ada.', 'admin/users.php', 'Kembali ke Pengguna');
    }
}

$roles     = db()->query('SELECT id, name, label FROM roles ORDER BY id')->fetchAll();
$majors    = db()->query('SELECT id, name FROM majors ORDER BY name')->fetchAll();
$companies = db()->query('SELECT id, name FROM companies WHERE is_active = 1 ORDER BY name')->fetchAll();
$ids = static fn(array $rows): array => array_map(static fn($r) => (int)$r['id'], $rows);

$f = [
    'name' => $u['name'] ?? '', 'username' => $u['username'] ?? '', 'email' => $u['email'] ?? '', 'phone' => $u['phone'] ?? '',
    'role_id' => (int)($u['role_id'] ?? 3),
    'nis' => $u['nis'] ?? '', 'class_name' => $u['class_name'] ?? '', 's_major' => (int)($u['s_major'] ?? 0),
    'nip' => $u['nip'] ?? '', 't_major' => (int)($u['t_major'] ?? 0),
    'm_company' => (int)($u['m_company'] ?? 0), 'position' => $u['position'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    foreach (['name', 'username', 'email', 'phone', 'nis', 'class_name', 'nip', 'position'] as $k) {
        $f[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $f['username'] = mb_strtolower($f['username']);
    foreach (['s_major', 't_major', 'm_company'] as $k) {
        $f[$k] = (int)($_POST[$k] ?? 0);
    }
    $f['role_id'] = $u ? (int)$u['role_id'] : (int)($_POST['role_id'] ?? 0);
    $password = (string)($_POST['password'] ?? '');

    $roleName = '';
    foreach ($roles as $r) {
        if ((int)$r['id'] === $f['role_id']) { $roleName = $r['name']; }
    }

    if (mb_strlen($f['name']) < 3 || mb_strlen($f['name']) > 120) { $errors['name'] = 'Nama harus 3–120 karakter.'; }
    if (!preg_match('/^[a-z0-9._-]{3,50}$/', $f['username'])) { $errors['username'] = 'Username 3–50 karakter: huruf kecil, angka, titik, strip, garis bawah.'; }
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($f['email']) > 120) { $errors['email'] = 'Format email tidak valid.'; }
    if (!preg_match('/^[0-9+\-\s]{0,25}$/', $f['phone'])) { $errors['phone'] = 'Nomor telepon hanya boleh berisi angka, spasi, + dan -.'; }
    if ($roleName === '') { $errors['role_id'] = 'Pilih role.'; }

    if ($u === null || $password !== '') {
        if ($e = password_error($password)) { $errors['password'] = $e; }
    }

    if (!isset($errors['username']) && !isset($errors['email'])) {
        $st = db()->prepare('SELECT username, email FROM users WHERE (username = ? OR email = ?) AND id <> ?');
        $st->execute([$f['username'], $f['email'], $id]);
        foreach ($st->fetchAll() as $dup) {
            if ($dup['username'] === $f['username']) { $errors['username'] = 'Username sudah dipakai.'; }
            if (mb_strtolower($dup['email']) === mb_strtolower($f['email'])) { $errors['email'] = 'Email sudah dipakai.'; }
        }
    }

    if ($roleName === 'student') {
        if (!preg_match('/^[0-9A-Za-z.\-]{3,20}$/', $f['nis'])) {
            $errors['nis'] = 'NIS wajib diisi (3–20 karakter).';
        } else {
            $st = db()->prepare('SELECT 1 FROM student_profiles WHERE nis = ? AND user_id <> ?');
            $st->execute([$f['nis'], $id]);
            if ($st->fetchColumn()) { $errors['nis'] = 'NIS sudah terdaftar.'; }
        }
        if ($f['s_major'] > 0 && !in_array($f['s_major'], $ids($majors), true)) { $errors['s_major'] = 'Jurusan tidak valid.'; }
    }
    if ($roleName === 'teacher' && $f['t_major'] > 0 && !in_array($f['t_major'], $ids($majors), true)) { $errors['t_major'] = 'Jurusan tidak valid.'; }
    if ($roleName === 'mentor' && !in_array($f['m_company'], $ids($companies), true)) { $errors['m_company'] = 'Pilih perusahaan (DUDI) pembimbing ini.'; }

    if (!$errors) {
        try {
            db()->beginTransaction();
            if ($u) {
                db()->prepare('UPDATE users SET name=?, username=?, email=?, phone=? WHERE id=?')
                    ->execute([$f['name'], $f['username'], $f['email'], $f['phone'] ?: null, $id]);
                if ($password !== '') {
                    db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
                }
            } else {
                db()->prepare('INSERT INTO users (role_id, name, username, email, password_hash, phone) VALUES (?,?,?,?,?,?)')
                    ->execute([$f['role_id'], $f['name'], $f['username'], $f['email'], password_hash($password, PASSWORD_DEFAULT), $f['phone'] ?: null]);
                $id = (int)db()->lastInsertId();
            }
            if ($roleName === 'student') {
                db()->prepare('INSERT INTO student_profiles (user_id, nis, class_name, major_id) VALUES (?,?,?,?)
                               ON DUPLICATE KEY UPDATE nis = VALUES(nis), class_name = VALUES(class_name), major_id = VALUES(major_id)')
                    ->execute([$id, $f['nis'], $f['class_name'] ?: null, $f['s_major'] ?: null]);
            } elseif ($roleName === 'teacher') {
                db()->prepare('INSERT INTO teacher_profiles (user_id, nip, major_id) VALUES (?,?,?)
                               ON DUPLICATE KEY UPDATE nip = VALUES(nip), major_id = VALUES(major_id)')
                    ->execute([$id, $f['nip'] ?: null, $f['t_major'] ?: null]);
            } elseif ($roleName === 'mentor') {
                db()->prepare('INSERT INTO mentor_profiles (user_id, company_id, position) VALUES (?,?,?)
                               ON DUPLICATE KEY UPDATE company_id = VALUES(company_id), position = VALUES(position)')
                    ->execute([$id, $f['m_company'], $f['position'] ?: null]);
            }
            db()->commit();
            log_activity((int)$admin['id'], $u ? 'user_update' : 'user_create', '#' . $id);
            flash_set('success', $u ? 'Data pengguna diperbarui.' : 'Pengguna ditambahkan.');
            redirect('admin/users.php');
        } catch (Throwable $ex) {
            if (db()->inTransaction()) { db()->rollBack(); }
            error_log('[PKLynk] Simpan pengguna gagal: ' . $ex->getMessage());
            $errors['general'] = 'Data gagal disimpan. Silakan coba lagi.';
        }
    }
}

$pageTitle = $u ? 'Ubah Pengguna' : 'Tambah Pengguna';
$currentRole = $u['role_name'] ?? '';
include __DIR__ . '/../includes/header.php';

$err = static fn(string $k): string => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$inv = static fn(string $k): string => isset($errors[$k]) ? ' is-invalid' : '';
$sel = static fn($a, $b): string => (int)$a === (int)$b ? 'selected' : '';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= e($pageTitle) ?></h1>
        <p class="page-sub"><?= $u ? 'Role tidak dapat diubah setelah akun dibuat.' : 'Buat akun baru dan bagikan password awalnya secara langsung kepada pengguna.' ?></p>
    </div>
    <div class="page-actions"><a class="btn btn-secondary" href="<?= e(url('admin/users.php')) ?>"><?= icon('back', 18) ?> Kembali</a></div>
</div>

<?php if (isset($errors['general'])): ?>
    <div class="alert alert-error" role="alert"><?= icon('alert', 18) ?><span><?= e($errors['general']) ?></span></div>
<?php endif; ?>

<form class="card" method="post" action="" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <div class="card-body">
        <div class="form-row">
            <div class="form-group">
                <label for="name">Nama Lengkap</label>
                <input class="input<?= $inv('name') ?>" type="text" id="name" name="name" maxlength="120" value="<?= e($f['name']) ?>" required>
                <?= $err('name') ?>
            </div>
            <div class="form-group">
                <label for="role_id">Role</label>
                <?php if ($u): ?>
                    <input class="input" type="text" value="<?= e($u['role_label']) ?>" disabled>
                <?php else: ?>
                    <select class="select<?= $inv('role_id') ?>" id="role_id" name="role_id" data-role-switch>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= (int)$r['id'] ?>" data-role="<?= e($r['name']) ?>" <?= $sel($f['role_id'], $r['id']) ?>><?= e($r['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('role_id') ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="username">Username</label>
                <input class="input<?= $inv('username') ?>" type="text" id="username" name="username" maxlength="50" value="<?= e($f['username']) ?>" autocomplete="off" required>
                <?= $err('username') ?>
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input class="input<?= $inv('email') ?>" type="email" id="email" name="email" maxlength="120" value="<?= e($f['email']) ?>" required>
                <?= $err('email') ?>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="phone">Telepon / WhatsApp</label>
                <input class="input<?= $inv('phone') ?>" type="text" id="phone" name="phone" maxlength="25" value="<?= e($f['phone']) ?>">
                <?= $err('phone') ?>
            </div>
            <div class="form-group">
                <label for="password"><?= $u ? 'Reset Password' : 'Password Awal' ?><?= $u ? ' <span class="text-muted">(kosongkan jika tidak diubah)</span>' : '' ?></label>
                <input class="input<?= $inv('password') ?>" type="password" id="password" name="password" autocomplete="new-password" <?= $u ? '' : 'required' ?>>
                <div class="field-hint">Minimal 8 karakter, kombinasi huruf dan angka.</div>
                <?= $err('password') ?>
            </div>
        </div>

        <!-- Isian khusus per role -->
        <div class="role-panel" data-role="student" <?= $u && $currentRole !== 'student' ? 'hidden' : '' ?>>
            <h3 class="section-label">Data Siswa</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="nis">NIS</label>
                    <input class="input<?= $inv('nis') ?>" type="text" id="nis" name="nis" maxlength="20" value="<?= e($f['nis']) ?>">
                    <?= $err('nis') ?>
                </div>
                <div class="form-group">
                    <label for="class_name">Kelas</label>
                    <input class="input" type="text" id="class_name" name="class_name" maxlength="30" value="<?= e($f['class_name']) ?>" placeholder="XI TKI 1">
                </div>
            </div>
            <div class="form-group">
                <label for="s_major">Jurusan</label>
                <select class="select<?= $inv('s_major') ?>" id="s_major" name="s_major">
                    <option value="0">— Pilih jurusan —</option>
                    <?php foreach ($majors as $m): ?><option value="<?= (int)$m['id'] ?>" <?= $sel($f['s_major'], $m['id']) ?>><?= e($m['name']) ?></option><?php endforeach; ?>
                </select>
                <div class="field-hint">Tempat PKL dan pembimbing diatur di menu Siswa &amp; Penempatan.</div>
                <?= $err('s_major') ?>
            </div>
        </div>
        <div class="role-panel" data-role="teacher" <?= !$u || $currentRole !== 'teacher' ? 'hidden' : '' ?>>
            <h3 class="section-label">Data Guru</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="nip">NIP</label>
                    <input class="input" type="text" id="nip" name="nip" maxlength="30" value="<?= e($f['nip']) ?>">
                </div>
                <div class="form-group">
                    <label for="t_major">Jurusan</label>
                    <select class="select<?= $inv('t_major') ?>" id="t_major" name="t_major">
                        <option value="0">— Pilih jurusan —</option>
                        <?php foreach ($majors as $m): ?><option value="<?= (int)$m['id'] ?>" <?= $sel($f['t_major'], $m['id']) ?>><?= e($m['name']) ?></option><?php endforeach; ?>
                    </select>
                    <?= $err('t_major') ?>
                </div>
            </div>
        </div>
        <div class="role-panel" data-role="mentor" <?= !$u || $currentRole !== 'mentor' ? 'hidden' : '' ?>>
            <h3 class="section-label">Data Pembimbing Industri</h3>
            <div class="form-row">
                <div class="form-group">
                    <label for="m_company">Perusahaan (DUDI)</label>
                    <select class="select<?= $inv('m_company') ?>" id="m_company" name="m_company">
                        <option value="0">— Pilih perusahaan —</option>
                        <?php foreach ($companies as $co): ?><option value="<?= (int)$co['id'] ?>" <?= $sel($f['m_company'], $co['id']) ?>><?= e($co['name']) ?></option><?php endforeach; ?>
                    </select>
                    <?= $err('m_company') ?>
                </div>
                <div class="form-group">
                    <label for="position">Jabatan</label>
                    <input class="input" type="text" id="position" name="position" maxlength="100" value="<?= e($f['position']) ?>">
                </div>
            </div>
        </div>
    </div>
    <div class="card-footer form-actions">
        <a class="btn btn-secondary" href="<?= e(url('admin/users.php')) ?>">Batal</a>
        <button class="btn btn-primary" type="submit">Simpan Pengguna</button>
    </div>
</form>
<?php include __DIR__ . '/../includes/footer.php'; ?>
