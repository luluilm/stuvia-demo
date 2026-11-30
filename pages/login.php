<?php
require_once __DIR__ . '/../includes/init.php';

redirect_if_logged_in();

$next = query('next');

if (is_post()) {
    $email = strtolower(input('email'));
    $password = (string) ($_POST['password'] ?? '');
    $ingatSaya = isset($_POST['remember']);
    $next = input('next');
    $kembali = 'pages/login.php' . query_string(['next' => $next]);
    $ip = client_ip();

    if ($email === '' || $password === '') {
        back_with_error('Email dan password wajib diisi.', $kembali);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        back_with_error('Format email tidak valid.', $kembali);
    }

    // Terlalu banyak percobaan gagal → kunci sementara
    $kunci = login_lock_seconds($email, $ip);
    if ($kunci > 0) {
        back_with_error(
            'Terlalu banyak percobaan login. Coba lagi dalam ' . durasi_teks($kunci) . '.',
            $kembali
        );
    }

    $user = db_one(
        'SELECT id, nama, email, password, session_version FROM users WHERE email = ? LIMIT 1',
        [$email]
    );

    if (!$user || !password_verify($password, $user['password'])) {
        login_record_failure($email, $ip);

        $sisa = (int) CONFIG['auth']['login_max_attempts'] - (int) db_value(
            'SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > ?',
            [$email, date('Y-m-d H:i:s', time() - (int) CONFIG['auth']['login_lock_minutes'] * 60)]
        );

        $pesan = 'Email atau password salah.';
        if ($sisa <= 0) {
            $pesan .= ' Login dikunci sementara selama ' . (int) CONFIG['auth']['login_lock_minutes'] . ' menit.';
        } elseif ($sisa <= 2) {
            $pesan .= ' Sisa ' . $sisa . ' kali percobaan sebelum akun dikunci sementara.';
        }

        back_with_error($pesan, $kembali);
    }

    // Perbarui hash kalau algoritma PHP lebih baru tersedia
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        db_exec('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
    }

    login_clear_failures($email);
    login_user($user, $ingatSaya);

    flash('success', 'Selamat datang kembali, ' . $user['nama'] . '!');
    redirect(safe_return($next, 'index.php'));
}

$pageTitle = 'Login';
$layout = 'auth';
require __DIR__ . '/../includes/layout/header.php';
?>

<div class="card auth-card border-0">
    <div class="row g-0">
        <div class="col-lg-5 d-none d-lg-flex auth-brand">
            <div>
                <img src="<?= e(base_url('assets/logo-stuvia.png')) ?>" alt="Logo STUVIA" class="mb-4">
                <h1>Belajar lebih teratur, hasil lebih maksimal.</h1>
                <p class="mb-0">Study. Visualize. Improve. Achieve.</p>
            </div>
            <ul class="list-unstyled mb-0">
                <li class="auth-feature"><i class="bi bi-check2-square"></i><span>Atur tugas &amp; deadline lengkap dengan jamnya</span></li>
                <li class="auth-feature"><i class="bi bi-stopwatch"></i><span>Focus Mode dengan timer layar penuh</span></li>
                <li class="auth-feature"><i class="bi bi-bar-chart-line"></i><span>Pantau statistik &amp; beban belajarmu</span></li>
            </ul>
        </div>

        <div class="col-lg-7">
            <div class="auth-form">
                <div class="d-lg-none text-center mb-4">
                    <img src="<?= e(base_url('assets/logo-stuvia.png')) ?>" alt="Logo STUVIA" width="88" height="88" class="rounded-4">
                </div>

                <div class="d-flex justify-content-between align-items-start mb-4">
                    <div>
                        <h2 class="h3 fw-bold mb-1">Masuk</h2>
                        <p class="text-secondary mb-0">Lanjutkan aktivitas belajarmu.</p>
                    </div>
                    <button class="btn btn-icon btn-light" type="button" data-theme-toggle aria-label="Ganti tema terang/gelap">
                        <i class="bi bi-moon-stars theme-icon-dark"></i>
                        <i class="bi bi-sun theme-icon-light"></i>
                    </button>
                </div>

                <form method="POST" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="next" value="<?= e($next) ?>">

                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <div class="input-group has-validation">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email" required
                                   autocomplete="email" autofocus maxlength="100"
                                   placeholder="nama@email.com" value="<?= e(old('email')) ?>">
                            <div class="invalid-feedback">Masukkan email yang valid.</div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group has-validation">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" required
                                   autocomplete="current-password" placeholder="Password">
                            <button class="btn btn-light border" type="button" data-toggle-password="#password" aria-label="Tampilkan password">
                                <i class="bi bi-eye"></i>
                            </button>
                            <div class="invalid-feedback">Password wajib diisi.</div>
                        </div>
                    </div>

                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" id="remember" name="remember" value="1" checked>
                        <label class="form-check-label" for="remember">
                            Ingat saya selama <?= e(remember_label()) ?>
                        </label>
                        <div class="form-text mt-0">Jangan dicentang kalau memakai komputer umum / milik orang lain.</div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg w-100">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
                    </button>
                </form>

                <p class="text-center text-secondary mt-4 mb-0">
                    Belum punya akun? <a href="<?= e(base_url('pages/register.php')) ?>" class="fw-semibold">Daftar sekarang</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/layout/footer.php'; ?>
