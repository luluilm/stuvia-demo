<?php
/**
 * STUVIA - Fungsi khusus tugas (dipakai Planner, Edit Tugas, Dashboard)
 */

const TASK_PRIORITAS = ['High', 'Medium', 'Low'];
const TASK_STATUS = ['Pending', 'In Progress', 'Completed'];

/**
 * Ubah isian deadline dari form menjadi format database (Y-m-d H:i:s).
 * Menerima "2026-12-01T23:59" (datetime-local) atau "2026-12-01" (jam diisi 23:59).
 * Mengembalikan: null = kosong, false = format salah.
 */
function parse_deadline(string $nilai)
{
    if ($nilai === '') {
        return null;
    }

    foreach (['!Y-m-d\TH:i', '!Y-m-d\TH:i:s', '!Y-m-d H:i', '!Y-m-d H:i:s'] as $format) {
        $dt = DateTimeImmutable::createFromFormat($format, $nilai);
        if ($dt && $dt->format(str_replace('!', '', $format)) === $nilai) {
            return $dt->format('Y-m-d H:i:00');
        }
    }

    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $nilai);
    if ($dt && $dt->format('Y-m-d') === $nilai) {
        return $dt->format('Y-m-d 23:59:00');
    }

    return false;
}

/** Nilai untuk <input type="datetime-local">. */
function deadline_input_value(?string $deadline): string
{
    return $deadline ? date('Y-m-d\TH:i', strtotime($deadline)) : '';
}

/**
 * Validasi isian form tugas.
 * Mengembalikan [data, pesanError]. Kalau pesanError null berarti valid.
 */
function validate_task_input(array $input): array
{
    $nama = trim((string) ($input['nama_tugas'] ?? ''));
    $deskripsi = trim((string) ($input['deskripsi'] ?? ''));
    $deadline = parse_deadline(trim((string) ($input['deadline'] ?? '')));
    $prioritas = (string) ($input['prioritas'] ?? 'Medium');
    $status = (string) ($input['status'] ?? 'Pending');
    $estimasi = filter_var($input['estimasi_menit'] ?? 0, FILTER_VALIDATE_INT);
    $progress = filter_var($input['progress'] ?? 0, FILTER_VALIDATE_INT);

    // Status dan progress harus selaras
    if ($status === 'Completed') {
        $progress = 100;
    } elseif ($status === 'Pending' && $progress !== false && $progress > 0 && $progress < 100) {
        $status = 'In Progress';
    } elseif ($progress === 100) {
        $status = 'Completed';
    }

    $error = match (true) {
        $nama === ''                                   => 'Nama tugas wajib diisi.',
        str_length($nama) > 150                        => 'Nama tugas maksimal 150 karakter.',
        str_length($deskripsi) > 2000                  => 'Deskripsi maksimal 2000 karakter.',
        $deadline === false                            => 'Format deadline tidak valid.',
        !in_array($prioritas, TASK_PRIORITAS, true)    => 'Pilihan prioritas tidak valid.',
        !in_array($status, TASK_STATUS, true)          => 'Status tugas tidak valid.',
        $estimasi === false || $estimasi < 0 || $estimasi > 10000 => 'Estimasi waktu harus 0–10000 menit.',
        $progress === false || $progress < 0 || $progress > 100   => 'Progress harus 0–100%.',
        default                                        => null,
    };

    return [[
        'nama_tugas'     => $nama,
        'deskripsi'      => $deskripsi,
        'deadline'       => $deadline ?: null,
        'prioritas'      => $prioritas,
        'status'         => $status,
        'estimasi_menit' => (int) $estimasi,
        'progress'       => (int) $progress,
    ], $error];
}

/**
 * Pilih satu tugas yang paling perlu dikerjakan sekarang (Smart Recommendation).
 * Urutan: terlambat → deadline ≤ 24 jam → ≤ 48 jam → prioritas tinggi → sisanya.
 */
