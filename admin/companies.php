<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin');
$errors = [];
$editRow = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $do = (string)($_POST['do'] ?? '');

    if ($do === 'toggle') {
        db()->prepare('UPDATE companies SET is_active = 1 - is_active WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        log_activity((int)$user['id'], 'company_toggle', '#' . (int)($_POST['id'] ?? 0));
        flash_set('success', 'Status DUDI diperbarui.');
        redirect('admin/companies.php');
    }

    if ($do === 'save') {
        $cid = (int)($_POST['id'] ?? 0);
        $f = [];
        foreach (['name', 'industry_field', 'address', 'city', 'contact_person', 'phone', 'email'] as $k) {
            $f[$k] = trim((string)($_POST[$k] ?? ''));
        }
        if (mb_strlen($f['name']) < 2 || mb_strlen($f['name']) > 150) { $errors['name'] = 'Nama harus 2–150 karakter.'; }
        if ($f['email'] !== '' && (!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($f['email']) > 120)) { $errors['email'] = 'Format email tidak valid.'; }
        if (!preg_match('/^[0-9+\-\s]{0,25}$/', $f['phone'])) { $errors['phone'] = 'Nomor telepon hanya boleh berisi angka, spasi, + dan -.'; }
        if (mb_strlen($f['industry_field']) > 100 || mb_strlen($f['address']) > 255 || mb_strlen($f['city']) > 80 || mb_strlen($f['contact_person']) > 120) {
            $errors['name'] = $errors['name'] ?? 'Salah satu isian terlalu panjang.';
        }
        if (!$errors) {
            $st = db()->prepare('SELECT 1 FROM companies WHERE name = ? AND id <> ?');
            $st->execute([$f['name'], $cid]);
            if ($st->fetchColumn()) { $errors['name'] = 'Nama DUDI sudah terdaftar.'; }
        }
        if (!$errors) {
            $v = [$f['name'], $f['industry_field'] ?: null, $f['address'] ?: null, $f['city'] ?: null,
                  $f['contact_person'] ?: null, $f['phone'] ?: null, $f['email'] ?: null];
            if ($cid > 0) {
                db()->prepare('UPDATE companies SET name=?, industry_field=?, address=?, city=?, contact_person=?, phone=?, email=? WHERE id=?')
                    ->execute(array_merge($v, [$cid]));
            } else {
                db()->prepare('INSERT INTO companies (name, industry_field, address, city, contact_person, phone, email) VALUES (?,?,?,?,?,?,?)')->execute($v);
            }
            log_activity((int)$user['id'], 'company_save', $f['name']);
            flash_set('success', 'Data DUDI disimpan.');
            redirect('admin/companies.php');
        }
        $editRow = array_merge(['id' => $cid], $f);
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$conds = ['1=1'];
$params = [];
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $conds[] = '(co.name LIKE ? OR co.city LIKE ? OR co.industry_field LIKE ?)';
    array_push($params, $like, $like, $like);
}
$where = implode(' AND ', $conds);

$st = db()->prepare("SELECT COUNT(*) FROM companies co WHERE $where");
$st->execute($params);
$pg = paginate((int)$st->fetchColumn(), (int)($_GET['page'] ?? 1), 10);

$st = db()->prepare(
    "SELECT co.*,
            (SELECT COUNT(*) FROM student_profiles sp WHERE sp.company_id = co.id) AS n_students,
            (SELECT COUNT(*) FROM mentor_profiles mp WHERE mp.company_id = co.id) AS n_mentors
       FROM companies co WHERE $where ORDER BY co.is_active DESC, co.name
      LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset']
);
$st->execute($params);
$rows = $st->fetchAll();

if ($editRow === null && isset($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM companies WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $editRow = $st->fetch() ?: null;
}
$activeQuery = array_filter(['q' => $q], static fn($v) => $v !== '');

$pageTitle = 'DUDI';
include __DIR__ . '/../includes/header.php';
$val = static fn(string $k): string => e((string)($editRow[$k] ?? ''));
?>
<div class="page-header">
    <div>
        <h1 class="page-title">DUDI (Dunia Usaha &amp; Dunia Industri)</h1>
        <p class="page-sub"><?= $pg['total'] ?> perusahaan mitra PKL.</p>
    </div>
</div>

<div class="grid-2 grid-wide-left">
    <div>
        <form class="filter-bar" method="get" action="">
            <div class="search-field"><?= icon('search', 18) ?>
                <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, kota, atau bidang…" aria-label="Cari DUDI"></div>
            <div class="filter-actions">
                <button class="btn btn-primary" type="submit">Cari</button>
                <?php if ($q !== ''): ?><a class="btn btn-secondary" href="<?= e(url('admin/companies.php')) ?>">Reset</a><?php endif; ?>
            </div>
        </form>
        <section class="card">
            <?php if (!$rows): ?>
                <div class="empty-state"><?= icon('building', 40) ?><h2>Tidak ada DUDI</h2><p>Tambahkan perusahaan mitra lewat formulir di samping.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Perusahaan</th><th>Kontak</th><th>Siswa</th><th>Mentor</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($rows as $c): ?>
                            <tr>
                                <td><strong><?= e($c['name']) ?></strong>
                                    <div class="text-muted small"><?= e(trim(($c['industry_field'] ?? '') . ($c['industry_field'] && $c['city'] ? ' · ' : '') . ($c['city'] ?? ''))) ?></div></td>
                                <td class="small"><?= e($c['contact_person'] ?? '') ?><div class="text-muted"><?= e($c['phone'] ?? '') ?></div></td>
                                <td><?= (int)$c['n_students'] ?></td>
                                <td><?= (int)$c['n_mentors'] ?></td>
                                <td><?= active_badge((bool)$c['is_active']) ?></td>
                                <td class="nowrap">
                                    <a class="btn btn-secondary btn-sm" href="<?= e(url('admin/companies.php?edit=' . (int)$c['id'])) ?>">Ubah</a>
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
                <div class="card-footer table-foot">
                    <span class="text-muted small">Menampilkan <?= $pg['offset'] + 1 ?>–<?= $pg['offset'] + count($rows) ?> dari <?= $pg['total'] ?></span>
                    <?= pagination_html($pg, $activeQuery, url('admin/companies.php')) ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <section class="card">
        <div class="card-header"><h2><?= (int)($editRow['id'] ?? 0) > 0 ? 'Ubah DUDI' : 'Tambah DUDI' ?></h2></div>
        <form class="card-body" method="post" action="" novalidate>
            <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)($editRow['id'] ?? 0) ?>">
            <div class="form-group">
                <label for="name">Nama Perusahaan</label>
                <input class="input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" type="text" id="name" name="name" maxlength="150" value="<?= $val('name') ?>" required>
                <?php if (isset($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
            </div>
            <div class="form-group"><label for="industry_field">Bidang Usaha</label>
                <input class="input" type="text" id="industry_field" name="industry_field" maxlength="100" value="<?= $val('industry_field') ?>"></div>
            <div class="form-group"><label for="address">Alamat</label>
                <input class="input" type="text" id="address" name="address" maxlength="255" value="<?= $val('address') ?>"></div>
            <div class="form-row">
                <div class="form-group"><label for="city">Kota</label>
                    <input class="input" type="text" id="city" name="city" maxlength="80" value="<?= $val('city') ?>"></div>
                <div class="form-group"><label for="contact_person">Narahubung</label>
                    <input class="input" type="text" id="contact_person" name="contact_person" maxlength="120" value="<?= $val('contact_person') ?>"></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label for="phone">Telepon</label>
                    <input class="input<?= isset($errors['phone']) ? ' is-invalid' : '' ?>" type="text" id="phone" name="phone" maxlength="25" value="<?= $val('phone') ?>">
                    <?php if (isset($errors['phone'])): ?><div class="field-error"><?= e($errors['phone']) ?></div><?php endif; ?></div>
                <div class="form-group"><label for="email">Email</label>
                    <input class="input<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" maxlength="120" value="<?= $val('email') ?>">
                    <?php if (isset($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?></div>
            </div>
            <div class="form-actions" style="justify-content:flex-start">
                <button class="btn btn-primary" type="submit">Simpan</button>
                <?php if ((int)($editRow['id'] ?? 0) > 0): ?><a class="btn btn-secondary" href="<?= e(url('admin/companies.php')) ?>">Batal</a><?php endif; ?>
            </div>
        </form>
    </section>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
