<?php
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$userId = (int) $user['id'];

$rentang = in_array((int) query('hari', '7'), [7, 30], true) ? (int) query('hari', '7') : 7;

// ---------- Ringkasan fokus ----------
$fokus = db_one(
    "SELECT COALESCE(SUM(duration_minutes), 0) AS menit,
            COUNT(*) AS sesi,
            COALESCE(SUM(status = 'Completed'), 0) AS tuntas
     FROM focus_sessions WHERE user_id = ?",
    [$userId]
);
$persenTuntas = (int) $fokus['sesi'] > 0 ? round($fokus['tuntas'] / $fokus['sesi'] * 100) : 0;

// ---------- Status tugas ----------
$statusTugas = db_one(
    "SELECT COALESCE(SUM(status = 'Pending'), 0) AS pending,
            COALESCE(SUM(status = 'In Progress'), 0) AS proses,
            COALESCE(SUM(status = 'Completed'), 0) AS selesai
     FROM tasks WHERE user_id = ?",
    [$userId]
);

// ---------- Grafik menit fokus per hari ----------
$awal = new DateTimeImmutable('today -' . ($rentang - 1) . ' days');
$perHari = [];
for ($i = 0; $i < $rentang; $i++) {
    $perHari[$awal->modify("+$i days")->format('Y-m-d')] = 0;
}

$barisGrafik = db_all(
    'SELECT DATE(started_at) AS tanggal, SUM(duration_minutes) AS menit
     FROM focus_sessions
     WHERE user_id = ? AND started_at >= ?
     GROUP BY DATE(started_at)',
    [$userId, $awal->format('Y-m-d 00:00:00')]
);
foreach ($barisGrafik as $b) {
    if (isset($perHari[$b['tanggal']])) {
        $perHari[$b['tanggal']] = (int) $b['menit'];
    }
}

$labelGrafik = [];
foreach (array_keys($perHari) as $tgl) {
    $t = strtotime($tgl);
    $labelGrafik[] = $rentang === 7
        ? NAMA_HARI_PENDEK[(int) date('N', $t)] . ' ' . date('j', $t)
        : date('j', $t) . ' ' . NAMA_BULAN_PENDEK[(int) date('n', $t)];
}
$totalRentang = array_sum($perHari);
$rataRata = round($totalRentang / $rentang);

// ---------- Streak (hari berturut-turut ada sesi fokus) ----------
$hariAktif = array_column(
    db_all(
        'SELECT DISTINCT DATE(started_at) AS tanggal FROM focus_sessions
         WHERE user_id = ? AND duration_minutes > 0 AND started_at >= ?
         ORDER BY tanggal DESC',
        [$userId, date('Y-m-d', strtotime('-365 days'))]
    ),
    'tanggal'
);
$hariAktif = array_flip($hariAktif);
$streak = 0;
$cek = new DateTimeImmutable('today');
// Kalau hari ini belum fokus, streak dihitung dari kemarin
if (!isset($hariAktif[$cek->format('Y-m-d')])) {
    $cek = $cek->modify('-1 day');
}
while (isset($hariAktif[$cek->format('Y-m-d')])) {
    $streak++;
    $cek = $cek->modify('-1 day');
}

// ---------- Riwayat ----------
$totalRiwayat = (int) db_value('SELECT COUNT(*) FROM focus_sessions WHERE user_id = ?', [$userId]);
$hal = paginate($totalRiwayat, 10, (int) query('page', '1'));
$riwayat = db_all(
    'SELECT fs.duration_minutes, fs.started_at, fs.status, t.nama_tugas
     FROM focus_sessions fs
     LEFT JOIN tasks t ON t.id = fs.task_id
     WHERE fs.user_id = ?
     ORDER BY fs.started_at DESC
     LIMIT ? OFFSET ?',
    [$userId, $hal['limit'], $hal['offset']]
);

