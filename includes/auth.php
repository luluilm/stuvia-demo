<?php
/**
 * STUVIA - Session, login, "Ingat saya", dan pembatasan percobaan login
 * ------------------------------------------------------------
 * Cara kerja "Ingat saya" (persistent login):
 * 1. Saat login dengan centang "Ingat saya", dibuat token acak:
 *      selector  (penanda, disimpan apa adanya)
 *      validator (rahasia, yang disimpan di database hanya HASH-nya)
 * 2. Cookie "stuvia_remember" = selector:validator, berlaku N jam
 *    (atur di config.php → auth.remember_hours).
 * 3. Kalau browser ditutup lalu dibuka lagi, session PHP sudah hilang,
 *    tapi cookie masih ada → token dicek ke database → user login otomatis.
 * 4. Setelah N jam token kedaluwarsa dan user harus login ulang.
 * 5. Logout / ganti password menghapus token.
 */

const REMEMBER_COOKIE = 'stuvia_remember';

// =============================================================
// SESSION
// =============================================================

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    // Session tidak dihapus server selama user masih aktif (mis. fokus 60 menit)
    ini_set('session.gc_maxlifetime', (string) max(4 * 3600, remember_seconds()));

    session_name('stuvia_session');
    session_set_cookie_params([
        'lifetime' => 0,          // hilang saat browser ditutup
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/** Dipanggil setiap request (dari init.php). */
function auth_boot(): void
{
    if (empty($_SESSION['user_id'])) {
        remember_restore();
        return;
    }

    // Login dengan "Ingat saya" punya batas waktu mutlak
    if (!empty($_SESSION['auth_expires']) && time() >= (int) $_SESSION['auth_expires']) {
        logout_user();
        flash('info', 'Sesi login sudah berakhir. Silakan login kembali.');
    }
}

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

/** Data user yang sedang login (diisi oleh require_login). */
function current_user(): array
{
    return $GLOBALS['stuviaUser'] ?? ['id' => 0, 'nama' => '', 'email' => ''];
}

/**
 * Wajib dipanggil di halaman yang butuh login.
 * Mengembalikan data user: id, nama, email.
 */
function require_login(): array
{
    $userId = current_user_id();

    if ($userId === null) {
        $tujuan = $_SERVER['REQUEST_URI'] ?? '';
        redirect('pages/login.php' . query_string(['next' => is_post() ? '' : $tujuan]));
    }

    $user = db_one(
        'SELECT id, nama, email, session_version FROM users WHERE id = ? LIMIT 1',
        [$userId]
    );

    // Akun dihapus atau password diganti dari perangkat lain
    if (!$user || (int) $user['session_version'] !== (int) ($_SESSION['session_version'] ?? 0)) {
        logout_user();
        flash('warning', 'Sesi login tidak berlaku lagi. Silakan login kembali.');
        redirect('pages/login.php');
    }

    // Halaman pribadi jangan disimpan di cache browser (tombol Back setelah logout)
    header('Cache-Control: no-store, private');

    $GLOBALS['stuviaUser'] = $user;

    return $user;
}

/** Halaman tamu (login/register): kalau sudah login, langsung ke dashboard. */
function redirect_if_logged_in(): void
{
    if (current_user_id() !== null) {
        redirect('index.php');
    }
}

function login_user(array $user, bool $ingatSaya): void
{
    // ID session baru → mencegah session fixation
    session_regenerate_id(true);

    unset(
        $_SESSION['csrf_token'],
        $_SESSION['focus_active'],
        $_SESSION['auth_expires'],
        $_SESSION['remember_selector']
    );

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['session_version'] = (int) ($user['session_version'] ?? 0);

    if ($ingatSaya) {
        remember_issue((int) $user['id']);
    }
}

function logout_user(): void
{
    $selector = $_SESSION['remember_selector'] ?? remember_cookie_parts()[0] ?? null;

    if ($selector) {
        db_exec('DELETE FROM remember_tokens WHERE selector = ?', [$selector]);
    }

    remember_clear_cookie();

    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?: 'Lax',
    ]);
    session_destroy();

    // Session baru yang kosong (untuk pesan flash)
    start_secure_session();
    session_regenerate_id(true);
}

// =============================================================
// "INGAT SAYA"
// =============================================================

function remember_seconds(): int
{
    return max(1, (int) CONFIG['auth']['remember_hours']) * 3600;
}

/** Teks durasi untuk ditampilkan, mis. "24 jam" atau "7 hari". */
function remember_label(): string
{
    $jam = max(1, (int) CONFIG['auth']['remember_hours']);

    return $jam % 24 === 0 && $jam >= 48 ? ($jam / 24) . ' hari' : $jam . ' jam';
}

