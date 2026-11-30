<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/tasks.php';

$user = require_login();
$userId = (int) $user['id'];
$taskId = (int) ($_GET['id'] ?? $_POST['task_id'] ?? 0);

$tugas = db_one(
    'SELECT id, nama_tugas, deskripsi, deadline, prioritas, estimasi_menit, status, progress, created_at
     FROM tasks WHERE id = ? AND user_id = ? LIMIT 1',
    [$taskId, $userId]
);

if (!$tugas) {
    flash('danger', 'Tugas tidak ditemukan.');
    redirect('pages/planner.php');
}

$urlIni = 'pages/edit_task.php?id=' . $taskId;

if (is_post()) {
    [$data, $error] = validate_task_input($_POST);

    if ($error !== null) {
        back_with_error($error, $urlIni);
    }

    db_exec(
        'UPDATE tasks
         SET nama_tugas = ?, deskripsi = ?, deadline = ?, prioritas = ?,
             estimasi_menit = ?, status = ?, progress = ?
         WHERE id = ? AND user_id = ?',
        [$data['nama_tugas'], $data['deskripsi'], $data['deadline'], $data['prioritas'],
         $data['estimasi_menit'], $data['status'], $data['progress'], $taskId, $userId]
    );

    flash('success', 'Tugas berhasil diperbarui.');
    redirect('pages/planner.php');
}

// Pakai isian lama kalau validasi sebelumnya gagal
$form = [
    'nama_tugas'     => old('nama_tugas', $tugas['nama_tugas']),
    'deskripsi'      => old('deskripsi', (string) $tugas['deskripsi']),
    'deadline_input' => old('deadline', deadline_input_value($tugas['deadline'])),
    'prioritas'      => old('prioritas', $tugas['prioritas']),
    'status'         => old('status', $tugas['status']),
    'estimasi_menit' => old('estimasi_menit', (string) $tugas['estimasi_menit']),
    'progress'       => old('progress', (string) $tugas['progress']),
];

$info = deadline_info($tugas['deadline'], $tugas['status']);
$menitFokus = (int) db_value('SELECT COALESCE(SUM(duration_minutes), 0) FROM focus_sessions WHERE task_id = ? AND user_id = ?', [$taskId, $userId]);

$pageTitle = 'Edit Tugas';
$activeMenu = 'planner';
require __DIR__ . '/../includes/layout/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb small mb-2">
        <li class="breadcrumb-item"><a href="<?= e(base_url('pages/planner.php')) ?>">Planner</a></li>
        <li class="breadcrumb-item active" aria-current="page">Edit Tugas</li>
    </ol>
</nav>

<div class="page-header">
    <div class="min-w-0">
        <h1 class="page-title text-break"><?= e($tugas['nama_tugas']) ?></h1>
        <p class="page-subtitle">
            <span class="badge rounded-pill bg-<?= $info['badge'] ?>-subtle text-<?= $info['badge'] ?>-emphasis"><?= e($info['relative'] ?: $info['label']) ?></span>
            <?php if ($menitFokus > 0): ?>
                <span class="ms-2"><i class="bi bi-stopwatch me-1"></i><?= e(format_menit($menitFokus)) ?> difokuskan</span>
            <?php endif; ?>
        </p>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card">
            <div class="card-body p-4">
                <form method="POST" class="needs-validation js-task-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="task_id" value="<?= $taskId ?>">

                    <?= render_task_fields($form, 'edit') ?>

                    <div class="d-flex flex-wrap gap-2 mt-4">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> Simpan Perubahan</button>
                        <a href="<?= e(base_url('pages/planner.php')) ?>" class="btn btn-light">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="card-title mb-3"><i class="bi bi-lightning-charge"></i> Aksi cepat</h2>
                <?php if ($tugas['status'] !== 'Completed'): ?>
                    <a href="<?= e(base_url('pages/focus.php?task=' . $taskId)) ?>" class="btn btn-outline-primary w-100 mb-2">
                        <i class="bi bi-stopwatch me-1"></i> Mulai sesi fokus
                    </a>
                <?php endif; ?>
                <form method="POST" action="<?= e(base_url('pages/planner.php')) ?>"
                      data-confirm="Tugas ini akan dihapus permanen." data-confirm-title="Hapus tugas?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="task_id" value="<?= $taskId ?>">
                    <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-trash me-1"></i> Hapus tugas</button>
                </form>
            </div>
        </div>
        <p class="text-secondary small">
            <i class="bi bi-info-circle me-1"></i>
            Dibuat <?= e(tgl_jam_indo($tugas['created_at'])) ?>.
            Status dan progress saling menyesuaikan: progress 100% otomatis menjadi “Selesai”.
        </p>
    </div>
</div>

<?php require __DIR__ . '/../includes/layout/footer.php'; ?>
