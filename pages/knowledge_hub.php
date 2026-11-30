<?php
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$userId = (int) $user['id'];
$maksMb = (int) CONFIG['upload']['max_mb'];
$folderUpload = APP_ROOT . '/uploads/materials/';

// Tipe file yang diizinkan, dicek dari ISI file (MIME), bukan dari nama file
const TIPE_FILE = [
    'application/pdf' => ['jenis' => 'pdf',    'ekstensi' => 'pdf'],
    'image/jpeg'      => ['jenis' => 'gambar', 'ekstensi' => 'jpg'],
    'image/png'       => ['jenis' => 'gambar', 'ekstensi' => 'png'],
    'image/webp'      => ['jenis' => 'gambar', 'ekstensi' => 'webp'],
];

// =============================================================
// PROSES FORM
// =============================================================
if (is_post()) {
    $aksi = input('aksi');
    $kembali = safe_return(input('kembali'), 'pages/knowledge_hub.php');

    // ---------- Tambah materi ----------
    if ($aksi === 'tambah') {
        $judul = input('judul');
        $deskripsi = input('deskripsi');
        $jenis = input('jenis_materi');

        if ($judul === '' || str_length($judul) > 150) {
            back_with_error('Judul materi wajib diisi (maks. 150 karakter).', $kembali, 'modalTambahMateri');
        }
        if (!in_array($jenis, ['teks', 'pdf', 'gambar'], true)) {
            back_with_error('Jenis materi tidak valid.', $kembali, 'modalTambahMateri');
        }

        if ($jenis === 'teks') {
            $isi = input('isi_materi');
            if ($isi === '') {
                back_with_error('Isi materi wajib diisi.', $kembali, 'modalTambahMateri');
            }

            db_exec(
                "INSERT INTO materials (user_id, subject_id, judul, deskripsi, jenis_materi, isi_materi, nama_file, path_file)
                 VALUES (?, NULL, ?, ?, 'teks', ?, NULL, NULL)",
                [$userId, $judul, $deskripsi, $isi]
            );

            flash('success', 'Catatan “' . $judul . '” disimpan.');
            redirect($kembali);
        }

        // Materi berupa file (PDF / gambar)
        $file = $_FILES['file_materi'] ?? null;

        if (!$file || !is_array($file) || $file['error'] !== UPLOAD_ERR_OK) {
            $pesan = match ($file['error'] ?? UPLOAD_ERR_NO_FILE) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas server.',
                UPLOAD_ERR_NO_FILE => 'Pilih file yang akan diunggah.',
                default => 'File gagal diunggah. Silakan coba lagi.',
            };
            back_with_error($pesan, $kembali, 'modalTambahMateri');
        }

        if ($file['size'] > $maksMb * 1024 * 1024) {
            back_with_error('Ukuran file maksimal ' . $maksMb . ' MB.', $kembali, 'modalTambahMateri');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!isset(TIPE_FILE[$mime]) || TIPE_FILE[$mime]['jenis'] !== $jenis) {
            back_with_error('Format file tidak sesuai dengan jenis materi.', $kembali, 'modalTambahMateri');
        }

        if (!is_dir($folderUpload)) {
            mkdir($folderUpload, 0755, true);
        }

        // Nama file acak agar tidak bisa ditebak & tidak bentrok
        $namaSimpan = bin2hex(random_bytes(16)) . '.' . TIPE_FILE[$mime]['ekstensi'];
        $namaAsli = mb_substr(basename((string) $file['name']), 0, 200);

        if (!move_uploaded_file($file['tmp_name'], $folderUpload . $namaSimpan)) {
            back_with_error('File gagal disimpan di server.', $kembali, 'modalTambahMateri');
        }

        try {
            db_exec(
                'INSERT INTO materials (user_id, subject_id, judul, deskripsi, jenis_materi, isi_materi, nama_file, path_file)
                 VALUES (?, NULL, ?, ?, ?, NULL, ?, ?)',
                [$userId, $judul, $deskripsi, $jenis, $namaAsli, 'uploads/materials/' . $namaSimpan]
            );
        } catch (Throwable $e) {
            unlink($folderUpload . $namaSimpan);
            throw $e;
        }

        flash('success', 'Materi “' . $judul . '” berhasil diunggah.');
        redirect($kembali);
    }

    // ---------- Hapus materi ----------
    if ($aksi === 'hapus') {
        $materiId = (int) input('materi_id');
        $materi = db_one('SELECT path_file FROM materials WHERE id = ? AND user_id = ?', [$materiId, $userId]);

        if (!$materi) {
            flash('danger', 'Materi tidak ditemukan.');
            redirect($kembali);
        }

        db_exec('DELETE FROM materials WHERE id = ? AND user_id = ?', [$materiId, $userId]);

        if (!empty($materi['path_file'])) {
            $lokasi = $folderUpload . basename($materi['path_file']);
            if (is_file($lokasi)) {
                unlink($lokasi);
            }
        }

        flash('success', 'Materi berhasil dihapus.');
        redirect($kembali);
    }

    redirect($kembali);
}

