<?php
/** Pengumuman juara dan hasil pribadi siswa. */
declare(strict_types=1);

require __DIR__ . '/../includes/student.php';
require __DIR__ . '/../includes/instagram.php';

$participant = require_participant();
$session = settle_session((int) $participant['session_id']);
if ($session['status'] !== 'finished') {
    redirect($session['status'] === 'waiting' ? 'student/lobby.php' : ($session['status'] === 'cancelled' ? 'student/index.php' : 'student/play.php'));
}

$results = load_results((int) $session['id']);
$summary = results_summary($results);
$rows = results_to_rows($results, (int) $participant['id']);
$mine = array_values(array_filter($rows, static fn ($row) => $row['me']))[0] ?? null;
$target = find_instagram_target($session['instagram_target_id'] === null ? null : (int) $session['instagram_target_id']);

$pageTitle = 'Hasil pertandingan';
$layout = 'student';
$csrfToken = player_csrf();
$styles = ['css/avatar.css'];
$scripts = ['js/confetti.js'];
require __DIR__ . '/../includes/header.php';
?>
<?php require __DIR__ . '/../includes/podium.php' ?>

<?php if ($mine): ?>
<section class="panel mb-4">
    <h2>Hasilmu</h2>
    <div class="standing mb-0 flex-wrap">
        <div><b class="num"><?= $mine['rank'] ?> <small class="fs-6 fw-normal">dari <?= $summary['participants'] ?></small></b><span>peringkat</span></div>
        <div><b class="num"><?= format_number($mine['score']) ?></b><span>poin</span></div>
        <div><b class="num"><?= $mine['correct'] ?></b><span>benar</span></div>
        <div><b class="num"><?= $mine['wrong'] ?></b><span>salah</span></div>
        <?php if ($mine['empty']): ?><div><b class="num"><?= $mine['empty'] ?></b><span>tidak dijawab</span></div><?php endif ?>
    </div>
</section>
<?php endif ?>

<div class="d-grid gap-2 mb-4">
    <?php if ($target): ?>
        <a class="btn btn-go" href="<?= e(url('student/instagram-challenge.php')) ?>"><i class="bi bi-instagram" aria-hidden="true"></i> Buka Instagram Challenge</a>
    <?php endif ?>
    <div class="row g-2 mt-1">
        <div class="col-6"><a class="btn btn-primary w-100 h-100" href="<?= e(url('student/review.php')) ?>">Lihat pembahasan</a></div>
        <div class="col-6"><a class="btn btn-quiet w-100 h-100" href="<?= e(url('index.php')) ?>">Main kembali</a></div>
    </div>
</div>

<section class="panel mb-4">
    <h2>Statistik peserta</h2>
    <div class="standing mb-0 flex-wrap">
        <div><b class="num"><?= $summary['participants'] ?></b><span>total peserta</span></div>
        <div><b class="num"><?= format_number($summary['average_score']) ?></b><span>rata-rata poin</span></div>
        <div><b class="num"><?= $summary['accuracy'] ?>%</b><span>jawaban benar</span></div>
    </div>
</section>

<section class="panel">
    <h2>Papan peringkat</h2>
    <?php require __DIR__ . '/../includes/board.php' ?>
</section>
<canvas id="confetti" aria-hidden="true"></canvas>
<?php require __DIR__ . '/../includes/footer.php';
