<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $do = (string)($_POST['do'] ?? '');

    if ($do === 'toggle') {
        db()->prepare('UPDATE categories SET is_active = 1 - is_active WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        log_activity((int)$user['id'], 'category_toggle', '#' . (int)($_POST['id'] ?? 0));
        flash_set('success', 'Status kategori diperbarui.');
        redirect('admin/categories.php');
    }

    if ($do === 'save') {
        $cid  = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $prio = (string)($_POST['default_priority'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) { $errors['name'] = 'Nama harus 2–80 karakter.'; }
        if (mb_strlen($desc) > 255) { $errors['description'] = 'Deskripsi maksimal 255 karakter.'; }
        if (!isset(PRIORITY_LABELS[$prio])) { $errors['default_priority'] = 'Pilih prioritas.'; }
        if (!$errors) {
            $st = db()->prepare('SELECT 1 FROM categories WHERE name = ? AND id <> ?');
            $st->execute([$name, $cid]);
            if ($st->fetchColumn()) { $errors['name'] = 'Nama kategori sudah ada.'; }
        }
        if (!$errors) {
            if ($cid > 0) {
                db()->prepare('UPDATE categories SET name=?, description=?, default_priority=? WHERE id=?')->execute([$name, $desc ?: null, $prio, $cid]);
            } else {
                db()->prepare('INSERT INTO categories (name, description, default_priority) VALUES (?,?,?)')->execute([$name, $desc ?: null, $prio]);
            }
            log_activity((int)$user['id'], 'category_save', $name);
            flash_set('success', 'Kategori disimpan.');
            redirect('admin/categories.php');
        }
        $_GET['edit'] = (string)$cid;   // tampilkan kembali form yang gagal
        $editRow = ['id' => $cid, 'name' => $name, 'description' => $desc, 'default_priority' => $prio];
    }

    if ($do === 'sla') {
        $resp = $_POST['response'] ?? [];
        $reso = $_POST['resolve'] ?? [];
        $vals = [];
        foreach (array_keys(PRIORITY_LABELS) as $p) {
            $r1 = filter_var($resp[$p] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 720]]);
            $r2 = filter_var($reso[$p] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 720]]);
            if ($r1 === false || $r2 === false) { $errors['sla'] = 'Isi jam dengan angka bulat 1–720.'; break; }
            if ($r2 < $r1) { $errors['sla'] = 'Batas penyelesaian tidak boleh lebih kecil dari batas respons.'; break; }
            $vals[$p] = [$r1, $r2];
        }
        if (!$errors) {
            $up = db()->prepare('UPDATE priority_sla SET response_hours = ?, resolve_hours = ? WHERE priority = ?');
            foreach ($vals as $p => [$r1, $r2]) { $up->execute([$r1, $r2, $p]); }
            log_activity((int)$user['id'], 'sla_update');
            flash_set('success', 'Aturan SLA diperbarui. Berlaku untuk tiket baru dan tiket yang prioritasnya diubah.');
            redirect('admin/categories.php');
        }
    }
}

$cats = db()->query(
    'SELECT c.id, c.name, c.description, c.default_priority, c.is_active,
            (SELECT COUNT(*) FROM tickets t WHERE t.category_id = c.id) AS n
       FROM categories c ORDER BY c.is_active DESC, c.name'
)->fetchAll();
$sla = db()->query("SELECT priority, response_hours, resolve_hours FROM priority_sla ORDER BY FIELD(priority,'low','medium','high','urgent')")->fetchAll();

$edit = $editRow ?? null;
if ($edit === null && isset($_GET['edit'])) {
    foreach ($cats as $c) { if ((int)$c['id'] === (int)$_GET['edit']) { $edit = $c; } }
}

$pageTitle = 'Kategori Tiket';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Kategori &amp; SLA</h1>
        <p class="page-sub">Kategori menentukan prioritas awal tiket. SLA menentukan batas waktu respons dan penyelesaian.</p>
    </div>
