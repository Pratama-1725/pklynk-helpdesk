<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$id   = (int)($_GET['id'] ?? 0);
$t    = $id > 0 ? ticket_fetch($id, $user) : null;
if (!$t) {
    abort_page(404, 'Tiket tidak ditemukan', 'Tiket tidak ada atau Anda tidak memiliki akses ke tiket ini.');
}
$staff = is_staff($user);

// Buka tiket = notifikasi tiket ini dianggap sudah dibaca
db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND ticket_id = ?')->execute([$user['id'], $id]);

// Percakapan (catatan internal hanya untuk staf)
$sql = 'SELECT r.id, r.message, r.is_internal, r.created_at, u.name, ro.label AS role_label, ro.name AS role_name
          FROM ticket_replies r
          JOIN users u  ON u.id = r.user_id
          JOIN roles ro ON ro.id = u.role_id
         WHERE r.ticket_id = ?' . ($staff ? '' : ' AND r.is_internal = 0') . '
         ORDER BY r.created_at, r.id';
$st = db()->prepare($sql);
$st->execute([$id]);
$replies = $st->fetchAll();

// Lampiran (yang menempel pada catatan internal disembunyikan dari non-staf)
$st = db()->prepare(
    'SELECT a.id, a.reply_id, a.original_name, a.mime_type, a.file_size
       FROM attachments a LEFT JOIN ticket_replies r ON r.id = a.reply_id
      WHERE a.ticket_id = ?' . ($staff ? '' : ' AND (a.reply_id IS NULL OR r.is_internal = 0)') . ' ORDER BY a.id'
);
$st->execute([$id]);
$byReply = [];
foreach ($st->fetchAll() as $a) {
    $byReply[$a['reply_id'] ?? 0][] = $a;
}

// Riwayat status
$st = db()->prepare(
    'SELECT l.old_status, l.new_status, l.created_at, u.name
       FROM ticket_status_logs l JOIN users u ON u.id = l.changed_by
      WHERE l.ticket_id = ? ORDER BY l.created_at DESC, l.id DESC'
);
$st->execute([$id]);
$logs = $st->fetchAll();

[$slaText, $slaCls] = sla_label($t);
$isRequester = (int)$t['requester_id'] === (int)$user['id'];
$closed      = $t['status'] === 'closed';
$oldMessage  = (string)($_SESSION['old_message'] ?? '');
unset($_SESSION['old_message']);

/** Tampilkan daftar lampiran */
$renderFiles = static function (array $files): string {
    if (!$files) { return ''; }
    $h = '<div class="attach-list">';
    foreach ($files as $a) {
        $h .= '<a class="attach-chip" href="' . e(url('tickets/download.php?id=' . (int)$a['id'])) . '" target="_blank" rel="noopener">'
            . icon('paperclip', 15) . '<span>' . e($a['original_name']) . '</span>'
            . '<small>' . e(fmt_filesize((int)$a['file_size'])) . '</small></a>';
    }
    return $h . '</div>';
};

$pageTitle = $t['ticket_no'];
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= e($t['subject']) ?></h1>
        <p class="page-sub"><code><?= e($t['ticket_no']) ?></code> · <?= e($t['category']) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('tickets/index.php')) ?>"><?= icon('back', 18) ?> Daftar Tiket</a>
    </div>
</div>

