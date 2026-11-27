<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user = require_role('admin', 'teacher');
$r = report_filters($user);

$st = db()->prepare(
    "SELECT t.ticket_no, t.subject, c.name AS category, t.priority, t.status,
            ru.name AS requester, su.name AS student, sp.nis, co.name AS company, au.name AS assignee,
            t.created_at, t.first_response_at, t.due_at, t.resolved_at, t.closed_at
       FROM tickets t
       JOIN categories c ON c.id = t.category_id
       JOIN users ru ON ru.id = t.requester_id
  LEFT JOIN users su ON su.id = t.student_id
  LEFT JOIN student_profiles sp ON sp.user_id = t.student_id
  LEFT JOIN companies co ON co.id = t.company_id
  LEFT JOIN users au ON au.id = t.assigned_to
      WHERE {$r['where']}
      ORDER BY t.created_at DESC
      LIMIT 50000"
);
$st->execute($r['params']);

log_activity((int)$user['id'], 'report_export', $r['f']['from'] . ' s/d ' . $r['f']['to']);

$file = 'laporan-tiket-' . $r['f']['from'] . '_' . $r['f']['to'] . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Cache-Control: private, max-age=0, must-revalidate');

echo "\xEF\xBB\xBF";                       // BOM agar Excel membaca UTF-8 dengan benar
$out = fopen('php://output', 'w');
$put = static function (array $row) use ($out): void {
    fputcsv($out, array_map('csv_cell', $row), ';', '"', '\\');   // pemisah ; sesuai Excel regional Indonesia
};

$put(['No. Tiket', 'Subjek', 'Kategori', 'Prioritas', 'Status', 'Pembuat', 'Siswa', 'NIS', 'DUDI',
      'Penanggung Jawab', 'Dibuat', 'Respons Pertama', 'Batas SLA', 'Diselesaikan', 'Ditutup', 'Status SLA']);

while ($row = $st->fetch()) {
    $put([
        $row['ticket_no'], $row['subject'], $row['category'],
        PRIORITY_LABELS[$row['priority']] ?? $row['priority'], STATUS_LABELS[$row['status']] ?? $row['status'],
        $row['requester'], $row['student'], $row['nis'], $row['company'], $row['assignee'],
        $row['created_at'], $row['first_response_at'], $row['due_at'], $row['resolved_at'], $row['closed_at'],
        sla_label($row)[0],
    ]);
}
fclose($out);
exit;
