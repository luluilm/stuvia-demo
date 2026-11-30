<?php
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$userId = (int) $user['id'];
$kembali = 'pages/profile.php';

if (is_post()) {
    $aksi = input('aksi');

    // ---------- Ubah nama & email ----------
    if ($aksi === 'profil') {
        $nama = input('nama');
        $email = strtolower(input('email'));
        $passwordSekarang = (string) ($_POST['current_password'] ?? '');

        if ($nama === '' || $email === '') {
            back_with_error('Nama dan email wajib diisi.', $kembali);
        }
        if (str_length($nama) > 100) {
            back_with_error('Nama maksimal 100 karakter.', $kembali);
        }
        if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            back_with_error('Format email tidak valid.', $kembali);
        }

        $gantiEmail = $email !== strtolower($user['email']);

        if ($gantiEmail) {
            // Ganti email wajib konfirmasi password (email dipakai untuk login)
            $hash = db_value('SELECT password FROM users WHERE id = ?', [$userId]);
            if (!password_verify($passwordSekarang, (string) $hash)) {
                back_with_error('Password saat ini salah. Email tidak diubah.', $kembali);
            }
            if (db_value('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$email, $userId]) > 0) {
                back_with_error('Email sudah dipakai akun lain.', $kembali);
            }
        }

        db_exec('UPDATE users SET nama = ?, email = ? WHERE id = ?', [$nama, $email, $userId]);
        flash('success', 'Profil berhasil diperbarui.');
        redirect($kembali);
    }

    // ---------- Ganti password ----------
    if ($aksi === 'password') {
        $passwordSekarang = (string) ($_POST['current_password'] ?? '');
        $passwordBaru = (string) ($_POST['password'] ?? '');
        $konfirmasi = (string) ($_POST['password_confirm'] ?? '');

        $hash = db_value('SELECT password FROM users WHERE id = ?', [$userId]);
        if (!password_verify($passwordSekarang, (string) $hash)) {
            back_with_error('Password saat ini salah.', $kembali);
        }

        $error = password_error($passwordBaru, $konfirmasi, $user['email']);
        if ($error !== null) {
            back_with_error($error, $kembali);
        }
        if (password_verify($passwordBaru, (string) $hash)) {
            back_with_error('Password baru tidak boleh sama dengan password lama.', $kembali);
        }

        // session_version naik → semua perangkat lain otomatis logout
        db_exec(
            'UPDATE users SET password = ?, session_version = session_version + 1 WHERE id = ?',
            [password_hash($passwordBaru, PASSWORD_DEFAULT), $userId]
        );
        db_exec('DELETE FROM remember_tokens WHERE user_id = ?', [$userId]);

        $masihIngat = !empty($_SESSION['remember_selector']);
        $userBaru = db_one('SELECT id, session_version FROM users WHERE id = ?', [$userId]);
        login_user($userBaru, $masihIngat);

        flash('success', 'Password berhasil diganti. Perangkat lain sudah otomatis logout.');
        redirect($kembali);
    }

    // ---------- Logout dari semua perangkat ----------
    if ($aksi === 'logout_semua') {
        db_exec('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$userId]);
        db_exec('DELETE FROM remember_tokens WHERE user_id = ?', [$userId]);
        logout_user();
        flash('success', 'Kamu sudah logout dari semua perangkat. Silakan login kembali.');
        redirect('pages/login.php');
    }

    // ---------- Hapus akun ----------
    if ($aksi === 'hapus_akun') {
        $hash = db_value('SELECT password FROM users WHERE id = ?', [$userId]);
        if (!password_verify((string) ($_POST['current_password'] ?? ''), (string) $hash)) {
            back_with_error('Password salah. Akun tidak dihapus.', $kembali);
        }

        $fileMateri = db_all('SELECT path_file FROM materials WHERE user_id = ? AND path_file IS NOT NULL', [$userId]);

        db()->begin_transaction();
        try {
            db_exec('DELETE FROM focus_sessions WHERE user_id = ?', [$userId]);
            db_exec('DELETE FROM materials WHERE user_id = ?', [$userId]);
            db_exec('DELETE FROM schedules WHERE user_id = ?', [$userId]);
            db_exec('DELETE FROM tasks WHERE user_id = ?', [$userId]);
            db_exec('DELETE FROM remember_tokens WHERE user_id = ?', [$userId]);
            db_exec('DELETE FROM login_attempts WHERE email = ?', [$user['email']]);
            db_exec('DELETE FROM users WHERE id = ?', [$userId]);
            db()->commit();
        } catch (Throwable $e) {
            db()->rollback();
            throw $e;
        }

        foreach ($fileMateri as $f) {
            $lokasi = APP_ROOT . '/uploads/materials/' . basename($f['path_file']);
            if (is_file($lokasi)) {
                unlink($lokasi);
            }
        }

        logout_user();
        flash('success', 'Akunmu beserta seluruh datanya sudah dihapus.');
        redirect('pages/login.php');
    }

    redirect($kembali);
}

// ---------- Data untuk tampilan ----------
$ringkasan = db_one(
    "SELECT
        (SELECT COUNT(*) FROM tasks WHERE user_id = ?) AS total_tugas,
        (SELECT COUNT(*) FROM tasks WHERE user_id = ? AND status = 'Completed') AS tugas_selesai,
        (SELECT COALESCE(SUM(duration_minutes), 0) FROM focus_sessions WHERE user_id = ?) AS menit_fokus,
        (SELECT COUNT(*) FROM materials WHERE user_id = ?) AS total_materi",
    [$userId, $userId, $userId, $userId]
);

$tokenAktif = (int) db_value(
    'SELECT COUNT(*) FROM remember_tokens WHERE user_id = ? AND expires_at > ?',
    [$userId, date('Y-m-d H:i:s')]
);

$inisial = strtoupper(substr(trim($user['nama']) ?: 'S', 0, 1));
$aturan = password_rules('');

$pageTitle = 'Profile';
$activeMenu = 'profile';
require __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Profil Saya</h1>
        <p class="page-subtitle">Kelola informasi akun dan keamanan login-mu.</p>
    </div>
</div>

<div class="row g-4">
    <!-- Ringkasan akun -->
    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-body text-center p-4">
                <span class="avatar avatar-lg mx-auto mb-3"><?= e($inisial) ?></span>
                <h2 class="h5 mb-1 text-break"><?= e($user['nama']) ?></h2>
                <p class="text-secondary mb-4 text-break"><?= e($user['email']) ?></p>

                <div class="row g-2 text-start">
                    <?php
                    $kotak = [
                        ['Total tugas', (int) $ringkasan['total_tugas'], 'bi-list-check', 'tone-rose'],
                        ['Tugas selesai', (int) $ringkasan['tugas_selesai'], 'bi-check2-circle', 'tone-green'],
                        ['Waktu fokus', format_menit((int) $ringkasan['menit_fokus']), 'bi-stopwatch', 'tone-gold'],
                        ['Materi', (int) $ringkasan['total_materi'], 'bi-journal-bookmark', 'tone-purple'],
                    ];
                    ?>
                    <?php foreach ($kotak as [$label, $nilai, $ikon, $tone]): ?>
                        <div class="col-6">
                            <div class="border rounded-3 p-2 h-100">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="stat-icon <?= $tone ?> mb-0" style="width:2rem;height:2rem;font-size:.95rem"><i class="bi <?= $ikon ?>"></i></span>
                                    <div class="min-w-0">
                                        <div class="fw-bold text-truncate"><?= e((string) $nilai) ?></div>
                                        <div class="stat-hint text-truncate"><?= e($label) ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Sesi login -->
        <div class="card">
            <div class="card-header"><h2 class="card-title"><i class="bi bi-shield-check"></i> Sesi Login</h2></div>
            <div class="card-body">
                <?php if (!empty($_SESSION['auth_expires'])): ?>
                    <p class="mb-2">
                        <i class="bi bi-check-circle-fill text-success me-1"></i>
                        <strong>“Ingat saya” aktif</strong> di perangkat ini.
                    </p>
                    <p class="text-secondary small">
                        Kamu tetap login walaupun browser ditutup, sampai
                        <strong><?= e(tgl_jam_indo(date('Y-m-d H:i:s', (int) $_SESSION['auth_expires']))) ?></strong>.
                    </p>
                <?php else: ?>
                    <p class="mb-2"><i class="bi bi-info-circle me-1"></i> Login biasa (tanpa “Ingat saya”).</p>
                    <p class="text-secondary small">Kamu akan otomatis logout saat browser ditutup.</p>
                <?php endif; ?>

                <p class="text-secondary small mb-3">Perangkat dengan “Ingat saya” aktif: <strong><?= $tokenAktif ?></strong></p>

                <form method="POST" data-confirm="Semua perangkat (termasuk yang ini) akan logout." data-confirm-title="Logout semua perangkat?" data-confirm-button="Ya, logout semua">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="logout_semua">
                    <button type="submit" class="btn btn-outline-primary w-100">
                        <i class="bi bi-box-arrow-right me-1"></i> Logout dari semua perangkat
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-8">
        <!-- Edit profil -->
        <div class="card mb-4">
            <div class="card-header"><h2 class="card-title"><i class="bi bi-person"></i> Informasi Akun</h2></div>
            <div class="card-body">
                <form method="POST" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="profil">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="nama" class="form-label">Nama lengkap</label>
                            <input type="text" class="form-control" id="nama" name="nama" maxlength="100" required
                                   value="<?= e(old('nama', $user['nama'])) ?>">
                            <div class="invalid-feedback">Nama wajib diisi.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control" id="email" name="email" maxlength="100" required
                                   value="<?= e(old('email', $user['email'])) ?>" data-original="<?= e($user['email']) ?>">
                            <div class="invalid-feedback">Masukkan email yang valid.</div>
                        </div>
                        <div class="col-12 d-none" id="konfirmasiEmail">
                            <label for="profilPassword" class="form-label">Password saat ini</label>
                            <input type="password" class="form-control" id="profilPassword" name="current_password" autocomplete="current-password">
                            <div class="form-text">Diperlukan untuk mengganti email.</div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary mt-4"><i class="bi bi-save me-1"></i> Simpan Perubahan</button>
                </form>
            </div>
        </div>

        <!-- Ganti password -->
        <div class="card mb-4">
            <div class="card-header"><h2 class="card-title"><i class="bi bi-key"></i> Ganti Password</h2></div>
            <div class="card-body">
                <form method="POST" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="password">

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="currentPassword" class="form-label">Password saat ini</label>
                            <input type="password" class="form-control" id="currentPassword" name="current_password" required autocomplete="current-password">
                            <div class="invalid-feedback">Password saat ini wajib diisi.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="newPassword" class="form-label">Password baru</label>
                            <div class="input-group has-validation">
                                <input type="password" class="form-control" id="newPassword" name="password" required
                                       minlength="8" maxlength="72" autocomplete="new-password"
                                       data-password-rules="#profileRules" data-strength-bar="#profileStrength"
                                       data-strength-label="#profileStrengthLabel" data-confirm-input="#newPasswordConfirm">
                                <button class="btn btn-light border" type="button" data-toggle-password="#newPassword" aria-label="Tampilkan password">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <div class="invalid-feedback">Password belum memenuhi syarat.</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="newPasswordConfirm" class="form-label">Konfirmasi password baru</label>
                            <input type="password" class="form-control" id="newPasswordConfirm" name="password_confirm" required autocomplete="new-password">
                            <div class="invalid-feedback">Konfirmasi password harus sama.</div>
                        </div>
                        <div class="col-12">
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress strength-bar flex-grow-1" role="progressbar" aria-label="Kekuatan password" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                                    <div class="progress-bar" id="profileStrength" style="width:0"></div>
                                </div>
                                <small class="text-secondary fw-semibold" id="profileStrengthLabel" style="min-width:5.5rem;text-align:right"></small>
                            </div>
                            <ul class="password-rules" id="profileRules">
                                <?php foreach ($aturan as $kunci => [, $teks]): ?>
                                    <li data-rule="<?= e($kunci) ?>"><?= e($teks) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary mt-4"><i class="bi bi-shield-lock me-1"></i> Ganti Password</button>
                </form>
            </div>
        </div>

        <!-- Zona berbahaya -->
        <div class="card border-danger-subtle">
            <div class="card-header"><h2 class="card-title text-danger"><i class="bi bi-exclamation-octagon text-danger"></i> Hapus Akun</h2></div>
            <div class="card-body">
                <p class="text-secondary">Semua tugas, jadwal, sesi fokus, dan materi (termasuk file) akan dihapus permanen dan tidak bisa dikembalikan.</p>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalHapusAkun">
                    <i class="bi bi-trash me-1"></i> Hapus akun saya
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal hapus akun -->
<div class="modal fade" id="modalHapusAkun" tabindex="-1" aria-labelledby="modalHapusAkunLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content needs-validation" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="hapus_akun">
            <div class="modal-header">
                <h2 class="modal-title h5" id="modalHapusAkunLabel">Hapus akun permanen?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p>Ketik password-mu untuk mengonfirmasi. Tindakan ini <strong>tidak bisa dibatalkan</strong>.</p>
                <label for="hapusPassword" class="form-label">Password</label>
                <input type="password" class="form-control" id="hapusPassword" name="current_password" required autocomplete="current-password">
                <div class="invalid-feedback">Password wajib diisi.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger">Hapus akun</button>
            </div>
        </form>
    </div>
</div>

<?php
$inlineScript = <<<'JS'
// Tampilkan kolom password hanya kalau email diubah
(function () {
    var email = document.getElementById('email');
    var kotak = document.getElementById('konfirmasiEmail');
    var pw = document.getElementById('profilPassword');
    function cek() {
        var berubah = email.value.trim().toLowerCase() !== email.dataset.original.toLowerCase();
        kotak.classList.toggle('d-none', !berubah);
        pw.required = berubah;
    }
    email.addEventListener('input', cek);
    cek();
})();
JS;
require __DIR__ . '/../includes/layout/footer.php';
?>
