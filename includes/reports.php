<?php
declare(strict_types=1);

/**
 * Filter laporan (dipakai halaman laporan dan ekspor CSV agar hasilnya selalu sama).
 * Selalu digabung dengan ticket_scope() sehingga user hanya melaporkan data yang boleh dilihatnya.
 * @return array{where:string, params:array, f:array}
 */
function report_filters(array $user): array
{
    [$scope, $params] = ticket_scope($user);
    $conds = [$scope];

    $to   = (string)($_GET['to'] ?? '');
    $from = (string)($_GET['from'] ?? '');
    $to   = is_valid_date($to) ? $to : date('Y-m-d');
    $from = is_valid_date($from) ? $from : date('Y-m-d', strtotime('-29 days'));
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    $conds[] = 't.created_at >= ? AND t.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
    array_push($params, $from, $to);

    $status   = (string)($_GET['status'] ?? '');
    $priority = (string)($_GET['priority'] ?? '');
    $category = (int)($_GET['category'] ?? 0);
    $company  = (int)($_GET['company'] ?? 0);
    if (!isset(STATUS_LABELS[$status]))     { $status = ''; }
    if (!isset(PRIORITY_LABELS[$priority])) { $priority = ''; }

    if ($status !== '')   { $conds[] = 't.status = ?';      $params[] = $status; }
    if ($priority !== '') { $conds[] = 't.priority = ?';    $params[] = $priority; }
    if ($category > 0)    { $conds[] = 't.category_id = ?'; $params[] = $category; }
    if ($company > 0)     { $conds[] = 't.company_id = ?';  $params[] = $company; }

    return [
        'where'  => implode(' AND ', $conds),
        'params' => $params,
        'f'      => ['from' => $from, 'to' => $to, 'status' => $status, 'priority' => $priority,
                     'category' => $category ?: '', 'company' => $company ?: ''],
    ];
}

/** Cegah CSV injection: sel yang diawali = + - @ dibuat menjadi teks biasa di Excel. */
function csv_cell($v): string
{
    $s = (string)$v;
    return preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s;
}
