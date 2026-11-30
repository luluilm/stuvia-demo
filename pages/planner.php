<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/tasks.php';

$user = require_login();
$userId = (int) $user['id'];

// =============================================================
// PROSES FORM (tambah / hapus / tandai selesai)
// =============================================================
if (is_post()) {
    $aksi = input('aksi');
    $kembali = safe_return(input('kembali'), 'pages/planner.php');

    if ($aksi === 'tambah') {
        [$data, $error] = validate_task_input($_POST);

        if ($error !== null) {
            back_with_error($error, $kembali, 'modalTambahTugas');
        }

        db_exec(
            'INSERT INTO tasks (user_id, nama_tugas, deskripsi, deadline, prioritas, estimasi_menit, status, progress)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $data['nama_tugas'], $data['deskripsi'], $data['deadline'], $data['prioritas'],
             $data['estimasi_menit'], $data['status'], $data['progress']]
        );

        flash('success', 'Tugas “' . $data['nama_tugas'] . '” berhasil ditambahkan.');
        redirect($kembali);
    }

    $taskId = (int) input('task_id');

    if ($aksi === 'hapus') {
        $hapus = db_exec('DELETE FROM tasks WHERE id = ? AND user_id = ?', [$taskId, $userId]);
        flash($hapus ? 'success' : 'danger', $hapus ? 'Tugas berhasil dihapus.' : 'Tugas tidak ditemukan.');
        redirect($kembali);
    }

    if ($aksi === 'selesai') {
        db_exec(
            "UPDATE tasks SET status = 'Completed', progress = 100 WHERE id = ? AND user_id = ?",
            [$taskId, $userId]
        );
        flash('success', 'Mantap! Satu tugas selesai 🎉');
        redirect($kembali);
    }

    if ($aksi === 'buka') {
        db_exec(
            "UPDATE tasks SET status = 'In Progress', progress = 90 WHERE id = ? AND user_id = ?",
            [$taskId, $userId]
        );
        flash('info', 'Tugas dibuka kembali.');
        redirect($kembali);
    }

    redirect($kembali);
}

// =============================================================
// FILTER, PENCARIAN, URUTAN, HALAMAN
// =============================================================
$filterStatus = in_array(query('status'), ['aktif', 'selesai', 'semua'], true) ? query('status') : 'aktif';
$filterPrioritas = in_array(query('prioritas'), TASK_PRIORITAS, true) ? query('prioritas') : '';
$cari = mb_substr(query('q'), 0, 100);
$urut = in_array(query('urut'), ['deadline', 'prioritas', 'terbaru'], true) ? query('urut') : 'deadline';

$where = ['user_id = ?'];
$params = [$userId];

if ($filterStatus === 'aktif') {
    $where[] = "status <> 'Completed'";
} elseif ($filterStatus === 'selesai') {
    $where[] = "status = 'Completed'";
}
if ($filterPrioritas !== '') {
    $where[] = 'prioritas = ?';
    $params[] = $filterPrioritas;
}
if ($cari !== '') {
    $where[] = '(nama_tugas LIKE ? OR deskripsi LIKE ?)';
    $params[] = '%' . $cari . '%';
    $params[] = '%' . $cari . '%';
}

$sqlWhere = implode(' AND ', $where);
$orderBy = match ($urut) {
    'prioritas' => "FIELD(prioritas, 'High', 'Medium', 'Low'), deadline IS NULL, deadline ASC",
    'terbaru'   => 'created_at DESC, id DESC',
    default     => "deadline IS NULL, deadline ASC, FIELD(prioritas, 'High', 'Medium', 'Low'), created_at DESC",
};

$total = (int) db_value("SELECT COUNT(*) FROM tasks WHERE $sqlWhere", $params);
$hal = paginate($total, 10, (int) query('page', '1'));

$daftarTugas = db_all(
    "SELECT id, nama_tugas, deskripsi, deadline, prioritas, estimasi_menit, status, progress
     FROM tasks WHERE $sqlWhere ORDER BY $orderBy LIMIT ? OFFSET ?",
    array_merge($params, [$hal['limit'], $hal['offset']])
);

$jumlah = db_one(
    "SELECT COALESCE(SUM(status <> 'Completed'), 0) AS aktif,
            COALESCE(SUM(status = 'Completed'), 0) AS selesai,
            COUNT(*) AS semua
     FROM tasks WHERE user_id = ?",
    [$userId]
);

$filterAktif = ['status' => $filterStatus, 'prioritas' => $filterPrioritas, 'q' => $cari, 'urut' => $urut];
$urlSekarang = $_SERVER['REQUEST_URI'] ?? base_url('pages/planner.php');

// Data default form tambah (atau isian lama kalau validasi gagal)
$formTambah = [
    'nama_tugas'     => old('nama_tugas'),
    'deskripsi'      => old('deskripsi'),
    'deadline_input' => old('deadline'),
    'prioritas'      => old('prioritas', 'Medium'),
    'status'         => old('status', 'Pending'),
    'estimasi_menit' => old('estimasi_menit', '0'),
    'progress'       => old('progress', '0'),
];

