<?php
/**
 * STUVIA - Contoh konfigurasi
 * ------------------------------------------------------------
 * 1. Salin file ini menjadi  includes/config.php
 * 2. Isi data database dari panel hosting (InfinityFree → MySQL Databases)
 * 3. JANGAN upload config.php ke GitHub (sudah di-ignore di .gitignore)
 */

return [
    // Koneksi database MySQL
    'db' => [
        'host' => 'sqlXXX.infinityfree.com',
        'user' => 'if0_XXXXXXXX',
        'pass' => 'PASSWORD_DATABASE',
        'name' => 'if0_XXXXXXXX_STUVIA',
        'port' => 3306,
    ],

    // Pengaturan umum aplikasi
    'app' => [
        'name'     => 'STUVIA',
        'timezone' => 'Asia/Jakarta',
        // true = tampilkan detail error (hanya untuk development!)
        'debug'    => false,
    ],

    // Pengaturan login
    'auth' => [
        // Lama "Ingat saya" berlaku (jam). Contoh: 24 = 1 hari, 168 = 7 hari
        'remember_hours'     => 24,
        // Maksimal salah password per email sebelum dikunci sementara
        'login_max_attempts' => 5,
        // Maksimal percobaan gagal dari satu IP (semua email)
        'ip_max_attempts'    => 20,
        // Lama penguncian (menit)
        'login_lock_minutes' => 15,
    ],

    // Pengaturan upload materi
    'upload' => [
        'max_mb' => 5,
    ],
];
