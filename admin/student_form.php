<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$admin = require_role('admin');
$id    = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = db()->prepare(
    'SELECT u.id, u.name, sp.nis, sp.class_name, sp.company_id, sp.teacher_id, sp.mentor_id, sp.pkl_start, sp.pkl_end
       FROM users u JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = ?'
);
$st->execute([$id]);
$s = $st->fetch();
if (!$s) {
    abort_page(404, 'Siswa tidak ditemukan', 'Data siswa tidak ada.', 'admin/students.php', 'Kembali ke Siswa');
}

$companies = db()->query('SELECT id, name FROM companies WHERE is_active = 1 ORDER BY name')->fetchAll();
$teachers  = db()->query("SELECT u.id, u.name FROM users u JOIN roles r ON r.id = u.role_id
                           WHERE r.name = 'teacher' AND u.is_active = 1 ORDER BY u.name")->fetchAll();
$mentors   = db()->query("SELECT u.id, u.name, mp.company_id, co.name AS company
                            FROM users u JOIN mentor_profiles mp ON mp.user_id = u.id JOIN companies co ON co.id = mp.company_id
                           WHERE u.is_active = 1 ORDER BY co.name, u.name")->fetchAll();
$ids = static fn(array $rows): array => array_map(static fn($r) => (int)$r['id'], $rows);

$f = [
    'company_id' => (int)($s['company_id'] ?? 0), 'teacher_id' => (int)($s['teacher_id'] ?? 0),
    'mentor_id' => (int)($s['mentor_id'] ?? 0), 'pkl_start' => (string)($s['pkl_start'] ?? ''), 'pkl_end' => (string)($s['pkl_end'] ?? ''),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    foreach (['company_id', 'teacher_id', 'mentor_id'] as $k) { $f[$k] = (int)($_POST[$k] ?? 0); }
    $f['pkl_start'] = trim((string)($_POST['pkl_start'] ?? ''));
    $f['pkl_end']   = trim((string)($_POST['pkl_end'] ?? ''));

    if ($f['company_id'] > 0 && !in_array($f['company_id'], $ids($companies), true)) { $errors['company_id'] = 'DUDI tidak valid.'; }
    if ($f['teacher_id'] > 0 && !in_array($f['teacher_id'], $ids($teachers), true)) { $errors['teacher_id'] = 'Guru tidak valid.'; }
    if ($f['mentor_id'] > 0) {
        $m = array_values(array_filter($mentors, static fn($x) => (int)$x['id'] === $f['mentor_id']));
        if (!$m) {
            $errors['mentor_id'] = 'Pembimbing industri tidak valid.';
        } elseif ($f['company_id'] > 0 && (int)$m[0]['company_id'] !== $f['company_id']) {
            $errors['mentor_id'] = 'Pembimbing industri harus berasal dari DUDI yang dipilih.';
        }
    }
    foreach (['pkl_start', 'pkl_end'] as $k) {
        if ($f[$k] !== '' && !is_valid_date($f[$k])) { $errors[$k] = 'Tanggal tidak valid.'; }
    }
    if (!$errors && $f['pkl_start'] !== '' && $f['pkl_end'] !== '' && $f['pkl_end'] < $f['pkl_start']) {
        $errors['pkl_end'] = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
    }

    if (!$errors) {
        db()->prepare('UPDATE student_profiles SET company_id=?, teacher_id=?, mentor_id=?, pkl_start=?, pkl_end=? WHERE user_id=?')
            ->execute([$f['company_id'] ?: null, $f['teacher_id'] ?: null, $f['mentor_id'] ?: null,
                       $f['pkl_start'] ?: null, $f['pkl_end'] ?: null, $id]);
        log_activity((int)$admin['id'], 'student_placement', '#' . $id);
        flash_set('success', 'Penempatan ' . $s['name'] . ' diperbarui.');
        redirect('admin/students.php');
    }
}

$pageTitle = 'Atur Penempatan';
include __DIR__ . '/../includes/header.php';
$err = static fn(string $k): string => isset($errors[$k]) ? '<div class="field-error">' . e($errors[$k]) . '</div>' : '';
$inv = static fn(string $k): string => isset($errors[$k]) ? ' is-invalid' : '';
$sel = static fn($a, $b): string => (int)$a === (int)$b ? 'selected' : '';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Atur Penempatan PKL</h1>
        <p class="page-sub"><?= e($s['name']) ?> · <?= e($s['nis']) ?><?= $s['class_name'] ? ' · ' . e($s['class_name']) : '' ?></p>
    </div>
    <div class="page-actions"><a class="btn btn-secondary" href="<?= e(url('admin/students.php')) ?>"><?= icon('back', 18) ?> Kembali</a></div>
</div>

<form class="card" method="post" action="" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <div class="card-body">
        <div class="form-group">
            <label for="company_id">Tempat PKL (DUDI)</label>
            <select class="select<?= $inv('company_id') ?>" id="company_id" name="company_id">
                <option value="0">— Belum ditempatkan —</option>
                <?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $sel($f['company_id'], $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
            <?= $err('company_id') ?>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="teacher_id">Guru Pembimbing</label>
                <select class="select<?= $inv('teacher_id') ?>" id="teacher_id" name="teacher_id">
                    <option value="0">— Belum ada —</option>
                    <?php foreach ($teachers as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $sel($f['teacher_id'], $t['id']) ?>><?= e($t['name']) ?></option><?php endforeach; ?>
                </select>
                <div class="field-hint">Tiket baru siswa ini otomatis ditugaskan ke guru tersebut.</div>
                <?= $err('teacher_id') ?>
            </div>
            <div class="form-group">
                <label for="mentor_id">Pembimbing Industri</label>
                <select class="select<?= $inv('mentor_id') ?>" id="mentor_id" name="mentor_id">
                    <option value="0">— Belum ada —</option>
                    <?php foreach ($mentors as $m): ?><option value="<?= (int)$m['id'] ?>" <?= $sel($f['mentor_id'], $m['id']) ?>><?= e($m['name']) ?> (<?= e($m['company']) ?>)</option><?php endforeach; ?>
                </select>
                <?= $err('mentor_id') ?>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="pkl_start">Mulai PKL</label>
                <input class="input<?= $inv('pkl_start') ?>" type="date" id="pkl_start" name="pkl_start" value="<?= e($f['pkl_start']) ?>">
                <?= $err('pkl_start') ?>
            </div>
            <div class="form-group">
                <label for="pkl_end">Selesai PKL</label>
                <input class="input<?= $inv('pkl_end') ?>" type="date" id="pkl_end" name="pkl_end" value="<?= e($f['pkl_end']) ?>">
                <?= $err('pkl_end') ?>
            </div>
        </div>
        <p class="text-muted small">Perubahan penempatan tidak mengubah penanggung jawab tiket yang sudah dibuat. Gunakan menu Penugasan di detail tiket untuk itu.</p>
    </div>
    <div class="card-footer form-actions">
        <a class="btn btn-secondary" href="<?= e(url('admin/students.php')) ?>">Batal</a>
        <button class="btn btn-primary" type="submit">Simpan Penempatan</button>
    </div>
</form>
<?php include __DIR__ . '/../includes/footer.php'; ?>
