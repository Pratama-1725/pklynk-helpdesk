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
$fail = static function (string $msg, string $text) use ($back): void {
    $_SESSION['old_message'] = $text;      // pesan tidak hilang saat gagal
    flash_set('error', $msg);
    redirect($back . '#reply');
};

$staff    = is_staff($user);
$message  = trim((string)($_POST['message'] ?? ''));
$internal = $staff && ($_POST['internal'] ?? '') === '1';

if ($t['status'] === 'closed') {
    $fail('Tiket sudah ditutup. Buka kembali tiket untuk membalas.', $message);
}
if (mb_strlen($message) < 2 || mb_strlen($message) > 5000) {
    $fail('Pesan harus 2–5000 karakter.', $message);
}
[$files, $uploadErrors] = upload_collect('files');
if ($uploadErrors) {
    $fail(implode(' ', $uploadErrors), $message);
}

$paths = [];
try {
    db()->beginTransaction();

    db()->prepare('INSERT INTO ticket_replies (ticket_id, user_id, message, is_internal) VALUES (?,?,?,?)')
        ->execute([$id, $user['id'], $message, $internal ? 1 : 0]);
    $replyId = (int)db()->lastInsertId();

    if ($files) {
        $paths = upload_store($files, $id, $replyId, (int)$user['id']);
    }

    if ($staff && !$internal) {
        // Respons pertama staf; tiket "open" otomatis menjadi "in progress"
        if (empty($t['first_response_at'])) {
            db()->prepare('UPDATE tickets SET first_response_at = NOW() WHERE id = ?')->execute([$id]);
        }
        if ($t['status'] === 'open') {
            apply_status_change($t, 'in_progress', (int)$user['id']);
        }
    } elseif (!$staff && $t['status'] === 'resolved') {
        // Pembuat tiket membalas setelah "resolved" = masalah belum tuntas, buka kembali
        apply_status_change($t, 'open', (int)$user['id']);
    }

    if ($internal) {
        // Catatan internal hanya diberitahukan ke penanggung jawab (staf)
        notify_users([(int)($t['assigned_to'] ?? 0)], $id, 'new_reply',
                     'Catatan internal baru pada ' . $t['ticket_no'] . ' dari ' . $user['name'], (int)$user['id']);
    } else {
        notify_users(ticket_participants($t), $id, 'new_reply',
                     'Balasan baru pada ' . $t['ticket_no'] . ' dari ' . $user['name'], (int)$user['id']);
    }

    db()->commit();
} catch (Throwable $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    upload_cleanup($paths);
    error_log('[PKLynk] Balasan gagal: ' . $e->getMessage());
    $fail('Balasan gagal disimpan. Silakan coba lagi.', $message);
}

log_activity((int)$user['id'], 'ticket_reply', $t['ticket_no']);
flash_set('success', $internal ? 'Catatan internal ditambahkan.' : 'Balasan terkirim.');
redirect($back . '#thread');
