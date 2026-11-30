<?php
/**
 * STUVIA - Bagian atas setiap halaman
 * Variabel yang bisa diatur sebelum include:
 *   $pageTitle   judul halaman (string)
 *   $activeMenu  menu yang aktif di sidebar (string)
 *   $layout      'app' (default, dengan sidebar) atau 'auth' (login/register)
 */

$pageTitle = $pageTitle ?? 'STUVIA';
$activeMenu = $activeMenu ?? '';
$layout = $layout ?? 'app';
?>
<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="STUVIA - Study. Visualize. Improve. Achieve. Planner belajar untuk mahasiswa.">
    <meta name="theme-color" content="#FAF8F5" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#171110" media="(prefers-color-scheme: dark)">
    <title><?= e($pageTitle) ?> · STUVIA</title>

    <!-- Terapkan tema (terang/gelap) sebelum halaman tampil agar tidak berkedip -->
    <script>
        (function () {
            var tema = null;
            try { tema = localStorage.getItem('stuvia-theme'); } catch (e) {}
            if (tema !== 'light' && tema !== 'dark') {
                tema = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            document.documentElement.setAttribute('data-bs-theme', tema);
        })();
    </script>

    <link rel="icon" type="image/png" href="<?= e(base_url('assets/logo-stuvia.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(asset('css/style.css')) ?>" rel="stylesheet">
</head>
<body class="layout-<?= e($layout) ?>">

<a class="visually-hidden-focusable skip-link" href="#konten">Lompat ke konten</a>

<?php if ($layout === 'app'): ?>
    <?php
    // Dimuat di dalam fungsi agar variabel sidebar tidak menimpa variabel halaman
    (function (string $activeMenu) {
        require __DIR__ . '/sidebar.php';
    })($activeMenu);
    ?>

    <!-- Bar atas khusus layar kecil (HP & tablet) -->
    <header class="app-topbar d-lg-none">
        <button class="btn btn-icon" type="button"
                data-bs-toggle="offcanvas" data-bs-target="#appSidebar"
                aria-controls="appSidebar" aria-label="Buka menu">
            <i class="bi bi-list fs-4"></i>
        </button>
        <a href="<?= e(base_url()) ?>" class="app-topbar-brand">
            <img src="<?= e(base_url('assets/logo-stuvia.png')) ?>" alt="" width="32" height="32">
            <span><?= e($pageTitle) ?></span>
        </a>
        <button class="btn btn-icon" type="button" data-theme-toggle aria-label="Ganti tema terang/gelap">
            <i class="bi bi-moon-stars theme-icon-dark"></i>
            <i class="bi bi-sun theme-icon-light"></i>
        </button>
    </header>

    <main class="app-main" id="konten" tabindex="-1">
        <div class="container-xxl app-container">
<?php else: ?>
    <main class="auth-main" id="konten" tabindex="-1">
<?php endif; ?>