// =============================================================
// DAFTAR MATERI (pencarian, filter jenis, halaman)
// =============================================================
$cari = mb_substr(query('q'), 0, 100);
$filterJenis = in_array(query('jenis'), ['teks', 'pdf', 'gambar'], true) ? query('jenis') : '';

$where = ['user_id = ?'];
$params = [$userId];

if ($filterJenis !== '') {
    $where[] = 'jenis_materi = ?';
    $params[] = $filterJenis;
}
if ($cari !== '') {
    $where[] = '(judul LIKE ? OR deskripsi LIKE ? OR isi_materi LIKE ?)';
    array_push($params, "%$cari%", "%$cari%", "%$cari%");
}

$sqlWhere = implode(' AND ', $where);
$total = (int) db_value("SELECT COUNT(*) FROM materials WHERE $sqlWhere", $params);
$hal = paginate($total, 9, (int) query('page', '1'));

$daftarMateri = db_all(
    "SELECT id, judul, deskripsi, jenis_materi, isi_materi, nama_file, created_at
     FROM materials WHERE $sqlWhere
     ORDER BY created_at DESC, id DESC
     LIMIT ? OFFSET ?",
    array_merge($params, [$hal['limit'], $hal['offset']])
);

$jumlahJenis = db_one(
    "SELECT COUNT(*) AS semua,
            COALESCE(SUM(jenis_materi = 'teks'), 0) AS teks,
            COALESCE(SUM(jenis_materi = 'pdf'), 0) AS pdf,
            COALESCE(SUM(jenis_materi = 'gambar'), 0) AS gambar
     FROM materials WHERE user_id = ?",
    [$userId]
);

$filterAktif = ['jenis' => $filterJenis, 'q' => $cari];
$urlSekarang = $_SERVER['REQUEST_URI'] ?? base_url('pages/knowledge_hub.php');
$jenisLama = old('jenis_materi', 'teks');

$ikonJenis = ['teks' => 'bi-file-text', 'pdf' => 'bi-file-earmark-pdf', 'gambar' => 'bi-image'];
$labelJenis = ['teks' => 'Catatan', 'pdf' => 'PDF', 'gambar' => 'Gambar'];

$pageTitle = 'Knowledge Hub';
$activeMenu = 'knowledge';
require __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Knowledge Hub</h1>
        <p class="page-subtitle">Simpan catatan, PDF, dan gambar materi kuliah di satu tempat.</p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahMateri">
        <i class="bi bi-plus-lg me-1"></i> Tambah Materi
    </button>
</div>

<div class="card mb-4">
    <div class="card-body">
        <ul class="nav nav-pills mb-3">
            <?php foreach (['' => 'Semua', 'teks' => 'Catatan', 'pdf' => 'PDF', 'gambar' => 'Gambar'] as $kunci => $label): ?>
                <li class="nav-item">
                    <a class="nav-link<?= $filterJenis === $kunci ? ' active' : '' ?>"
                       href="<?= e(query_string(['jenis' => $kunci, 'q' => $cari]) ?: '?') ?>">
                        <?= e($label) ?>
                        <span class="badge rounded-pill <?= $filterJenis === $kunci ? 'text-bg-light' : 'bg-body-tertiary text-body' ?> ms-1">
                            <?= (int) $jumlahJenis[$kunci === '' ? 'semua' : $kunci] ?>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <form method="GET" role="search">
            <input type="hidden" name="jenis" value="<?= e($filterJenis) ?>">
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="search" class="form-control" name="q" value="<?= e($cari) ?>" placeholder="Cari judul, deskripsi, atau isi catatan…" aria-label="Cari materi">
                <button type="submit" class="btn btn-primary" data-no-loading>Cari</button>
            </div>
        </form>
    </div>
</div>

