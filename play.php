<?php
/** Halaman bermain siswa. Isi soal diambil play.js dari api/get-question.php. */
declare(strict_types=1);

require __DIR__ . '/../includes/student.php';

$participant = require_participant();
$session = settle_session((int) $participant['session_id']);
match ($session['status']) {
    'waiting'   => redirect('student/lobby.php'),
    'finished'  => redirect('student/result.php'),
    'cancelled' => redirect('student/index.php', ['info' => 'batal']),
    default     => null,
};

$pageTitle = 'Bermain';
$layout = 'student';
$csrfToken = player_csrf();
$styles = ['css/avatar.css'];
$scripts = ['js/play.js'];
$avatar = avatar_of(session_avatars((int) $session['id']), (int) $participant['id']);
require __DIR__ . '/../includes/header.php';
?>
<header class="student-top">
    <span class="brand"><img src="<?= e(asset('img/logo-ikon.png')) ?>" alt=""><span class="visually-hidden"><?= e(APP_NAME) ?></span></span>
    <span class="me"><i class="bi bi-person-fill" aria-hidden="true"></i><span><?= e($participant['name']) ?></span></span>
</header>
<div class="alert alert-danger" id="connection" role="status" hidden></div>
<div id="game" class="flex-fill d-flex flex-column"><div class="center-stage"><div class="versus-wait" aria-hidden="true"><i></i><i></i><i></i></div></div></div>
<template id="myAvatar"><?= avatar_html($avatar) ?></template>
<noscript><div class="alert alert-danger">Permainan membutuhkan JavaScript. Aktifkan dulu di pengaturan browser.</div></noscript>
<?php require __DIR__ . '/../includes/footer.php';
