<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin', 'teacher');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('crm/contacts.php');
}
csrf_verify();

$contactId = (int)($_POST['contact_id'] ?? 0);
$c = $contactId > 0 ? crm_fetch($contactId, $user) : null;
if (!$c) {
    abort_page(404, 'Kontak tidak ditemukan', 'Kontak tidak ada atau Anda tidak memiliki akses.', 'crm/contacts.php', 'Kembali ke Kontak');
}
$back = 'crm/contact_view.php?id=' . $contactId;
$do   = (string)($_POST['do'] ?? '');

if ($do === 'add') {
    $type    = (string)($_POST['type'] ?? '');
    $subject = trim((string)($_POST['subject'] ?? ''));
    $notes   = trim((string)($_POST['notes'] ?? ''));
    $atRaw   = (string)($_POST['interaction_at'] ?? '');
    $ticketId = (int)($_POST['ticket_id'] ?? 0);

    // Simpan isian agar tidak hilang jika validasi gagal
    $fail = static function (string $msg) use ($type, $subject, $notes, $atRaw, $ticketId, $back): void {
        $_SESSION['old_int'] = ['type' => $type, 'subject' => $subject, 'notes' => $notes, 'at' => $atRaw, 'ticket' => $ticketId];
        flash_set('error', $msg);
        redirect($back . '#tambah');
    };

    if (!isset(INTERACTION_TYPES[$type])) { $fail('Jenis interaksi tidak valid.'); }
    if (mb_strlen($subject) < 3 || mb_strlen($subject) > 200) { $fail('Topik harus 3–200 karakter.'); }
    if (mb_strlen($notes) > 3000) { $fail('Catatan maksimal 3000 karakter.'); }
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $atRaw);
    if (!$dt || $dt->format('Y-m-d\TH:i') !== $atRaw) { $fail('Waktu interaksi tidak valid.'); }
    if ($ticketId > 0 && !ticket_fetch($ticketId, $user)) { $fail('Tiket yang dipilih tidak valid.'); }

    db()->prepare('INSERT INTO interactions (contact_id, ticket_id, type, subject, notes, interaction_at, created_by)
                   VALUES (?,?,?,?,?,?,?)')
        ->execute([$contactId, $ticketId ?: null, $type, $subject, $notes !== '' ? $notes : null,
                   $dt->format('Y-m-d H:i:00'), $user['id']]);
    log_activity((int)$user['id'], 'interaction_create', 'kontak #' . $contactId);
    flash_set('success', 'Interaksi dicatat.');

} elseif ($do === 'delete') {
    $iid = (int)($_POST['interaction_id'] ?? 0);
    $st = db()->prepare('SELECT created_by FROM interactions WHERE id = ? AND contact_id = ?');
    $st->execute([$iid, $contactId]);
    $row = $st->fetch();
    if (!$row || ($user['role'] !== 'admin' && (int)$row['created_by'] !== (int)$user['id'])) {
        flash_set('error', 'Interaksi tidak ditemukan atau Anda tidak berhak menghapusnya.');
    } else {
        db()->prepare('DELETE FROM interactions WHERE id = ?')->execute([$iid]);
        log_activity((int)$user['id'], 'interaction_delete', 'kontak #' . $contactId);
        flash_set('success', 'Interaksi dihapus.');
    }
} else {
    flash_set('error', 'Aksi tidak dikenal.');
}
redirect($back);
