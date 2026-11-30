<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/tasks.php';

$user = require_login();
$userId = (int) $user['id'];

$sekarang = date('Y-m-d H:i:s');
$besok = date('Y-m-d H:i:s', time() + 86400);
$mingguDepan = date('Y-m-d H:i:s', time() + 7 * 86400);

// Sisa menit = estimasi × (100% − progress)
$sisaMenit = 'ROUND(estimasi_menit * (100 - progress) / 100)';

$r = db_one(
    "SELECT
        COUNT(*) AS aktif,
        COALESCE(SUM($sisaMenit), 0) AS sisa_menit,
        COALESCE(SUM(prioritas = 'High'), 0) AS high,
        COALESCE(SUM(prioritas = 'Medium'), 0) AS medium,
        COALESCE(SUM(prioritas = 'Low'), 0) AS low,
        COALESCE(SUM(deadline < ?), 0) AS terlambat,
        COALESCE(SUM(deadline >= ? AND deadline < ?), 0) AS dalam_24_jam,
        COALESCE(SUM(deadline >= ? AND deadline < ?), 0) AS minggu_ini,
        COALESCE(SUM(deadline >= ?), 0) AS nanti,
        COALESCE(SUM(deadline IS NULL), 0) AS tanpa_deadline,
        COALESCE(SUM(CASE WHEN deadline < ? THEN $sisaMenit ELSE 0 END), 0) AS menit_7_hari
     FROM tasks
     WHERE user_id = ? AND status <> 'Completed'",
    [$sekarang, $sekarang, $besok, $besok, $mingguDepan, $mingguDepan, $mingguDepan, $userId]
);

$aktif = (int) $r['aktif'];
$menit7Hari = (int) $r['menit_7_hari'];

// Tingkat beban 7 hari ke depan
[$tingkat, $warnaTingkat, $saran] = match (true) {
    $aktif === 0        => ['Kosong', 'success', 'Tidak ada tugas aktif. Waktu yang pas untuk mengulang materi!'],
    $menit7Hari <= 600  => ['Ringan', 'success', 'Bebanmu ringan. Tetap cicil sedikit setiap hari.'],
    $menit7Hari <= 1500 => ['Sedang', 'warning', 'Beban cukup padat. Jadwalkan sesi fokus setiap hari.'],
    default             => ['Berat', 'danger', 'Beban berat! Prioritaskan tugas terdekat dan kurangi distraksi.'],
};
$menitPerHari = (int) ceil($menit7Hari / 7);

