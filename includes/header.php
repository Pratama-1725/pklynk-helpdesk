<?php
/**
 * Layout atas: <head>, sidebar, topbar.
 * Variabel opsional dari halaman: $pageTitle
 */
$user = current_user();
if (!$user) {
    redirect('auth/login.php');
}
$pageTitle = $pageTitle ?? 'Dashboard';

$unreadCount = unread_notifications((int)$user['id']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/logo-mark.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/responsive.css')) ?>">
</head>
<body>
<div class="app">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <div class="main">
        <header class="topbar">
            <button class="icon-btn menu-toggle" id="sidebarToggle" type="button" aria-label="Buka menu" aria-expanded="false">
                <?= icon('menu') ?>
            </button>
            <div class="topbar-title"><?= e($pageTitle) ?></div>

            <div class="topbar-actions">
                <a class="icon-btn" href="<?= e(url('notifications/index.php')) ?>" aria-label="Notifikasi">
                    <?= icon('bell') ?>
                    <?php if ($unreadCount > 0): ?>
                        <span class="notif-dot"><?= $unreadCount > 9 ? '9+' : $unreadCount ?></span>
                    <?php endif; ?>
                </a>

                <div class="dropdown">
                    <button class="user-btn" type="button" data-dropdown aria-haspopup="true" aria-expanded="false">
                        <span class="avatar"><?= e(initials($user['name'])) ?></span>
                        <span class="user-meta">
                            <strong><?= e($user['name']) ?></strong>
                            <small><?= e($user['role_label']) ?></small>
                        </span>
                    </button>
                    <div class="dropdown-menu" hidden>
                        <a class="dropdown-item" href="<?= e(url('auth/profile.php')) ?>"><?= icon('user', 18) ?> Profil Saya</a>
                        <form method="post" action="<?= e(url('auth/logout.php')) ?>">
                            <?= csrf_field() ?>
                            <button class="dropdown-item danger" type="submit"><?= icon('logout', 18) ?> Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="content">
            <?= flash_render() ?>
