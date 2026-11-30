<?php
/**
 * STUVIA - File inisialisasi
 * ------------------------------------------------------------
 * Dipanggil paling atas di SETIAP halaman:
 *   require_once __DIR__ . '/includes/init.php';        (index.php)
 *   require_once __DIR__ . '/../includes/init.php';     (pages/*.php)
 *
 * Urutan kerja:
 * 1. Baca konfigurasi
 * 2. Atur zona waktu & tampilan error
 * 3. Muat fungsi bantu (helpers, database, csrf, auth)
 * 4. Mulai session + pulihkan login "Ingat saya"
 * 5. Verifikasi CSRF untuk semua request POST
 */

if (defined('STUVIA_INIT')) {
    return;
}
define('STUVIA_INIT', true);
define('APP_ROOT', dirname(__DIR__));

// ---------- 1. Konfigurasi ----------
$stuviaConfig = require __DIR__ . '/config.php';

// config.local.php hanya dipakai saat dibuka dari komputer sendiri
$serverName = strtolower($_SERVER['SERVER_NAME'] ?? 'cli');
$isLocalhost = PHP_SAPI === 'cli'
    || in_array($serverName, ['localhost', '127.0.0.1', '::1'], true)
    || str_ends_with($serverName, '.localhost');

if ($isLocalhost && is_file(__DIR__ . '/config.local.php')) {
    $stuviaConfig = array_replace_recursive(
        $stuviaConfig,
        require __DIR__ . '/config.local.php'
    );
}

define('CONFIG', $stuviaConfig);
unset($stuviaConfig, $serverName, $isLocalhost);

// ---------- 2. Zona waktu & error ----------
date_default_timezone_set(CONFIG['app']['timezone']);
error_reporting(E_ALL);
ini_set('display_errors', CONFIG['app']['debug'] ? '1' : '0');

// ---------- 3. Fungsi bantu ----------
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';

// Tampilkan halaman error yang ramah kalau terjadi kesalahan tak terduga
set_exception_handler('handle_uncaught_exception');

// Header keamanan dasar
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// ---------- 4. Session ----------
start_secure_session();
auth_boot();

// ---------- 5. CSRF ----------
csrf_verify();
