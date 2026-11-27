<?php
/** Sidebar dinamis berdasarkan role. Butuh $user dari header.php */
// Dibungkus fungsi agar variabel di sini ($items, $menu, dll.) tidak menimpa variabel halaman.
(static function (array $user): void {
$all = ['admin', 'teacher', 'student', 'mentor'];

$menu = [
    'Utama' => [
        ['Dashboard',  'dashboard/index.php', 'home',   $all, ['dashboard/']],
        ['Tiket',      'tickets/index.php',   'ticket', $all, ['tickets/index.php', 'tickets/view.php']],
        ['Buat Tiket', 'tickets/create.php',  'plus',   $all, ['tickets/create.php']],
        ['Notifikasi', 'notifications/index.php', 'bell', $all, ['notifications/']],
    ],
    'CRM' => [
        ['Kontak & Interaksi', 'crm/contacts.php', 'contact', ['admin', 'teacher'], ['crm/']],
    ],
    'Administrasi' => [
        ['Pengguna',             'admin/users.php',      'users',    ['admin'], ['admin/users.php', 'admin/user_form.php']],
        ['Siswa & Penempatan',   'admin/students.php',   'student',  ['admin'], ['admin/students.php', 'admin/student_form.php']],
        ['DUDI',                 'admin/companies.php',  'building', ['admin'], ['admin/companies.php']],
        ['Kategori Tiket',       'admin/categories.php', 'tag',      ['admin'], ['admin/categories.php']],
    ],
    'Laporan' => [
        ['Laporan', 'reports/index.php', 'chart', ['admin', 'teacher'], ['reports/']],
    ],
];

$scriptPath = $_SERVER['SCRIPT_NAME'] ?? '';
$isActive = static function (array $matches) use ($scriptPath): bool {
    foreach ($matches as $m) {
        if (str_contains($scriptPath, '/' . $m)) {
            return true;
        }
    }
    return false;
};
?>
<aside class="sidebar" id="sidebar" aria-label="Menu utama">
    <a class="brand" href="<?= e(url('dashboard/index.php')) ?>">
        <span class="logo-mark"><img src="<?= e(asset('img/logo-mark.png')) ?>" alt="" width="40" height="40"></span>
        <span class="brand-text"><strong>PKLynk</strong><small>Helpdesk</small></span>
    </a>

    <nav class="nav">
        <?php foreach ($menu as $group => $items):
            $visible = array_filter($items, static fn($i) => in_array($user['role'], $i[3], true));
            if (!$visible) { continue; } ?>
            <div class="nav-group"><?= e($group) ?></div>
            <?php foreach ($visible as [$label, $href, $ic, , $matches]): ?>
                <a class="nav-link<?= $isActive($matches) ? ' active' : '' ?>" href="<?= e(url($href)) ?>">
                    <?= icon($ic, 19) ?><span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-foot"><?= e(APP_SCHOOL) ?></div>
</aside>
<?php })($user); ?>