function remember_issue(int $userId): void
{
    $selector = bin2hex(random_bytes(12));   // 24 karakter
    $validator = bin2hex(random_bytes(32));  // 64 karakter
    $kedaluwarsa = time() + remember_seconds();

    db_exec(
        'INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at)
         VALUES (?, ?, ?, ?)',
        [$userId, $selector, hash('sha256', $validator), date('Y-m-d H:i:s', $kedaluwarsa)]
    );

    setcookie(REMEMBER_COOKIE, $selector . ':' . $validator, [
        'expires'  => $kedaluwarsa,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    $_SESSION['remember_selector'] = $selector;
    $_SESSION['auth_expires'] = $kedaluwarsa;

    // Bersihkan token kedaluwarsa sesekali
    if (random_int(1, 20) === 1) {
        db_exec('DELETE FROM remember_tokens WHERE expires_at < ?', [date('Y-m-d H:i:s')]);
    }
}

/** Pecah cookie menjadi [selector, validator] kalau formatnya benar. */
function remember_cookie_parts(): array
{
    $cookie = $_COOKIE[REMEMBER_COOKIE] ?? '';

    if (!is_string($cookie) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
        return [];
    }

    return [$m[1], $m[2]];
}

function remember_clear_cookie(): void
{
    if (isset($_COOKIE[REMEMBER_COOKIE])) {
        setcookie(REMEMBER_COOKIE, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE[REMEMBER_COOKIE]);
    }
}

/** Login otomatis dari cookie "Ingat saya". */
function remember_restore(): void
{
    if (!isset($_COOKIE[REMEMBER_COOKIE])) {
        return;
    }

    $bagian = remember_cookie_parts();
    if (!$bagian) {
        remember_clear_cookie();
        return;
    }

    [$selector, $validator] = $bagian;

    $token = db_one(
        'SELECT rt.id, rt.user_id, rt.token_hash, rt.expires_at, u.session_version
         FROM remember_tokens rt
         JOIN users u ON u.id = rt.user_id
         WHERE rt.selector = ?
         LIMIT 1',
        [$selector]
    );

    if (!$token) {
        remember_clear_cookie();
        return;
    }

    $kedaluwarsa = strtotime($token['expires_at']);

    if ($kedaluwarsa <= time()) {
        db_exec('DELETE FROM remember_tokens WHERE id = ?', [(int) $token['id']]);
        remember_clear_cookie();
        return;
    }

    if (!hash_equals($token['token_hash'], hash('sha256', $validator))) {
        // Token dipalsukan → hapus semua token milik user ini
        db_exec('DELETE FROM remember_tokens WHERE user_id = ?', [(int) $token['user_id']]);
        remember_clear_cookie();
        return;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $token['user_id'];
    $_SESSION['session_version'] = (int) $token['session_version'];
    $_SESSION['remember_selector'] = $selector;
    $_SESSION['auth_expires'] = $kedaluwarsa;
}

// =============================================================
// PEMBATASAN PERCOBAAN LOGIN (anti brute force)
// =============================================================

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Sisa detik penguncian (0 = boleh mencoba login). */
function login_lock_seconds(string $email, string $ip): int
{
    $cfg = CONFIG['auth'];
    $jendela = (int) $cfg['login_lock_minutes'] * 60;
    $sejak = date('Y-m-d H:i:s', time() - $jendela);
    $kunci = 0;

    $cek = [
        ['email = ?', $email, (int) $cfg['login_max_attempts']],
        ['ip = ?',    $ip,    (int) $cfg['ip_max_attempts']],
    ];

    foreach ($cek as [$kondisi, $nilai, $maks]) {
        $baris = db_one(
            "SELECT COUNT(*) AS jumlah, MAX(attempted_at) AS terakhir
             FROM login_attempts
             WHERE $kondisi AND attempted_at > ?",
            [$nilai, $sejak]
        );

        if ((int) $baris['jumlah'] >= $maks) {
            $kunci = max($kunci, strtotime($baris['terakhir']) + $jendela - time());
        }
    }

    return max(0, $kunci);
}

function login_record_failure(string $email, string $ip): void
{
    db_exec(
        'INSERT INTO login_attempts (email, ip, attempted_at) VALUES (?, ?, ?)',
        [$email, $ip, date('Y-m-d H:i:s')]
    );

    if (random_int(1, 20) === 1) {
        db_exec('DELETE FROM login_attempts WHERE attempted_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    }
}

function login_clear_failures(string $email): void
{
    db_exec('DELETE FROM login_attempts WHERE email = ?', [$email]);
}
