<?php
declare(strict_types=1);

/** Admin & guru = staf yang boleh menangani tiket. */
function is_staff(array $u): bool
{
    return in_array($u['role'], ['admin', 'teacher'], true);
}

/** Tampilkan halaman error di dalam layout, lalu berhenti. */
function abort_page(int $code, string $title, string $msg,
                    string $backPath = 'tickets/index.php', string $backLabel = 'Kembali ke Daftar Tiket'): void
{
    http_response_code($code);
    $pageTitle = $title;
    include __DIR__ . '/header.php';
    echo '<div class="card"><div class="empty-state">' . icon('alert', 40)
       . '<h2>' . e($title) . '</h2><p>' . e($msg) . '</p>'
       . '<a class="btn btn-primary" href="' . e(url($backPath)) . '">' . e($backLabel) . '</a></div></div>';
    include __DIR__ . '/footer.php';
    exit;
}

function ticket_categories(): array
{
    return db()->query('SELECT id, name, default_priority FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll();
}

/** Daftar siswa yang boleh dipilih sebagai "siswa terkait" sesuai role pembuat tiket. */
function ticket_students_for(array $u): array
{
    $base = 'SELECT u.id, u.name, sp.nis, sp.class_name
               FROM users u JOIN student_profiles sp ON sp.user_id = u.id
              WHERE u.is_active = 1';
    switch ($u['role']) {
        case 'admin':
            $sql = $base . ' ORDER BY u.name';
            $p = [];
            break;
        case 'teacher':
            $sql = $base . ' AND sp.teacher_id = ? ORDER BY u.name';
            $p = [$u['id']];
            break;
        case 'mentor':
            $sql = $base . ' AND sp.company_id = (SELECT company_id FROM mentor_profiles WHERE user_id = ?) ORDER BY u.name';
            $p = [$u['id']];
            break;
        default:
            return [];
    }
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->fetchAll();
}

/** Staf yang bisa ditugaskan menangani tiket. */
function assignable_staff(): array
{
    return db()->query(
        "SELECT u.id, u.name, r.label FROM users u JOIN roles r ON r.id = u.role_id
          WHERE r.name IN ('admin','teacher') AND u.is_active = 1 ORDER BY r.name, u.name"
    )->fetchAll();
}

function admin_ids(): array
{
    return array_map('intval', db()->query(
        "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin' AND u.is_active = 1"
    )->fetchAll(PDO::FETCH_COLUMN));
}

/** Batas penyelesaian berdasarkan tabel priority_sla. */
function sla_due(string $priority, ?int $fromTs = null): ?string
{
    $st = db()->prepare('SELECT resolve_hours FROM priority_sla WHERE priority = ?');
    $st->execute([$priority]);
    $h = $st->fetchColumn();
    if ($h === false) {
        return null;
    }
    return date('Y-m-d H:i:s', ($fromTs ?? time()) + (int)$h * 3600);
}

/** Nomor tiket harian: TKT-YYYYMMDD-0001 */
function generate_ticket_no(): string
{
    $prefix = 'TKT-' . date('Ymd') . '-';
    $st = db()->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(ticket_no, 14) AS UNSIGNED)), 0) FROM tickets WHERE ticket_no LIKE ?');
    $st->execute([$prefix . '%']);
    return $prefix . str_pad((string)((int)$st->fetchColumn() + 1), 4, '0', STR_PAD_LEFT);
}

/** Ambil satu tiket lengkap, HANYA jika user berhak melihatnya (null jika tidak). */
function ticket_fetch(int $id, array $u): ?array
{
    [$where, $params] = ticket_scope($u);
    $sql = "SELECT t.*, c.name AS category, ru.name AS requester_name, rr.label AS requester_role,
                   su.name AS student_name, sp.nis, sp.class_name,
                   co.name AS company_name, au.name AS assignee_name
              FROM tickets t
              JOIN categories c ON c.id = t.category_id
              JOIN users ru ON ru.id = t.requester_id
              JOIN roles rr ON rr.id = ru.role_id
         LEFT JOIN users su ON su.id = t.student_id
         LEFT JOIN student_profiles sp ON sp.user_id = t.student_id
         LEFT JOIN companies co ON co.id = t.company_id
         LEFT JOIN users au ON au.id = t.assigned_to
             WHERE t.id = ? AND $where";
    $st = db()->prepare($sql);
    $st->execute(array_merge([$id], $params));
    $row = $st->fetch();
    return $row ?: null;
}

/** Siapa saja yang berkepentingan pada tiket (untuk notifikasi). */
function ticket_participants(array $t): array
{
    return [(int)$t['requester_id'], (int)($t['assigned_to'] ?? 0), (int)($t['student_id'] ?? 0)];
}

function notify_users(array $ids, int $ticketId, string $type, string $message, int $exceptId = 0): void
{
    $ids = array_values(array_unique(array_filter(
        array_map('intval', $ids),
        static fn(int $i): bool => $i > 0 && $i !== $exceptId
    )));
    if (!$ids) {
        return;
    }
    $st = db()->prepare('INSERT INTO notifications (user_id, ticket_id, type, message) VALUES (?,?,?,?)');
    foreach ($ids as $i) {
        $st->execute([$i, $ticketId, $type, mb_substr($message, 0, 255)]);
    }
}