function smart_recommendation(int $userId): ?array
{
    $sekarang = date('Y-m-d H:i:s');
    $besok = date('Y-m-d H:i:s', time() + 86400);
    $lusa = date('Y-m-d H:i:s', time() + 2 * 86400);

    $tugas = db_one(
        "SELECT id, nama_tugas, deadline, prioritas, estimasi_menit, progress, status
         FROM tasks
         WHERE user_id = ? AND status <> 'Completed'
         ORDER BY
            CASE
                WHEN deadline IS NOT NULL AND deadline < ? THEN 0
                WHEN deadline IS NOT NULL AND deadline <= ? THEN 1
                WHEN deadline IS NOT NULL AND deadline <= ? THEN 2
                WHEN prioritas = 'High' THEN 3
                WHEN prioritas = 'Medium' THEN 4
                ELSE 5
            END,
            FIELD(prioritas, 'High', 'Medium', 'Low'),
            deadline IS NULL,
            deadline ASC,
            created_at ASC
         LIMIT 1",
        [$userId, $sekarang, $besok, $lusa]
    );

    if (!$tugas) {
        return null;
    }

    $info = deadline_info($tugas['deadline'], $tugas['status']);
    $sisa = max(0, (int) $tugas['estimasi_menit'] * (100 - (int) $tugas['progress']) / 100);

    $alasan = match ($info['state']) {
        'overdue' => 'Deadline sudah lewat. Selesaikan secepatnya atau ubah jadwalnya di Planner.',
        'today'   => 'Deadline hari ini! Prioritaskan tugas ini sekarang.',
        'soon'    => 'Deadline tinggal ' . strtolower($info['relative']) . '. Mulai dari sekarang supaya tidak mepet.',
        default   => $tugas['prioritas'] === 'High'
            ? 'Prioritas tinggi. Sisihkan waktu untuk mulai mengerjakannya.'
            : 'Kerjakan sedikit demi sedikit supaya tidak menumpuk.',
    };

    if ($sisa > 0) {
        $alasan .= ' Perkiraan sisa pengerjaan ± ' . format_menit((int) ceil($sisa)) . '.';
    }

    $tugas['alasan'] = $alasan;
    $tugas['info'] = $info;

    return $tugas;
}

