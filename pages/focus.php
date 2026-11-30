<?php
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$userId = (int) $user['id'];

// Pilihan durasi (menit). Opsi 1 menit hanya muncul saat mode debug (untuk uji coba).
$pilihanDurasi = [15, 25, 45, 60, 90];
if (CONFIG['app']['debug']) {
    array_unshift($pilihanDurasi, 1);
}

// =============================================================
// PROSES FORM
// =============================================================
if (is_post()) {
    $aksi = input('aksi');

    // ---------- Mulai sesi ----------
    if ($aksi === 'mulai') {
        if (isset($_SESSION['focus_active'])) {
            flash('warning', 'Masih ada sesi fokus yang berjalan.');
            redirect('pages/focus.php');
        }

        $durasi = (int) input('durasi');
        $taskInput = input('task_id');
        $taskId = null;

        if (!in_array($durasi, $pilihanDurasi, true)) {
            back_with_error('Pilih durasi fokus yang tersedia.', 'pages/focus.php');
        }

        if ($taskInput !== '') {
            $taskId = (int) $taskInput;
            $ada = db_value(
                "SELECT COUNT(*) FROM tasks WHERE id = ? AND user_id = ? AND status <> 'Completed'",
                [$taskId, $userId]
            );
            if (!$ada) {
                back_with_error('Tugas tidak ditemukan atau sudah selesai.', 'pages/focus.php');
            }
        }

        // Waktu mulai disimpan di server → timer tidak bisa dicurangi & aman di-refresh
        $_SESSION['focus_active'] = [
            'task_id'          => $taskId,
            'duration_minutes' => $durasi,
            'started_timestamp'=> time(),
            'started_at'       => date('Y-m-d H:i:s'),
        ];

        // Tandai tugas sedang dikerjakan
        if ($taskId !== null) {
            db_exec(
                "UPDATE tasks SET status = 'In Progress', progress = GREATEST(progress, 5)
                 WHERE id = ? AND user_id = ? AND status = 'Pending'",
                [$taskId, $userId]
            );
        }

        redirect('pages/focus.php');
    }

    // ---------- Selesai / berhenti ----------
    if ($aksi === 'selesai') {
        $aktif = $_SESSION['focus_active'] ?? null;
        $status = input('status') === 'Completed' ? 'Completed' : 'Interrupted';

        if (!$aktif) {
            flash('warning', 'Tidak ada sesi fokus yang sedang berjalan.');
            redirect('pages/focus.php');
        }

        $berlalu = max(0, time() - (int) $aktif['started_timestamp']);
        $target = (int) $aktif['duration_minutes'] * 60;

        // Toleransi 2 detik untuk perbedaan jam browser & server
        if ($status === 'Completed' && $berlalu + 2 < $target) {
            flash('warning', 'Timer belum selesai. Lanjutkan sesi fokusmu!');
            redirect('pages/focus.php');
        }

        $durasiTercatat = $status === 'Completed'
            ? (int) $aktif['duration_minutes']
            : (int) floor($berlalu / 60);

        db_exec(
            'INSERT INTO focus_sessions (user_id, task_id, duration_minutes, started_at, ended_at, status)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $aktif['task_id'], $durasiTercatat, $aktif['started_at'], date('Y-m-d H:i:s'), $status]
        );

        unset($_SESSION['focus_active']);

        flash(
            $status === 'Completed' ? 'success' : 'info',
            $status === 'Completed'
                ? 'Keren! Sesi fokus ' . $durasiTercatat . ' menit selesai. Istirahat sebentar ya ☕'
                : 'Sesi dihentikan. ' . $durasiTercatat . ' menit tetap tercatat.'
        );
        redirect('pages/focus.php');
    }

    redirect('pages/focus.php');
}

// =============================================================
// DATA TAMPILAN
// =============================================================
$aktif = $_SESSION['focus_active'] ?? null;
$sisaDetik = 0;
$judulTugasAktif = 'Belajar mandiri';

