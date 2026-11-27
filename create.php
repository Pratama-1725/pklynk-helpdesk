<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/init.php';

$user       = require_login();
$categories = ticket_categories();
$students   = ticket_students_for($user);
$errors     = [];

$subject = $description = '';
$catId = 0;
$priority = 'medium';
$studentId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $subject     = trim((string)($_POST['subject'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $catId       = (int)($_POST['category_id'] ?? 0);
    $priority    = (string)($_POST['priority'] ?? 'medium');
    $studentId   = (int)($_POST['student_id'] ?? 0);

    if (mb_strlen($subject) < 5 || mb_strlen($subject) > 200) {
        $errors['subject'] = 'Subjek harus 5–200 karakter.';
    }
    if (mb_strlen($description) < 10 || mb_strlen($description) > 5000) {
        $errors['description'] = 'Deskripsi harus 10–5000 karakter.';
    }
    if (!in_array($catId, array_map(static fn($c) => (int)$c['id'], $categories), true)) {
        $errors['category_id'] = 'Pilih kategori.';
    }
    if (!isset(PRIORITY_LABELS[$priority])) {
        $errors['priority'] = 'Prioritas tidak valid.';
    }

    // Siswa terkait: siswa = dirinya sendiri; role lain boleh memilih dari daftar yang diizinkan
    if ($user['role'] === 'student') {
        $studentId = (int)$user['id'];
    } elseif ($studentId > 0 && !in_array($studentId, array_map(static fn($s) => (int)$s['id'], $students), true)) {
        $errors['student_id'] = 'Siswa tidak valid.';
    }

    [$files, $uploadErrors] = upload_collect('files');
    if ($uploadErrors) {
        $errors['files'] = implode(' ', $uploadErrors);
    }

    if (!$errors) {
        $paths = [];
        $newId = 0;
        try {
            // Turunkan perusahaan & penanggung jawab dari data siswa / mentor
            $companyId  = null;
            $assignedTo = null;
            if ($studentId > 0) {
                $sp = db()->prepare('SELECT company_id, teacher_id FROM student_profiles WHERE user_id = ?');
                $sp->execute([$studentId]);
                if ($row = $sp->fetch()) {
                    $companyId  = $row['company_id'] !== null ? (int)$row['company_id'] : null;
                    $assignedTo = $row['teacher_id'] !== null ? (int)$row['teacher_id'] : null;
                }
            }
            if ($user['role'] === 'mentor') {
                $mp = db()->prepare('SELECT company_id FROM mentor_profiles WHERE user_id = ?');
                $mp->execute([$user['id']]);
                $companyId = $mp->fetchColumn() ?: $companyId;
            }
            if ($user['role'] === 'teacher') {
                $assignedTo = (int)$user['id'];
            }

            db()->beginTransaction();
            $ins = db()->prepare(
                'INSERT INTO tickets (ticket_no, subject, description, category_id, priority, requester_id,
                                      student_id, company_id, assigned_to, due_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?)'
            );
            $no = '';
            for ($try = 0; $try < 5; $try++) {   // ulangi bila nomor tiket bentrok
                $no = generate_ticket_no();
                try {
                    $ins->execute([$no, $subject, $description, $catId, $priority, $user['id'],
                                   $studentId ?: null, $companyId, $assignedTo, sla_due($priority)]);
                    $newId = (int)db()->lastInsertId();
                    break;
                } catch (PDOException $e) {
                    if ($e->getCode() !== '23000' || $try === 4) {
                        throw $e;
                    }
                }
            }

            db()->prepare('INSERT INTO ticket_status_logs (ticket_id, old_status, new_status, changed_by) VALUES (?,NULL,?,?)')
                ->execute([$newId, 'open', $user['id']]);
            if ($files) {
                $paths = upload_store($files, $newId, null, (int)$user['id']);
            }
            notify_users(array_merge(admin_ids(), [(int)$assignedTo]), $newId, 'new_ticket',
                         'Tiket baru ' . $no . ': ' . $subject, (int)$user['id']);
            db()->commit();
            log_activity((int)$user['id'], 'ticket_create', $no);
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            upload_cleanup($paths);
            $newId = 0;
            error_log('[PKLynk] Buat tiket gagal: ' . $e->getMessage());
            $errors['general'] = 'Tiket gagal disimpan. Silakan coba lagi.';
        }
        if ($newId > 0) {
            flash_set('success', 'Tiket ' . $no . ' berhasil dibuat.');
            redirect('tickets/view.php?id=' . $newId);
        }
    }
}

$pageTitle = 'Buat Tiket';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Buat Tiket Baru</h1>
        <p class="page-sub">Jelaskan kendala atau pertanyaan Anda selengkap mungkin agar cepat ditangani.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('tickets/index.php')) ?>"><?= icon('back', 18) ?> Kembali</a>
    </div>
