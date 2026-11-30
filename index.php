<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/tasks.php';

$user = require_login();
$userId = (int) $user['id'];
$sekarang = date('Y-m-d H:i:s');
$hariIni = date('Y-m-d');

// ---------- Statistik ----------
$stat = db_one(
    "SELECT
        COALESCE(SUM(status <> 'Completed'), 0) AS aktif,
        COALESCE(SUM(status = 'Completed'), 0) AS selesai,
        COALESCE(SUM(status <> 'Completed' AND deadline IS NOT NULL AND deadline < ?), 0) AS terlambat
     FROM tasks WHERE user_id = ?",
    [$sekarang, $userId]
);

$fokus = db_one(
    "SELECT COALESCE(SUM(duration_minutes), 0) AS total_menit,
            COUNT(*) AS total_sesi,
            COALESCE(SUM(CASE WHEN DATE(started_at) = ? THEN duration_minutes ELSE 0 END), 0) AS menit_hari_ini
     FROM focus_sessions WHERE user_id = ?",
    [$hariIni, $userId]
);

// ---------- Tugas terdekat ----------
$tugasTerdekat = db_all(
    "SELECT id, nama_tugas, deskripsi, deadline, prioritas, estimasi_menit, status, progress
     FROM tasks
     WHERE user_id = ? AND status <> 'Completed'
     ORDER BY deadline IS NULL, deadline ASC, FIELD(prioritas, 'High', 'Medium', 'Low'), created_at DESC
     LIMIT 5",
    [$userId]
);

// ---------- Rekomendasi ----------
$rekomendasi = smart_recommendation($userId);

// ---------- Agenda hari ini ----------
$jadwalHariIni = db_all(
    'SELECT id, judul, jam, catatan FROM schedules
     WHERE user_id = ? AND tanggal = ?
     ORDER BY jam IS NULL, jam ASC, id ASC',
    [$userId, $hariIni]
);

$deadlineHariIni = db_all(
    "SELECT id, nama_tugas, deadline FROM tasks
     WHERE user_id = ? AND status <> 'Completed' AND DATE(deadline) = ?
     ORDER BY deadline ASC",
    [$userId, $hariIni]
);

// ---------- Sapaan sesuai jam ----------
$jam = (int) date('G');
$sapaan = match (true) {
    $jam < 11 => 'Selamat pagi',
    $jam < 15 => 'Selamat siang',
    $jam < 18 => 'Selamat sore',
    default   => 'Selamat malam',
};
$namaDepan = explode(' ', trim($user['nama']))[0] ?: $user['nama'];

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require __DIR__ . '/includes/layout/header.php';
?>

<div class="page-header">
    <div>
        <p class="text-secondary mb-1 small fw-semibold"><?= e(tgl_indo($hariIni, true)) ?></p>
        <h1 class="page-title"><?= e($sapaan) ?>, <?= e($namaDepan) ?> 👋</h1>
        <p class="page-subtitle">Siap mengatur kegiatan belajarmu hari ini?</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(base_url('pages/focus.php')) ?>" class="btn btn-outline-primary"><i class="bi bi-stopwatch me-1"></i> Mulai Fokus</a>
        <a href="<?= e(base_url('pages/planner.php?tambah=1')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Tugas Baru</a>
    </div>
</div>

