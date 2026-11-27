<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$user['id']]);
    flash_set('success', 'Semua notifikasi ditandai sudah dibaca.');
    redirect('notifications/index.php');
}

$st = db()->prepare('SELECT id, ticket_id, type, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 50');
$st->execute([$user['id']]);
$items  = $st->fetchAll();
$unread = count(array_filter($items, static fn($n) => !(int)$n['is_read']));

$pageTitle = 'Notifikasi';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Notifikasi</h1>
        <p class="page-sub"><?= $unread > 0 ? $unread . ' belum dibaca.' : 'Semua notifikasi sudah dibaca.' ?></p>
    </div>
    <?php if ($unread > 0): ?>
        <form class="page-actions" method="post" action="">
            <?= csrf_field() ?>
            <button class="btn btn-secondary" type="submit"><?= icon('check', 18) ?> Tandai semua dibaca</button>
        </form>
    <?php endif; ?>
</div>

<section class="card">
    <?php if (!$items): ?>
        <div class="empty-state"><?= icon('bell', 40) ?><h2>Belum ada notifikasi</h2><p>Pemberitahuan tentang tiket akan muncul di sini.</p></div>
    <?php else: ?>
        <ul class="notif-list">
            <?php foreach ($items as $n): ?>
                <li class="<?= (int)$n['is_read'] ? '' : 'unread' ?>">
                    <a href="<?= e($n['ticket_id'] ? url('tickets/view.php?id=' . (int)$n['ticket_id']) : '#') ?>">
                        <span class="notif-icon"><?= icon($n['type'] === 'status_changed' ? 'clock' : ($n['type'] === 'new_reply' ? 'ticket' : 'bell'), 18) ?></span>
                        <span class="notif-text"><?= e($n['message']) ?><small><?= e(fmt_date($n['created_at'])) ?></small></span>
                        <?php if (!(int)$n['is_read']): ?><span class="unread-dot" aria-label="Belum dibaca"></span><?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/../includes/footer.php'; ?>
