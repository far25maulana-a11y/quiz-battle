<?php
/** Instagram Challenge: menampilkan postingan pilihan guru. Like dilakukan siswa sendiri di Instagram. */
declare(strict_types=1);

require __DIR__ . '/../includes/student.php';
require __DIR__ . '/../includes/instagram.php';

$participant = require_participant();
$session = settle_session((int) $participant['session_id']);
$target = $session['status'] === 'finished' ? find_instagram_target((int) $session['instagram_target_id']) : null;
if ($target === null) {
    redirect('student/result.php');
}

$pageTitle = 'Instagram Challenge';
$layout = 'student';
$csrfToken = player_csrf();
$allowInstagram = true;
$scripts = ['js/instagram.js'];
require __DIR__ . '/../includes/header.php';
?>
<header class="student-top">
    <span class="brand"><img src="<?= e(asset('img/logo-ikon.png')) ?>" alt=""> <?= e(APP_NAME) ?></span>
</header>
<h1>Instagram Challenge</h1>
<p class="soft">Lihat postingan pilihan gurumu. Kalau suka, beri like langsung di aplikasi Instagram.</p>

<div class="ig-embed" id="igEmbed" data-preview-url="instagram-preview.php"></div>
<section class="ig-card mb-4">
    <div class="handle"><i class="bi bi-instagram" aria-hidden="true"></i> @<?= e($target['username']) ?></div>
    <?php if ($target['description'] !== ''): ?><div><?= nl2br(e($target['description'])) ?></div><?php endif ?>
    <div class="soft small"><?= e($target['post_url']) ?></div>
</section>

<div class="d-grid gap-2 mb-4">
    <a class="btn btn-go" href="<?= e($target['post_url']) ?>" target="_blank" rel="noopener noreferrer">LIHAT POSTINGAN INSTAGRAM</a>
    <div class="row g-2 mt-1">
        <div class="col-6"><button class="btn btn-primary w-100 h-100" type="button" data-copy="<?= e($target['post_url']) ?>">SALIN LINK</button></div>
        <div class="col-6"><button class="btn btn-primary w-100 h-100" type="button" id="shareButton" data-url="<?= e($target['post_url']) ?>" data-text="Postingan @<?= e($target['username']) ?> di Instagram">BAGIKAN POSTINGAN</button></div>
    </div>
    <div class="ig-card" id="shareChoices" hidden>
        <div class="fw-semibold">Bagikan lewat</div>
        <div class="d-flex flex-wrap gap-2" id="shareLinks"></div>
    </div>
</div>

<section class="panel mb-4">
    <div class="form-check fs-5">
        <input class="form-check-input" type="checkbox" id="claimLike"<?= $participant['ig_like_claimed_at'] ? ' checked' : '' ?>>
        <label class="form-check-label fw-semibold" for="claimLike">Saya Sudah Like</label>
    </div>
    <p class="soft mb-0 mt-2">Ini hanya pengakuanmu, bukan verifikasi resmi dari Instagram. Tidak memengaruhi skor atau peringkat. Aplikasi ini tidak pernah meminta password Instagram.</p>
</section>
<a class="btn btn-quiet w-100" href="<?= e(url('student/result.php')) ?>">KEMBALI KE HASIL</a>
<?php require __DIR__ . '/../includes/footer.php';
