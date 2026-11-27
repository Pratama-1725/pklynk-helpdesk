<?php
declare(strict_types=1);

function active_badge(bool $active): string
{
    return $active
        ? '<span class="badge badge-status-resolved">Aktif</span>'
        : '<span class="badge badge-status-closed">Nonaktif</span>';
}

function role_badge(string $role, string $label): string
{
    $map = ['admin' => 'school', 'teacher' => 'teacher', 'student' => 'student', 'mentor' => 'mentor'];
    return '<span class="badge badge-type-' . e($map[$role] ?? 'other') . '">' . e($label) . '</span>';
}

function is_valid_date(string $v): bool
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

/** Aturan password baru. Return pesan error, atau null jika lolos. */
function password_error(string $pw): ?string
{
    if (strlen($pw) < 8 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
        return 'Minimal 8 karakter dan mengandung huruf serta angka.';
    }
    return null;
}