// Beban per hari untuk 7 hari ke depan (berdasarkan tanggal deadline)
$bebanHarian = [];
for ($i = 0; $i < 7; $i++) {
    $bebanHarian[date('Y-m-d', strtotime("+$i days"))] = ['menit' => 0, 'tugas' => 0];
}
$barisHarian = db_all(
    "SELECT DATE(deadline) AS tanggal, SUM($sisaMenit) AS menit, COUNT(*) AS tugas
     FROM tasks
     WHERE user_id = ? AND status <> 'Completed' AND deadline >= ? AND deadline < ?
     GROUP BY DATE(deadline)",
    [$userId, date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+7 days'))]
);
foreach ($barisHarian as $b) {
    if (isset($bebanHarian[$b['tanggal']])) {
        $bebanHarian[$b['tanggal']] = ['menit' => (int) $b['menit'], 'tugas' => (int) $b['tugas']];
    }
}
$menitTerbanyak = max(1, max(array_column($bebanHarian, 'menit')));

// Daftar tugas aktif, paling mendesak di atas
$daftarTugas = db_all(
    "SELECT id, nama_tugas, deskripsi, deadline, prioritas, estimasi_menit, status, progress
     FROM tasks
     WHERE user_id = ? AND status <> 'Completed'
     ORDER BY
        CASE WHEN deadline IS NULL THEN 1 ELSE 0 END,
        deadline ASC,
        FIELD(prioritas, 'High', 'Medium', 'Low')
     LIMIT 50",
    [$userId]
);

$pageTitle = 'Workload';
$activeMenu = 'workload';
require __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Workload</h1>
        <p class="page-subtitle">Pantau beban tugas supaya tidak menumpuk di akhir.</p>
    </div>
    <a href="<?= e(base_url('pages/planner.php')) ?>" class="btn btn-outline-primary"><i class="bi bi-check2-square me-1"></i> Kelola di Planner</a>
</div>

<div class="row g-4 mb-4">
    <!-- Tingkat beban -->
    <div class="col-lg-5 col-xl-4">
        <div class="card h-100">
            <div class="card-body p-4">
                <p class="stat-label mb-1">Beban 7 hari ke depan</p>
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="display-6 fw-bold"><?= e($tingkat) ?></span>
                    <span class="badge rounded-pill text-bg-<?= $warnaTingkat ?>"><?= e(format_menit($menit7Hari)) ?></span>
                </div>
                <p class="text-secondary"><?= e($saran) ?></p>
                <?php if ($menitPerHari > 0): ?>
                    <div class="p-3 rounded-3 bg-primary-subtle text-primary-emphasis">
                        <i class="bi bi-lightbulb me-1"></i>
                        Saran: fokus sekitar <strong><?= e(format_menit($menitPerHari)) ?> per hari</strong> agar semua selesai tepat waktu.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Ringkasan angka -->
    <div class="col-lg-7 col-xl-8">
        <div class="row g-3 h-100">
            <?php
            $kartu = [
                ['Tugas aktif', $aktif, 'bi-list-task', 'tone-rose'],
                ['Sisa pengerjaan', format_menit((int) $r['sisa_menit']), 'bi-hourglass-split', 'tone-gold'],
                ['Terlambat', (int) $r['terlambat'], 'bi-exclamation-triangle', 'tone-rose'],
                ['Deadline ≤ 24 jam', (int) $r['dalam_24_jam'], 'bi-alarm', 'tone-purple'],
            ];
            ?>
            <?php foreach ($kartu as [$label, $nilai, $ikon, $tone]): ?>
                <div class="col-6">
                    <div class="card stat-card">
                        <span class="stat-icon <?= $tone ?>"><i class="bi <?= $ikon ?>"></i></span>
                        <span class="stat-label"><?= e($label) ?></span>
                        <span class="stat-value"><?= e((string) $nilai) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Beban harian -->
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><h2 class="card-title"><i class="bi bi-calendar-week"></i> Deadline 7 Hari ke Depan</h2></div>
            <div class="card-body">
                <?php foreach ($bebanHarian as $tgl => $b): ?>
                    <?php $t = strtotime($tgl); ?>
                    <div class="d-flex align-items-center gap-3 mb-2">
                        <div class="small fw-semibold text-nowrap" style="width:5.5rem">
                            <?= $tgl === date('Y-m-d') ? 'Hari ini' : e(NAMA_HARI_PENDEK[(int) date('N', $t)] . ', ' . date('j', $t)) ?>
                        </div>
                        <div class="progress flex-grow-1" style="height:10px" role="progressbar"
                             aria-label="Beban <?= e(tgl_indo($tgl)) ?>" aria-valuenow="<?= $b['menit'] ?>" aria-valuemin="0" aria-valuemax="<?= $menitTerbanyak ?>">
                            <div class="progress-bar<?= $b['menit'] > 240 ? ' bg-danger' : '' ?>" style="width:<?= round($b['menit'] / $menitTerbanyak * 100) ?>%"></div>
                        </div>
                        <div class="small text-secondary text-end text-nowrap" style="width:6.5rem">
                            <?= $b['tugas'] ? $b['tugas'] . ' tugas · ' . e(format_menit($b['menit'])) : '—' ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <p class="small text-secondary mb-0 mt-3">Dihitung dari sisa estimasi tugas (estimasi × sisa progress) yang deadline-nya jatuh di hari tersebut.</p>
            </div>
        </div>
    </div>

    <!-- Prioritas & deadline -->
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><h2 class="card-title"><i class="bi bi-flag"></i> Distribusi Prioritas</h2></div>
            <div class="card-body">
                <?php if ($aktif === 0): ?>
                    <p class="text-secondary">Belum ada tugas aktif.</p>
                <?php else: ?>
                    <div class="progress-stacked mb-3" style="height:14px">
                        <?php foreach (['high' => 'danger', 'medium' => 'warning', 'low' => 'success'] as $k => $warna): ?>
                            <?php $persen = round($r[$k] / $aktif * 100); ?>
                            <div class="progress" role="progressbar" aria-label="Prioritas <?= $k ?>" aria-valuenow="<?= $persen ?>" aria-valuemin="0" aria-valuemax="100" style="width:<?= $persen ?>%">
                                <div class="progress-bar bg-<?= $warna ?>"></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="d-flex flex-wrap gap-3 small mb-4">
                        <span><span class="badge text-bg-danger me-1"><?= (int) $r['high'] ?></span> Tinggi</span>
                        <span><span class="badge text-bg-warning me-1"><?= (int) $r['medium'] ?></span> Sedang</span>
                        <span><span class="badge text-bg-success me-1"><?= (int) $r['low'] ?></span> Rendah</span>
                    </div>
                <?php endif; ?>

                <h3 class="h6 fw-bold">Ringkasan deadline</h3>
                <ul class="list-group list-group-flush">
                    <?php
                    $ringkasDeadline = [
                        ['Terlambat', (int) $r['terlambat'], 'danger'],
                        ['Dalam 24 jam', (int) $r['dalam_24_jam'], 'warning'],
                        ['Minggu ini', (int) $r['minggu_ini'], 'primary'],
                        ['Lebih dari seminggu', (int) $r['nanti'], 'secondary'],
                        ['Tanpa deadline', (int) $r['tanpa_deadline'], 'light'],
                    ];
                    ?>
                    <?php foreach ($ringkasDeadline as [$label, $jumlah, $warna]): ?>
                        <li class="list-group-item bg-transparent px-0 d-flex justify-content-between">
                            <span><?= e($label) ?></span>
                            <span class="badge rounded-pill text-bg-<?= $warna ?>"><?= $jumlah ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title"><i class="bi bi-sort-down"></i> Urutan Pengerjaan yang Disarankan</h2></div>
    <div class="card-body">
        <?php if (!$daftarTugas): ?>
            <div class="empty-state"><i class="bi bi-emoji-smile"></i><p class="mb-0">Tidak ada tugas aktif.</p></div>
        <?php else: ?>
            <?php foreach ($daftarTugas as $t): ?>
                <?= render_task_item($t, $_SERVER['REQUEST_URI'] ?? base_url('pages/workload.php')) ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/layout/footer.php'; ?>
