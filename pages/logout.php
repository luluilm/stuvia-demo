<?php
require_once __DIR__ . '/../includes/init.php';

// Logout hanya lewat POST (dengan token CSRF), bukan lewat link biasa
if (!is_post()) {
    redirect('index.php');
}

logout_user();
flash('success', 'Kamu berhasil logout. Sampai jumpa lagi!');
redirect('pages/login.php');
