<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/schedules.php';

$user = require_login();
$userId = (int) $user['id'];

// =============================================================
// PROSES FORM
// =============================================================
if (is_post()) {
    $aksi = input('aksi');
    $kembali = safe_return(input('kembali'), 'pages/calendar.php');

    if ($aksi === 'tambah') {
        [$data, $error] = validate_schedule_input($_POST);

        if ($error !== null) {
            back_with_error($error, $kembali, 'modalTambahJadwal');
        }

        db_exec(
            'INSERT INTO schedules (user_id, judul, tanggal, jam, catatan) VALUES (?, ?, ?, ?, ?)',
            [$userId, $data['judul'], $data['tanggal'], $data['jam'], $data['catatan']]
        );

        flash('success', 'Jadwal “' . $data['judul'] . '” ditambahkan.');
        // Langsung tampilkan bulan dari jadwal yang baru dibuat
        redirect('pages/calendar.php?bulan=' . substr($data['tanggal'], 0, 7) . '#tgl-' . $data['tanggal']);
    }

    if ($aksi === 'hapus') {
        $hapus = db_exec('DELETE FROM schedules WHERE id = ? AND user_id = ?', [(int) input('jadwal_id'), $userId]);
        flash($hapus ? 'success' : 'danger', $hapus ? 'Jadwal berhasil dihapus.' : 'Jadwal tidak ditemukan.');
        redirect($kembali);
    }

    redirect($kembali);
}

// =============================================================
// BULAN YANG DITAMPILKAN
// =============================================================
$bulanDiminta = query('bulan', date('Y-m'));
$awalBulan = DateTimeImmutable::createFromFormat('!Y-m', $bulanDiminta);

if (!$awalBulan || $awalBulan->format('Y-m') !== $bulanDiminta) {
    $awalBulan = new DateTimeImmutable('first day of this month midnight');
}

$offsetHari = (int) $awalBulan->format('N') - 1;   // kotak kosong sebelum tanggal 1 (Senin = kolom pertama)
$jumlahHari = (int) $awalBulan->format('t');
$tanggalAwal = $awalBulan->format('Y-m-d');
$tanggalAkhir = $awalBulan->modify('+1 month')->format('Y-m-d');
$labelBulan = NAMA_BULAN[(int) $awalBulan->format('n')] . ' ' . $awalBulan->format('Y');
$hariIni = date('Y-m-d');

// Jadwal bulan ini
$jadwal = db_all(
    'SELECT id, judul, tanggal, jam, catatan FROM schedules
     WHERE user_id = ? AND tanggal >= ? AND tanggal < ?
     ORDER BY tanggal ASC, jam IS NULL, jam ASC, id ASC',
    [$userId, $tanggalAwal, $tanggalAkhir]
);

// Deadline tugas bulan ini (dari Planner)
$deadline = db_all(
    'SELECT id, nama_tugas, deadline, status FROM tasks
     WHERE user_id = ? AND deadline IS NOT NULL AND deadline >= ? AND deadline < ?
     ORDER BY deadline ASC',
    [$userId, $tanggalAwal . ' 00:00:00', $tanggalAkhir . ' 00:00:00']
);

// Kelompokkan per tanggal
$perTanggal = [];
foreach ($jadwal as $j) {
    $perTanggal[$j['tanggal']][] = [
        'tipe'  => 'jadwal',
        'id'    => (int) $j['id'],
        'judul' => $j['judul'],
        'jam'   => $j['jam'] ? substr($j['jam'], 0, 5) : null,
        'catatan' => $j['catatan'],
    ];
}
foreach ($deadline as $d) {
    $perTanggal[substr($d['deadline'], 0, 10)][] = [
        'tipe'    => 'tugas',
        'id'      => (int) $d['id'],
        'judul'   => $d['nama_tugas'],
        'jam'     => substr($d['deadline'], 11, 5),
        'selesai' => $d['status'] === 'Completed',
    ];
}

// Urutkan isi tiap tanggal berdasarkan jam
foreach ($perTanggal as &$isi) {
    usort($isi, fn ($a, $b) => strcmp($a['jam'] ?? '00:00', $b['jam'] ?? '00:00'));
}
unset($isi);
ksort($perTanggal);

$urlSekarang = $_SERVER['REQUEST_URI'] ?? base_url('pages/calendar.php');
$formJadwal = [
    'judul'   => old('judul'),
    'tanggal' => old('tanggal', $awalBulan->format('Y-m') === date('Y-m') ? $hariIni : $tanggalAwal),
    'jam'     => old('jam'),
    'catatan' => old('catatan'),
];

