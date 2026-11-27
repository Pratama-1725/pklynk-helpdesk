<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
[$scope, $scopeParams] = ticket_scope($user);

// ---- Filter dari query string (divalidasi) ----
$q        = trim((string)($_GET['q'] ?? ''));
$status   = (string)($_GET['status'] ?? '');
$priority = (string)($_GET['priority'] ?? '');
$catId    = (int)($_GET['category'] ?? 0);
$mine     = is_staff($user) && ($_GET['mine'] ?? '') === '1';
$overdue  = ($_GET['sla'] ?? '') === 'overdue';
if (!isset(STATUS_LABELS[$status]))     { $status = ''; }
if (!isset(PRIORITY_LABELS[$priority])) { $priority = ''; }

$conds  = [$scope];
$params = $scopeParams;

if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $conds[] = '(t.ticket_no LIKE ? OR t.subject LIKE ? OR t.description LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($status !== '')   { $conds[] = 't.status = ?';      $params[] = $status; }
if ($priority !== '') { $conds[] = 't.priority = ?';    $params[] = $priority; }
if ($catId > 0)       { $conds[] = 't.category_id = ?'; $params[] = $catId; }
if ($mine)            { $conds[] = 't.assigned_to = ?'; $params[] = $user['id']; }
if ($overdue)         { $conds[] = "t.status IN ('open','in_progress') AND t.due_at < NOW()"; }
$where = implode(' AND ', $conds);

// ---- Hitung & ambil data ----
$st = db()->prepare("SELECT COUNT(*) FROM tickets t WHERE $where");
$st->execute($params);
$pg = paginate((int)$st->fetchColumn(), (int)($_GET['page'] ?? 1), 10);

$st = db()->prepare(
    "SELECT t.id, t.ticket_no, t.subject, t.priority, t.status, t.due_at, t.resolved_at, t.closed_at, t.created_at,
            c.name AS category, ru.name AS requester, au.name AS assignee
       FROM tickets t
       JOIN categories c ON c.id = t.category_id
       JOIN users ru ON ru.id = t.requester_id
  LEFT JOIN users au ON au.id = t.assigned_to
      WHERE $where
      ORDER BY t.created_at DESC, t.id DESC
      LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset']
);
$st->execute($params);
$rows = $st->fetchAll();

$categories = ticket_categories();
$filtered   = $q !== '' || $status !== '' || $priority !== '' || $catId > 0 || $mine || $overdue;
$activeQuery = array_filter([
    'q' => $q, 'status' => $status, 'priority' => $priority,
    'category' => $catId ?: '', 'mine' => $mine ? '1' : '', 'sla' => $overdue ? 'overdue' : '',
], static fn($v) => $v !== '');

$pageTitle = 'Tiket';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Daftar Tiket</h1>
        <p class="page-sub"><?= $pg['total'] ?> tiket<?= $filtered ? ' sesuai filter' : '' ?>.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('tickets/create.php')) ?>"><?= icon('plus', 18) ?> Buat Tiket</a>
    </div>
</div>

<form class="filter-bar" method="get" action="">
    <div class="search-field">
        <?= icon('search', 18) ?>
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nomor, subjek, atau isi tiket…" aria-label="Cari tiket">
    </div>
    <select class="select" name="status" aria-label="Status">
        <option value="">Semua status</option>
        <?php foreach (STATUS_LABELS as $k => $l): ?>
            <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="select" name="priority" aria-label="Prioritas">
        <option value="">Semua prioritas</option>
        <?php foreach (PRIORITY_LABELS as $k => $l): ?>
            <option value="<?= e($k) ?>" <?= $priority === $k ? 'selected' : '' ?>><?= e($l) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="select" name="category" aria-label="Kategori">
        <option value="">Semua kategori</option>
        <?php foreach ($categories as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $catId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="filter-checks">
        <?php if (is_staff($user)): ?>
            <label class="check"><input type="checkbox" name="mine" value="1" <?= $mine ? 'checked' : '' ?>> Ditugaskan ke saya</label>
        <?php endif; ?>
        <label class="check"><input type="checkbox" name="sla" value="overdue" <?= $overdue ? 'checked' : '' ?>> Melewati SLA</label>
    </div>
    <div class="filter-actions">
        <button class="btn btn-primary" type="submit">Terapkan</button>
        <?php if ($filtered): ?><a class="btn btn-secondary" href="<?= e(url('tickets/index.php')) ?>">Reset</a><?php endif; ?>
    </div>
</form>

<section class="card">
    <?php if (!$rows): ?>
        <div class="empty-state">
            <?= icon('ticket', 40) ?>
            <h2><?= $filtered ? 'Tidak ada tiket yang cocok' : 'Belum ada tiket' ?></h2>
            <p><?= $filtered ? 'Coba ubah atau reset filter pencarian.' : 'Buat tiket pertama untuk melaporkan kendala PKL.' ?></p>
            <?php if (!$filtered): ?><a class="btn btn-primary" href="<?= e(url('tickets/create.php')) ?>">Buat Tiket</a><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>No. Tiket</th><th>Subjek</th><th>Prioritas</th><th>Status</th><th>Penanggung Jawab</th><th>SLA</th><th>Dibuat</th></tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $t): [$slaText, $slaCls] = sla_label($t); ?>
                    <tr>
                        <td class="nowrap"><code><?= e($t['ticket_no']) ?></code></td>
                        <td class="cell-subject">
                            <a class="link strong" href="<?= e(url('tickets/view.php?id=' . (int)$t['id'])) ?>"><?= e($t['subject']) ?></a>
                            <div class="text-muted small"><?= e($t['category']) ?> · oleh <?= e($t['requester']) ?></div>
                        </td>
                        <td><?= priority_badge($t['priority']) ?></td>
                        <td><?= status_badge($t['status']) ?></td>
                        <td><?= $t['assignee'] ? e($t['assignee']) : '<span class="text-muted">Belum ditugaskan</span>' ?></td>
                        <td class="nowrap small <?= e($slaCls) ?>"><?= e($slaText) ?></td>
                        <td class="nowrap"><?= e(fmt_date($t['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer table-foot">
            <span class="text-muted small">
                Menampilkan <?= $pg['offset'] + 1 ?>–<?= $pg['offset'] + count($rows) ?> dari <?= $pg['total'] ?> tiket
            </span>
            <?= pagination_html($pg, $activeQuery, url('tickets/index.php')) ?>
        </div>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/../includes/footer.php'; ?>
