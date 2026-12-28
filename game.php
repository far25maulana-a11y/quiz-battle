<?php
/** Layar permainan guru: ruang tunggu, soal, papan skor. Cocok diproyeksikan ke kelas. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/game_engine.php';
require __DIR__ . '/../includes/instagram.php';
require __DIR__ . '/../includes/music.php';

$user = require_login();
$userId = (int) $user['id'];
$session = settle_session((int) find_own_session(input_id($_GET, 'id'), $userId)['id']);
if ($session['status'] === 'finished') {
    redirect('admin/winners.php', ['id' => $session['id']]);
}
if ($session['status'] === 'cancelled') {
    flash('error', 'Permainan itu sudah dibatalkan.');
    redirect('admin/quizzes.php');
}

clean_old_photos();
$joinUrl = student_join_url($session['code']);
$plainUrl = preg_replace('#^https?://|\?.*$#', '', $joinUrl);

$pageTitle = 'Permainan ' . $session['code'];
$layout = 'plain';
$styles = ['css/avatar.css', 'css/race.css'];
$scripts = ['vendor/qrcode/qrcode.js', 'js/music.js', 'js/avatar.js', 'js/race.js', 'js/host.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="stage" id="stage" data-session="<?= (int) $session['id'] ?>" data-join-url="<?= e($joinUrl) ?>">
    <header class="stage-top">
        <a class="brand" href="<?= e(url('admin/dashboard.php')) ?>"><img src="<?= e(asset('img/logo-ikon.png')) ?>" alt=""><span class="hide-sm"><?= e(APP_NAME) ?></span></a>
        <strong class="wrap-any text-center"><?= e($session['quiz_title']) ?></strong>
        <span>Kode <span class="stage-code"><?= e($session['code']) ?></span></span>
    </header>
    <main class="stage-body">
        <div class="alert alert-danger" id="connection" role="status" hidden></div>
        <section id="lobby" hidden>
            <div class="lobby">
                <div>
                    <p class="join-url mb-1">Buka <?= e($plainUrl) ?></p>
                    <p class="soft mb-3"><?= IS_HOSTING ? 'Buka alamat ini di HP siswa' : 'HP siswa harus memakai Wi-Fi yang sama' ?>, lalu masukkan kode ini.</p>
                    <div class="big-code num"><?= e(substr($session['code'], 0, 3) . ' ' . substr($session['code'], 3)) ?></div>
                    <button class="btn btn-quiet mt-3" type="button" data-copy="<?= e($joinUrl) ?>"><i class="bi bi-link-45deg"></i> Salin link bergabung</button>
                </div>
                <div class="qr" id="qr" role="img" aria-label="Kode QR untuk bergabung"></div>
            </div>
            <h2 class="text-center"><span id="playerCount" class="num">0</span> peserta bergabung</h2>
            <p class="soft text-center" id="lobbyHint">Nama siswa muncul di sini begitu mereka masuk.</p>
            <ul class="name-wall with-avatars" id="names"></ul>
        </section>
        <section id="board"></section>
        <section id="race" hidden></section>
    </main>
    <footer class="control-bar">
        <div class="d-flex flex-wrap gap-3 align-items-center">
            <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" id="opt_auto" data-option="auto_advance"><label class="form-check-label" for="opt_auto">Lanjut otomatis</label></div>
            <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" id="opt_lock" data-option="is_locked"><label class="form-check-label" for="opt_lock">Kunci ruang</label></div>
            <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" id="opt_late" data-option="allow_late_join"><label class="form-check-label" for="opt_late">Boleh masuk terlambat</label></div>
            <button class="btn btn-quiet btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#igModal"><i class="bi bi-instagram"></i> Postingan target</button>
            <?php require __DIR__ . '/../includes/music-player.php' ?>
            <button class="btn btn-quiet btn-sm" type="button" id="fullscreen"><i class="bi bi-arrows-fullscreen"></i> Layar penuh</button>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-quiet" type="button" id="viewButton" hidden>Lihat jawaban</button>
            <button class="btn btn-remove" type="button" id="endButton">Batalkan</button>
            <button class="btn btn-go" type="button" id="mainButton" disabled>Mulai</button>
        </div>
    </footer>
</div>
<?= character_templates() ?>

<div class="modal fade" id="igModal" tabindex="-1" aria-labelledby="igTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body p-4">
                <h2 id="igTitle">Postingan Instagram untuk permainan ini</h2>
                <label class="form-label" for="igTarget">Tampilkan setelah permainan selesai</label>
                <select class="form-select" id="igTarget"><?= instagram_target_options($userId, $session['instagram_target_id'] === null ? null : (int) $session['instagram_target_id'], 'Tidak menampilkan postingan') ?></select>
                <p class="form-text mb-0">Tambah postingan baru di menu <a href="<?= e(url('admin/instagram.php')) ?>" target="_blank">Instagram</a>, lalu muat ulang halaman ini.</p>
            </div>
            <div class="modal-footer px-4 pb-4"><button type="button" class="btn btn-quiet" data-bs-dismiss="modal">Tutup</button></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php';