<?php if (!$daftarMateri): ?>
    <div class="card">
        <div class="card-body empty-state">
            <i class="bi bi-journal-plus"></i>
            <?php if ($cari !== '' || $filterJenis !== ''): ?>
                <p class="mb-2">Tidak ada materi yang cocok.</p>
                <a href="?" class="btn btn-light btn-sm">Reset pencarian</a>
            <?php else: ?>
                <p class="mb-3">Belum ada materi. Simpan catatan atau file pertamamu!</p>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTambahMateri">Tambah materi</button>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <p class="text-secondary small"><?= $hal['total'] ?> materi<?= $cari !== '' ? ' untuk “' . e($cari) . '”' : '' ?></p>

    <div class="row g-3">
        <?php foreach ($daftarMateri as $m): ?>
            <?php
            $id = (int) $m['id'];
            $urlPreview = base_url('pages/download.php?id=' . $id . '&mode=preview');
            $urlUnduh = base_url('pages/download.php?id=' . $id);
            ?>
            <div class="col-md-6 col-xxl-4">
                <article class="card material-card">
                    <div class="card-body d-flex flex-column">
                        <?php if ($m['jenis_materi'] === 'gambar'): ?>
                            <button type="button" class="material-thumb border-0 p-0 mb-3" data-bs-toggle="modal" data-bs-target="#modalBaca"
                                    data-judul="<?= e($m['judul']) ?>" data-gambar="<?= e($urlPreview) ?>" aria-label="Lihat gambar <?= e($m['judul']) ?>">
                                <img src="<?= e($urlPreview) ?>" alt="" loading="lazy">
                            </button>
                        <?php else: ?>
                            <div class="material-thumb mb-3"><i class="bi <?= $ikonJenis[$m['jenis_materi']] ?? 'bi-file' ?>"></i></div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <h2 class="h6 fw-bold mb-0 text-break"><?= e($m['judul']) ?></h2>
                            <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis flex-shrink-0">
                                <?= e($labelJenis[$m['jenis_materi']] ?? $m['jenis_materi']) ?>
                            </span>
                        </div>
                        <small class="text-secondary mb-2"><?= e(tgl_indo($m['created_at'])) ?><?= $m['nama_file'] ? ' · ' . e($m['nama_file']) : '' ?></small>

                        <?php if (!empty($m['deskripsi'])): ?>
                            <p class="task-desc mb-3"><?= e($m['deskripsi']) ?></p>
                        <?php endif; ?>

                        <div class="d-flex flex-wrap gap-2 mt-auto pt-2">
                            <?php if ($m['jenis_materi'] === 'teks'): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalBaca"
                                        data-judul="<?= e($m['judul']) ?>" data-isi="#isi-<?= $id ?>">
                                    <i class="bi bi-book me-1"></i> Baca
                                </button>
                                <template id="isi-<?= $id ?>"><?= e($m['isi_materi']) ?></template>
                            <?php elseif ($m['jenis_materi'] === 'pdf'): ?>
                                <a href="<?= e($urlPreview) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-eye me-1"></i> Buka PDF
                                </a>
                            <?php endif; ?>

                            <?php if ($m['jenis_materi'] !== 'teks'): ?>
                                <a href="<?= e($urlUnduh) ?>" class="btn btn-sm btn-light"><i class="bi bi-download me-1"></i> Unduh</a>
                            <?php endif; ?>

                            <form method="POST" class="ms-auto" data-confirm="Materi “<?= e($m['judul']) ?>” akan dihapus permanen." data-confirm-title="Hapus materi?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="materi_id" value="<?= $id ?>">
                                <input type="hidden" name="kembali" value="<?= e($urlSekarang) ?>">
                                <button type="submit" class="btn btn-sm btn-icon text-danger" aria-label="Hapus materi <?= e($m['judul']) ?>" data-no-loading>
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>

    <?= render_pagination($hal, $filterAktif) ?>
<?php endif; ?>

<!-- Modal baca catatan / lihat gambar -->
<div class="modal fade" id="modalBaca" tabindex="-1" aria-labelledby="modalBacaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5 text-break" id="modalBacaLabel">Materi</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="modalBacaIsi"></div>
        </div>
    </div>
</div>

