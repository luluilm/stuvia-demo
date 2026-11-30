<?php
/**
 * STUVIA - Fungsi bantu umum
 * Semua fungsi kecil yang dipakai di banyak halaman ada di sini,
 * supaya tidak perlu menulis ulang di setiap file.
 */

// =============================================================
// OUTPUT & URL
// =============================================================

/** Amankan teks sebelum ditampilkan di HTML (mencegah XSS). */
function e($teks): string
{
    return htmlspecialchars((string) ($teks ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Alamat dasar website. Otomatis menyesuaikan, baik di root domain
 * (stuvia-study.free.nf/) maupun di subfolder (localhost/stuvia/).
 */
function base_url(string $path = ''): string
{
    static $base = null;

    if ($base === null) {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));

        // Halaman di folder /pages → naik satu folder
        if (preg_match('#/pages$#', $dir)) {
            $dir = substr($dir, 0, -6);
        }

        $base = rtrim($dir, '/') . '/';
    }

    return $base . ltrim($path, '/');
}

/** URL file CSS/JS + versi (agar browser tidak memakai cache lama). */
function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . $path;
    $versi = is_file($file) ? filemtime($file) : 1;

    return base_url('assets/' . $path) . '?v=' . $versi;
}

/** Pindah halaman lalu hentikan script. */
function redirect(string $path): void
{
    // Path yang diawali "/" dianggap sudah lengkap
    $url = str_starts_with($path, '/') || str_starts_with($path, 'http')
        ? $path
        : base_url($path);

    header('Location: ' . $url);
    exit;
}

/**
 * Pastikan alamat tujuan masih di website ini (mencegah open redirect).
 * Kalau tidak aman, pakai $default.
 */
function safe_return(string $url, string $default): string
{
    $aman = $url !== ''
        && str_starts_with($url, base_url())
        && !str_starts_with($url, '//')
        && !preg_match('#[\r\n\\\\]#', $url)
        && !str_contains($url, '://');

    return $aman ? $url : base_url($default);
}

/** Buat query string dari array, mengabaikan nilai kosong. */
function query_string(array $params): string
{
    $params = array_filter(
        $params,
        fn ($v) => $v !== null && $v !== '' && $v !== false
    );

    return $params ? '?' . http_build_query($params) : '';
}

// =============================================================
// REQUEST
// =============================================================

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Ambil teks dari $_POST (sudah di-trim). */
function input(string $key, string $default = ''): string
{
    $nilai = $_POST[$key] ?? $default;

    return is_string($nilai) ? trim($nilai) : $default;
}

/** Ambil teks dari $_GET (sudah di-trim). */
function query(string $key, string $default = ''): string
{
    $nilai = $_GET[$key] ?? $default;

    return is_string($nilai) ? trim($nilai) : $default;
}

/** Panjang teks yang benar untuk huruf non-latin / emoji. */
function str_length(string $teks): int
{
    return function_exists('mb_strlen') ? mb_strlen($teks, 'UTF-8') : strlen($teks);
}

// =============================================================
// FLASH MESSAGE & OLD INPUT
// (pesan sekali tampil setelah redirect)
// =============================================================

/**
 * Simpan pesan untuk ditampilkan di halaman berikutnya.
 * $tipe: success | danger | warning | info
 */
function flash(string $tipe, string $pesan): void
{
    $_SESSION['_flash'][] = ['type' => $tipe, 'message' => $pesan];
}

/** Ambil semua pesan flash lalu hapus dari session. */
function take_flashes(): array
{
    $pesan = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);

    return $pesan;
}

/**
 * Simpan isian form agar tidak hilang saat validasi gagal.
 * $modal = id modal yang perlu dibuka lagi otomatis.
 */
function keep_old_input(array $data, ?string $modal = null): void
{
    // Jangan pernah menyimpan password
    unset($data['password'], $data['password_confirm'], $data['current_password'], $data['csrf_token']);

    $_SESSION['_old'] = $data;

    if ($modal !== null) {
        $_SESSION['_open_modal'] = $modal;
    }
}

/** Ambil isian lama (dipakai di atribut value="..."). */
function old(string $key, string $default = ''): string
{
    static $old = null;

    if ($old === null) {
        $old = $_SESSION['_old'] ?? [];
        unset($_SESSION['_old']);
    }

    $nilai = $old[$key] ?? $default;

    return is_string($nilai) ? $nilai : $default;
}

/** Ambil id modal yang harus dibuka otomatis (sekali saja). */
function take_open_modal(): ?string
{
    $modal = $_SESSION['_open_modal'] ?? null;
    unset($_SESSION['_open_modal']);

    return $modal;
}

/** Validasi gagal: simpan pesan + isian, lalu kembali. */
function back_with_error(string $pesan, string $path, ?string $modal = null): void
{
    flash('danger', $pesan);
    keep_old_input($_POST, $modal);
    redirect($path);
}

// =============================================================
// TANGGAL & WAKTU (format Indonesia)
// =============================================================