$pageTitle = 'Calendar';
$activeMenu = 'calendar';
require __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Calendar</h1>
        <p class="page-subtitle">Jadwal kegiatan dan deadline tugas dalam satu tampilan.</p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahJadwal">
        <i class="bi bi-plus-lg me-1"></i> Tambah Jadwal
    </button>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card">
            <div class="card-body">
                <!-- Navigasi bulan -->
                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                    <a class="btn btn-icon btn-light" href="?bulan=<?= e($awalBulan->modify('-1 month')->format('Y-m')) ?>" aria-label="Bulan sebelumnya">
                        <i class="bi bi-chevron-left"></i>
                    </a>
                    <div class="text-center">
                        <h2 class="h5 mb-0"><?= e($labelBulan) ?></h2>
                        <?php if ($awalBulan->format('Y-m') !== date('Y-m')): ?>
                            <a href="?bulan=<?= date('Y-m') ?>" class="small text-decoration-none">Kembali ke bulan ini</a>
                        <?php endif; ?>
                    </div>
                    <a class="btn btn-icon btn-light" href="?bulan=<?= e($awalBulan->modify('+1 month')->format('Y-m')) ?>" aria-label="Bulan berikutnya">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </div>

                <!-- Grid kalender -->
                <div class="cal-grid" role="grid" aria-label="Kalender <?= e($labelBulan) ?>">
                    <?php foreach (NAMA_HARI_PENDEK as $h): ?>
                        <div class="cal-head" role="columnheader"><?= e($h) ?></div>
                    <?php endforeach; ?>

                    <?php for ($i = 0; $i < $offsetHari; $i++): ?>
                        <div class="cal-day is-empty" aria-hidden="true"></div>
                    <?php endfor; ?>

                    <?php for ($tgl = 1; $tgl <= $jumlahHari; $tgl++): ?>
                        <?php
                        $key = $awalBulan->format('Y-m-') . str_pad((string) $tgl, 2, '0', STR_PAD_LEFT);
                        $isi = $perTanggal[$key] ?? [];
                        $kolom = ($offsetHari + $tgl - 1) % 7;
                        $kelas = 'cal-day'
                            . ($key === $hariIni ? ' is-today' : '')
                            . ($kolom >= 5 ? ' is-weekend' : '');
                        $labelAria = $tgl . ' ' . $labelBulan . ($isi ? ', ' . count($isi) . ' agenda' : ', kosong');
                        ?>
                        <button type="button" class="<?= $kelas ?>" data-date="<?= $key ?>" aria-label="<?= e($labelAria) ?>">
                            <span class="cal-num"><?= $tgl ?></span>
                            <?php foreach (array_slice($isi, 0, 3) as $item): ?>
                                <span class="cal-chip<?= $item['tipe'] === 'tugas' ? ' is-task' : '' ?>">
                                    <?= $item['tipe'] === 'tugas' ? '⏰ ' : '' ?><?= e($item['judul']) ?>
                                </span>
                            <?php endforeach; ?>
                            <?php if (count($isi) > 3): ?>
                                <span class="cal-chip">+<?= count($isi) - 3 ?> lagi</span>
                            <?php endif; ?>
                            <?php if ($isi): ?>
                                <span class="cal-dots">
                                    <?php foreach (array_slice($isi, 0, 4) as $item): ?>
                                        <span class="<?= $item['tipe'] === 'tugas' ? 'is-task' : '' ?>"></span>
                                    <?php endforeach; ?>
                                </span>
                            <?php endif; ?>
                        </button>
                    <?php endfor; ?>
                </div>

                <div class="d-flex flex-wrap gap-3 small text-secondary mt-3">
                    <span><span class="agenda-dot d-inline-block me-1" style="margin-top:0"></span> Jadwal</span>
                    <span><span class="agenda-dot is-task d-inline-block me-1" style="margin-top:0"></span> Deadline tugas</span>
                    <span class="ms-auto d-none d-md-inline">Klik tanggal untuk melihat / menambah jadwal</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Agenda bulan ini -->
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header"><h2 class="card-title"><i class="bi bi-list-ul"></i> Agenda <?= e($labelBulan) ?></h2></div>
            <div class="card-body pt-2">
                <?php if (!$perTanggal): ?>
                    <div class="empty-state">
                        <i class="bi bi-calendar2-heart"></i>
                        <p class="mb-0">Belum ada agenda di bulan ini.</p>
                    </div>
                <?php endif; ?>

                <?php foreach ($perTanggal as $tanggal => $items): ?>
                    <div class="agenda-date-group mb-3 p-1" id="tgl-<?= e($tanggal) ?>">
                        <div class="small fw-bold <?= $tanggal === $hariIni ? 'text-primary' : 'text-secondary' ?> text-uppercase mb-1">
                            <?= e(tgl_indo($tanggal, true)) ?><?= $tanggal === $hariIni ? ' · Hari ini' : '' ?>
                        </div>

                        <?php foreach ($items as $item): ?>
                            <div class="agenda-item">
                                <span class="agenda-dot<?= $item['tipe'] === 'tugas' ? ' is-task' : '' ?>"></span>
                                <div class="flex-grow-1 min-w-0">
                                    <?php if ($item['tipe'] === 'tugas'): ?>
                                        <a href="<?= e(base_url('pages/edit_task.php?id=' . $item['id'])) ?>"
                                           class="fw-semibold text-reset text-decoration-none text-break<?= $item['selesai'] ? ' text-decoration-line-through' : '' ?>">
                                            <?= e($item['judul']) ?>
                                        </a>
                                        <div class="small text-secondary">Deadline tugas · <?= e($item['jam']) ?></div>
                                    <?php else: ?>
                                        <div class="fw-semibold text-break"><?= e($item['judul']) ?></div>
                                        <div class="small text-secondary"><?= $item['jam'] ? e($item['jam']) : 'Sepanjang hari' ?></div>
                                        <?php if (!empty($item['catatan'])): ?>
                                            <div class="small mt-1 text-break"><?= nl2br(e($item['catatan'])) ?></div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>

                                <?php if ($item['tipe'] === 'jadwal'): ?>
                                    <div class="dropdown flex-shrink-0">
                                        <button class="btn btn-icon btn-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Aksi jadwal">
                                            <i class="bi bi-three-dots-vertical"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li><a class="dropdown-item" href="<?= e(base_url('pages/edit_schedule.php?id=' . $item['id'])) ?>"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                                            <li>
                                                <form method="POST" data-confirm="Jadwal “<?= e($item['judul']) ?>” akan dihapus." data-confirm-title="Hapus jadwal?">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="aksi" value="hapus">
                                                    <input type="hidden" name="jadwal_id" value="<?= $item['id'] ?>">
                                                    <input type="hidden" name="kembali" value="<?= e($urlSekarang) ?>">
                                                    <button type="submit" class="dropdown-item text-danger" data-no-loading><i class="bi bi-trash me-2"></i>Hapus</button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal tambah jadwal -->
