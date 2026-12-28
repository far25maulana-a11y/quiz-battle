<?php
/** Ruang tunggu siswa. Pindah sendiri ke soal saat guru menekan Mulai. */
declare(strict_types=1);

require __DIR__ . '/../includes/student.php';

$participant = require_participant();
$session = settle_session((int) $participant['session_id']);
match ($session['status']) {
    'waiting'   => null,
    'finished'  => redirect('student/result.php'),
    'cancelled' => redirect('student/index.php', ['info' => 'batal']),
    default     => redirect('student/play.php'),
};

$pageTitle = 'Ruang tunggu';
$layout = 'student';
$csrfToken = player_csrf();
$styles = ['css/avatar.css'];
$scripts = ['js/lobby.js'];
$avatar = avatar_of(session_avatars((int) $session['id']), (int) $participant['id']);
require __DIR__ . '/../includes/header.php';
?>
<header class="student-top">
    <span class="brand"><img src="<?= e(asset('img/logo-ikon.png')) ?>" alt=""> <?= e(APP_NAME) ?></span>
    <span class="me"><i class="bi bi-person-fill" aria-hidden="true"></i><span><?= e($participant['name']) ?></span></span>
</header>
<div class="center-stage">
    <div class="my-avatar" aria-hidden="true"><?= avatar_html($avatar, 'is-idle') ?></div>
    <a class="btn btn-quiet btn-sm" href="<?= e(url('student/index.php', ['kode' => $session['code']])) ?>"><i class="bi bi-camera-fill" aria-hidden="true"></i> Ganti foto atau karakter</a>
    <h1 class="mb-0 mt-3 wrap-any"><?= e($session['quiz_title']) ?></h1>
    <p class="soft mb-0" id="waitText" role="status">Kamu sudah masuk. Tunggu guru memulai permainan.</p>
</div>
<section>
    <h2 class="text-center"><span id="playerCount" class="num">1</span> peserta di ruang ini</h2>
    <ul class="name-wall" id="names"></ul>
</section>
<?php require __DIR__ . '/../includes/footer.php';
