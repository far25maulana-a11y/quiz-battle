<?php
/** Ringkasan untuk guru: angka utama, permainan aktif, dan permainan terakhir. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/game_engine.php';

$user = require_login();
$userId = (int) $user['id'];
expire_old_sessions($userId);

$stmt = db()->prepare(
    "SELECT
        (SELECT COUNT(*) FROM quizzes WHERE user_id = ?) AS quizzes,
        (SELECT COUNT(*) FROM questions q JOIN quizzes z ON z.id = q.quiz_id WHERE z.user_id = ?) AS questions,
        (SELECT COUNT(*) FROM game_sessions WHERE user_id = ? AND status = 'finished') AS games,
        (SELECT COUNT(*) FROM game_results r JOIN game_sessions s ON s.id = r.session_id WHERE s.user_id = ?) AS players"
);
$stmt->execute([$userId, $userId, $userId, $userId]);
$stats = $stmt->fetch();

$stmt = db()->prepare(
    "SELECT s.*, (SELECT COUNT(*) FROM game_participants p WHERE p.session_id = s.id AND p.status = 'active') AS participants
     FROM game_sessions s WHERE s.user_id = ? AND s.status IN ('waiting','question','reveal') ORDER BY s.created_at DESC"
);
$stmt->execute([$userId]);
$activeGames = $stmt->fetchAll();

$stmt = db()->prepare(
    "SELECT s.id, s.quiz_title, s.finished_at, COUNT(r.id) AS participants, AVG(r.accuracy) AS accuracy,
            MAX(CASE WHEN r.final_rank = 1 THEN p.name END) AS champion
     FROM game_sessions s
     LEFT JOIN game_results r ON r.session_id = s.id
     LEFT JOIN game_participants p ON p.id = r.participant_id
     WHERE s.user_id = ? AND s.status = 'finished'
     GROUP BY s.id, s.quiz_title, s.finished_at ORDER BY s.finished_at DESC LIMIT 5"
);
$stmt->execute([$userId]);
$recentGames = $stmt->fetchAll();

// Peserta per hari selama 14 hari terakhir.
$stmt = db()->prepare(
    "SELECT DATE(s.finished_at) AS day, COUNT(*) AS players
     FROM game_results r JOIN game_sessions s ON s.id = r.session_id
     WHERE s.user_id = ? AND s.finished_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
     GROUP BY DATE(s.finished_at)"
);
$stmt->execute([$userId]);
$perDay = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-{$i} day"));
    $days[$date] = (int) ($perDay[$date] ?? 0);
}
$peak = max($days);

$pageTitle = 'Dashboard';
$layout = 'admin';
$activeMenu = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <h1>Halo, <?= e($user['name']) ?></h1>
    <a class="btn btn-primary" href="<?= e(url('admin/quiz-form.php')) ?>"><i class="bi bi-plus-lg"></i> Buat kuis</a>
</div>

<div class="score-strip mb-4">
    <div><b class="num"><?= format_number((int) $stats['quizzes']) ?></b><span>kuis</span></div>
    <div><b class="num"><?= format_number((int) $stats['questions']) ?></b><span>soal di bank soal</span></div>
    <div><b class="num"><?= format_number((int) $stats['games']) ?></b><span>permainan selesai</span></div>
    <div><b class="num"><?= format_number((int) $stats['players']) ?></b><span>peserta tercatat</span></div>
</div>

<?php if ($activeGames): ?>
<section class="panel mb-4">
    <h2>Sedang berjalan</h2>
    <?php foreach ($activeGames as $game): ?>
        <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between py-2">
            <div class="wrap-any">
                <strong><?= e($game['quiz_title']) ?></strong>
                <div class="soft">Kode <?= e($game['code']) ?>, <?= (int) $game['participants'] ?> peserta</div>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <span class="tag tag-live"><?= e(GAME_STATUS_LABELS[$game['status']]) ?></span>
                <a class="btn btn-quiet btn-sm" href="<?= e(url('admin/game.php', ['id' => $game['id']])) ?>">Buka layar permainan</a>
            </div>
        </div>
    <?php endforeach ?>
</section>
<?php endif ?>

<div class="row g-4">
    <section class="col-xl-6">
        <div class="panel h-100">
            <h2>Peserta 14 hari terakhir</h2>
            <?php if ($peak === 0): ?>
                <div class="empty"><i class="bi bi-people" aria-hidden="true"></i><p class="mb-0 mt-2">Belum ada permainan yang selesai dalam 14 hari ini.</p></div>
            <?php else: ?>
                <div class="day-chart pt-4" aria-hidden="true">
                    <?php foreach ($days as $date => $count): ?>
                        <div class="day">
                            <span class="tip"><?= e(substr(format_datetime($date), 0, -7)) ?>: <?= $count ?> peserta</span>
                            <?php if ($count === $peak): ?><b><?= $count ?></b><?php endif ?>
                            <i style="height: <?= round($count / $peak * 82, 1) ?>%"></i>
                        </div>
                    <?php endforeach ?>
                </div>
                <div class="day-labels" aria-hidden="true">
                    <?php foreach (array_keys($days) as $i => $date): ?><span><?= $i % 2 ? (int) substr($date, 8) : '' ?></span><?php endforeach ?>
                </div>
                <table class="visually-hidden">
                    <caption>Jumlah peserta per hari</caption>
                    <?php foreach ($days as $date => $count): ?><tr><th scope="row"><?= e($date) ?></th><td><?= $count ?></td></tr><?php endforeach ?>
                </table>
            <?php endif ?>
        </div>
    </section>
    <section class="col-xl-6">
        <div class="panel h-100">
            <div class="panel-head"><h2>Permainan terakhir</h2><?php if ($recentGames): ?><a href="<?= e(url('admin/reports.php')) ?>">Lihat semua</a><?php endif ?></div>
            <?php if (!$recentGames): ?>
                <div class="empty">
                    <i class="bi bi-trophy" aria-hidden="true"></i>
                    <p class="mt-2">Pilih kuis, tekan Mainkan, lalu bagikan kodenya ke siswa.</p>
                    <a class="btn btn-quiet" href="<?= e(url('admin/quizzes.php')) ?>">Buka daftar kuis</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead><tr><th>Kuis</th><th>Juara 1</th><th class="text-end">Peserta</th><th class="text-end">Akurasi</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentGames as $game): ?>
                            <tr>
                                <td class="wrap-any"><a href="<?= e(url('admin/reports.php', ['id' => $game['id']])) ?>"><?= e($game['quiz_title']) ?></a><div class="soft small"><?= e(format_datetime($game['finished_at'])) ?></div></td>
                                <td class="wrap-any"><?= e($game['champion'] ?? '-') ?></td>
                                <td class="text-end num"><?= (int) $game['participants'] ?></td>
                                <td class="text-end num"><?= $game['accuracy'] === null ? '-' : round((float) $game['accuracy']) . '%' ?></td>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            <?php endif ?>
        </div>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php';