<div class="modal fade" id="modalTambahJadwal" tabindex="-1" aria-labelledby="modalTambahJadwalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <form method="POST" class="modal-content needs-validation" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="tambah">
            <input type="hidden" name="kembali" value="<?= e($urlSekarang) ?>">
            <div class="modal-header">
                <h2 class="modal-title h5" id="modalTambahJadwalLabel"><i class="bi bi-calendar-plus me-2"></i>Tambah Jadwal</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <?= render_schedule_fields($formJadwal, 'tambah') ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Simpan Jadwal</button>
            </div>
        </form>
    </div>
</div>

<?php
$inlineScript = <<<'JS'
// Klik tanggal: kalau ada agenda → lompat ke daftarnya, kalau kosong → buka form tambah
document.querySelectorAll('.cal-day[data-date]').forEach(function (kotak) {
    kotak.addEventListener('click', function () {
        var tanggal = kotak.dataset.date;
        var grup = document.getElementById('tgl-' + tanggal);
        if (grup) {
            grup.scrollIntoView({ behavior: 'smooth', block: 'start' });
            grup.classList.remove('is-highlight');
            void grup.offsetWidth;
            grup.classList.add('is-highlight');
        } else {
            document.getElementById('tambahTanggal').value = tanggal;
            STUVIA.openModal('modalTambahJadwal');
        }
    });
});

// Sorot agenda kalau halaman dibuka dengan alamat #tgl-YYYY-MM-DD
if (location.hash.indexOf('#tgl-') === 0) {
    var target = document.getElementById(location.hash.slice(1));
    if (target) { target.classList.add('is-highlight'); }
}
JS;
require __DIR__ . '/../includes/layout/footer.php';
?>