/** Aturan perubahan status: staf bebas; pembuat tiket hanya menutup/membuka kembali. */
function can_set_status(array $u, array $t, string $new): bool
{
    if (!isset(STATUS_LABELS[$new]) || $new === $t['status']) {
        return false;
    }
    if (is_staff($u)) {
        return true;
    }
    if ((int)$t['requester_id'] !== (int)$u['id']) {
        return false;
    }
    $allowed = ['resolved' => ['closed', 'open'], 'closed' => ['open']];
    return in_array($new, $allowed[$t['status']] ?? [], true);
}

/** Ubah status + catat log + atur timestamp. Panggil di dalam transaksi bila perlu. */
function apply_status_change(array $t, string $new, int $actorId): void
{
    $sets = ['status = ?'];
    $params = [$new];

    if ($new === 'resolved') {
        $sets[] = 'resolved_at = NOW()';
        $sets[] = 'closed_at = NULL';
    } elseif ($new === 'closed') {
        $sets[] = 'closed_at = NOW()';
        if (empty($t['resolved_at'])) {
            $sets[] = 'resolved_at = NOW()';
        }
    } else { // open / in_progress
        $sets[] = 'resolved_at = NULL';
        $sets[] = 'closed_at = NULL';
        if (in_array($t['status'], ['resolved', 'closed'], true)) { // dibuka kembali: SLA dihitung ulang
            $sets[] = 'due_at = ?';
            $params[] = sla_due((string)$t['priority']);
        }
    }

    $params[] = $t['id'];
    db()->prepare('UPDATE tickets SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
    db()->prepare('INSERT INTO ticket_status_logs (ticket_id, old_status, new_status, changed_by) VALUES (?,?,?,?)')
        ->execute([$t['id'], $t['status'], $new, $actorId]);
}

// ---- Tampilan SLA ---------------------------------------------------------
function fmt_duration(int $secs): string
{
    $secs = abs($secs);
    if ($secs >= 172800) { return intdiv($secs, 86400) . ' hari'; }
    if ($secs >= 3600)   { return intdiv($secs, 3600) . ' jam'; }
    return max(1, intdiv($secs, 60)) . ' menit';
}

/** @return array{0:string,1:string} [teks, class CSS] */
function sla_label(array $t): array
{
    if (empty($t['due_at'])) {
        return ['-', 'text-muted'];
    }
    $due = strtotime((string)$t['due_at']);
    if (in_array($t['status'], ['resolved', 'closed'], true)) {
        $end = strtotime((string)($t['resolved_at'] ?? $t['closed_at'] ?? 'now'));
        return $end <= $due
            ? ['Selesai tepat waktu', 'text-success']
            : ['Selesai terlambat ' . fmt_duration($end - $due), 'text-danger'];
    }
    $diff = $due - time();
    if ($diff >= 0) {
        return ['Sisa ' . fmt_duration($diff), $diff < 3 * 3600 ? 'text-warning' : 'text-muted'];
    }
    return ['Terlambat ' . fmt_duration($diff), 'text-danger'];
}

// ---- Pagination -----------------------------------------------------------
function paginate(int $total, int $page, int $per = 10): array
{
    $pages = max(1, (int)ceil($total / $per));
    $page  = min(max(1, $page), $pages);
    return ['total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per, 'offset' => ($page - 1) * $per];
}

function pagination_html(array $p, array $query, string $basePath): string
{
    if ($p['pages'] <= 1) {
        return '';
    }
    $link = static function (int $n, string $label, string $cls = '') use ($query, $basePath): string {
        $href = $basePath . '?' . http_build_query($query + ['page' => $n]);
        return '<a class="page-link ' . $cls . '" href="' . e($href) . '">' . $label . '</a>';
    };
    $out = '<nav class="pagination" aria-label="Halaman">';
    $out .= $p['page'] > 1 ? $link($p['page'] - 1, '&lsaquo; Sebelumnya') : '<span class="page-link disabled">&lsaquo; Sebelumnya</span>';

    $show = array_unique(array_filter(
        [1, $p['page'] - 1, $p['page'], $p['page'] + 1, $p['pages']],
        static fn(int $n): bool => $n >= 1 && $n <= $p['pages']
    ));
    sort($show);
    $prev = 0;
    foreach ($show as $n) {
        if ($n - $prev > 1) {
            $out .= '<span class="page-gap">&hellip;</span>';
        }
        $out .= $n === $p['page'] ? '<span class="page-link active">' . $n . '</span>' : $link($n, (string)$n);
        $prev = $n;
    }
    $out .= $p['page'] < $p['pages'] ? $link($p['page'] + 1, 'Berikutnya &rsaquo;') : '<span class="page-link disabled">Berikutnya &rsaquo;</span>';
    return $out . '</nav>';
}