/** Tampilan satu item tugas (dipakai di Planner & Dashboard). */
function render_task_item(array $t, string $kembaliKe, bool $ringkas = false): string
{
    $info = deadline_info($t['deadline'], $t['status']);
    $selesai = $t['status'] === 'Completed';
    $kelas = 'task-item' . match ($info['state']) {
        'overdue' => ' is-overdue',
        'today'   => ' is-today',
        'soon'    => ' is-soon',
        'done'    => ' is-done',
        default   => '',
    };
    $id = (int) $t['id'];
    $urlEdit = e(base_url('pages/edit_task.php?id=' . $id));

    ob_start();
    ?>
    <div class="<?= $kelas ?>">
        <form method="POST" action="<?= e(base_url('pages/planner.php')) ?>" class="flex-shrink-0">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="<?= $selesai ? 'buka' : 'selesai' ?>">
            <input type="hidden" name="task_id" value="<?= $id ?>">
            <input type="hidden" name="kembali" value="<?= e($kembaliKe) ?>">
            <button type="submit" class="check-btn<?= $selesai ? ' is-checked' : '' ?>" data-no-loading
                    title="<?= $selesai ? 'Tandai belum selesai' : 'Tandai selesai' ?>"
                    aria-label="<?= $selesai ? 'Tandai belum selesai' : 'Tandai selesai' ?>: <?= e($t['nama_tugas']) ?>">
                <i class="bi bi-check-lg"></i>
            </button>
        </form>

        <div class="flex-grow-1 min-w-0">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <a href="<?= $urlEdit ?>" class="task-title text-reset text-decoration-none"><?= e($t['nama_tugas']) ?></a>
                <span class="badge rounded-pill text-bg-<?= prioritas_badge($t['prioritas']) ?> flex-shrink-0">
                    <?= e(prioritas_label($t['prioritas'])) ?>
                </span>
            </div>

            <?php if (!$ringkas && !empty($t['deskripsi'])): ?>
                <p class="task-desc"><?= e($t['deskripsi']) ?></p>
            <?php endif; ?>

            <div class="task-meta">
                <span class="<?= in_array($info['state'], ['overdue', 'today'], true) ? 'text-danger fw-semibold' : '' ?>">
                    <i class="bi bi-clock"></i><?= e($info['label']) ?>
                    <?php if ($info['relative'] !== '' && !$selesai): ?>
                        <span class="badge rounded-pill bg-<?= $info['badge'] ?>-subtle text-<?= $info['badge'] ?>-emphasis ms-1"><?= e($info['relative']) ?></span>
                    <?php endif; ?>
                </span>
                <?php if ((int) $t['estimasi_menit'] > 0): ?>
                    <span><i class="bi bi-hourglass-split"></i><?= e(format_menit((int) $t['estimasi_menit'])) ?></span>
                <?php endif; ?>
                <span><i class="bi bi-flag"></i><?= e(status_label($t['status'])) ?></span>
            </div>

            <div class="d-flex align-items-center gap-2 mt-2">
                <div class="progress flex-grow-1" style="height:6px" role="progressbar"
                     aria-label="Progress" aria-valuenow="<?= (int) $t['progress'] ?>" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar<?= $selesai ? ' bg-success' : '' ?>" style="width:<?= (int) $t['progress'] ?>%"></div>
                </div>
                <small class="text-secondary fw-semibold" style="min-width:2.5rem;text-align:right"><?= (int) $t['progress'] ?>%</small>
            </div>
        </div>

        <?php if (!$ringkas): ?>
            <div class="dropdown flex-shrink-0">
                <button class="btn btn-icon btn-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Aksi tugas">
                    <i class="bi bi-three-dots-vertical"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="<?= $urlEdit ?>"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                    <?php if (!$selesai): ?>
                        <li><a class="dropdown-item" href="<?= e(base_url('pages/focus.php?task=' . $id)) ?>"><i class="bi bi-stopwatch me-2"></i>Mulai fokus</a></li>
                    <?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="<?= e(base_url('pages/planner.php')) ?>"
                              data-confirm="Tugas “<?= e($t['nama_tugas']) ?>” akan dihapus permanen." data-confirm-title="Hapus tugas?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="task_id" value="<?= $id ?>">
                            <input type="hidden" name="kembali" value="<?= e($kembaliKe) ?>">
                            <button type="submit" class="dropdown-item text-danger" data-no-loading><i class="bi bi-trash me-2"></i>Hapus</button>
                        </form>
                    </li>
                </ul>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Isi form tugas (dipakai di modal Tambah Tugas dan halaman Edit Tugas).
 * $t = data tugas (atau isian lama), $prefix = awalan id input agar unik
 */
function render_task_fields(array $t, string $prefix = 'task'): string
{
    $status = $t['status'] ?? 'Pending';
    $prioritas = $t['prioritas'] ?? 'Medium';
    $progress = (int) ($t['progress'] ?? 0);

    ob_start();
    ?>
    <div class="mb-3">
        <label class="form-label" for="<?= $prefix ?>Nama">Nama tugas <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="<?= $prefix ?>Nama" name="nama_tugas" maxlength="150" required
               placeholder="Contoh: Laporan Praktikum Basis Data" value="<?= e($t['nama_tugas'] ?? '') ?>">
        <div class="invalid-feedback">Nama tugas wajib diisi.</div>
    </div>

    <div class="mb-3">
        <label class="form-label" for="<?= $prefix ?>Deskripsi">Deskripsi</label>
        <textarea class="form-control" id="<?= $prefix ?>Deskripsi" name="deskripsi" rows="3" maxlength="2000"
                  placeholder="Detail tugas, link, atau catatan (opsional)"><?= e($t['deskripsi'] ?? '') ?></textarea>
    </div>

    <div class="row g-3">
        <div class="col-sm-7">
            <label class="form-label" for="<?= $prefix ?>Deadline">Deadline (tanggal &amp; jam)</label>
            <input type="datetime-local" class="form-control" id="<?= $prefix ?>Deadline" name="deadline"
                   value="<?= e($t['deadline_input'] ?? deadline_input_value($t['deadline'] ?? null)) ?>">
            <div class="form-text">Kosongkan kalau belum ada deadline.</div>
        </div>
        <div class="col-sm-5">
            <label class="form-label" for="<?= $prefix ?>Estimasi">Estimasi (menit)</label>
            <input type="number" class="form-control" id="<?= $prefix ?>Estimasi" name="estimasi_menit"
                   min="0" max="10000" step="5" value="<?= (int) ($t['estimasi_menit'] ?? 0) ?>">
        </div>

        <div class="col-sm-6">
            <label class="form-label" for="<?= $prefix ?>Prioritas">Prioritas</label>
            <select class="form-select" id="<?= $prefix ?>Prioritas" name="prioritas">
                <?php foreach (TASK_PRIORITAS as $p): ?>
                    <option value="<?= $p ?>" <?= $prioritas === $p ? 'selected' : '' ?>><?= e(prioritas_label($p)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6">
            <label class="form-label" for="<?= $prefix ?>Status">Status</label>
            <select class="form-select" id="<?= $prefix ?>Status" name="status">
                <?php foreach (TASK_STATUS as $s): ?>
                    <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(status_label($s)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-12">
            <label class="form-label d-flex justify-content-between" for="<?= $prefix ?>Progress">
                <span>Progress</span>
                <span class="text-secondary" data-progress-output><?= $progress ?>%</span>
            </label>
            <input type="range" class="form-range" id="<?= $prefix ?>Progress" name="progress"
                   min="0" max="100" step="5" value="<?= $progress ?>">
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}