</div>

<div class="grid-2">
    <div>
        <section class="card">
            <div class="card-header"><h2>Daftar Kategori</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Kategori</th><th>Prioritas Awal</th><th>Tiket</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($cats as $c): ?>
                        <tr>
                            <td><strong><?= e($c['name']) ?></strong><?php if ($c['description']): ?><div class="text-muted small"><?= e($c['description']) ?></div><?php endif; ?></td>
                            <td><?= priority_badge($c['default_priority']) ?></td>
                            <td><?= (int)$c['n'] ?></td>
                            <td><?= active_badge((bool)$c['is_active']) ?></td>
                            <td class="nowrap">
                                <a class="btn btn-secondary btn-sm" href="<?= e(url('admin/categories.php?edit=' . (int)$c['id'])) ?>">Ubah</a>
                                <form class="inline-form" method="post" action="">
                                    <?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                    <button class="btn btn-ghost btn-sm" type="submit"><?= $c['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div>
        <section class="card">
            <div class="card-header"><h2><?= (int)($edit['id'] ?? 0) > 0 ? 'Ubah Kategori' : 'Tambah Kategori' ?></h2></div>
            <form class="card-body" method="post" action="" novalidate>
                <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
                <div class="form-group">
                    <label for="name">Nama</label>
                    <input class="input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" type="text" id="name" name="name" maxlength="80" value="<?= e($edit['name'] ?? '') ?>" required>
                    <?php if (isset($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="description">Deskripsi</label>
                    <input class="input<?= isset($errors['description']) ? ' is-invalid' : '' ?>" type="text" id="description" name="description" maxlength="255" value="<?= e($edit['description'] ?? '') ?>">
                    <?php if (isset($errors['description'])): ?><div class="field-error"><?= e($errors['description']) ?></div><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="default_priority">Prioritas Awal</label>
                    <select class="select" id="default_priority" name="default_priority">
                        <?php foreach (PRIORITY_LABELS as $k => $l): ?><option value="<?= e($k) ?>" <?= ($edit['default_priority'] ?? 'medium') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-actions" style="justify-content:flex-start">
                    <button class="btn btn-primary" type="submit">Simpan</button>
                    <?php if ((int)($edit['id'] ?? 0) > 0): ?><a class="btn btn-secondary" href="<?= e(url('admin/categories.php')) ?>">Batal</a><?php endif; ?>
                </div>
            </form>
        </section>

        <section class="card">
            <div class="card-header"><h2>Aturan SLA (jam)</h2></div>
            <form class="card-body" method="post" action="" novalidate>
                <?= csrf_field() ?><input type="hidden" name="do" value="sla">
                <?php if (isset($errors['sla'])): ?><div class="alert alert-error" role="alert"><?= icon('alert', 18) ?><span><?= e($errors['sla']) ?></span></div><?php endif; ?>
                <table class="table compact">
                    <thead><tr><th>Prioritas</th><th>Respons</th><th>Selesai</th></tr></thead>
                    <tbody>
                    <?php foreach ($sla as $s): ?>
                        <tr>
                            <td><?= priority_badge($s['priority']) ?></td>
                            <td><input class="input input-sm" type="number" min="1" max="720" name="response[<?= e($s['priority']) ?>]" value="<?= (int)($_POST['response'][$s['priority']] ?? $s['response_hours']) ?>"></td>
                            <td><input class="input input-sm" type="number" min="1" max="720" name="resolve[<?= e($s['priority']) ?>]" value="<?= (int)($_POST['resolve'][$s['priority']] ?? $s['resolve_hours']) ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="text-muted small" style="margin-top:12px">Berlaku untuk tiket baru dan tiket yang prioritasnya diubah atau dibuka kembali.</p>
                <button class="btn btn-primary" type="submit">Simpan SLA</button>
            </form>
        </section>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