const NAMA_BULAN = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const NAMA_BULAN_PENDEK = [
    1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

const NAMA_HARI = [
    1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu',
];

const NAMA_HARI_PENDEK = [
    1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min',
];

/** Contoh: "30 Nov 2026" atau "Senin, 30 November 2026". */
function tgl_indo(?string $tanggal, bool $lengkap = false): string
{
    if (!$tanggal) {
        return '-';
    }

    $waktu = strtotime($tanggal);
    if ($waktu === false) {
        return '-';
    }

    $hari = (int) date('N', $waktu);
    $bulan = (int) date('n', $waktu);

    if ($lengkap) {
        return NAMA_HARI[$hari] . ', ' . date('j', $waktu) . ' '
            . NAMA_BULAN[$bulan] . ' ' . date('Y', $waktu);
    }

    return date('j', $waktu) . ' ' . NAMA_BULAN_PENDEK[$bulan] . ' ' . date('Y', $waktu);
}

/** Contoh: "Sen, 30 Nov 2026 · 23:59". */
function tgl_jam_indo(?string $tanggalJam): string
{
    if (!$tanggalJam) {
        return '-';
    }

    $waktu = strtotime($tanggalJam);
    if ($waktu === false) {
        return '-';
    }

    return NAMA_HARI_PENDEK[(int) date('N', $waktu)] . ', '
        . tgl_indo($tanggalJam) . ' · ' . date('H:i', $waktu);
}

/** Ubah selisih detik jadi teks: "3 jam", "2 hari", "15 menit". */
function durasi_teks(int $detik): string
{
    $detik = abs($detik);

    if ($detik < 3600) {
        return max(1, (int) floor($detik / 60)) . ' menit';
    }
    if ($detik < 86400) {
        return (int) floor($detik / 3600) . ' jam';
    }

    return (int) floor($detik / 86400) . ' hari';
}

/** Ubah menit jadi teks: 90 → "1 jam 30 menit". */
function format_menit(int $menit): string
{
    $jam = intdiv($menit, 60);
    $sisa = $menit % 60;

    if ($jam === 0) {
        return $sisa . ' menit';
    }

    return $jam . ' jam' . ($sisa > 0 ? ' ' . $sisa . ' menit' : '');
}

/**
 * Informasi lengkap tentang deadline sebuah tugas.
 * Mengembalikan: label, relative (teks relatif), state, badge (warna Bootstrap)
 */
function deadline_info(?string $deadline, string $status = ''): array
{
    if (!$deadline) {
        return [
            'label'    => 'Belum ditentukan',
            'relative' => '',
            'state'    => 'none',
            'badge'    => 'secondary',
        ];
    }

    $waktuDeadline = strtotime($deadline);
    $sekarang = time();
    $selisih = $waktuDeadline - $sekarang;
    $label = tgl_jam_indo($deadline);

    if ($status === 'Completed') {
        return ['label' => $label, 'relative' => 'Selesai', 'state' => 'done', 'badge' => 'success'];
    }

    if ($selisih < 0) {
        return [
            'label'    => $label,
            'relative' => 'Terlambat ' . durasi_teks($selisih),
            'state'    => 'overdue',
            'badge'    => 'danger',
        ];
    }

    if (date('Y-m-d', $waktuDeadline) === date('Y-m-d')) {
        return [
            'label'    => $label,
            'relative' => 'Hari ini · ' . durasi_teks($selisih) . ' lagi',
            'state'    => 'today',
            'badge'    => 'danger',
        ];
    }

    if ($selisih <= 2 * 86400) {
        return [
            'label'    => $label,
            'relative' => durasi_teks($selisih) . ' lagi',
            'state'    => 'soon',
            'badge'    => 'warning',
        ];
    }

    return [
        'label'    => $label,
        'relative' => durasi_teks($selisih) . ' lagi',
        'state'    => 'upcoming',
        'badge'    => 'primary',
    ];
}

/** Warna badge Bootstrap untuk prioritas. */
function prioritas_badge(string $prioritas): string
{
    return match ($prioritas) {
        'High'   => 'danger',
        'Medium' => 'warning',
        'Low'    => 'success',
        default  => 'secondary',
    };
}

/** Label prioritas dalam Bahasa Indonesia. */
function prioritas_label(string $prioritas): string
{
    return match ($prioritas) {
        'High'   => 'Tinggi',
        'Medium' => 'Sedang',
        'Low'    => 'Rendah',
        default  => $prioritas,
    };
}

/** Label status tugas dalam Bahasa Indonesia. */
function status_label(string $status): string
{
    return match ($status) {
        'Pending'     => 'Belum mulai',
        'In Progress' => 'Dikerjakan',
        'Completed'   => 'Selesai',
        default       => $status,
    };
}

function status_badge(string $status): string
{
    return match ($status) {
        'Pending'     => 'secondary',
        'In Progress' => 'info',
        'Completed'   => 'success',
        default       => 'secondary',
    };
}

// =============================================================
// PASSWORD
// =============================================================

/**
 * Aturan password. Dipakai di register & ganti password.
 * Aturan yang sama juga dicek di browser (assets/js/app.js).
 */
function password_rules(string $password): array
{
    return [
        'length' => [strlen($password) >= 8,                  'Minimal 8 karakter'],
        'upper'  => [(bool) preg_match('/[A-Z]/', $password), 'Ada huruf besar (A-Z)'],
        'lower'  => [(bool) preg_match('/[a-z]/', $password), 'Ada huruf kecil (a-z)'],
        'number' => [(bool) preg_match('/[0-9]/', $password), 'Ada angka (0-9)'],
        'symbol' => [(bool) preg_match('/[^A-Za-z0-9]/', $password), 'Ada simbol (!@#$...)'],
    ];
}

/** Kembalikan pesan error, atau null kalau password valid. */
function password_error(string $password, string $konfirmasi, string $email = ''): ?string
{
    foreach (password_rules($password) as [$lolos, $teks]) {
        if (!$lolos) {
            return 'Password belum memenuhi syarat: ' . strtolower($teks) . '.';
        }
    }

    // bcrypt hanya membaca 72 byte pertama
    if (strlen($password) > 72) {
        return 'Password maksimal 72 karakter.';
    }

    $namaEmail = (string) strstr($email, '@', true);
    if (strlen($namaEmail) >= 4 && stripos($password, $namaEmail) !== false) {
        return 'Password tidak boleh mengandung nama email-mu.';
    }

    if ($password !== $konfirmasi) {
        return 'Konfirmasi password tidak sama.';
    }

    return null;
}

// =============================================================
// PAGINATION
// =============================================================

/** Hitung data halaman. */
function paginate(int $total, int $perHalaman, int $halaman): array
{
    $jumlahHalaman = max(1, (int) ceil($total / $perHalaman));
    $halaman = min(max(1, $halaman), $jumlahHalaman);

    return [
        'page'   => $halaman,
        'pages'  => $jumlahHalaman,
        'offset' => ($halaman - 1) * $perHalaman,
        'limit'  => $perHalaman,
        'total'  => $total,
    ];
}

/** Tampilkan tombol halaman (komponen Pagination Bootstrap). */
function render_pagination(array $p, array $params = []): string
{
    if ($p['pages'] <= 1) {
        return '';
    }

    $link = fn (int $hal) => e(query_string(array_merge($params, ['page' => $hal])));
    $html = '<nav aria-label="Navigasi halaman" class="mt-4">'
        . '<ul class="pagination pagination-sm justify-content-center flex-wrap mb-0">';

    $html .= '<li class="page-item' . ($p['page'] <= 1 ? ' disabled' : '') . '">'
        . '<a class="page-link" href="' . $link($p['page'] - 1) . '" aria-label="Sebelumnya">'
        . '<i class="bi bi-chevron-left"></i></a></li>';

    for ($i = 1; $i <= $p['pages']; $i++) {
        // Tampilkan halaman awal, akhir, dan sekitar halaman aktif saja
        if ($i !== 1 && $i !== $p['pages'] && abs($i - $p['page']) > 1) {
            if ($i === 2 || $i === $p['pages'] - 1) {
                $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
            }
            continue;
        }

        $aktif = $i === $p['page'];
        $html .= '<li class="page-item' . ($aktif ? ' active' : '') . '">'
            . '<a class="page-link" href="' . $link($i) . '"'
            . ($aktif ? ' aria-current="page"' : '') . '>' . $i . '</a></li>';
    }

    $html .= '<li class="page-item' . ($p['page'] >= $p['pages'] ? ' disabled' : '') . '">'
        . '<a class="page-link" href="' . $link($p['page'] + 1) . '" aria-label="Berikutnya">'
        . '<i class="bi bi-chevron-right"></i></a></li>';

    return $html . '</ul></nav>';
}

// =============================================================
// ERROR
// =============================================================

/** Halaman error sederhana. */
function render_error_page(int $kode, string $judul, string $pesan): void
{
    if (!headers_sent()) {
        http_response_code($kode);
    }

    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($judul) . ' - STUVIA</title>'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">'
        . '</head><body class="bg-body-tertiary d-flex align-items-center justify-content-center min-vh-100 p-3">'
        . '<div class="card border-0 shadow-sm" style="max-width:480px"><div class="card-body p-4 text-center">'
        . '<div class="display-5 fw-bold text-secondary mb-2">' . $kode . '</div>'
        . '<h1 class="h4">' . e($judul) . '</h1>'
        . '<p class="text-secondary">' . $pesan . '</p>'
        . '<a class="btn btn-dark" href="' . e(base_url()) . '">Kembali ke Dashboard</a>'
        . '</div></div></body></html>';
    exit;
}

/** Dipanggil otomatis kalau ada error yang tidak tertangani. */
function handle_uncaught_exception(Throwable $e): void
{
    error_log('[STUVIA] ' . $e);

    $detail = CONFIG['app']['debug']
        ? '<pre class="text-start small bg-light p-2 rounded">' . e($e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine()) . '</pre>'
        : 'Maaf, terjadi kesalahan di server. Silakan coba beberapa saat lagi.';

    render_error_page(500, 'Terjadi Kesalahan', $detail);
}