$pageTitle = 'Planner';
$activeMenu = 'planner';
require __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Planner</h1>
        <p class="page-subtitle">Atur tugas kuliah dan pantau deadline-mu.</p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahTugas">
        <i class="bi bi-plus-lg me-1"></i> Tambah Tugas
    </button>
</div>

<div class="card">
    <div class="card-body">
        <!-- Tab status -->
        <ul class="nav nav-pills mb-3">
            <?php foreach (['aktif' => 'Aktif', 'selesai' => 'Selesai', 'semua' => 'Semua'] as $kunci => $label): ?>
                <li class="nav-item">
                    <a class="nav-link<?= $filterStatus === $kunci ? ' active' : '' ?>"
                       <?= $filterStatus === $kunci ? 'aria-current="page"' : '' ?>
                       href="<?= e(query_string(array_merge($filterAktif, ['status' => $kunci]))) ?>">
                        <?= e($label) ?>
                        <span class="badge rounded-pill <?= $filterStatus === $kunci ? 'text-bg-light' : 'bg-body-tertiary text-body' ?> ms-1"><?= (int) $jumlah[$kunci] ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <!-- Pencarian & filter -->
        <form method="GET" class="row g-2 mb-4" role="search">
            <input type="hidden" name="status" value="<?= e($filterStatus) ?>">
            <div class="col-12 col-xxl-6">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" class="form-control" name="q" value="<?= e($cari) ?>" placeholder="Cari tugas…" aria-label="Cari tugas">
                </div>
            </div>
            <div class="col-6 col-sm-4 col-xxl-2">
                <select name="prioritas" class="form-select" aria-label="Filter prioritas" onchange="this.form.submit()">
                    <option value="">Semua prioritas</option>
                    <?php foreach (TASK_PRIORITAS as $p): ?>
                        <option value="<?= $p ?>" <?= $filterPrioritas === $p ? 'selected' : '' ?>><?= e(prioritas_label($p)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-sm-4 col-xxl-2">
                <select name="urut" class="form-select" aria-label="Urutkan" onchange="this.form.submit()">
                    <option value="deadline" <?= $urut === 'deadline' ? 'selected' : '' ?>>Deadline terdekat</option>
                    <option value="prioritas" <?= $urut === 'prioritas' ? 'selected' : '' ?>>Prioritas</option>
                    <option value="terbaru" <?= $urut === 'terbaru' ? 'selected' : '' ?>>Terbaru dibuat</option>
                </select>
            </div>
            <div class="col-12 col-sm-4 col-xxl-2 d-grid">
                <button type="submit" class="btn btn-outline-primary" data-no-loading>Terapkan</button>
            </div>
        </form>

        <!-- Daftar tugas -->
        <?php if (!$daftarTugas): ?>
            <div class="empty-state">
                <i class="bi bi-clipboard-check"></i>
                <?php if ($cari !== '' || $filterPrioritas !== ''): ?>
                    <p class="mb-2">Tidak ada tugas yang cocok dengan filter.</p>
                    <a href="<?= e(query_string(['status' => $filterStatus])) ?>" class="btn btn-light btn-sm">Reset filter</a>
                <?php elseif ($filterStatus === 'selesai'): ?>
                    <p class="mb-0">Belum ada tugas yang selesai. Semangat!</p>
                <?php else: ?>
                    <p class="mb-3">Belum ada tugas. Tambahkan tugas pertamamu!</p>
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTambahTugas">Tambah tugas</button>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="text-secondary small mb-3">Menampilkan <?= count($daftarTugas) ?> dari <?= $hal['total'] ?> tugas</p>
            <?php foreach ($daftarTugas as $t): ?>
                <?= render_task_item($t, $urlSekarang) ?>
            <?php endforeach; ?>
            <?= render_pagination($hal, $filterAktif) ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal tambah tugas -->
<div class="modal fade" id="modalTambahTugas" tabindex="-1" aria-labelledby="modalTambahTugasLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
        <form method="POST" class="modal-content needs-validation js-task-form" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="tambah">
            <input type="hidden" name="kembali" value="<?= e($urlSekarang) ?>">
            <div class="modal-header">
                <h2 class="modal-title h5" id="modalTambahTugasLabel"><i class="bi bi-plus-circle me-2"></i>Tambah Tugas</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <?= render_task_fields($formTambah, 'tambah') ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Simpan Tugas</button>
            </div>
        </form>
    </div>
</div>

<?php
// Buka modal otomatis kalau datang dari tombol "Tugas Baru" di Dashboard
if (query('tambah') === '1') {
    $inlineScript = "STUVIA.openModal('modalTambahTugas');";
}
require __DIR__ . '/../includes/layout/footer.php';
?>