<!-- Modal tambah materi -->
<div class="modal fade" id="modalTambahMateri" tabindex="-1" aria-labelledby="modalTambahMateriLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
        <form method="POST" enctype="multipart/form-data" class="modal-content needs-validation" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="tambah">
            <input type="hidden" name="kembali" value="<?= e($urlSekarang) ?>">
            <div class="modal-header">
                <h2 class="modal-title h5" id="modalTambahMateriLabel"><i class="bi bi-journal-plus me-2"></i>Tambah Materi</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <fieldset class="mb-3">
                    <legend class="form-label">Jenis materi</legend>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach (['teks' => 'Catatan', 'pdf' => 'PDF', 'gambar' => 'Gambar'] as $kunci => $label): ?>
                            <input type="radio" class="btn-check" name="jenis_materi" id="jenis-<?= $kunci ?>" value="<?= $kunci ?>" <?= $jenisLama === $kunci ? 'checked' : '' ?>>
                            <label class="btn btn-outline-primary" for="jenis-<?= $kunci ?>"><i class="bi <?= $ikonJenis[$kunci] ?> me-1"></i><?= $label ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="mb-3">
                    <label for="judulMateri" class="form-label">Judul <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="judulMateri" name="judul" maxlength="150" required
                           placeholder="Contoh: Rangkuman Struktur Data Bab 3" value="<?= e(old('judul')) ?>">
                    <div class="invalid-feedback">Judul wajib diisi.</div>
                </div>

                <div class="mb-3">
                    <label for="deskripsiMateri" class="form-label">Deskripsi</label>
                    <input type="text" class="form-control" id="deskripsiMateri" name="deskripsi" maxlength="255"
                           placeholder="Deskripsi singkat (opsional)" value="<?= e(old('deskripsi')) ?>">
                </div>

                <div id="bagianTeks">
                    <label for="isiMateri" class="form-label">Isi catatan <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="isiMateri" name="isi_materi" rows="8"
                              placeholder="Tulis catatan atau rangkuman materi di sini…"><?= e(old('isi_materi')) ?></textarea>
                    <div class="invalid-feedback">Isi catatan wajib diisi.</div>
                </div>

                <div id="bagianFile" class="d-none">
                    <label for="fileMateri" class="form-label">File <span class="text-danger">*</span></label>
                    <input type="file" class="form-control" id="fileMateri" name="file_materi" data-max-mb="<?= $maksMb ?>">
                    <div class="form-text" id="keteranganFile"></div>
                    <div class="invalid-feedback">Pilih file terlebih dahulu.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-cloud-arrow-up me-1"></i> Simpan Materi</button>
            </div>
        </form>
    </div>
</div>

<?php
$inlineScript = 'var MAKS_MB = ' . $maksMb . ';' . <<<'JS'

// Ganti isian form sesuai jenis materi
(function () {
    var radios = document.querySelectorAll('[name="jenis_materi"]');
    var bagianTeks = document.getElementById('bagianTeks');
    var bagianFile = document.getElementById('bagianFile');
    var isi = document.getElementById('isiMateri');
    var file = document.getElementById('fileMateri');
    var ket = document.getElementById('keteranganFile');

    function atur() {
        var jenis = document.querySelector('[name="jenis_materi"]:checked').value;
        var teks = jenis === 'teks';
        bagianTeks.classList.toggle('d-none', !teks);
        bagianFile.classList.toggle('d-none', teks);
        isi.required = teks;
        file.required = !teks;
        if (jenis === 'pdf') {
            file.accept = '.pdf,application/pdf';
            ket.textContent = 'Format PDF, maksimal ' + MAKS_MB + ' MB.';
        } else if (jenis === 'gambar') {
            file.accept = '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp';
            ket.textContent = 'Format JPG, PNG, atau WebP, maksimal ' + MAKS_MB + ' MB.';
        }
    }

    radios.forEach(function (r) { r.addEventListener('change', atur); });
    atur();
})();

// Isi modal "Baca" dari tombol yang diklik
document.getElementById('modalBaca').addEventListener('show.bs.modal', function (e) {
    var tombol = e.relatedTarget;
    var wadah = document.getElementById('modalBacaIsi');
    document.getElementById('modalBacaLabel').textContent = tombol.dataset.judul;
    wadah.innerHTML = '';

    if (tombol.dataset.gambar) {
        var img = document.createElement('img');
        img.src = tombol.dataset.gambar;
        img.alt = tombol.dataset.judul;
        img.className = 'img-fluid rounded-3 d-block mx-auto';
        wadah.appendChild(img);
    } else {
        var div = document.createElement('div');
        div.className = 'material-text';
        // <template> berisi teks yang sudah di-escape oleh PHP
        div.textContent = document.querySelector(tombol.dataset.isi).content.textContent;
        wadah.appendChild(div);
    }
});
JS;
require __DIR__ . '/../includes/layout/footer.php';
?>
