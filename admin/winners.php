<?php
/** Pengumuman juara di layar guru. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/game_engine.php';
require __DIR__ . '/../includes/instagram.php';
require __DIR__ . '/../includes/music.php';

$user = require_login();
$userId = (int) $user['id'];
$session = find_own_session(input_id($_GET, 'id'), $userId);
if ($session['status'] !== 'finished') {
    redirect('admin/game.php', ['id' => $session['id']]);
}
$results = load_results((int) $session['id']);
$summary = results_summary($results);
$rows = results_to_rows($results);
$target = find_instagram_target($session['instagram_target_id'] === null ? null : (int) $session['instagram_target_id']);

$pageTitle = 'Juara ' . $session['quiz_title'];
$layout = 'plain';
$styles = ['css/avatar.css'];
$scripts = ['js/confetti.js', 'js/music.js'];
$musicPhase = 'winners';
require __DIR__ . '/../includes/header.php';
?>
<div class="stage pb-4">
    <header class="stage-top">
        <a class="brand" href="<?= e(url('admin/dashboard.php')) ?>"><img src="<?= e(asset('img/logo-ikon.png')) ?>" alt=""><span class="hide-sm"><?= e(APP_NAME) ?></span></a>
        <strong class="wrap-any text-center"><?= e($session['quiz_title']) ?></strong>
        <div class="d-flex align-items-center gap-3"><span class="hide-sm"><?= e(format_datetime($session['finished_at'])) ?></span><?php require __DIR__ . '/../includes/music-player.php' ?></div>
    </header>
    <main class="stage-body">
        <?php require __DIR__ . '/../includes/podium.php' ?>
        <div class="d-flex flex-wrap justify-content-center gap-3 mb-4">
            <?php if ($session['quiz_id'] !== null): ?>
                <form method="post" action="<?= e(url('admin/quizzes.php')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $session['quiz_id'] ?>"><input type="hidden" name="action" value="play"><button class="btn btn-go">Main kembali</button></form>
            <?php endif ?>
            <a class="btn btn-primary d-flex align-items-center" href="<?= e(url('admin/reports.php', ['id' => $session['id']])) ?>">Lihat pembahasan dan statistik</a>
            <?php if ($target): ?><a class="btn btn-quiet d-flex align-items-center gap-2" href="<?= e($target['post_url']) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-instagram" aria-hidden="true"></i> Postingan Instagram</a><?php endif ?>
        </div>
        <div class="score-strip mb-4">
            <div><b class="num"><?= $summary['participants'] ?></b><span>total peserta</span></div>
            <div><b class="num"><?= format_number($summary['average_score']) ?></b><span>rata-rata poin</span></div>
            <div><b class="num"><?= $summary['accuracy'] ?>%</b><span>jawaban benar</span></div>
            <div><b class="num"><?= (int) $session['total_questions'] ?></b><span>soal dimainkan</span></div>
        </div>
        <section class="panel"><h2>Papan peringkat</h2><?php require __DIR__ . '/../includes/board.php' ?></section>
    </main>
</div>
<canvas id="confetti" aria-hidden="true"></canvas>
<?php require __DIR__ . '/../includes/footer.php';
