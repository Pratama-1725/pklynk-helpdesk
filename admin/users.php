<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin');

// Aktifkan / nonaktifkan akun (akun tidak dihapus agar riwayat tiket tetap utuh)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $tid = (int)($_POST['id'] ?? 0);
    if ($tid === (int)$user['id']) {
        flash_set('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
    } else {
        $st = db()->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ?');
        $st->execute([$tid]);
        if ($st->rowCount() > 0) {
            log_activity((int)$user['id'], 'user_toggle', '#' . $tid);
            flash_set('success', 'Status akun diperbarui.');
        }
    }
    redirect('admin/users.php');
}

$q      = trim((string)($_GET['q'] ?? ''));
$role   = (string)($_GET['role'] ?? '');
$active = (string)($_GET['active'] ?? '');
$roles  = db()->query('SELECT id, name, label FROM roles ORDER BY id')->fetchAll();
if (!in_array($role, array_column($roles, 'name'), true)) { $role = ''; }
if (!in_array($active, ['1', '0'], true)) { $active = ''; }

$conds = ['1=1'];
$params = [];
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $conds[] = '(u.name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($role !== '')   { $conds[] = 'r.name = ?';     $params[] = $role; }
if ($active !== '') { $conds[] = 'u.is_active = ?'; $params[] = (int)$active; }
$where = implode(' AND ', $conds);

$st = db()->prepare("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE $where");
$st->execute($params);
$pg = paginate((int)$st->fetchColumn(), (int)($_GET['page'] ?? 1), 10);

$st = db()->prepare(
    "SELECT u.id, u.name, u.username, u.email, u.is_active, u.last_login_at, r.name AS role, r.label AS role_label
       FROM users u JOIN roles r ON r.id = u.role_id
      WHERE $where ORDER BY u.is_active DESC, r.id, u.name
      LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset']
);
$st->execute($params);
$rows = $st->fetchAll();

$filtered    = $q !== '' || $role !== '' || $active !== '';
$activeQuery = array_filter(['q' => $q, 'role' => $role, 'active' => $active], static fn($v) => $v !== '');

$pageTitle = 'Pengguna';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Pengguna</h1>
        <p class="page-sub"><?= $pg['total'] ?> akun<?= $filtered ? ' sesuai filter' : '' ?>.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('admin/user_form.php')) ?>"><?= icon('plus', 18) ?> Tambah Pengguna</a>
    </div>
</div>

<form class="filter-bar" method="get" action="">
    <div class="search-field">
        <?= icon('search', 18) ?>
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, username, atau email…" aria-label="Cari pengguna">
    </div>
    <select class="select" name="role" aria-label="Role">
        <option value="">Semua role</option>
        <?php foreach ($roles as $r): ?>
            <option value="<?= e($r['name']) ?>" <?= $role === $r['name'] ? 'selected' : '' ?>><?= e($r['label']) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="select" name="active" aria-label="Status akun">
        <option value="">Semua status</option>
        <option value="1" <?= $active === '1' ? 'selected' : '' ?>>Aktif</option>
        <option value="0" <?= $active === '0' ? 'selected' : '' ?>>Nonaktif</option>
    </select>
    <div class="filter-actions">
        <button class="btn btn-primary" type="submit">Terapkan</button>
        <?php if ($filtered): ?><a class="btn btn-secondary" href="<?= e(url('admin/users.php')) ?>">Reset</a><?php endif; ?>
    </div>
</form>

<section class="card">
    <?php if (!$rows): ?>
        <div class="empty-state"><?= icon('users', 40) ?><h2>Tidak ada pengguna yang cocok</h2><p>Coba ubah atau reset filter.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Nama</th><th>Username</th><th>Role</th><th>Login Terakhir</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <a class="link strong" href="<?= e(url('admin/user_form.php?id=' . (int)$r['id'])) ?>"><?= e($r['name']) ?></a>
                            <div class="text-muted small"><?= e($r['email']) ?></div>
                        </td>
                        <td><code><?= e($r['username']) ?></code></td>
                        <td><?= role_badge($r['role'], $r['role_label']) ?></td>
                        <td class="nowrap small"><?= $r['last_login_at'] ? e(fmt_date($r['last_login_at'])) : '<span class="text-muted">Belum pernah</span>' ?></td>
                        <td><?= active_badge((bool)$r['is_active']) ?></td>
                        <td class="nowrap">
                            <a class="btn btn-secondary btn-sm" href="<?= e(url('admin/user_form.php?id=' . (int)$r['id'])) ?>">Ubah</a>
                            <?php if ((int)$r['id'] !== (int)$user['id']): ?>
                                <form class="inline-form" method="post" action=""
                                      data-confirm="<?= $r['is_active'] ? 'Nonaktifkan akun ini? Pengguna tidak dapat masuk lagi.' : 'Aktifkan kembali akun ini?' ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button class="btn btn-sm <?= $r['is_active'] ? 'btn-ghost danger-text' : 'btn-ghost' ?>" type="submit"><?= $r['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer table-foot">
            <span class="text-muted small">Menampilkan <?= $pg['offset'] + 1 ?>–<?= $pg['offset'] + count($rows) ?> dari <?= $pg['total'] ?> akun</span>
            <?= pagination_html($pg, $activeQuery, url('admin/users.php')) ?>
        </div>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/../includes/footer.php'; ?>
