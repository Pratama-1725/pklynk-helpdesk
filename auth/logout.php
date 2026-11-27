<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

// Logout hanya lewat POST + token CSRF (mencegah logout paksa lewat link/gambar).
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard/index.php');
}
csrf_verify();

$u = current_user();
if ($u) {
    log_activity((int)$u['id'], 'logout');
}
logout_session();
redirect('auth/login.php?out=1');
