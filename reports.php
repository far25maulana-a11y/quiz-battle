<?php
/** Riwayat permainan dan statistik satu permainan (?id=). Tambahkan &format=csv untuk unduhan. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/game_engine.php';

$user = require_login();
$userId = (int) $user['id'];
expire_old_sessions($userId);

/** Statistik per soal: jumlah benar, salah, kosong, waktu rata-rata, dan pilihan siswa. */
function question_statistics(int $sessionId): array
{
    $questions = fetch_game_questions($sessionId);
    $stmt = db()->prepare(
        "SELECT a.* FROM participant_answers a JOIN game_participants p ON p.id = a.participant_id
         WHERE a.session_id = ? AND p.status = 'active'"
    );
    $stmt->execute([$sessionId]);
    $byQuestion = [];
    foreach ($stmt as $row) {
        $byQuestion[$row['game_question_id']][] = $row;
    }
    foreach ($questions as &$question) {
        $answers = $byQuestion[$question['id']] ?? [];
        $answered = array_filter($answers, static fn ($a) => (bool) $a['is_answered']);
        $votes = array_fill(0, count($question['options']), 0);
        $typed = [];
        foreach ($answered as $answer) {
            $given = json_decode($answer['answer_json'], true);
            if (is_array($given)) {
                foreach ($given as $index) {
                    $votes[$index]++;
                }
            } else {
                $key = normalize_text_answer((string) $given);
                $typed[$key] = ($typed[$key] ?? 0) + 1;
            }
        }
        arsort($typed);
        $correct = array_sum(array_column($answered, 'is_correct'));
        $question['stats'] = [
            'total'   => count($answers),
            'correct' => $correct,
            'wrong'   => count($answered) - $correct,
            'empty'   => count($answers) - count($answered),
            'rate'    => $answers ? (int) round($correct / count($answers) * 100) : 0,
            'avg_ms'  => $answered ? (int) (array_sum(array_column($answered, 'response_time_ms')) / count($answered)) : 0,
            'votes'   => $votes,
            'typed'   => array_slice($typed, 0, 8, true),
        ];
    }

    return $questions;
}

/** Excel menjalankan sel yang diawali = + - @, jadi awalan itu dinetralkan. */
function csv_safe(string $value): string
{
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

function send_results_csv(array $session, array $results): never
{
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($session['quiz_title'])), '-') ?: 'kuis';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="hasil-' . $slug . '-' . $session['code'] . '.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF"); // agar Excel membaca huruf dengan benar
    fputcsv($out, ['Peringkat', 'Nama', 'Skor', 'Benar', 'Salah', 'Tidak dijawab', 'Akurasi (%)', 'Waktu (detik)', 'Mengaku like (bukan verifikasi)'], ';', '"', '');
    foreach ($results as $r) {
        fputcsv($out, [
            $r['final_rank'], csv_safe($r['name']), $r['score'], $r['correct_count'], $r['wrong_count'], $r['unanswered_count'],
            str_replace('.', ',', $r['accuracy']), number_format($r['total_time_ms'] / 1000, 1, ',', ''), $r['ig_like_claimed_at'] ? 'ya' : 'tidak',
        ], ';', '"', '');
    }
    exit;
}

$session = isset($_GET['id']) ? find_own_session(input_id($_GET, 'id'), $userId) : null;
if ($session !== null && $session['status'] !== 'finished') {
    redirect('admin/game.php', ['id' => $session['id']]);
}
$results = $session !== null ? load_results((int) $session['id']) : [];
if ($session !== null && ($_GET['format'] ?? '') === 'csv') {
    send_results_csv($session, $results);
}

