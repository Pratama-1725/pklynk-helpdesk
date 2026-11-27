<?php
declare(strict_types=1);

const CONTACT_TYPES = [
    'student' => 'Siswa', 'teacher' => 'Guru', 'mentor' => 'Pembimbing DUDI',
    'school'  => 'Pihak Sekolah', 'other' => 'Lainnya',
];
const INTERACTION_TYPES = [
    'call' => 'Telepon', 'whatsapp' => 'WhatsApp', 'email' => 'Email',
    'visit' => 'Kunjungan', 'meeting' => 'Pertemuan', 'note' => 'Catatan',
];
const INTERACTION_ICONS = [
    'call' => 'phone', 'whatsapp' => 'chat', 'email' => 'mail',
    'visit' => 'pin', 'meeting' => 'users', 'note' => 'file',
];

/**
 * Pembatasan data kontak per role (alias tabel: c).
 * Admin: semua. Guru: kontak buatannya + siswa bimbingan, mentor, dan DUDI siswanya.
 */
function crm_scope(array $u): array
{
    $id = (int)$u['id'];
    if ($u['role'] === 'admin') {
        return ['1=1', []];
    }
    if ($u['role'] === 'teacher') {
        return [
            '(c.created_by = ?
              OR c.user_id IN (SELECT user_id FROM student_profiles WHERE teacher_id = ?)
              OR c.user_id IN (SELECT mentor_id FROM student_profiles WHERE teacher_id = ? AND mentor_id IS NOT NULL)
              OR c.company_id IN (SELECT company_id FROM student_profiles WHERE teacher_id = ? AND company_id IS NOT NULL))',
            [$id, $id, $id, $id],
        ];
    }
    return ['1=0', []];
}

/** Satu kontak lengkap, hanya jika user berhak melihatnya. */
function crm_fetch(int $id, array $u): ?array
{
    [$where, $params] = crm_scope($u);
    $st = db()->prepare(
        "SELECT c.*, co.name AS company_name, lu.name AS linked_user_name, cu.name AS creator_name
           FROM contacts c
      LEFT JOIN companies co ON co.id = c.company_id
      LEFT JOIN users lu ON lu.id = c.user_id
           JOIN users cu ON cu.id = c.created_by
          WHERE c.id = ? AND $where"
    );
    $st->execute(array_merge([$id], $params));
    $row = $st->fetch();
    return $row ?: null;
}

/** Admin boleh mengubah semua kontak; guru hanya kontak yang ia buat sendiri. */
function crm_can_edit(array $u, array $c): bool
{
    return $u['role'] === 'admin' || (int)$c['created_by'] === (int)$u['id'];
}

function contact_badge(string $type): string
{
    return '<span class="badge badge-type-' . e($type) . '">' . e(CONTACT_TYPES[$type] ?? $type) . '</span>';
}

/** Nomor HP Indonesia -> tautan WhatsApp (08xx -> 628xx). Null jika tidak valid. */
function wa_link(?string $phone): ?string
{
    $d = preg_replace('/\D+/', '', (string)$phone);
    if ($d === '') {
        return null;
    }
    if (str_starts_with($d, '0')) {
        $d = '62' . substr($d, 1);
    }
    return (strlen($d) >= 9 && strlen($d) <= 15) ? 'https://wa.me/' . $d : null;
}