if ($aktif) {
    $sisaDetik = max(0, (int) $aktif['duration_minutes'] * 60 - (time() - (int) $aktif['started_timestamp']));

    if ($aktif['task_id'] !== null) {
        $judulTugasAktif = (string) (db_value(
            'SELECT nama_tugas FROM tasks WHERE id = ? AND user_id = ?',
            [(int) $aktif['task_id'], $userId]
        ) ?? $judulTugasAktif);
    }
}

$daftarTugas = db_all(
    "SELECT id, nama_tugas, deadline FROM tasks
     WHERE user_id = ? AND status <> 'Completed'
     ORDER BY deadline IS NULL, deadline ASC, created_at DESC",
    [$userId]
);

$hariIni = db_one(
    "SELECT COALESCE(SUM(duration_minutes), 0) AS menit, COUNT(*) AS sesi,
            COALESCE(SUM(status = 'Completed'), 0) AS tuntas
     FROM focus_sessions WHERE user_id = ? AND DATE(started_at) = ?",
    [$userId, date('Y-m-d')]
);

$riwayat = db_all(
    'SELECT fs.duration_minutes, fs.started_at, fs.status, t.nama_tugas
     FROM focus_sessions fs
     LEFT JOIN tasks t ON t.id = fs.task_id
     WHERE fs.user_id = ?
     ORDER BY fs.started_at DESC
     LIMIT 5',
    [$userId]
);

$tugasDipilih = (int) query('task', old('task_id'));
$durasiDipilih = (int) old('durasi', '25');

$kutipan = [
    'Satu langkah kecil hari ini lebih baik daripada rencana besar besok.',
    'Jauhkan HP, tarik napas, dan mulai dari bagian yang paling mudah.',
    'Fokus bukan soal lama, tapi soal sungguh-sungguh.',
    'Selesaikan satu hal dulu. Sisanya menyusul.',
];