</div>

<?php if (isset($errors['general'])): ?>
    <div class="alert alert-error" role="alert"><?= icon('alert', 18) ?><span><?= e($errors['general']) ?></span></div>
<?php endif; ?>

<form class="card" method="post" action="" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <div class="card-body">
        <div class="form-row">
            <div class="form-group">
                <label for="category_id">Kategori</label>
                <select class="select<?= isset($errors['category_id']) ? ' is-invalid' : '' ?>" id="category_id" name="category_id"
                        data-sync-priority="priority" required>
                    <option value="">— Pilih kategori —</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" data-priority="<?= e($c['default_priority']) ?>"
                            <?= $catId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['category_id'])): ?><div class="field-error"><?= e($errors['category_id']) ?></div><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="priority">Prioritas</label>
                <select class="select<?= isset($errors['priority']) ? ' is-invalid' : '' ?>" id="priority" name="priority">
                    <?php foreach (PRIORITY_LABELS as $k => $l): ?>
                        <option value="<?= e($k) ?>" <?= $priority === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="field-hint">Terisi otomatis sesuai kategori, bisa Anda ubah.</div>
            </div>
        </div>

        <?php if ($user['role'] !== 'student'): ?>
            <div class="form-group">
                <label for="student_id">Siswa Terkait <span class="text-muted">(opsional)</span></label>
                <select class="select<?= isset($errors['student_id']) ? ' is-invalid' : '' ?>" id="student_id" name="student_id">
                    <option value="0">— Tidak terkait siswa tertentu —</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?= (int)$s['id'] ?>" <?= $studentId === (int)$s['id'] ? 'selected' : '' ?>>
                            <?= e($s['name']) ?> (<?= e($s['nis']) ?><?= $s['class_name'] ? ' · ' . e($s['class_name']) : '' ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['student_id'])): ?><div class="field-error"><?= e($errors['student_id']) ?></div><?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="subject">Subjek</label>
            <input class="input<?= isset($errors['subject']) ? ' is-invalid' : '' ?>" type="text" id="subject" name="subject"
                   maxlength="200" value="<?= e($subject) ?>" placeholder="Ringkas masalah dalam satu kalimat" required>
            <?php if (isset($errors['subject'])): ?><div class="field-error"><?= e($errors['subject']) ?></div><?php endif; ?>
        </div>

        <div class="form-group">
            <label for="description">Deskripsi</label>
            <textarea class="textarea<?= isset($errors['description']) ? ' is-invalid' : '' ?>" id="description" name="description"
                      rows="7" maxlength="5000" placeholder="Apa yang terjadi? Kapan? Apa yang sudah dicoba?" required><?= e($description) ?></textarea>
            <?php if (isset($errors['description'])): ?><div class="field-error"><?= e($errors['description']) ?></div><?php endif; ?>
        </div>

        <div class="form-group">
            <label for="files">Lampiran <span class="text-muted">(opsional)</span></label>
            <input class="input file-input<?= isset($errors['files']) ? ' is-invalid' : '' ?>" type="file" id="files" name="files[]"
                   multiple accept=".jpg,.jpeg,.png,.pdf,.docx,.xlsx">
            <div class="field-hint">Maksimal <?= UPLOAD_MAX_FILES ?> file, masing-masing 5 MB. Format: JPG, PNG, PDF, DOCX, XLSX.</div>
            <?php if (isset($errors['files'])): ?><div class="field-error"><?= e($errors['files']) ?></div><?php endif; ?>
        </div>
    </div>
    <div class="card-footer form-actions">
        <a class="btn btn-secondary" href="<?= e(url('tickets/index.php')) ?>">Batal</a>
        <button class="btn btn-primary" type="submit"><?= icon('send', 18) ?> Kirim Tiket</button>
    </div>
</form>
<?php include __DIR__ . '/../includes/footer.php'; ?>
