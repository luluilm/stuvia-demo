<?php
/**
 * STUVIA - Menu samping
 * - Layar besar (≥ 992px): menu selalu tampil di kiri.
 * - Layar kecil: menu tersembunyi dan muncul dari samping (Offcanvas Bootstrap)
 *   saat tombol ☰ di bar atas ditekan.
 * Untuk menambah menu, cukup ubah array $menuGroups di bawah.
 */

$menuGroups = [
    'General' => [
        'dashboard' => ['Dashboard',  'index.php',              'bi-grid-1x2'],
        'planner'   => ['Planner',    'pages/planner.php',      'bi-check2-square'],
        'calendar'  => ['Calendar',   'pages/calendar.php',     'bi-calendar3'],
        'focus'     => ['Focus Mode', 'pages/focus.php',        'bi-stopwatch'],
    ],
    'Learning' => [
        'knowledge'  => ['Knowledge Hub', 'pages/knowledge_hub.php', 'bi-journal-bookmark'],
        'statistics' => ['Statistics',    'pages/statistics.php',    'bi-bar-chart-line'],
        'workload'   => ['Workload',      'pages/workload.php',      'bi-speedometer2'],
    ],
    'Account' => [
        'profile' => ['Profile', 'pages/profile.php', 'bi-person-circle'],
    ],
];

$userSidebar = current_user();
$inisial = strtoupper(substr(trim($userSidebar['nama'] ?? '') ?: 'S', 0, 1));
?>
<aside class="offcanvas-lg offcanvas-start app-sidebar" tabindex="-1" id="appSidebar" aria-labelledby="appSidebarLabel">
    <div class="offcanvas-header">
        <a href="<?= e(base_url()) ?>" class="sidebar-brand" id="appSidebarLabel">
            <img src="<?= e(base_url('assets/logo-stuvia.png')) ?>" alt="" width="36" height="36">
            <span class="sidebar-brand-text">STUVIA</span>
        </a>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"
                data-bs-target="#appSidebar" aria-label="Tutup menu"></button>
    </div>

    <div class="offcanvas-body">
        <div class="sidebar-inner">
            <a href="<?= e(base_url()) ?>" class="sidebar-brand d-none d-lg-flex">
                <img src="<?= e(base_url('assets/logo-stuvia.png')) ?>" alt="" width="36" height="36">
                <span class="sidebar-brand-text">
                    STUVIA
                    <span class="sidebar-brand-tagline">Study. Visualize. Improve. Achieve.</span>
                </span>
            </a>

            <nav class="sidebar-nav" aria-label="Menu utama">
                <?php foreach ($menuGroups as $grup => $items): ?>
                    <div class="sidebar-label"><?= e($grup) ?></div>
                    <?php foreach ($items as $key => [$label, $href, $icon]): ?>
                        <?php $menuAktif = $activeMenu === $key; ?>
                        <a href="<?= e(base_url($href)) ?>"
                           class="sidebar-link<?= $menuAktif ? ' active' : '' ?>"
                           <?= $menuAktif ? 'aria-current="page"' : '' ?>>
                            <i class="bi <?= e($icon) ?>"></i>
                            <span><?= e($label) ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-footer">
                <div class="sidebar-user">
                    <span class="avatar"><?= e($inisial) ?></span>
                    <div class="min-w-0">
                        <div class="sidebar-user-name text-truncate"><?= e($userSidebar['nama'] ?? '') ?></div>
                        <div class="sidebar-user-email text-truncate"><?= e($userSidebar['email'] ?? '') ?></div>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="button" class="sidebar-action flex-grow-1" data-theme-toggle>
                        <i class="bi bi-moon-stars theme-icon-dark"></i>
                        <i class="bi bi-sun theme-icon-light"></i>
                        <span class="theme-label-dark">Mode gelap</span>
                        <span class="theme-label-light">Mode terang</span>
                    </button>

                    <form method="POST" action="<?= e(base_url('pages/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="sidebar-action" title="Logout" aria-label="Logout">
                            <i class="bi bi-box-arrow-right"></i>
                        </button>
                    </form>
                </div>

            </div>
        </div>
    </div>
</aside>
