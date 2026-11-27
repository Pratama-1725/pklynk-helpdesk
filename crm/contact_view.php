<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin', 'teacher');
$id   = (int)($_GET['id'] ?? 0);
$c    = $id > 0 ? crm_fetch($id, $user) : null;
if (!$c) {
    abort_page(404, 'Kontak tidak ditemukan', 'Kontak tidak ada atau Anda tidak memiliki akses.', 'crm/contacts.php', 'Kembali ke Kontak');
}
$canEdit = crm_can_edit($user, $c);

// Riwayat interaksi
$st = db()->prepare(
    'SELECT i.id, i.type, i.subject, i.notes, i.interaction_at, i.created_by, i.ticket_id,
            u.name AS by_name, t.ticket_no
       FROM interactions i
       JOIN users u ON u.id = i.created_by
  LEFT JOIN tickets t ON t.id = i.ticket_id
      WHERE i.contact_id = ?
      ORDER BY i.interaction_at DESC, i.id DESC'
);
$st->execute([$id]);
$interactions = $st->fetchAll();

// Tiket terkait kontak (lewat akun tertaut atau DUDI), tetap dibatasi hak akses user
[$tScope, $tParams] = ticket_scope($user);
$related = [];
$or = [];
$rp = [];
if ($c['user_id']) { $or[] = '(t.requester_id = ? OR t.student_id = ?)'; array_push($rp, $c['user_id'], $c['user_id']); }
if ($c['company_id']) { $or[] = 't.company_id = ?'; $rp[] = $c['company_id']; }
if ($or) {
    $st = db()->prepare(
        'SELECT t.id, t.ticket_no, t.subject, t.status FROM tickets t
          WHERE (' . $tScope . ') AND (' . implode(' OR ', $or) . ')
          ORDER BY t.created_at DESC LIMIT 5'
    );
    $st->execute(array_merge($tParams, $rp));
    $related = $st->fetchAll();
}

// Pilihan tiket untuk ditautkan ke interaksi
$st = db()->prepare("SELECT t.id, t.ticket_no, t.subject FROM tickets t WHERE $tScope ORDER BY t.created_at DESC LIMIT 30");
$st->execute($tParams);
$ticketChoices = $st->fetchAll();

$old = $_SESSION['old_int'] ?? [];
unset($_SESSION['old_int']);
$oldType = isset(INTERACTION_TYPES[$old['type'] ?? '']) ? $old['type'] : 'whatsapp';
$wa = wa_link($c['phone']);

$pageTitle = $c['name'];
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= e($c['name']) ?></h1>
        <p class="page-sub"><?= contact_badge($c['contact_type']) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('crm/contacts.php')) ?>"><?= icon('back', 18) ?> Semua Kontak</a>
        <?php if ($canEdit): ?>
            <a class="btn btn-secondary" href="<?= e(url('crm/contact_form.php?id=' . $id)) ?>"><?= icon('edit', 18) ?> Ubah</a>
        <?php endif; ?>
    </div>
</div>

