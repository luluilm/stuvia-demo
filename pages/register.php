<?php
require_once __DIR__ . '/../includes/init.php';

redirect_if_logged_in();

if (is_post()) {
    $nama = input('nama');
    $email = strtolower(input('email'));
    $password = (string) ($_POST['password'] ?? '');
    $konfirmasi = (string) ($_POST['password_confirm'] ?? '');
    $kembali = 'pages/register.php';

    if ($nama === '' || $email === '' || $password === '') {
        back_with_error('Semua kolom wajib diisi.', $kembali);
    }
    if (str_length($nama) > 100) {
        back_with_error('Nama maksimal 100 karakter.', $kembali);
    }
    if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        back_with_error('Format email tidak valid.', $kembali);
    }

    $errorPassword = password_error($password, $konfirmasi, $email);
    if ($errorPassword !== null) {
        back_with_error($errorPassword, $kembali);
    }

    if (db_value('SELECT COUNT(*) FROM users WHERE email = ?', [$email]) > 0) {
        back_with_error('Email sudah terdaftar. Silakan login atau gunakan email lain.', $kembali);
    }

    db_exec(
        'INSERT INTO users (nama, email, password) VALUES (?, ?, ?)',
        [$nama, $email, password_hash($password, PASSWORD_DEFAULT)]
    );

    // Langsung login setelah daftar
    login_user(['id' => db_insert_id(), 'session_version' => 0], false);

    flash('success', 'Akun berhasil dibuat. Selamat datang di STUVIA, ' . $nama . '!');
    redirect('index.php');
}

$aturan = password_rules('');

$pageTitle = 'Daftar';
$layout = 'auth';
require __DIR__ . '/../includes/layout/header.php';
?>

<div class="card auth-card border-0">
    <div class="row g-0">
        <div class="col-lg-5 d-none d-lg-flex auth-brand">
            <div>
                <img src="<?= e(base_url('assets/logo-stuvia.png')) ?>" alt="Logo STUVIA" class="mb-4">
                <h1>Mulai perjalanan belajarmu.</h1>
                <p class="mb-0">Gratis, tanpa ribet. Semua tugas, jadwal, dan materi kuliah di satu tempat.</p>
            </div>
            <ul class="list-unstyled mb-0">
                <li class="auth-feature"><i class="bi bi-shield-lock"></i><span>Password disimpan terenkripsi (hash), tidak bisa dibaca siapa pun</span></li>
                <li class="auth-feature"><i class="bi bi-phone"></i><span>Nyaman dipakai di laptop maupun HP</span></li>
            </ul>
        </div>

        <div class="col-lg-7">
            <div class="auth-form">
                <div class="d-lg-none text-center mb-4">
                    <img src="<?= e(base_url('assets/logo-stuvia.png')) ?>" alt="Logo STUVIA" width="88" height="88" class="rounded-4">
                </div>

                <div class="d-flex justify-content-between align-items-start mb-4">
                    <div>
                        <h2 class="h3 fw-bold mb-1">Buat akun</h2>
                        <p class="text-secondary mb-0">Isi data di bawah untuk mendaftar.</p>
                    </div>
                    <button class="btn btn-icon btn-light" type="button" data-theme-toggle aria-label="Ganti tema terang/gelap">
                        <i class="bi bi-moon-stars theme-icon-dark"></i>
                        <i class="bi bi-sun theme-icon-light"></i>
                    </button>
                </div>

                <form method="POST" class="needs-validation" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="nama" class="form-label">Nama lengkap</label>
                        <input type="text" class="form-control" id="nama" name="nama" required maxlength="100"
                               autocomplete="name" placeholder="Nama lengkapmu" value="<?= e(old('nama')) ?>">
                        <div class="invalid-feedback">Nama wajib diisi.</div>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email" required maxlength="100"
                               autocomplete="email" placeholder="nama@email.com" value="<?= e(old('email')) ?>">
                        <div class="invalid-feedback">Masukkan email yang valid.</div>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group has-validation">
                            <input type="password" class="form-control" id="password" name="password" required
                                   minlength="8" maxlength="72" autocomplete="new-password" placeholder="Buat password"
                                   aria-describedby="passwordRules"
                                   data-password-rules="#passwordRules" data-strength-bar="#strengthBar"
                                   data-strength-label="#strengthLabel" data-confirm-input="#password_confirm">
                            <button class="btn btn-light border" type="button" data-toggle-password="#password" aria-label="Tampilkan password">
                                <i class="bi bi-eye"></i>
                            </button>
                            <div class="invalid-feedback">Password belum memenuhi semua syarat di bawah.</div>
                        </div>

                        <div class="d-flex align-items-center gap-2 mt-2">
                            <div class="progress strength-bar flex-grow-1" role="progressbar" aria-label="Kekuatan password" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                                <div class="progress-bar" id="strengthBar" style="width:0"></div>
                            </div>
                            <small class="text-secondary fw-semibold" id="strengthLabel" style="min-width:5.5rem;text-align:right"></small>
                        </div>

                        <ul class="password-rules" id="passwordRules">
                            <?php foreach ($aturan as $kunci => [, $teks]): ?>
                                <li data-rule="<?= e($kunci) ?>"><?= e($teks) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="mb-4">
                        <label for="password_confirm" class="form-label">Konfirmasi password</label>
                        <input type="password" class="form-control" id="password_confirm" name="password_confirm" required
                               autocomplete="new-password" placeholder="Ketik ulang password">
                        <div class="invalid-feedback">Konfirmasi password harus sama.</div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg w-100">
                        <i class="bi bi-person-plus me-1"></i> Buat Akun
                    </button>
                </form>

                <p class="text-center text-secondary mt-4 mb-0">
                    Sudah punya akun? <a href="<?= e(base_url('pages/login.php')) ?>" class="fw-semibold">Masuk di sini</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/layout/footer.php'; ?>