<!-- Kartu statistik -->
<div class="row g-3 mb-4">
    <?php
    $kartu = [
        ['Tugas aktif', (int) $stat['aktif'], (int) $stat['terlambat'] > 0 ? $stat['terlambat'] . ' terlambat' : 'Belum selesai', 'bi-list-task', 'tone-rose'],
        ['Tugas selesai', (int) $stat['selesai'], 'Total tugas selesai', 'bi-check2-circle', 'tone-green'],
        ['Waktu fokus', format_menit((int) $fokus['total_menit']), format_menit((int) $fokus['menit_hari_ini']) . ' hari ini', 'bi-hourglass-split', 'tone-gold'],
        ['Sesi fokus', (int) $fokus['total_sesi'], 'Total sesi belajar', 'bi-lightning-charge', 'tone-purple'],
    ];
    ?>
    <?php foreach ($kartu as [$label, $nilai, $hint, $ikon, $tone]): ?>
        <div class="col-6 col-xl-3">
            <div class="card stat-card">
                <span class="stat-icon <?= $tone ?>"><i class="bi <?= $ikon ?>"></i></span>
                <span class="stat-label"><?= e($label) ?></span>
                <span class="stat-value"><?= e((string) $nilai) ?></span>
                <span class="stat-hint"><?= e($hint) ?></span>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <!-- Tugas terdekat -->
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="card-title"><i class="bi bi-calendar-check"></i> Tugas Terdekat</h2>
                <a href="<?= e(base_url('pages/planner.php')) ?>" class="small fw-semibold text-decoration-none">Lihat semua <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="card-body pt-2">
                <?php if (!$tugasTerdekat): ?>
                    <div class="empty-state">
                        <i class="bi bi-cup-hot"></i>
                        <p class="mb-3">Tidak ada tugas aktif. Saatnya santai — atau tambah tugas baru!</p>
                        <a href="<?= e(base_url('pages/planner.php?tambah=1')) ?>" class="btn btn-primary btn-sm">Tambah tugas</a>
                    </div>
                <?php else: ?>
                    <?php foreach ($tugasTerdekat as $t): ?>
                        <?= render_task_item($t, base_url('index.php'), true) ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <!-- Smart recommendation -->
        <div class="card reco-card mb-4">
            <div class="card-body p-4">
                <h2 class="card-title mb-3"><i class="bi bi-stars"></i> <span class="text-secondary">Smart Recommendation</span></h2>
                <?php if ($rekomendasi): ?>
                    <h3 class="h5 mb-2 text-break"><?= e($rekomendasi['nama_tugas']) ?></h3>
                    <p class="mb-3" style="color:rgba(255,240,230,.9)"><?= e($rekomendasi['alasan']) ?></p>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="badge rounded-pill text-bg-light"><i class="bi bi-clock me-1"></i><?= e($rekomendasi['info']['label']) ?></span>
                        <span class="badge rounded-pill text-bg-<?= prioritas_badge($rekomendasi['prioritas']) ?>">Prioritas <?= e(prioritas_label($rekomendasi['prioritas'])) ?></span>
                    </div>
                    <a href="<?= e(base_url('pages/focus.php?task=' . (int) $rekomendasi['id'])) ?>" class="btn btn-light">
                        <i class="bi bi-play-fill me-1"></i> Kerjakan sekarang
                    </a>
                <?php else: ?>
                    <p class="mb-3" style="color:rgba(255,240,230,.9)">Belum ada tugas aktif. Tambahkan tugas melalui Planner untuk mendapatkan rekomendasi.</p>
                    <a href="<?= e(base_url('pages/planner.php?tambah=1')) ?>" class="btn btn-light">Buka Planner</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Agenda hari ini -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="card-title"><i class="bi bi-sun"></i> Agenda Hari Ini</h2>
                <a href="<?= e(base_url('pages/calendar.php')) ?>" class="small fw-semibold text-decoration-none">Kalender</a>
            </div>
            <div class="card-body pt-1">
                <?php if (!$jadwalHariIni && !$deadlineHariIni): ?>
                    <p class="text-secondary mb-0 py-2">Tidak ada jadwal atau deadline hari ini.</p>
                <?php endif; ?>

                <?php foreach ($jadwalHariIni as $j): ?>
                    <div class="agenda-item">
                        <span class="agenda-dot"></span>
                        <div class="min-w-0">
                            <div class="fw-semibold text-break"><?= e($j['judul']) ?></div>
                            <small class="text-secondary"><?= $j['jam'] ? e(substr($j['jam'], 0, 5)) : 'Sepanjang hari' ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php foreach ($deadlineHariIni as $d): ?>
                    <div class="agenda-item">
                        <span class="agenda-dot is-task"></span>
                        <div class="min-w-0">
                            <a href="<?= e(base_url('pages/edit_task.php?id=' . (int) $d['id'])) ?>" class="fw-semibold text-reset text-decoration-none text-break">
                                <?= e($d['nama_tugas']) ?>
                            </a>
                            <div><small class="text-danger">Deadline <?= e(date('H:i', strtotime($d['deadline']))) ?></small></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout/footer.php'; ?>
