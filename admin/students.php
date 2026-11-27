<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin');

$q       = trim((string)($_GET['q'] ?? ''));
$company = (int)($_GET['company'] ?? 0);
$teacher = (int)($_GET['teacher'] ?? 0);
$unplaced = ($_GET['unplaced'] ?? '') === '1';

$conds = ['u.is_active = 1'];
$params = [];
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $conds[] = '(u.name LIKE ? OR sp.nis LIKE ? OR sp.class_name LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($company > 0) { $conds[] = 'sp.company_id = ?'; $params[] = $company; }
if ($teacher > 0) { $conds[] = 'sp.teacher_id = ?'; $params[] = $teacher; }
if ($unplaced)    { $conds[] = '(sp.company_id IS NULL OR sp.teacher_id IS NULL)'; }
$where = implode(' AND ', $conds);

$from = 'FROM users u
           JOIN student_profiles sp ON sp.user_id = u.id
      LEFT JOIN majors m   ON m.id = sp.major_id
      LEFT JOIN companies co ON co.id = sp.company_id
      LEFT JOIN users tu   ON tu.id = sp.teacher_id
      LEFT JOIN users mu   ON mu.id = sp.mentor_id';

$st = db()->prepare("SELECT COUNT(*) $from WHERE $where");
$st->execute($params);
$pg = paginate((int)$st->fetchColumn(), (int)($_GET['page'] ?? 1), 10);

$st = db()->prepare(
    "SELECT u.id, u.name, sp.nis, sp.class_name, sp.pkl_start, sp.pkl_end, m.name AS major,
            co.name AS company, tu.name AS teacher, mu.name AS mentor
       $from WHERE $where ORDER BY u.name
      LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset']
);
$st->execute($params);
$rows = $st->fetchAll();

$companies = db()->query('SELECT id, name FROM companies ORDER BY name')->fetchAll();
$teachers  = db()->query("SELECT u.id, u.name FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'teacher' AND u.is_active = 1 ORDER BY u.name")->fetchAll();

$filtered    = $q !== '' || $company > 0 || $teacher > 0 || $unplaced;
$activeQuery = array_filter(['q' => $q, 'company' => $company ?: '', 'teacher' => $teacher ?: '', 'unplaced' => $unplaced ? '1' : ''], static fn($v) => $v !== '');

$pageTitle = 'Siswa & Penempatan';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Siswa &amp; Penempatan PKL</h1>
        <p class="page-sub"><?= $pg['total'] ?> siswa aktif<?= $filtered ? ' sesuai filter' : '' ?>. Penempatan menentukan guru pembimbing otomatis pada tiket baru.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('admin/user_form.php')) ?>"><?= icon('plus', 18) ?> Tambah Siswa</a>
    </div>
</div>

<form class="filter-bar" method="get" action="">
    <div class="search-field">
        <?= icon('search', 18) ?>
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, NIS, atau kelas…" aria-label="Cari siswa">
    </div>
    <select class="select" name="company" aria-label="DUDI">
        <option value="">Semua DUDI</option>
        <?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $company === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </select>
    <select class="select" name="teacher" aria-label="Guru pembimbing">
        <option value="">Semua guru</option>
        <?php foreach ($teachers as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $teacher === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
    </select>
    <div class="filter-checks"><label class="check"><input type="checkbox" name="unplaced" value="1" <?= $unplaced ? 'checked' : '' ?>> Belum lengkap penempatannya</label></div>
    <div class="filter-actions">
        <button class="btn btn-primary" type="submit">Terapkan</button>
        <?php if ($filtered): ?><a class="btn btn-secondary" href="<?= e(url('admin/students.php')) ?>">Reset</a><?php endif; ?>
    </div>
</form>

<section class="card">
    <?php if (!$rows): ?>
        <div class="empty-state"><?= icon('student', 40) ?><h2>Tidak ada siswa yang cocok</h2><p>Coba ubah atau reset filter.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Siswa</th><th>Tempat PKL</th><th>Guru Pembimbing</th><th>Pembimbing Industri</th><th>Periode</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <strong><?= e($r['name']) ?></strong>
                            <div class="text-muted small"><?= e($r['nis']) ?><?= $r['class_name'] ? ' · ' . e($r['class_name']) : '' ?><?= $r['major'] ? ' · ' . e($r['major']) : '' ?></div>
                        </td>
                        <td><?= $r['company'] ? e($r['company']) : '<span class="badge badge-priority-high">Belum ditempatkan</span>' ?></td>
                        <td><?= $r['teacher'] ? e($r['teacher']) : '<span class="badge badge-priority-high">Belum ada</span>' ?></td>
                        <td><?= $r['mentor'] ? e($r['mentor']) : '<span class="text-muted">-</span>' ?></td>
                        <td class="nowrap small"><?= $r['pkl_start'] ? e(fmt_date($r['pkl_start'], false)) . ' – ' . e(fmt_date($r['pkl_end'], false)) : '<span class="text-muted">-</span>' ?></td>
                        <td class="nowrap"><a class="btn btn-secondary btn-sm" href="<?= e(url('admin/student_form.php?id=' . (int)$r['id'])) ?>">Atur Penempatan</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer table-foot">
            <span class="text-muted small">Menampilkan <?= $pg['offset'] + 1 ?>–<?= $pg['offset'] + count($rows) ?> dari <?= $pg['total'] ?> siswa</span>
            <?= pagination_html($pg, $activeQuery, url('admin/students.php')) ?>
        </div>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/../includes/footer.php'; ?>
