<?php
/**
 * STUVIA - Konfigurasi LOKAL (XAMPP)
 * Hanya dipakai kalau website dibuka dari localhost / 127.0.0.1,
 * jadi aman walaupun file ini ikut ter-upload ke hosting.
 * Nilai di sini menimpa nilai di config.php.
 */

return [
    'db' => [
        'host' => '127.0.0.1',
        'user' => 'root',
        'pass' => '',
        'name' => 'stuvia',
        'port' => 3306,
    ],

    'app' => [
        'debug' => true,
    ],
];