<div class="ticket-layout">
    <div class="ticket-main">
        <!-- Deskripsi tiket -->
        <section class="card">
            <div class="card-header">
                <div class="msg-author">
                    <span class="avatar"><?= e(initials($t['requester_name'])) ?></span>
                    <div>
                        <strong><?= e($t['requester_name']) ?></strong>
                        <div class="text-muted small"><?= e($t['requester_role']) ?> · <?= e(fmt_date($t['created_at'])) ?></div>
                    </div>
                </div>
                <div class="badge-row"><?= priority_badge($t['priority']) ?> <?= status_badge($t['status']) ?></div>
            </div>
            <div class="card-body">
                <div class="prose"><?= nl2br(e($t['description'])) ?></div>
                <?= $renderFiles($byReply[0] ?? []) ?>
            </div>
        </section>

        <!-- Percakapan -->
        <section class="card" id="thread">
            <div class="card-header"><h2>Percakapan <span class="text-muted">(<?= count($replies) ?>)</span></h2></div>
            <div class="card-body thread">
                <?php if (!$replies): ?>
                    <p class="text-muted center">Belum ada balasan.</p>
                <?php endif; ?>
                <?php foreach ($replies as $r): ?>
                    <article class="msg<?= $r['is_internal'] ? ' internal' : '' ?>">
                        <span class="avatar<?= in_array($r['role_name'], ['admin', 'teacher'], true) ? ' avatar-staff' : '' ?>"><?= e(initials($r['name'])) ?></span>
                        <div class="msg-body">
                            <div class="msg-head">
                                <strong><?= e($r['name']) ?></strong>
                                <span class="role-tag"><?= e($r['role_label']) ?></span>
                                <?php if ($r['is_internal']): ?><span class="note-tag">Catatan internal</span><?php endif; ?>
                                <span class="text-muted small"><?= e(fmt_date($r['created_at'])) ?></span>
                            </div>
                            <div class="prose"><?= nl2br(e($r['message'])) ?></div>
                            <?= $renderFiles($byReply[$r['id']] ?? []) ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Form balasan -->
        <section class="card" id="reply">
            <?php if ($closed): ?>
                <div class="card-body">
                    <div class="alert alert-info" style="margin:0"><?= icon('lock', 18) ?>
                        <span>Tiket ini sudah ditutup. Buka kembali tiket untuk menambahkan balasan.</span></div>
                </div>
            <?php else: ?>
                <div class="card-header"><h2>Tambah Balasan</h2></div>
                <form class="card-body" method="post" action="<?= e(url('tickets/reply.php')) ?>" enctype="multipart/form-data" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                    <div class="form-group">
                        <label class="sr-only" for="message">Pesan</label>
                        <textarea class="textarea" id="message" name="message" rows="5" maxlength="5000"
                                  placeholder="Tulis balasan…" required><?= e($oldMessage) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="files">Lampiran <span class="text-muted">(opsional, maks. <?= UPLOAD_MAX_FILES ?> file · 5 MB)</span></label>
                        <input class="input file-input" type="file" id="files" name="files[]" multiple accept=".jpg,.jpeg,.png,.pdf,.docx,.xlsx">
                    </div>
                    <div class="form-actions between">
                        <?php if ($staff): ?>
                            <label class="check"><input type="checkbox" name="internal" value="1"> Catatan internal (tidak terlihat oleh siswa &amp; DUDI)</label>
                        <?php else: ?><span></span><?php endif; ?>
                        <button class="btn btn-primary" type="submit"><?= icon('send', 18) ?> Kirim Balasan</button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <aside class="ticket-side">
        <section class="card">
            <div class="card-header"><h2>Detail Tiket</h2></div>
            <dl class="meta-list">
                <div><dt>Status</dt><dd><?= status_badge($t['status']) ?></dd></div>
                <div><dt>Prioritas</dt><dd><?= priority_badge($t['priority']) ?></dd></div>
                <div><dt>Kategori</dt><dd><?= e($t['category']) ?></dd></div>
                <div><dt>Pembuat</dt><dd><?= e($t['requester_name']) ?></dd></div>
                <?php if ($t['student_name']): ?>
                    <div><dt>Siswa terkait</dt><dd><?= e($t['student_name']) ?><div class="text-muted small"><?= e($t['nis'] ?? '') ?><?= !empty($t['class_name']) ? ' · ' . e($t['class_name']) : '' ?></div></dd></div>
                <?php endif; ?>
                <?php if ($t['company_name']): ?>
                    <div><dt>DUDI</dt><dd><?= e($t['company_name']) ?></dd></div>
                <?php endif; ?>
                <div><dt>Ditangani oleh</dt><dd><?= $t['assignee_name'] ? e($t['assignee_name']) : '<span class="text-muted">Belum ditugaskan</span>' ?></dd></div>
                <div><dt>Dibuat</dt><dd><?= e(fmt_date($t['created_at'])) ?></dd></div>
                <div><dt>Respons pertama</dt><dd><?= e(fmt_date($t['first_response_at'])) ?></dd></div>
                <div><dt>Batas SLA</dt><dd><?= e(fmt_date($t['due_at'])) ?><div class="small <?= e($slaCls) ?>"><?= e($slaText) ?></div></dd></div>
                <?php if ($t['resolved_at']): ?><div><dt>Diselesaikan</dt><dd><?= e(fmt_date($t['resolved_at'])) ?></dd></div><?php endif; ?>
            </dl>
        </section>

        <?php if ($staff): ?>
            <section class="card">
                <div class="card-header"><h2>Tindakan</h2></div>
                <form class="card-body" method="post" action="<?= e(url('tickets/update_status.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                    <input type="hidden" name="do" value="status">
                    <div class="form-group">
                        <label for="new_status">Status</label>
                        <select class="select" id="new_status" name="new_status">
                            <?php foreach (STATUS_LABELS as $k => $l): ?>
                                <option value="<?= e($k) ?>" <?= $t['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="prio">Prioritas</label>
                        <select class="select" id="prio" name="priority">
                            <?php foreach (PRIORITY_LABELS as $k => $l): ?>
                                <option value="<?= e($k) ?>" <?= $t['priority'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="field-hint">Mengubah prioritas menghitung ulang batas SLA.</div>
                    </div>
                    <button class="btn btn-primary btn-block" type="submit">Simpan Perubahan</button>
                </form>
            </section>
        <?php elseif ($isRequester && in_array($t['status'], ['resolved', 'closed'], true)): ?>
            <section class="card">
                <div class="card-header"><h2>Tindakan</h2></div>
                <div class="card-body stack">
                    <?php if ($t['status'] === 'resolved'): ?>
                        <p class="text-muted small">Tiket ini ditandai selesai. Jika masalah sudah teratur, Anda dapat menutupnya.</p>
                        <form method="post" action="<?= e(url('tickets/update_status.php')) ?>" data-confirm="Tutup tiket ini?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                            <input type="hidden" name="do" value="status">
                            <input type="hidden" name="new_status" value="closed">
                            <button class="btn btn-primary btn-block" type="submit">Tutup Tiket</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="<?= e(url('tickets/update_status.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                        <input type="hidden" name="do" value="status">
                        <input type="hidden" name="new_status" value="open">
                        <button class="btn btn-secondary btn-block" type="submit">Buka Kembali</button>
                    </form>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($user['role'] === 'admin'): ?>
            <section class="card">
                <div class="card-header"><h2>Penugasan</h2></div>
                <form class="card-body" method="post" action="<?= e(url('tickets/update_status.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                    <input type="hidden" name="do" value="assign">
                    <div class="form-group">
                        <label for="assigned_to">Penanggung jawab</label>
                        <select class="select" id="assigned_to" name="assigned_to">
                            <option value="0">— Belum ditugaskan —</option>
                            <?php foreach (assignable_staff() as $s): ?>
                                <option value="<?= (int)$s['id'] ?>" <?= (int)($t['assigned_to'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
                                    <?= e($s['name']) ?> (<?= e($s['label']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn btn-secondary btn-block" type="submit">Simpan Penugasan</button>
                </form>
            </section>
        <?php endif; ?>

        <section class="card">
            <div class="card-header"><h2>Riwayat Status</h2></div>
            <ol class="timeline">
                <?php foreach ($logs as $l): ?>
                    <li>
                        <div><?= $l['old_status'] ? status_badge($l['old_status']) . ' &rarr; ' : '' ?><?= status_badge($l['new_status']) ?></div>
                        <div class="text-muted small"><?= e($l['name']) ?> · <?= e(fmt_date($l['created_at'])) ?></div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    </aside>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
