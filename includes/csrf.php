<?php
/**
 * STUVIA - Perlindungan CSRF
 * Setiap form POST wajib menyertakan <?= csrf_field() ?>.
 * Verifikasi dilakukan otomatis di init.php untuk semua request POST.
 */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    if (!is_post()) {
        return;
    }

    $token = $_POST['csrf_token'] ?? '';
    $tokenSession = $_SESSION['csrf_token'] ?? '';

    if (is_string($token) && $token !== '' && $tokenSession !== '' && hash_equals($tokenSession, $token)) {
        return;
    }

    // File terlalu besar → PHP mengosongkan $_POST, jadi token ikut hilang
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('danger', 'Ukuran data/file terlalu besar untuk diunggah.');
    } else {
        flash('warning', 'Sesi formulir sudah kedaluwarsa. Silakan coba kirim lagi.');
    }

    // Kembali ke halaman yang sama (GET) daripada menampilkan error polos
    redirect($_SERVER['REQUEST_URI'] ?? base_url());
}
