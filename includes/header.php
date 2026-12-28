<?php
/**
 * Bagian atas halaman HTML.
 *
 * Variabel yang disiapkan halaman sebelum memuat file ini:
 *   $pageTitle       judul tab
 *   $layout          'admin' (menu samping guru) | 'student' | 'plain'
 *   $activeMenu      menu guru yang disorot
 *   $scripts         daftar file di assets/js yang dimuat setelah app.js
 *   $styles          daftar file di assets/css yang dimuat setelah app.css
 *   $csrfToken       token untuk fetch(); bawaan: token session guru
 *   $allowInstagram  true bila halaman menampilkan embed resmi Instagram
 */
declare(strict_types=1);

$layout ??= 'plain';
$scripts ??= [];
$styles ??= [];
$allowInstagram ??= false;
$csrfToken ??= csrf_token();
send_page_headers($allowInstagram);

$menu = [
    'dashboard'    => ['admin/dashboard.php', 'bi-speedometer2', 'Dashboard'],
    'quizzes'      => ['admin/quizzes.php', 'bi-collection-play', 'Kuis'],
    'participants' => ['admin/participants.php', 'bi-people', 'Peserta'],
    'reports'      => ['admin/reports.php', 'bi-bar-chart', 'Riwayat dan statistik'],
    'music'        => ['admin/music.php', 'bi-music-note-beamed', 'Musik'],
    'instagram'    => ['admin/instagram.php', 'bi-instagram', 'Instagram'],
    'account'      => ['admin/account.php', 'bi-person-gear', 'Akun'],
];
?>
<!doctype html>
<html lang="id" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c123a">
    <title><?= e($pageTitle ?? APP_NAME) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" href="<?= e(asset('img/logo-ikon.png')) ?>" type="image/png">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<?php foreach ($styles as $style): ?>
    <link rel="stylesheet" href="<?= e(asset($style)) ?>">
<?php endforeach ?>
    <script src="<?= e(asset('js/transition.js')) ?>"></script>
</head>
<body data-base="<?= e(base_path()) ?>" data-csrf="<?= e($csrfToken) ?>">
<?php if ($layout === 'admin'): ?>
<div class="admin-top">
    <a class="brand" href="<?= e(url('admin/dashboard.php')) ?>"><img src="<?= e(asset('img/logo-ikon.png')) ?>" alt=""> <?= e(APP_NAME) ?></a>
    <button class="btn btn-quiet" type="button" data-bs-toggle="offcanvas" data-bs-target="#sideMenu" aria-label="Buka menu"><i class="bi bi-list"></i></button>
</div>
<div class="admin">
    <div class="side offcanvas-lg offcanvas-start" tabindex="-1" id="sideMenu">
        <div class="side-inner">
            <a class="brand brand-full" href="<?= e(url('admin/dashboard.php')) ?>"><img src="<?= e(asset('img/logo-furqquiz.webp')) ?>" width="760" height="529" alt="<?= e(APP_NAME) ?>"></a>
            <nav class="side-nav" aria-label="Menu guru">
                <?php foreach ($menu as $key => [$path, $icon, $label]): ?>
                    <a href="<?= e(url($path)) ?>"<?= ($activeMenu ?? '') === $key ? ' class="active" aria-current="page"' : '' ?>><i class="bi <?= $icon ?>" aria-hidden="true"></i> <?= e($label) ?></a>
                <?php endforeach ?>
            </nav>
            <div class="side-user">
                <div class="fw-semibold mb-2 wrap-any"><?= e(current_user()['name'] ?? '') ?></div>
                <form method="post" action="<?= e(url('admin/logout.php')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-quiet btn-sm"><i class="bi bi-box-arrow-right"></i> Keluar</button>
                </form>
            </div>
        </div>
    </div>
    <main class="admin-main">
        <?php foreach (take_flashes() as $flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?>" role="status"><?= e($flash['message']) ?></div>
        <?php endforeach ?>
<?php elseif ($layout === 'student'): ?>
<main class="student">
<?php endif ?>
