<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin', 'teacher');
$id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$c    = null;

if ($id > 0) {
    $c = crm_fetch($id, $user);
    if (!$c) {
        abort_page(404, 'Kontak tidak ditemukan', 'Kontak tidak ada atau Anda tidak memiliki akses.', 'crm/contacts.php', 'Kembali ke Kontak');
    }
    if (!crm_can_edit($user, $c)) {
        abort_page(403, 'Akses ditolak', 'Anda hanya dapat mengubah kontak yang Anda buat sendiri.', 'crm/contact_view.php?id=' . $id, 'Kembali ke Kontak');
    }
}

$companies = db()->query('SELECT id, name FROM companies WHERE is_active = 1 ORDER BY name')->fetchAll();
$accounts  = $user['role'] === 'admin'
    ? db()->query("SELECT u.id, u.name, r.label FROM users u JOIN roles r ON r.id = u.role_id
                    WHERE r.name <> 'admin' AND u.is_active = 1 ORDER BY r.name, u.name")->fetchAll()
    : [];

// Nilai awal form: dari POST (jika gagal validasi), dari DB (edit), atau kosong (baru)
$f = [
    'contact_type' => $c['contact_type'] ?? 'student',
    'name' => $c['name'] ?? '', 'email' => $c['email'] ?? '', 'phone' => $c['phone'] ?? '',
    'organization' => $c['organization'] ?? '', 'position' => $c['position'] ?? '',
    'company_id' => (int)($c['company_id'] ?? 0), 'user_id' => (int)($c['user_id'] ?? 0),
    'notes' => $c['notes'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    foreach (['contact_type', 'name', 'email', 'phone', 'organization', 'position', 'notes'] as $k) {
        $f[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $f['company_id'] = (int)($_POST['company_id'] ?? 0);
    $f['user_id']    = $user['role'] === 'admin' ? (int)($_POST['user_id'] ?? 0) : (int)($c['user_id'] ?? 0);

    if (!isset(CONTACT_TYPES[$f['contact_type']])) { $errors['contact_type'] = 'Pilih jenis kontak.'; }
    if (mb_strlen($f['name']) < 3 || mb_strlen($f['name']) > 120) { $errors['name'] = 'Nama harus 3–120 karakter.'; }
    if ($f['email'] !== '' && (!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($f['email']) > 120)) {
        $errors['email'] = 'Format email tidak valid.';
    }
    if (!preg_match('/^[0-9+\-\s]{0,25}$/', $f['phone'])) { $errors['phone'] = 'Nomor telepon hanya boleh berisi angka, spasi, + dan -.'; }
    if (mb_strlen($f['organization']) > 150 || mb_strlen($f['position']) > 100) { $errors['organization'] = 'Instansi maksimal 150 karakter, jabatan 100 karakter.'; }
    if (mb_strlen($f['notes']) > 2000) { $errors['notes'] = 'Catatan maksimal 2000 karakter.'; }
    if ($f['company_id'] > 0 && !in_array($f['company_id'], array_map(static fn($x) => (int)$x['id'], $companies), true)) {
        $errors['company_id'] = 'DUDI tidak valid.';
    }
    if ($user['role'] === 'admin' && $f['user_id'] > 0 && !in_array($f['user_id'], array_map(static fn($x) => (int)$x['id'], $accounts), true)) {
        $errors['user_id'] = 'Akun tidak valid.';
    }

    if (!$errors) {
        $vals = [
            $f['contact_type'], $f['user_id'] ?: null, $f['company_id'] ?: null, $f['name'],
            $f['email'] ?: null, $f['phone'] ?: null, $f['organization'] ?: null,
            $f['position'] ?: null, $f['notes'] ?: null,
        ];
        if ($c) {
            db()->prepare('UPDATE contacts SET contact_type=?, user_id=?, company_id=?, name=?, email=?, phone=?,
                                               organization=?, position=?, notes=? WHERE id=?')
                ->execute(array_merge($vals, [$id]));
            log_activity((int)$user['id'], 'contact_update', '#' . $id);
            flash_set('success', 'Kontak diperbarui.');
        } else {
            db()->prepare('INSERT INTO contacts (contact_type, user_id, company_id, name, email, phone,
                                                 organization, position, notes, created_by)
                           VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute(array_merge($vals, [$user['id']]));
            $id = (int)db()->lastInsertId();
            log_activity((int)$user['id'], 'contact_create', '#' . $id);
            flash_set('success', 'Kontak ditambahkan.');
        }
        redirect('crm/contact_view.php?id=' . $id);
    }
}

$pageTitle = $c ? 'Ubah Kontak' : 'Tambah Kontak';
include __DIR__ . '/../includes/header.php';

$err = static fn(string $k): string => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$inv = static fn(string $k): string => isset($errors[$k]) ? ' is-invalid' : '';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= e($pageTitle) ?></h1>
        <p class="page-sub">Data kontak untuk memudahkan koordinasi PKL.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url($c ? 'crm/contact_view.php?id=' . $id : 'crm/contacts.php')) ?>"><?= icon('back', 18) ?> Kembali</a>
    </div>
</div>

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
                <label for="contact_type">Jenis Kontak</label>
                <select class="select<?= $inv('contact_type') ?>" id="contact_type" name="contact_type">
                    <?php foreach (CONTACT_TYPES as $k => $l): ?>
                        <option value="<?= e($k) ?>" <?= $f['contact_type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('contact_type') ?>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="phone">Telepon / WhatsApp</label>
                <input class="input<?= $inv('phone') ?>" type="text" id="phone" name="phone" maxlength="25" value="<?= e($f['phone']) ?>" placeholder="08xxxxxxxxxx">
                <?= $err('phone') ?>
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input class="input<?= $inv('email') ?>" type="email" id="email" name="email" maxlength="120" value="<?= e($f['email']) ?>">
                <?= $err('email') ?>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="organization">Instansi / Perusahaan</label>
                <input class="input<?= $inv('organization') ?>" type="text" id="organization" name="organization" maxlength="150" value="<?= e($f['organization']) ?>">
                <?= $err('organization') ?>
            </div>
            <div class="form-group">
                <label for="position">Jabatan</label>
                <input class="input" type="text" id="position" name="position" maxlength="100" value="<?= e($f['position']) ?>">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="company_id">DUDI Terkait <span class="text-muted">(opsional)</span></label>
                <select class="select<?= $inv('company_id') ?>" id="company_id" name="company_id">
                    <option value="0">— Tidak ada —</option>
                    <?php foreach ($companies as $co): ?>
                        <option value="<?= (int)$co['id'] ?>" <?= $f['company_id'] === (int)$co['id'] ? 'selected' : '' ?>><?= e($co['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('company_id') ?>
            </div>
            <?php if ($user['role'] === 'admin'): ?>
                <div class="form-group">
                    <label for="user_id">Tautkan ke Akun <span class="text-muted">(opsional)</span></label>
                    <select class="select<?= $inv('user_id') ?>" id="user_id" name="user_id">
                        <option value="0">— Tidak ditautkan —</option>
                        <?php foreach ($accounts as $a): ?>
                            <option value="<?= (int)$a['id'] ?>" <?= $f['user_id'] === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?> (<?= e($a['label']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <div class="field-hint">Jika ditautkan, tiket orang ini tampil di profil kontak.</div>
                    <?= $err('user_id') ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="form-group">
            <label for="notes">Catatan</label>
            <textarea class="textarea<?= $inv('notes') ?>" id="notes" name="notes" rows="4" maxlength="2000"><?= e($f['notes']) ?></textarea>
            <?= $err('notes') ?>
        </div>
    </div>
    <div class="card-footer form-actions">
        <a class="btn btn-secondary" href="<?= e(url($c ? 'crm/contact_view.php?id=' . $id : 'crm/contacts.php')) ?>">Batal</a>
        <button class="btn btn-primary" type="submit">Simpan Kontak</button>
    </div>
</form>
<?php include __DIR__ . '/../includes/footer.php'; ?>
