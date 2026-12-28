<?php
/** Halaman unggah ke internet. Hanya terbuka di laptop: http://localhost/quiz-battle/hosting/ */
declare(strict_types=1);

require __DIR__ . '/fungsi.php';

require_this_computer();
$saved = hosting_settings();
$count = count(files_to_upload());

$pageTitle = 'Unggah ke internet';
$scripts = ['js/hosting.js', 'js/password.js'];
$styles = ['css/login.css'];
require __DIR__ . '/../includes/header.php';
?>
<main class="container py-5" style="max-width: 620px">
    <div class="panel">
        <h1 class="h3">Unggah ke internet</h1>
        <p class="soft">Mengirim <?= $count ?> file dan isi database laptop ke <strong><?= e(HOSTING_DOMAIN) ?></strong>.</p>
        <form id="hostingForm" autocomplete="off">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="host">MySQL Hostname</label>
                <input class="form-control form-control-lg" id="host" name="host" value="<?= e($saved['DB_HOST']) ?>" placeholder="sql123.infinityfree.com" maxlength="100" spellcheck="false" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="name">Nama database</label>
                <input class="form-control form-control-lg" id="name" name="name" value="<?= e($saved['DB_NAME'] ?: $saved['DB_USER'] . '_kuis') ?>" maxlength="64" spellcheck="false" required>
            </div>
            <div class="mb-4">
                <label class="form-label" for="password">Password hosting</label>
                <div class="password-field">
                    <input class="form-control form-control-lg" id="password" name="password" type="password" autocomplete="off"<?= $saved['DB_PASS'] === '' ? ' required' : ' placeholder="Sudah tersimpan di config/database.php"' ?>>
                    <button class="password-eye" type="button" data-reveal="password" aria-label="Tampilkan password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                </div>
                <div class="form-text">Password akun <?= e($saved['DB_USER']) ?>, dari dashboard InfinityFree bagian <strong>FTP Details</strong>. Dikirim terenkripsi hanya ke InfinityFree.</div>
            </div>
            <button class="btn btn-go w-100" id="hostingButton">Unggah sekarang</button>
        </form>
        <div id="hostingProgress" class="mt-4" hidden>
            <div class="progress" role="progressbar" aria-label="Kemajuan unggahan" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" id="hostingBar"></div></div>
            <p class="mt-2 mb-0" id="hostingText" role="status"></p>
        </div>
        <div class="alert alert-danger mt-4 mb-0" id="hostingError" role="alert" hidden></div>
    </div>
</main>
<?php require __DIR__ . '/../includes/footer.php';
