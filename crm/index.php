<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
[$where, $params] = ticket_scope($user);
$staff = is_staff($user);

// ---- Jumlah tiket per status ----
$st = db()->prepare("SELECT t.status, COUNT(*) AS c FROM tickets t WHERE $where GROUP BY t.status");
$st->execute($params);
$count = ['open' => 0, 'in_progress' => 0, 'resolved' => 0, 'closed' => 0];
foreach ($st->fetchAll() as $r) {
    $count[$r['status']] = (int)$r['c'];
}
$total = array_sum($count);

// ---- Tiket yang melewati batas SLA ----
$st = db()->prepare("SELECT COUNT(*) FROM tickets t WHERE $where AND t.status IN ('open','in_progress') AND t.due_at < NOW()");
$st->execute($params);
$overdue = (int)$st->fetchColumn();

// ---- Rata-rata waktu respons pertama & kepatuhan SLA ----
$st = db()->prepare("SELECT AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.first_response_at)) FROM tickets t
                      WHERE $where AND t.first_response_at IS NOT NULL");
$st->execute($params);
$avgMin = $st->fetchColumn();
$avgResponse = $avgMin !== null && $avgMin !== false ? fmt_duration((int)round((float)$avgMin * 60)) : '-';

$st = db()->prepare("SELECT COALESCE(SUM(t.resolved_at <= t.due_at), 0) AS ok, COUNT(*) AS n FROM tickets t
                      WHERE $where AND t.status IN ('resolved','closed') AND t.resolved_at IS NOT NULL AND t.due_at IS NOT NULL");
$st->execute($params);
$sla = $st->fetch();
$slaPct = (int)$sla['n'] > 0 ? (int)round((int)$sla['ok'] / (int)$sla['n'] * 100) . '%' : '-';

// ---- Data grafik ----
$st = db()->prepare("SELECT t.priority, COUNT(*) AS c FROM tickets t WHERE $where GROUP BY t.priority");
$st->execute($params);
$prio = array_fill_keys(array_keys(PRIORITY_LABELS), 0);
foreach ($st->fetchAll() as $r) {
    $prio[$r['priority']] = (int)$r['c'];
}

$st = db()->prepare(
    "SELECT c.name, COUNT(*) AS n FROM tickets t JOIN categories c ON c.id = t.category_id
      WHERE $where GROUP BY c.id, c.name ORDER BY n DESC, c.name LIMIT 6"
);
$st->execute($params);
$cats = $st->fetchAll();

$bln = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $ts = strtotime("-$i days");
    $days[date('Y-m-d', $ts)] = date('j', $ts) . ' ' . $bln[(int)date('n', $ts)];
}
$created = array_fill_keys(array_keys($days), 0);
$solved  = array_fill_keys(array_keys($days), 0);

$st = db()->prepare("SELECT DATE(t.created_at) AS d, COUNT(*) AS n FROM tickets t
                      WHERE $where AND t.created_at >= (CURDATE() - INTERVAL 13 DAY) GROUP BY DATE(t.created_at)");
$st->execute($params);
foreach ($st->fetchAll() as $r) {
    if (isset($created[$r['d']])) { $created[$r['d']] = (int)$r['n']; }
}
$st = db()->prepare("SELECT DATE(t.resolved_at) AS d, COUNT(*) AS n FROM tickets t
                      WHERE $where AND t.resolved_at >= (CURDATE() - INTERVAL 13 DAY) GROUP BY DATE(t.resolved_at)");
$st->execute($params);
foreach ($st->fetchAll() as $r) {
    if (isset($solved[$r['d']])) { $solved[$r['d']] = (int)$r['n']; }
}

$chartData = [
    'status'   => ['labels' => array_values(STATUS_LABELS), 'values' => array_values($count)],
    'priority' => ['labels' => array_values(PRIORITY_LABELS), 'values' => array_values($prio)],
    'category' => ['labels' => array_column($cats, 'name'), 'values' => array_map('intval', array_column($cats, 'n'))],
    'trend'    => ['labels' => array_values($days), 'created' => array_values($created), 'resolved' => array_values($solved)],
];

// ---- Tiket terbaru ----
$st = db()->prepare(
    "SELECT t.id, t.ticket_no, t.subject, t.priority, t.status, t.created_at,
            c.name AS category, u.name AS requester
       FROM tickets t
       JOIN categories c ON c.id = t.category_id
       JOIN users u      ON u.id = t.requester_id
      WHERE $where
      ORDER BY t.created_at DESC
      LIMIT 5"
);
$st->execute($params);
$recent = $st->fetchAll();

// ---- Interaksi CRM terbaru (staf) ----
$recentInt = [];
if ($staff) {
    [$cWhere, $cParams] = crm_scope($user);
    $st = db()->prepare(
        "SELECT i.type, i.subject, i.interaction_at, c.id AS contact_id, c.name AS contact_name
           FROM interactions i JOIN contacts c ON c.id = i.contact_id
          WHERE $cWhere ORDER BY i.interaction_at DESC, i.id DESC LIMIT 5"
    );
    $st->execute($cParams);
    $recentInt = $st->fetchAll();
}

$subtitle = [
    'admin'   => 'Ringkasan seluruh tiket helpdesk PKL.',
    'teacher' => 'Ringkasan tiket siswa bimbingan Anda.',
    'student' => 'Ringkasan tiket yang Anda buat.',
    'mentor'  => 'Ringkasan tiket terkait perusahaan Anda.',
][$user['role']] ?? '';

$pageTitle = 'Dashboard';
$pageScripts = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.js'];
$pageAssetScripts = ['js/charts.js'];
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Halo, <?= e(explode(' ', $user['name'])[0]) ?> 👋</h1>
        <p class="page-sub"><?= e($subtitle) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('tickets/create.php')) ?>"><?= icon('plus', 18) ?> Buat Tiket</a>
    </div>
</div>

<div class="stat-grid">
    <a class="stat-card stat-link" href="<?= e(url('tickets/index.php?status=open')) ?>">
        <div class="stat-icon tone-blue"><?= icon('inbox') ?></div>
        <div><div class="stat-label">Open</div><div class="stat-value"><?= $count['open'] ?></div></div>
    </a>
    <a class="stat-card stat-link" href="<?= e(url('tickets/index.php?status=in_progress')) ?>">
        <div class="stat-icon tone-amber"><?= icon('clock') ?></div>
        <div><div class="stat-label">In Progress</div><div class="stat-value"><?= $count['in_progress'] ?></div></div>
    </a>
    <a class="stat-card stat-link" href="<?= e(url('tickets/index.php?status=resolved')) ?>">
        <div class="stat-icon tone-green"><?= icon('check') ?></div>
        <div><div class="stat-label">Resolved</div><div class="stat-value"><?= $count['resolved'] ?></div></div>
    </a>
    <a class="stat-card stat-link" href="<?= e(url('tickets/index.php?sla=overdue')) ?>">
        <div class="stat-icon tone-red"><?= icon('alert') ?></div>
        <div><div class="stat-label">Melewati SLA</div><div class="stat-value"><?= $overdue ?></div></div>
    </a>
</div>

<div class="stat-grid three">
    <div class="stat-card">
        <div class="stat-icon tone-slate"><?= icon('ticket') ?></div>
        <div><div class="stat-label">Total Tiket</div><div class="stat-value"><?= $total ?></div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon tone-blue"><?= icon('clock') ?></div>
        <div><div class="stat-label">Rata-rata Respons Pertama</div><div class="stat-value sm"><?= e($avgResponse) ?></div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon tone-green"><?= icon('chart') ?></div>
        <div><div class="stat-label">Selesai Tepat Waktu (SLA)</div><div class="stat-value sm"><?= e($slaPct) ?></div></div>
    </div>
</div>

<script type="application/json" id="dashboard-data"><?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<div class="chart-grid">
    <section class="card chart-card col-span-2">
        <div class="card-header"><h2>Tiket 14 Hari Terakhir</h2><span class="text-muted small">Dibuat vs diselesaikan</span></div>
        <div class="card-body"><div class="chart-box"><canvas id="chartTrend" role="img" aria-label="Grafik garis tiket dibuat dan diselesaikan 14 hari terakhir"></canvas></div></div>
    </section>
    <section class="card chart-card">
        <div class="card-header"><h2>Status Tiket</h2></div>
        <div class="card-body"><div class="chart-box"><canvas id="chartStatus" role="img" aria-label="Grafik donat tiket per status"></canvas></div></div>
    </section>
    <section class="card chart-card">
        <div class="card-header"><h2>Prioritas Tiket</h2></div>
        <div class="card-body"><div class="chart-box"><canvas id="chartPriority" role="img" aria-label="Grafik batang tiket per prioritas"></canvas></div></div>
    </section>
    <section class="card chart-card col-span-2">
        <div class="card-header"><h2>Kategori Terbanyak</h2></div>
        <div class="card-body"><div class="chart-box"><canvas id="chartCategory" role="img" aria-label="Grafik batang tiket per kategori"></canvas></div></div>
    </section>
</div>

<section class="card">
    <div class="card-header">
        <h2>Tiket Terbaru</h2>
        <a class="link" href="<?= e(url('tickets/index.php')) ?>">Lihat semua</a>
    </div>
    <?php if (!$recent): ?>
        <div class="empty-state">
            <?= icon('ticket', 40) ?>
            <h2>Belum ada tiket</h2>
            <p>Tiket yang dibuat akan tampil di sini.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>No. Tiket</th><th>Subjek</th><th>Kategori</th><th>Prioritas</th><th>Status</th><th>Dibuat</th></tr>
                </thead>
                <tbody>
                <?php foreach ($recent as $t): ?>
                    <tr>
                        <td><code><?= e($t['ticket_no']) ?></code></td>
                        <td>
                            <a class="link strong" href="<?= e(url('tickets/view.php?id=' . (int)$t['id'])) ?>"><?= e($t['subject']) ?></a>
                            <div class="text-muted small">oleh <?= e($t['requester']) ?></div>
                        </td>
                        <td><?= e($t['category']) ?></td>
                        <td><?= priority_badge($t['priority']) ?></td>
                        <td><?= status_badge($t['status']) ?></td>
                        <td class="nowrap"><?= e(fmt_date($t['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($staff): ?>
<section class="card">
    <div class="card-header">
        <h2>Interaksi Terbaru</h2>
        <a class="link" href="<?= e(url('crm/contacts.php')) ?>">Buka CRM</a>
    </div>
    <?php if (!$recentInt): ?>
        <div class="empty-state"><?= icon('chat', 40) ?><h2>Belum ada interaksi</h2><p>Catat komunikasi dengan siswa, guru, atau DUDI di menu Kontak.</p></div>
    <?php else: ?>
        <ul class="int-list">
            <?php foreach ($recentInt as $i): ?>
                <li class="int-item">
                    <span class="int-icon int-<?= e($i['type']) ?>"><?= icon(INTERACTION_ICONS[$i['type']] ?? 'file', 18) ?></span>
                    <div class="int-body">
                        <div class="int-head">
                            <strong><?= e($i['subject']) ?></strong>
                            <span class="text-muted small"><?= e(INTERACTION_TYPES[$i['type']] ?? $i['type']) ?> · <?= e(fmt_date($i['interaction_at'])) ?></span>
                        </div>
                        <div class="int-foot small"><a class="link" href="<?= e(url('crm/contact_view.php?id=' . (int)$i['contact_id'])) ?>"><?= e($i['contact_name']) ?></a></div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
