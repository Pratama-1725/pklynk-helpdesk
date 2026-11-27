<?php
declare(strict_types=1);

const UPLOAD_MAX_BYTES = 5 * 1024 * 1024;   // 5 MB per file
const UPLOAD_MAX_FILES = 3;                  // maksimal file per kiriman

const OFFICE_MIMES_DOCX = ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'];
const OFFICE_MIMES_XLSX = ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'];

/** Ekstensi yang diizinkan => MIME yang dianggap valid (dicek dari ISI file, bukan dari nama). */
const UPLOAD_TYPES = [
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'pdf'  => ['application/pdf'],
    'docx' => OFFICE_MIMES_DOCX,
    'xlsx' => OFFICE_MIMES_XLSX,
];

/**
 * Validasi file upload (input name="field[]"). Belum menyimpan apa pun.
 * @return array{0: array, 1: array} [file valid, pesan error]
 */
function upload_collect(string $field): array
{
    $files = [];
    $errors = [];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) {
        return [$files, $errors];
    }
    $f = $_FILES[$field];
    $n = count($f['name']);
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    for ($i = 0; $i < $n; $i++) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $name = (string)$f['name'][$i];
        if (count($files) >= UPLOAD_MAX_FILES) {
            $errors[] = 'Maksimal ' . UPLOAD_MAX_FILES . ' file per kiriman.';
            break;
        }
        if ($f['error'][$i] !== UPLOAD_ERR_OK) {
            $errors[] = 'File "' . $name . '" gagal diunggah' . (in_array($f['error'][$i], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? ' (ukuran terlalu besar).' : '.');
            continue;
        }
        if ($f['size'][$i] > UPLOAD_MAX_BYTES) {
            $errors[] = 'File "' . $name . '" melebihi 5 MB.';
            continue;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(UPLOAD_TYPES[$ext])) {
            $errors[] = 'Tipe file "' . $name . '" tidak diizinkan (boleh: JPG, PNG, PDF, DOCX, XLSX).';
            continue;
        }
        if (!is_uploaded_file($f['tmp_name'][$i])) {
            continue;
        }
        $mime = (string)$finfo->file($f['tmp_name'][$i]);
        if (!in_array($mime, UPLOAD_TYPES[$ext], true)) {
            $errors[] = 'Isi file "' . $name . '" tidak sesuai dengan ekstensinya.';
            continue;
        }
        $files[] = [
            'tmp'  => $f['tmp_name'][$i],
            'name' => mb_substr(basename($name), 0, 255),
            'ext'  => $ext,
            'mime' => $mime,
            'size' => (int)$f['size'][$i],
        ];
    }
    return [$files, $errors];
}

/**
 * Simpan file yang sudah valid ke folder uploads/ (nama acak) + catat di tabel attachments.
 * @return string[] path file yang tersimpan (untuk dibersihkan bila transaksi gagal)
 */
function upload_store(array $files, int $ticketId, ?int $replyId, int $userId): array
{
    $dir   = __DIR__ . '/../uploads';
    $paths = [];
    $ins   = db()->prepare(
        'INSERT INTO attachments (ticket_id, reply_id, uploaded_by, original_name, stored_name, mime_type, file_size)
         VALUES (?,?,?,?,?,?,?)'
    );
    try {
        foreach ($files as $f) {
            $stored = bin2hex(random_bytes(16)) . '.' . $f['ext'];
            $dest   = $dir . '/' . $stored;
            if (!move_uploaded_file($f['tmp'], $dest)) {
                throw new RuntimeException('Gagal menyimpan file ke server.');
            }
            $paths[] = $dest;
            $ins->execute([$ticketId, $replyId, $userId, $f['name'], $stored, $f['mime'], $f['size']]);
        }
    } catch (Throwable $e) {
        upload_cleanup($paths);
        throw $e;
    }
    return $paths;
}

function upload_cleanup(array $paths): void
{
    foreach ($paths as $p) {
        if (is_file($p)) {
            @unlink($p);
        }
    }
}

function fmt_filesize(int $bytes): string
{
    if ($bytes >= 1048576) { return number_format($bytes / 1048576, 1, ',', '.') . ' MB'; }
    return max(1, (int)round($bytes / 1024)) . ' KB';
}
