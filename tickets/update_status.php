<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('tickets/index.php');
}
csrf_verify();

$id = (int)($_POST['id'] ?? 0);
$t  = $id > 0 ? ticket_fetch($id, $user) : null;
if (!$t) {
    abort_page(404, 'Tiket tidak ditemukan', 'Tiket tidak ada atau Anda tidak memiliki akses ke tiket ini.');
}
$back = 'tickets/view.php?id=' . $id;
$do   = (string)($_POST['do'] ?? '');

try {
    if ($do === 'status') {
        $messages = [];
        db()->beginTransaction();

        // 1) Prioritas (khusus staf) -> hitung ulang batas SLA
        $newPrio = (string)($_POST['priority'] ?? $t['priority']);
        if (is_staff($user) && isset(PRIORITY_LABELS[$newPrio]) && $newPrio !== $t['priority']) {
            db()->prepare('UPDATE tickets SET priority = ?, due_at = ? WHERE id = ?')
                ->execute([$newPrio, sla_due($newPrio, strtotime((string)$t['created_at'])), $id]);
            $t['priority'] = $newPrio;
            $messages[] = 'Prioritas diubah menjadi ' . PRIORITY_LABELS[$newPrio] . '.';
        }

        // 2) Status
        $newStatus = (string)($_POST['new_status'] ?? $t['status']);
        if ($newStatus !== $t['status']) {
            if (!can_set_status($user, $t, $newStatus)) {
                db()->rollBack();
                flash_set('error', 'Anda tidak diizinkan mengubah status tiket ini ke "' . (STATUS_LABELS[$newStatus] ?? $newStatus) . '".');
                redirect($back);
            }
            apply_status_change($t, $newStatus, (int)$user['id']);
            notify_users(ticket_participants($t), $id, 'status_changed',
                         'Status ' . $t['ticket_no'] . ' menjadi ' . STATUS_LABELS[$newStatus], (int)$user['id']);
            $messages[] = 'Status diubah menjadi ' . STATUS_LABELS[$newStatus] . '.';
        }
        db()->commit();

        if ($messages) {
            log_activity((int)$user['id'], 'ticket_update', $t['ticket_no'] . ': ' . implode(' ', $messages));
            flash_set('success', implode(' ', $messages));
        } else {
            flash_set('info', 'Tidak ada perubahan.');
        }

    } elseif ($do === 'assign') {
        if ($user['role'] !== 'admin') {
            flash_set('error', 'Hanya admin yang dapat mengatur penugasan.');
            redirect($back);
        }
        $to  = (int)($_POST['assigned_to'] ?? 0);
        $ids = array_map(static fn($s) => (int)$s['id'], assignable_staff());
        if ($to !== 0 && !in_array($to, $ids, true)) {
            flash_set('error', 'Penanggung jawab tidak valid.');
            redirect($back);
        }
        if ($to === (int)($t['assigned_to'] ?? 0)) {
            flash_set('info', 'Tidak ada perubahan.');
            redirect($back);
        }
        db()->prepare('UPDATE tickets SET assigned_to = ? WHERE id = ?')->execute([$to ?: null, $id]);
        if ($to > 0) {
            notify_users([$to], $id, 'assigned', 'Anda ditugaskan pada tiket ' . $t['ticket_no'], (int)$user['id']);
        }
        log_activity((int)$user['id'], 'ticket_assign', $t['ticket_no'] . ' -> ' . ($to ?: 'kosong'));
        flash_set('success', $to > 0 ? 'Penanggung jawab diperbarui.' : 'Penugasan dikosongkan.');

    } else {
        flash_set('error', 'Aksi tidak dikenal.');
    }
} catch (Throwable $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    error_log('[PKLynk] Update tiket gagal: ' . $e->getMessage());
    flash_set('error', 'Perubahan gagal disimpan. Silakan coba lagi.');
}
redirect($back);