if (is_post() && $session !== null && ($_POST['action'] ?? '') === 'delete') {
    require_csrf();
    $stmt = db()->prepare('SELECT DISTINCT image FROM game_questions WHERE session_id = ? AND image IS NOT NULL');
    $stmt->execute([$session['id']]);
    $images = $stmt->fetchAll(PDO::FETCH_COLUMN);
    forget_photos((int) $session['id']);
    db()->prepare('DELETE FROM game_sessions WHERE id = ?')->execute([$session['id']]);
    array_map(delete_image_if_unused(...), $images);
    log_activity('hapus_riwayat', $session['quiz_title'] . ' (' . $session['code'] . ')', $userId);
    flash('success', 'Riwayat permainan dihapus.');
    redirect('admin/reports.php');
}

$pageTitle = $session !== null ? 'Statistik ' . $session['quiz_title'] : 'Riwayat dan statistik';
$layout = 'admin';
$activeMenu = 'reports';

if ($session === null) {
    $stmt = db()->prepare(
        "SELECT s.id, s.quiz_title, s.code, s.status, s.created_at, s.finished_at, s.total_questions, COUNT(r.id) AS participants,
                AVG(r.accuracy) AS accuracy, AVG(r.score) AS average_score, MAX(CASE WHEN r.final_rank = 1 THEN p.name END) AS champion
         FROM game_sessions s
         LEFT JOIN game_results r ON r.session_id = s.id
         LEFT JOIN game_participants p ON p.id = r.participant_id
         WHERE s.user_id = ?
         GROUP BY s.id, s.quiz_title, s.code, s.status, s.created_at, s.finished_at, s.total_questions
         ORDER BY s.id DESC LIMIT 200"
    );
    $stmt->execute([$userId]);
    $games = $stmt->fetchAll();
    require __DIR__ . '/../includes/header.php';
    ?>
    <div class="page-head"><h1>Riwayat dan statistik</h1></div>
    <div class="panel">
        <?php if (!$games): ?>
            <div class="empty"><i class="bi bi-bar-chart" aria-hidden="true"></i><p class="mt-2">Belum ada permainan. Statistik muncul setelah satu pertandingan selesai.</p><a class="btn btn-primary" href="<?= e(url('admin/quizzes.php')) ?>">Pilih kuis untuk dimainkan</a></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead><tr><th>Kuis</th><th>Status</th><th>Juara 1</th><th class="text-end">Peserta</th><th class="text-end">Rata-rata poin</th><th class="text-end">Benar</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($games as $game): $done = $game['status'] === 'finished'; $dead = $game['status'] === 'cancelled'; ?>
                        <tr>
                            <td class="wrap-any"><?= e($game['quiz_title']) ?><div class="soft small">Kode <?= e($game['code']) ?>, <?= e(format_datetime($game['finished_at'] ?? $game['created_at'])) ?></div></td>
                            <td><span class="tag <?= $done ? 'tag-done' : ($dead ? 'tag-off' : 'tag-live') ?>"><?= e(GAME_STATUS_LABELS[$game['status']]) ?></span></td>
                            <td class="wrap-any"><?= e($game['champion'] ?? '-') ?></td>
                            <td class="text-end num"><?= $done ? (int) $game['participants'] : '-' ?></td>
                            <td class="text-end num"><?= $game['average_score'] === null ? '-' : format_number(round((float) $game['average_score'])) ?></td>
                            <td class="text-end num"><?= $game['accuracy'] === null ? '-' : round((float) $game['accuracy']) . '%' ?></td>
                            <td class="text-end text-nowrap"><?php if (!$dead): ?><a class="btn btn-quiet btn-sm" href="<?= e(url($done ? 'admin/reports.php' : 'admin/game.php', ['id' => $game['id']])) ?>"><?= $done ? 'Lihat statistik' : 'Buka layar' ?></a><?php endif ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </div>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$summary = results_summary($results);
$rows = results_to_rows($results);
$questions = question_statistics((int) $session['id']);
require __DIR__ . '/../includes/header.php';
?>
<a class="back-link" href="<?= e(url('admin/reports.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Semua riwayat</a>
<div class="page-head">
    <div><h1 class="wrap-any"><?= e($session['quiz_title']) ?></h1><div class="soft mt-1">Selesai <?= e(format_datetime($session['finished_at'])) ?>, kode <?= e($session['code']) ?></div></div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="<?= e(url('admin/winners.php', ['id' => $session['id']])) ?>"><i class="bi bi-trophy"></i> Layar juara</a>
        <a class="btn btn-quiet" href="<?= e(url('admin/reports.php', ['id' => $session['id'], 'format' => 'csv'])) ?>"><i class="bi bi-download"></i> Unduh CSV</a>
        <form method="post" data-confirm="Hapus riwayat permainan ini?" data-confirm-text="Hasil <?= count($results) ?> peserta akan hilang dan tidak bisa dikembalikan." data-confirm-yes="Hapus riwayat"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-remove">Hapus</button></form>
    </div>
</div>
<div class="score-strip mb-4">
    <div><b class="num"><?= $summary['participants'] ?></b><span>peserta</span></div>
    <div><b class="num"><?= format_number($summary['average_score']) ?></b><span>rata-rata poin</span></div>
    <div><b class="num"><?= $summary['accuracy'] ?>%</b><span>jawaban benar</span></div>
    <div><b class="num"><?= e(format_duration_ms($summary['fastest_ms'])) ?></b><span>waktu tercepat</span></div>
</div>
<div class="row g-4">
    <div class="col-xl-5"><section class="panel"><h2>Papan peringkat</h2><?php require __DIR__ . '/../includes/board.php' ?></section></div>
    <div class="col-xl-7">
        <section class="panel">
            <h2>Statistik dan pembahasan per soal</h2>
            <?php foreach ($questions as $question): $stats = $question['stats']; ?>
                <article class="q-row">
                    <div class="q-no"><?= (int) $question['position'] ?></div>
                    <div style="grid-column: 2 / -1">
                        <div class="fw-semibold wrap-any"><?= nl2br(e($question['question_text'])) ?></div>
                        <?php if ($question['image']): ?><img src="<?= e(image_url($question['image'])) ?>" alt="Gambar soal" loading="lazy"><?php endif ?>
                        <div class="d-flex align-items-center gap-3 my-2" title="<?= $stats['correct'] ?> dari <?= $stats['total'] ?> siswa benar">
                            <div class="meter flex-fill"><i style="width: <?= $stats['rate'] ?>%"></i></div><strong class="num"><?= $stats['rate'] ?>% benar</strong>
                        </div>
                        <div class="soft"><?= $stats['correct'] ?> benar, <?= $stats['wrong'] ?> salah, <?= $stats['empty'] ?> tidak menjawab. Rata-rata menjawab <?= e(format_duration_ms($stats['avg_ms'])) ?>.</div>
                        <div class="answers">
                            <?php if ($question['answer_mode'] === 'text'): ?>
                                <span class="right"><i class="bi bi-check-lg" aria-hidden="true"></i> Kunci: <?= e(implode(' / ', array_column($question['options'], 'text'))) ?></span>
                                <?php foreach ($stats['typed'] as $text => $count): ?><span><?= e((string) $text) ?>: <?= $count ?></span><?php endforeach ?>
                            <?php else: ?>
                                <?php foreach ($question['options'] as $i => $option): ?><span<?= $option['correct'] ? ' class="right"' : '' ?>><?php if ($option['correct']): ?><i class="bi bi-check-lg" aria-hidden="true"></i><span class="visually-hidden">Benar: </span> <?php endif ?><?= e($option['text']) ?>: <?= $stats['votes'][$i] ?></span><?php endforeach ?>
                            <?php endif ?>
                        </div>
                        <?php if ($question['explanation']): ?><p class="mt-2 mb-0 wrap-any"><?= nl2br(e($question['explanation'])) ?></p><?php endif ?>
                    </div>
                </article>
            <?php endforeach ?>
        </section>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php';
