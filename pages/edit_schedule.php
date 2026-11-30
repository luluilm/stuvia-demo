<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/schedules.php';

$user = require_login();
$userId = (int) $user['id'];
$jadwalId = (int) ($_GET['id'] ?? $_POST['jadwal_id'] ?? 0);

$jadwal = db_one(
    'SELECT id, judul, tanggal, jam, catatan FROM schedules WHERE id = ? AND user_id = ? LIMIT 1',
    [$jadwalId, $userId]
);

if (!$jadwal) {
    flash('danger', 'Jadwal tidak ditemukan.');
    redirect('pages/calendar.php');
}

if (is_post()) {
    [$data, $error] = validate_schedule_input($_POST);

    if ($error !== null) {
        back_with_error($error, 'pages/edit_schedule.php?id=' . $jadwalId);
    }

    db_exec(
        'UPDATE schedules SET judul = ?, tanggal = ?, jam = ?, catatan = ? WHERE id = ? AND user_id = ?',
        [$data['judul'], $data['tanggal'], $data['jam'], $data['catatan'], $jadwalId, $userId]
    );

    flash('success', 'Jadwal berhasil diperbarui.');
    redirect('pages/calendar.php?bulan=' . substr($data['tanggal'], 0, 7) . '#tgl-' . $data['tanggal']);
}

$form = [
    'judul'   => old('judul', $jadwal['judul']),
    'tanggal' => old('tanggal', $jadwal['tanggal']),
    'jam'     => old('jam', (string) $jadwal['jam']),
    'catatan' => old('catatan', (string) $jadwal['catatan']),
];

$pageTitle = 'Edit Jadwal';
$activeMenu = 'calendar';
require __DIR__ . '/../includes/layout/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb small mb-2">
        <li class="breadcrumb-item"><a href="<?= e(base_url('pages/calendar.php?bulan=' . substr($jadwal['tanggal'], 0, 7))) ?>">Calendar</a></li>
        <li class="breadcrumb-item active" aria-current="page">Edit Jadwal</li>
    </ol>
</nav>

<div class="page-header">
    <div>
        <h1 class="page-title">Edit Jadwal</h1>
        <p class="page-subtitle"><?= e(tgl_indo($jadwal['tanggal'], true)) ?></p>
    </div>
</div>

<div class="row">
    <div class="col-lg-8 col-xl-6">
        <div class="card">
            <div class="card-body p-4">
                <form method="POST" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="jadwal_id" value="<?= $jadwalId ?>">

                    <?= render_schedule_fields($form, 'edit') ?>

                    <div class="d-flex flex-wrap gap-2 mt-4">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> Simpan Perubahan</button>
                        <a href="<?= e(base_url('pages/calendar.php?bulan=' . substr($jadwal['tanggal'], 0, 7))) ?>" class="btn btn-light">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/layout/footer.php'; ?>
