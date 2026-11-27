<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin', 'teacher');
$r = report_filters($user);
['where' => $where, 'params' => $params, 'f' => $f] = $r;

// ---- Ringkasan ----
$st = db()->prepare(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(t.status IN ('resolved','closed')), 0) AS done,
            AVG(CASE WHEN t.first_response_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.first_response_at) END) AS avg_resp,
            AVG(CASE WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at) END) AS avg_res,
            COALESCE(SUM(CASE WHEN t.resolved_at IS NOT NULL AND t.due_at IS NOT NULL AND t.resolved_at <= t.due_at THEN 1 ELSE 0 END), 0) AS sla_ok,
            COALESCE(SUM(CASE WHEN t.resolved_at IS NOT NULL AND t.due_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS sla_n
       FROM tickets t WHERE $where"
);
$st->execute($params);
$sum = $st->fetch();
$total = (int)$sum['total'];
$fmtMin = static fn($m): string => $m === null ? '-' : fmt_duration((int)round((float)$m * 60));
$slaPct = (int)$sum['sla_n'] > 0 ? round((int)$sum['sla_ok'] / (int)$sum['sla_n'] * 100) . '%' : '-';

// ---- Rincian (label, jumlah) ----
$group = static function (string $sql, array $extra = []) use ($params): array {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
};
$byStatus = $group("SELECT t.status AS k, COUNT(*) AS n FROM tickets t WHERE $where GROUP BY t.status");
$byPrio   = $group("SELECT t.priority AS k, COUNT(*) AS n FROM tickets t WHERE $where GROUP BY t.priority");
$byCat    = $group("SELECT c.name AS k, COUNT(*) AS n FROM tickets t JOIN categories c ON c.id = t.category_id WHERE $where GROUP BY c.id, c.name ORDER BY n DESC, c.name");
$byStaff  = $group("SELECT COALESCE(au.name, 'Belum ditugaskan') AS k, COUNT(*) AS n,
                           SUM(t.status IN ('resolved','closed')) AS done
                      FROM tickets t LEFT JOIN users au ON au.id = t.assigned_to
                     WHERE $where GROUP BY au.id, au.name ORDER BY n DESC");
$byComp   = $group("SELECT COALESCE(co.name, 'Tanpa DUDI') AS k, COUNT(*) AS n
                      FROM tickets t LEFT JOIN companies co ON co.id = t.company_id
                     WHERE $where GROUP BY co.id, co.name ORDER BY n DESC LIMIT 10");

$mapOrder = static function (array $rows, array $labels): array {
    $by = array_column($rows, 'n', 'k');
    $out = [];
    foreach ($labels as $k => $l) { $out[] = ['k' => $l, 'n' => (int)($by[$k] ?? 0)]; }
    return $out;
};
$byStatus = $mapOrder($byStatus, STATUS_LABELS);
$byPrio   = $mapOrder($byPrio, PRIORITY_LABELS);

$categories = ticket_categories();
$companies  = db()->query('SELECT id, name FROM companies ORDER BY name')->fetchAll();
$qs = http_build_query(array_filter($f, static fn($v) => $v !== ''));

/** Tabel rincian dengan batang proporsi */
$table = static function (string $title, array $rows, int $total, bool $showDone = false): void {
    echo '<section class="card"><div class="card-header"><h2>' . e($title) . '</h2></div>';
    if (!$rows || $total === 0) {
        echo '<div class="empty-state small-pad"><p>Belum ada data pada rentang ini.</p></div></section>';
        return;
    }
    echo '<div class="table-wrap"><table class="table compact"><thead><tr><th>' . e('Kelompok') . '</th><th>Jumlah</th>'
       . ($showDone ? '<th>Selesai</th>' : '') . '<th class="bar-col">Porsi</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $pct = (int)round((int)$row['n'] / $total * 100);
        echo '<tr><td>' . e((string)$row['k']) . '</td><td>' . (int)$row['n'] . '</td>'
           . ($showDone ? '<td>' . (int)($row['done'] ?? 0) . '</td>' : '')
           . '<td class="bar-col"><div class="bar"><span style="width:' . $pct . '%"></span></div><small>' . $pct . '%</small></td></tr>';
    }
    echo '</tbody></table></div></section>';
};

$pageTitle = 'Laporan';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Laporan Tiket</h1>
        <p class="page-sub">Periode <?= e(fmt_date($f['from'], false)) ?> – <?= e(fmt_date($f['to'], false)) ?> · <?= $total ?> tiket dibuat pada rentang ini.</p>
    </div>
    <div class="page-actions no-print">
        <a class="btn btn-secondary" href="<?= e(url('reports/export_csv.php?' . $qs)) ?>"><?= icon('file', 18) ?> Ekspor CSV</a>
        <button class="btn btn-secondary" type="button" data-print><?= icon('chart', 18) ?> Cetak / PDF</button>
    </div>
</div>

<form class="filter-bar no-print" method="get" action="">
    <div class="field-inline"><label for="from">Dari</label><input class="input" type="date" id="from" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field-inline"><label for="to">Sampai</label><input class="input" type="date" id="to" name="to" value="<?= e($f['to']) ?>"></div>
    <select class="select" name="status" aria-label="Status">
        <option value="">Semua status</option>
        <?php foreach (STATUS_LABELS as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <select class="select" name="priority" aria-label="Prioritas">
        <option value="">Semua prioritas</option>
        <?php foreach (PRIORITY_LABELS as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['priority'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <select class="select" name="category" aria-label="Kategori">
        <option value="">Semua kategori</option>
        <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$f['category'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </select>
    <select class="select" name="company" aria-label="DUDI">
        <option value="">Semua DUDI</option>
        <?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$f['company'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </select>
    <div class="filter-actions">
        <button class="btn btn-primary" type="submit">Terapkan</button>
        <a class="btn btn-secondary" href="<?= e(url('reports/index.php')) ?>">Reset</a>
    </div>
</form>

<div class="stat-grid report-stats">
    <div class="stat-card"><div class="stat-icon tone-slate"><?= icon('ticket') ?></div><div><div class="stat-label">Total Tiket</div><div class="stat-value sm"><?= $total ?></div></div></div>
    <div class="stat-card"><div class="stat-icon tone-green"><?= icon('check') ?></div><div><div class="stat-label">Selesai / Ditutup</div><div class="stat-value sm"><?= (int)$sum['done'] ?></div></div></div>
    <div class="stat-card"><div class="stat-icon tone-blue"><?= icon('clock') ?></div><div><div class="stat-label">Rata-rata Respons</div><div class="stat-value sm"><?= e($fmtMin($sum['avg_resp'])) ?></div></div></div>
    <div class="stat-card"><div class="stat-icon tone-amber"><?= icon('clock') ?></div><div><div class="stat-label">Rata-rata Penyelesaian</div><div class="stat-value sm"><?= e($fmtMin($sum['avg_res'])) ?></div></div></div>
    <div class="stat-card"><div class="stat-icon tone-green"><?= icon('chart') ?></div><div><div class="stat-label">Tepat Waktu (SLA)</div><div class="stat-value sm"><?= e((string)$slaPct) ?></div></div></div>
</div>

<div class="grid-2">
    <?php $table('Berdasarkan Status', $byStatus, $total); ?>
    <?php $table('Berdasarkan Prioritas', $byPrio, $total); ?>
    <?php $table('Berdasarkan Kategori', $byCat, $total); ?>
    <?php $table('Berdasarkan DUDI (10 teratas)', $byComp, $total); ?>
</div>
<div style="margin-top:24px">
    <?php $table('Beban Penanggung Jawab', $byStaff, $total, true); ?>
</div>
<p class="text-muted small no-print">Untuk daftar tiket lengkap per baris, gunakan Ekspor CSV. Filter yang sama ikut terbawa.</p>
<?php include __DIR__ . '/../includes/footer.php'; ?>
