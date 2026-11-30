<?php
/**
 * STUVIA - Fungsi khusus jadwal (Calendar & Edit Jadwal)
 */

/**
 * Validasi isian form jadwal. Mengembalikan [data, pesanError].
 */
function validate_schedule_input(array $input): array
{
    $judul = trim((string) ($input['judul'] ?? ''));
    $tanggal = trim((string) ($input['tanggal'] ?? ''));
    $jam = trim((string) ($input['jam'] ?? ''));
    $catatan = trim((string) ($input['catatan'] ?? ''));

    $tanggalObj = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
    $tanggalValid = $tanggalObj && $tanggalObj->format('Y-m-d') === $tanggal;
    $jamValid = $jam === '' || (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $jam);

    $error = match (true) {
        $judul === ''                => 'Judul jadwal wajib diisi.',
        str_length($judul) > 150     => 'Judul maksimal 150 karakter.',
        !$tanggalValid               => 'Tanggal jadwal tidak valid.',
        !$jamValid                   => 'Format jam tidak valid.',
        str_length($catatan) > 2000  => 'Catatan maksimal 2000 karakter.',
        default                      => null,
    };

    return [[
        'judul'   => $judul,
        'tanggal' => $tanggal,
        'jam'     => $jam === '' ? null : $jam . ':00',
        'catatan' => $catatan,
    ], $error];
}

/** Isi form jadwal (modal tambah & halaman edit). */
function render_schedule_fields(array $j, string $prefix = 'jadwal'): string
{
    ob_start();
    ?>
    <div class="mb-3">
        <label class="form-label" for="<?= $prefix ?>Judul">Judul jadwal <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="<?= $prefix ?>Judul" name="judul" maxlength="150" required
               placeholder="Contoh: Kuliah Basis Data" value="<?= e($j['judul'] ?? '') ?>">
        <div class="invalid-feedback">Judul jadwal wajib diisi.</div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-7">
            <label class="form-label" for="<?= $prefix ?>Tanggal">Tanggal <span class="text-danger">*</span></label>
            <input type="date" class="form-control" id="<?= $prefix ?>Tanggal" name="tanggal" required value="<?= e($j['tanggal'] ?? '') ?>">
            <div class="invalid-feedback">Tanggal wajib diisi.</div>
        </div>
        <div class="col-5">
            <label class="form-label" for="<?= $prefix ?>Jam">Jam</label>
            <input type="time" class="form-control" id="<?= $prefix ?>Jam" name="jam" value="<?= e(substr((string) ($j['jam'] ?? ''), 0, 5)) ?>">
        </div>
    </div>
    <div>
        <label class="form-label" for="<?= $prefix ?>Catatan">Catatan</label>
        <textarea class="form-control" id="<?= $prefix ?>Catatan" name="catatan" rows="3" maxlength="2000"
                  placeholder="Ruangan, link meeting, dll. (opsional)"><?= e($j['catatan'] ?? '') ?></textarea>
    </div>
    <?php
    return (string) ob_get_clean();
}
