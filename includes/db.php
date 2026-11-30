<?php
/**
 * STUVIA - Koneksi & fungsi bantu database (MySQL / MariaDB)
 * ------------------------------------------------------------
 * Semua query memakai PREPARED STATEMENT supaya aman dari SQL injection.
 *
 * Contoh pemakaian:
 *   $tugas  = db_all('SELECT * FROM tasks WHERE user_id = ?', [$userId]);
 *   $satu   = db_one('SELECT * FROM users WHERE id = ?', [$id]);
 *   $jumlah = db_value('SELECT COUNT(*) FROM tasks WHERE user_id = ?', [$userId]);
 *   $baris  = db_exec('DELETE FROM tasks WHERE id = ? AND user_id = ?', [$id, $userId]);
 */

/** Koneksi tunggal ke database (dibuat saat pertama kali dibutuhkan). */
function db(): mysqli
{
    static $conn = null;

    if ($conn instanceof mysqli) {
        return $conn;
    }

    // Error SQL dilempar sebagai exception agar tidak diam-diam gagal
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $cfg = CONFIG['db'];

    try {
        $conn = new mysqli($cfg['host'], $cfg['user'], $cfg['pass'], $cfg['name'], (int) $cfg['port']);
        $conn->set_charset('utf8mb4');
        $conn->query("SET time_zone = '" . date('P') . "'");
    } catch (mysqli_sql_exception $e) {
        error_log('[STUVIA] Koneksi database gagal: ' . $e->getMessage());
        render_error_page(
            503,
            'Database Tidak Tersedia',
            CONFIG['app']['debug']
                ? 'Koneksi database gagal: ' . e($e->getMessage())
                : 'Koneksi ke database sedang bermasalah. Silakan coba lagi nanti.'
        );
    }

    return $conn;
}

/**
 * Jalankan query dengan parameter.
 * Tipe parameter ditentukan otomatis: int → i, float → d, lainnya → s
 */
function db_run(string $sql, array $params = []): mysqli_stmt
{
    $stmt = db()->prepare($sql);

    if ($params) {
        $tipe = '';
        $nilai = [];

        foreach ($params as $p) {
            if (is_int($p) || is_bool($p)) {
                $tipe .= 'i';
                $nilai[] = (int) $p;
            } elseif (is_float($p)) {
                $tipe .= 'd';
                $nilai[] = $p;
            } else {
                $tipe .= 's';
                $nilai[] = $p; // null tetap null → disimpan sebagai NULL
            }
        }

        $stmt->bind_param($tipe, ...$nilai);
    }

    $stmt->execute();

    return $stmt;
}

/** Ambil semua baris hasil SELECT. */
function db_all(string $sql, array $params = []): array
{
    $stmt = db_run($sql, $params);
    $hasil = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $hasil;
}

/** Ambil satu baris (atau null kalau tidak ada). */
function db_one(string $sql, array $params = []): ?array
{
    $stmt = db_run($sql, $params);
    $baris = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $baris ?: null;
}

/** Ambil satu nilai, misalnya hasil COUNT(*). */
function db_value(string $sql, array $params = [])
{
    $stmt = db_run($sql, $params);
    $baris = $stmt->get_result()->fetch_row();
    $stmt->close();

    return $baris[0] ?? null;
}

/** Jalankan INSERT/UPDATE/DELETE, kembalikan jumlah baris yang berubah. */
function db_exec(string $sql, array $params = []): int
{
    $stmt = db_run($sql, $params);
    $jumlah = $stmt->affected_rows;
    $stmt->close();

    return (int) $jumlah;
}

/** ID dari INSERT terakhir. */
function db_insert_id(): int
{
    return (int) db()->insert_id;
}