$pageTitle = 'Focus Mode';
$activeMenu = 'focus';
$pageScripts = [asset('js/focus.js')];
require __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Focus Mode</h1>
        <p class="page-subtitle">Belajar fokus dengan teknik Pomodoro, lalu istirahat sejenak.</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <?php if (!$aktif): ?>
            <!-- Form mulai fokus -->
            <div class="card">
                <div class="card-body p-4">
                    <h2 class="card-title mb-4"><i class="bi bi-play-circle"></i> Mulai Sesi Baru</h2>

                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="mulai">

                        <div class="mb-4">
                            <label for="taskId" class="form-label">Tugas yang dikerjakan</label>
                            <select name="task_id" id="taskId" class="form-select">
                                <option value="">Belajar mandiri (tanpa tugas)</option>
                                <?php foreach ($daftarTugas as $t): ?>
                                    <option value="<?= (int) $t['id'] ?>" <?= $tugasDipilih === (int) $t['id'] ? 'selected' : '' ?>>
                                        <?= e($t['nama_tugas']) ?><?= $t['deadline'] ? ' — ' . e(tgl_jam_indo($t['deadline'])) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <fieldset class="mb-4">
                            <legend class="form-label">Durasi fokus</legend>
                            <div class="d-flex flex-wrap gap-2 duration-options">
                                <?php foreach ($pilihanDurasi as $d): ?>
                                    <input type="radio" class="btn-check" name="durasi" id="durasi<?= $d ?>" value="<?= $d ?>"
                                           <?= $durasiDipilih === $d ? 'checked' : '' ?> autocomplete="off">
                                    <label class="btn btn-outline-primary" for="durasi<?= $d ?>">
                                        <?= $d ?> mnt<?= $d === 1 ? ' (uji)' : '' ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="form-text">25 menit = 1 Pomodoro. Setelah selesai, istirahat 5 menit.</div>
                        </fieldset>

                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-play-fill me-1"></i> Mulai Fokus
                        </button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <!-- Timer berjalan -->
            <section class="focus-stage" id="focusStage"
                     data-remaining="<?= (int) $sisaDetik ?>"
                     data-total="<?= (int) $aktif['duration_minutes'] * 60 ?>"
                     aria-label="Timer fokus">
                <p class="text-secondary small fw-semibold text-uppercase mb-0">Sedang fokus pada</p>
                <h2 class="focus-task text-break"><?= e($judulTugasAktif) ?></h2>

                <div class="focus-ring">
                    <svg viewBox="0 0 120 120" aria-hidden="true">
                        <circle class="focus-ring-track" cx="60" cy="60" r="54" fill="none" stroke-width="8"></circle>
                        <circle class="focus-ring-bar" id="focusRingBar" cx="60" cy="60" r="54" fill="none" stroke-width="8"
                                stroke-linecap="round" stroke-dasharray="339.292" stroke-dashoffset="0"></circle>
                    </svg>
                    <div class="focus-time" id="focusTime" role="timer" aria-live="off">--:--</div>
                </div>

                <p class="focus-quote"><?= e($kutipan[array_rand($kutipan)]) ?></p>

                <div class="focus-actions">
                    <button type="button" class="btn btn-outline-primary" id="btnFullscreen" data-no-loading>
                        <i class="bi bi-arrows-fullscreen me-1"></i> <span>Layar Penuh</span>
                    </button>
                    <form method="POST" id="formSelesai" data-confirm="Sesi akan dihentikan. Waktu yang sudah berjalan tetap tercatat."
                          data-confirm-title="Akhiri sesi fokus?" data-confirm-button="Ya, akhiri">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="selesai">
                        <input type="hidden" name="status" id="statusSesi" value="Interrupted">
                        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-stop-fill me-1"></i> Akhiri Sesi</button>
                    </form>
                </div>

                <p class="focus-fs-hint mb-0">Tekan Esc atau tombol “Keluar Layar Penuh” untuk kembali.</p>
            </section>
        <?php endif; ?>
    </div>

    <div class="col-xl-4">
        <div class="row g-3 mb-4">
            <div class="col-6">
                <div class="card stat-card">
                    <span class="stat-icon tone-gold"><i class="bi bi-hourglass-split"></i></span>
                    <span class="stat-label">Fokus hari ini</span>
                    <span class="stat-value"><?= e(format_menit((int) $hariIni['menit'])) ?></span>
                </div>
            </div>
            <div class="col-6">
                <div class="card stat-card">
                    <span class="stat-icon tone-green"><i class="bi bi-trophy"></i></span>
                    <span class="stat-label">Sesi tuntas</span>
                    <span class="stat-value"><?= (int) $hariIni['tuntas'] ?> / <?= (int) $hariIni['sesi'] ?></span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="card-title"><i class="bi bi-clock-history"></i> Sesi Terakhir</h2>
                <a href="<?= e(base_url('pages/statistics.php')) ?>" class="small fw-semibold text-decoration-none">Statistik</a>
            </div>
            <div class="card-body pt-1">
                <?php if (!$riwayat): ?>
                    <p class="text-secondary mb-0 py-2">Belum ada sesi fokus.</p>
                <?php endif; ?>
                <?php foreach ($riwayat as $r): ?>
                    <div class="agenda-item">
                        <span class="agenda-dot <?= $r['status'] === 'Completed' ? 'bg-success' : 'bg-secondary' ?>"></span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold text-truncate"><?= e($r['nama_tugas'] ?? 'Belajar mandiri') ?></div>
                            <small class="text-secondary"><?= e(tgl_jam_indo($r['started_at'])) ?></small>
                        </div>
                        <span class="badge rounded-pill <?= $r['status'] === 'Completed' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                            <?= (int) $r['duration_minutes'] ?> mnt
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/layout/footer.php'; ?>
