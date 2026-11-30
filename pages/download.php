<?php
/**
 * Mengirim file materi ke browser.
 * File di folder uploads/ tidak bisa dibuka langsung (diblokir .htaccess),
 * jadi semua akses lewat sini → hanya pemilik materi yang bisa membuka.
 */
require_once __DIR__ . '/../includes/init.php';

$user = require_login();

$materi = db_one(
    'SELECT nama_file, path_file, jenis_materi FROM materials WHERE id = ? AND user_id = ? LIMIT 1',
    [(int) query('id'), (int) $user['id']]
);

if (!$materi || empty($materi['path_file'])) {
    render_error_page(404, 'File Tidak Ditemukan', 'Materi tidak ada atau bukan milikmu.');
}

$namaFile = basename($materi['path_file']);
$lokasi = APP_ROOT . '/uploads/materials/' . $namaFile;

if (!is_file($lokasi)) {
    render_error_page(404, 'File Tidak Ditemukan', 'File materi sudah tidak tersedia di server.');
}

$mime = match (strtolower(pathinfo($namaFile, PATHINFO_EXTENSION))) {
    'pdf'         => 'application/pdf',
    'jpg', 'jpeg' => 'image/jpeg',
    'png'         => 'image/png',
    'webp'        => 'image/webp',
    default       => 'application/octet-stream',
};

$tampil = query('mode') === 'preview' && $mime !== 'application/octet-stream';
$namaHeader = str_replace(["\r", "\n", '"', '\\'], '_', basename((string) ($materi['nama_file'] ?: $namaFile)));

header('Content-Type: ' . $mime);
header(
    'Content-Disposition: ' . ($tampil ? 'inline' : 'attachment')
    . '; filename="' . $namaHeader . '"; filename*=UTF-8\'\'' . rawurlencode($namaHeader)
);
header('Content-Length: ' . filesize($lokasi));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');

readfile($lokasi);
exit;