$pageTitle = 'Statistics';
$activeMenu = 'statistics';
$pageScripts = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'];
require __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Statistics</h1>
        <p class="page-subtitle">Lihat perkembangan belajarmu dari waktu ke waktu.</p>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php
    $kartu = [
        ['Total waktu fokus', format_menit((int) $fokus['menit']), (int) $fokus['sesi'] . ' sesi', 'bi-hourglass-split', 'tone-gold'],
        ['Sesi tuntas', $persenTuntas . '%', (int) $fokus['tuntas'] . ' dari ' . (int) $fokus['sesi'] . ' sesi', 'bi-bullseye', 'tone-green'],
        ['Streak belajar', $streak . ' hari', $streak > 0 ? 'Pertahankan! 🔥' : 'Mulai fokus hari ini', 'bi-fire', 'tone-rose'],
        ['Tugas selesai', (int) $statusTugas['selesai'], 'dari ' . array_sum(array_map('intval', $statusTugas)) . ' tugas', 'bi-check2-circle', 'tone-purple'],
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

<div class="row g-4 mb-4">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="card-title"><i class="bi bi-bar-chart"></i> Waktu Fokus Harian</h2>
                    <small class="text-secondary">Total <?= e(format_menit($totalRentang)) ?> · rata-rata <?= e(format_menit((int) $rataRata)) ?>/hari</small>
                </div>
                <div class="btn-group btn-group-sm" role="group" aria-label="Rentang waktu">
                    <a href="?hari=7" class="btn btn-outline-primary<?= $rentang === 7 ? ' active' : '' ?>" <?= $rentang === 7 ? 'aria-current="page"' : '' ?>>7 hari</a>
                    <a href="?hari=30" class="btn btn-outline-primary<?= $rentang === 30 ? ' active' : '' ?>" <?= $rentang === 30 ? 'aria-current="page"' : '' ?>>30 hari</a>
                </div>
            </div>
            <div class="card-body">
                <div style="position:relative;height:300px">
                    <canvas id="grafikFokus" role="img" aria-label="Grafik menit fokus per hari"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header"><h2 class="card-title"><i class="bi bi-pie-chart"></i> Status Tugas</h2></div>
            <div class="card-body d-flex flex-column justify-content-center">
                <?php if (array_sum(array_map('intval', $statusTugas)) === 0): ?>
                    <div class="empty-state"><i class="bi bi-clipboard"></i><p class="mb-0">Belum ada tugas.</p></div>
                <?php else: ?>
                    <div style="position:relative;height:240px">
                        <canvas id="grafikStatus" role="img" aria-label="Grafik status tugas"></canvas>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title"><i class="bi bi-clock-history"></i> Riwayat Sesi Fokus</h2></div>
    <div class="card-body">
        <?php if (!$riwayat): ?>
            <div class="empty-state">
                <i class="bi bi-stopwatch"></i>
                <p class="mb-3">Belum ada sesi fokus.</p>
                <a href="<?= e(base_url('pages/focus.php')) ?>" class="btn btn-primary btn-sm">Mulai fokus</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Waktu</th>
                            <th scope="col">Tugas</th>
                            <th scope="col" class="text-end">Durasi</th>
                            <th scope="col" class="text-end">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($riwayat as $r): ?>
                            <tr>
                                <td class="text-nowrap small"><?= e(tgl_jam_indo($r['started_at'])) ?></td>
                                <td class="text-break"><?= e($r['nama_tugas'] ?? 'Belajar mandiri') ?></td>
                                <td class="text-end text-nowrap"><?= (int) $r['duration_minutes'] ?> mnt</td>
                                <td class="text-end">
                                    <span class="badge rounded-pill <?= $r['status'] === 'Completed' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                        <?= $r['status'] === 'Completed' ? 'Tuntas' : 'Dihentikan' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= render_pagination($hal, ['hari' => $rentang]) ?>
        <?php endif; ?>
    </div>
</div>

<?php
$dataJs = json_encode([
    'label'  => $labelGrafik,
    'menit'  => array_values($perHari),
    'status' => [(int) $statusTugas['pending'], (int) $statusTugas['proses'], (int) $statusTugas['selesai']],
], JSON_HEX_TAG | JSON_HEX_AMP);

$inlineScript = 'var DATA_STAT = ' . $dataJs . ';' . <<<'JS'

(function () {
    var grafik = [];

    function warna(nama) {
        return getComputedStyle(document.documentElement).getPropertyValue(nama).trim();
    }

    function buat() {
        grafik.forEach(function (g) { g.destroy(); });
        grafik = [];

        Chart.defaults.font.family = '"Plus Jakarta Sans", system-ui, sans-serif';
        Chart.defaults.color = warna('--st-muted');
        Chart.defaults.borderColor = warna('--st-border');

        grafik.push(new Chart(document.getElementById('grafikFokus'), {
            type: 'bar',
            data: {
                labels: DATA_STAT.label,
                datasets: [{
                    label: 'Menit fokus',
                    data: DATA_STAT.menit,
                    backgroundColor: warna('--st-primary'),
                    hoverBackgroundColor: warna('--st-gold'),
                    borderRadius: 8,
                    maxBarThickness: 36
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: function (c) { return ' ' + c.parsed.y + ' menit'; } } }
                },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                    x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } }
                }
            }
        }));

        var kanvasStatus = document.getElementById('grafikStatus');
        if (kanvasStatus) {
            grafik.push(new Chart(kanvasStatus, {
                type: 'doughnut',
                data: {
                    labels: ['Belum mulai', 'Dikerjakan', 'Selesai'],
                    datasets: [{
                        data: DATA_STAT.status,
                        backgroundColor: [warna('--st-border'), warna('--st-gold'), '#4C9A6A'],
                        borderColor: warna('--st-surface'),
                        borderWidth: 3
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '62%',
                    plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, padding: 16 } } }
                }
            }));
        }
    }

    buat();
    // Warna grafik ikut berubah saat tema diganti
    document.addEventListener('stuvia:theme', buat);
})();
JS;
require __DIR__ . '/../includes/layout/footer.php';
?>
