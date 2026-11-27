<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin', 'teacher');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('crm/contacts.php');
}
csrf_verify();

$id = (int)($_POST['id'] ?? 0);
$c  = $id > 0 ? crm_fetch($id, $user) : null;
if (!$c) {
    abort_page(404, 'Kontak tidak ditemukan', 'Kontak tidak ada atau Anda tidak memiliki akses.', 'crm/contacts.php', 'Kembali ke Kontak');
}
if (!crm_can_edit($user, $c)) {
    abort_page(403, 'Akses ditolak', 'Anda hanya dapat menghapus kontak yang Anda buat sendiri.', 'crm/contact_view.php?id=' . $id, 'Kembali ke Kontak');
}

db()->prepare('DELETE FROM contacts WHERE id = ?')->execute([$id]);   // interaksi ikut terhapus (ON DELETE CASCADE)
log_activity((int)$user['id'], 'contact_delete', $c['name']);
flash_set('success', 'Kontak "' . $c['name'] . '" dihapus.');
redirect('crm/contacts.php');
