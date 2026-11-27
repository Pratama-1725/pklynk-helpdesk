<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin', 'teacher');
[$scope, $scopeParams] = crm_scope($user);

$q    = trim((string)($_GET['q'] ?? ''));
$type = (string)($_GET['type'] ?? '');
if (!isset(CONTACT_TYPES[$type])) {
    $type = '';
}

$conds  = [$scope];
$params = $scopeParams;
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $conds[] = '(c.name LIKE ? OR c.organization LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($type !== '') {
    $conds[] = 'c.contact_type = ?';
    $params[] = $type;
}
$where = implode(' AND ', $conds);

$st = db()->prepare("SELECT COUNT(*) FROM contacts c WHERE $where");
$st->execute($params);
$pg = paginate((int)$st->fetchColumn(), (int)($_GET['page'] ?? 1), 10);

$st = db()->prepare(
    "SELECT c.id, c.name, c.contact_type, c.organization, c.position, c.email, c.phone,
            (SELECT MAX(i.interaction_at) FROM interactions i WHERE i.contact_id = c.id) AS last_at,
            (SELECT COUNT(*) FROM interactions i WHERE i.contact_id = c.id) AS cnt
       FROM contacts c
      WHERE $where
      ORDER BY c.name
      LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset']
);
$st->execute($params);
$rows = $st->fetchAll();

$filtered    = $q !== '' || $type !== '';
$activeQuery = array_filter(['q' => $q, 'type' => $type], static fn($v) => $v !== '');

$pageTitle = 'Kontak & Interaksi';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Kontak &amp; Interaksi</h1>
        <p class="page-sub"><?= $pg['total'] ?> kontak<?= $filtered ? ' sesuai filter' : '' ?>. Catat siapa dihubungi, kapan, dan hasilnya.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('crm/contact_form.php')) ?>"><?= icon('plus', 18) ?> Tambah Kontak</a>
    </div>
</div>

<form class="filter-bar" method="get" action="">
    <div class="search-field">
        <?= icon('search', 18) ?>
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, instansi, email, atau telepon…" aria-label="Cari kontak">
    </div>
    <select class="select" name="type" aria-label="Jenis kontak">
        <option value="">Semua jenis</option>
        <?php foreach (CONTACT_TYPES as $k => $l): ?>
            <option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="filter-actions">
        <button class="btn btn-primary" type="submit">Terapkan</button>
        <?php if ($filtered): ?><a class="btn btn-secondary" href="<?= e(url('crm/contacts.php')) ?>">Reset</a><?php endif; ?>
    </div>
</form>

<section class="card">
    <?php if (!$rows): ?>
        <div class="empty-state">
            <?= icon('contact', 40) ?>
            <h2><?= $filtered ? 'Tidak ada kontak yang cocok' : 'Belum ada kontak' ?></h2>
            <p><?= $filtered ? 'Coba ubah atau reset filter pencarian.' : 'Tambahkan kontak siswa, pembimbing DUDI, atau pihak sekolah.' ?></p>
            <?php if (!$filtered): ?><a class="btn btn-primary" href="<?= e(url('crm/contact_form.php')) ?>">Tambah Kontak</a><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Nama</th><th>Jenis</th><th>Kontak</th><th>Interaksi</th><th>Terakhir</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $c): ?>
                    <tr>
                        <td class="cell-subject">
                            <a class="link strong" href="<?= e(url('crm/contact_view.php?id=' . (int)$c['id'])) ?>"><?= e($c['name']) ?></a>
                            <div class="text-muted small"><?= e(trim(($c['position'] ?? '') . ($c['position'] && $c['organization'] ? ' · ' : '') . ($c['organization'] ?? ''))) ?></div>
                        </td>
                        <td><?= contact_badge($c['contact_type']) ?></td>
                        <td class="small">
                            <?= $c['phone'] ? e($c['phone']) : '' ?>
                            <?php if ($c['email']): ?><div class="text-muted"><?= e($c['email']) ?></div><?php endif; ?>
                        </td>
                        <td><?= (int)$c['cnt'] ?></td>
                        <td class="nowrap"><?= $c['last_at'] ? e(fmt_date($c['last_at'])) : '<span class="text-muted">Belum ada</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer table-foot">
            <span class="text-muted small">Menampilkan <?= $pg['offset'] + 1 ?>–<?= $pg['offset'] + count($rows) ?> dari <?= $pg['total'] ?> kontak</span>
            <?= pagination_html($pg, $activeQuery, url('crm/contacts.php')) ?>
        </div>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/../includes/footer.php'; ?>
