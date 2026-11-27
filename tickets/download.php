<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$id   = (int)($_GET['id'] ?? 0);

$notFound = static function (): void {
    http_response_code(404);
    exit('File tidak ditemukan.');
};

$st = db()->prepare(
    'SELECT a.*, r.is_internal FROM attachments a
       LEFT JOIN ticket_replies r ON r.id = a.reply_id
      WHERE a.id = ?'
);
$st->execute([$id]);
$a = $st->fetch();
if (!$a) {
    $notFound();
}

// Pemilik akses = siapa pun yang boleh melihat tiketnya; lampiran catatan internal khusus staf
if (!ticket_fetch((int)$a['ticket_id'], $user) || ((int)$a['is_internal'] === 1 && !is_staff($user))) {
    $notFound();
}

$path = __DIR__ . '/../uploads/' . basename((string)$a['stored_name']);
if (!is_file($path)) {
    $notFound();
}

$isImage  = in_array($a['mime_type'], ['image/jpeg', 'image/png'], true);
$fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$a['original_name']);

header('Content-Type: ' . $a['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($isImage ? 'inline' : 'attachment')
     . '; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode((string)$a['original_name']));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($path);
exit;