<div class="ticket-layout">
    <div class="ticket-main">
        <section class="card" id="tambah">
            <div class="card-header"><h2>Catat Interaksi</h2></div>
            <form class="card-body" method="post" action="<?= e(url('crm/interaction_save.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="add">
                <input type="hidden" name="contact_id" value="<?= (int)$id ?>">
                <div class="form-row">
                    <div class="form-group">
                        <label for="type">Jenis</label>
                        <select class="select" id="type" name="type">
                            <?php foreach (INTERACTION_TYPES as $k => $l): ?>
                                <option value="<?= e($k) ?>" <?= $oldType === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="interaction_at">Waktu</label>
                        <input class="input" type="datetime-local" id="interaction_at" name="interaction_at"
                               value="<?= e((string)($old['at'] ?? date('Y-m-d\TH:i'))) ?>" required>
                    </div>
                </div>
                <div class="form-group">
                    <label for="subject">Topik</label>
                    <input class="input" type="text" id="subject" name="subject" maxlength="200"
                           value="<?= e((string)($old['subject'] ?? '')) ?>" placeholder="Contoh: Konfirmasi jadwal kunjungan sekolah" required>
                </div>
                <div class="form-group">
                    <label for="notes">Hasil / Catatan</label>
                    <textarea class="textarea" id="notes" name="notes" rows="4" maxlength="3000"
                              placeholder="Apa yang dibahas dan apa tindak lanjutnya?"><?= e((string)($old['notes'] ?? '')) ?></textarea>
                </div>
                <div class="form-group">
                    <label for="ticket_id">Tiket Terkait <span class="text-muted">(opsional)</span></label>
                    <select class="select" id="ticket_id" name="ticket_id">
                        <option value="0">— Tidak terkait tiket —</option>
                        <?php foreach ($ticketChoices as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= (int)($old['ticket'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>>
                                <?= e($t['ticket_no']) ?> · <?= e(mb_strimwidth($t['subject'], 0, 60, '…')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit"><?= icon('plus', 18) ?> Simpan Interaksi</button>
            </form>
        </section>

        <section class="card">
            <div class="card-header"><h2>Riwayat Interaksi <span class="text-muted">(<?= count($interactions) ?>)</span></h2></div>
            <?php if (!$interactions): ?>
                <div class="empty-state"><?= icon('chat', 40) ?><h2>Belum ada interaksi</h2><p>Catat telepon, pesan, atau pertemuan pertama dengan kontak ini.</p></div>
            <?php else: ?>
                <ul class="int-list">
                    <?php foreach ($interactions as $i): ?>
                        <li class="int-item">
                            <span class="int-icon int-<?= e($i['type']) ?>"><?= icon(INTERACTION_ICONS[$i['type']] ?? 'file', 18) ?></span>
                            <div class="int-body">
                                <div class="int-head">
                                    <strong><?= e($i['subject']) ?></strong>
                                    <span class="text-muted small"><?= e(INTERACTION_TYPES[$i['type']] ?? $i['type']) ?> · <?= e(fmt_date($i['interaction_at'])) ?></span>
                                </div>
                                <?php if ($i['notes']): ?><div class="prose"><?= nl2br(e($i['notes'])) ?></div><?php endif; ?>
                                <div class="int-foot text-muted small">
                                    Dicatat oleh <?= e($i['by_name']) ?>
                                    <?php if ($i['ticket_no']): ?> · tiket <a class="link" href="<?= e(url('tickets/view.php?id=' . (int)$i['ticket_id'])) ?>"><?= e($i['ticket_no']) ?></a><?php endif; ?>
                                </div>
                            </div>
                            <?php if ($user['role'] === 'admin' || (int)$i['created_by'] === (int)$user['id']): ?>
                                <form method="post" action="<?= e(url('crm/interaction_save.php')) ?>" data-confirm="Hapus interaksi ini?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="do" value="delete">
                                    <input type="hidden" name="contact_id" value="<?= (int)$id ?>">
                                    <input type="hidden" name="interaction_id" value="<?= (int)$i['id'] ?>">
                                    <button class="icon-btn" type="submit" aria-label="Hapus interaksi"><?= icon('trash', 18) ?></button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <aside class="ticket-side">
        <section class="card">
            <div class="card-body contact-head">
                <span class="avatar avatar-lg"><?= e(initials($c['name'])) ?></span>
                <div>
                    <strong><?= e($c['name']) ?></strong>
                    <div class="text-muted small"><?= e(trim(($c['position'] ?? '') . ($c['position'] && $c['organization'] ? ' · ' : '') . ($c['organization'] ?? ''))) ?: '-' ?></div>
                </div>
            </div>
            <div class="quick-actions">
                <?php if ($c['phone']): ?><a class="btn btn-secondary btn-sm" href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string)$c['phone'])) ?>"><?= icon('phone', 16) ?> Telepon</a><?php endif; ?>
                <?php if ($wa): ?><a class="btn btn-secondary btn-sm" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer"><?= icon('chat', 16) ?> WhatsApp</a><?php endif; ?>
                <?php if ($c['email']): ?><a class="btn btn-secondary btn-sm" href="mailto:<?= e($c['email']) ?>"><?= icon('mail', 16) ?> Email</a><?php endif; ?>
            </div>
            <dl class="meta-list">
                <div><dt>Telepon</dt><dd><?= $c['phone'] ? e($c['phone']) : '<span class="text-muted">-</span>' ?></dd></div>
                <div><dt>Email</dt><dd><?= $c['email'] ? e($c['email']) : '<span class="text-muted">-</span>' ?></dd></div>
                <div><dt>DUDI</dt><dd><?= $c['company_name'] ? e($c['company_name']) : '<span class="text-muted">-</span>' ?></dd></div>
                <?php if ($c['linked_user_name']): ?><div><dt>Akun</dt><dd><?= e($c['linked_user_name']) ?></dd></div><?php endif; ?>
                <div><dt>Dibuat oleh</dt><dd><?= e($c['creator_name']) ?><div class="text-muted small"><?= e(fmt_date($c['created_at'], false)) ?></div></dd></div>
                <?php if ($c['notes']): ?><div><dt>Catatan</dt><dd class="prose"><?= nl2br(e($c['notes'])) ?></dd></div><?php endif; ?>
            </dl>
        </section>

        <?php if ($related): ?>
            <section class="card">
                <div class="card-header"><h2>Tiket Terkait</h2></div>
                <ul class="mini-list">
                    <?php foreach ($related as $t): ?>
                        <li>
                            <a class="link strong" href="<?= e(url('tickets/view.php?id=' . (int)$t['id'])) ?>"><?= e($t['subject']) ?></a>
                            <div class="small"><code><?= e($t['ticket_no']) ?></code> <?= status_badge($t['status']) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($canEdit): ?>
            <section class="card">
                <div class="card-body">
                    <form method="post" action="<?= e(url('crm/contact_delete.php')) ?>" data-confirm="Hapus kontak ini beserta seluruh riwayat interaksinya? Tindakan ini tidak dapat dibatalkan.">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$id ?>">
                        <button class="btn btn-danger btn-block" type="submit"><?= icon('trash', 18) ?> Hapus Kontak</button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </aside>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
