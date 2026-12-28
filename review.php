<?php
/** Pembahasan: soal, jawaban siswa, kunci, dan penjelasan. Hanya setelah permainan selesai. */
declare(strict_types=1);

require __DIR__ . '/../includes/student.php';

$participant = require_participant();
$session = settle_session((int) $participant['session_id']);
if ($session['status'] !== 'finished') {
    redirect('student/play.php');
}

$stmt = db()->prepare('SELECT * FROM participant_answers WHERE participant_id = ?');
$stmt->execute([$participant['id']]);
$answers = array_column($stmt->fetchAll(), null, 'game_question_id');

$pageTitle = 'Pembahasan';
$layout = 'student';
$csrfToken = player_csrf();
require __DIR__ . '/../includes/header.php';
?>
<header class="student-top"><a class="back-link mb-0" href="<?= e(url('student/result.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali ke hasil</a></header>
<h1 class="mb-4 wrap-any">Pembahasan <?= e($session['quiz_title']) ?></h1>
<?php foreach (fetch_game_questions((int) $session['id']) as $question):
    $answer = $answers[$question['id']] ?? null;
    $given = $answer && $answer['is_answered'] ? json_decode($answer['answer_json'], true) : null;
    $isRight = $answer && $answer['is_correct'];
    ?>
    <article class="review-item">
        <div class="q-meta mb-2">
            <span>Soal <?= (int) $question['position'] ?></span>
            <span><i class="bi bi-<?= $isRight ? 'check-circle-fill' : 'x-circle' ?>" aria-hidden="true"></i> <?= $given === null ? 'Tidak dijawab' : ($isRight ? 'Benar' : 'Salah') ?>, <?= format_number((int) ($answer['points_awarded'] ?? 0)) ?> poin</span>
        </div>
        <div class="fw-semibold fs-5 wrap-any"><?= nl2br(e($question['question_text'])) ?></div>
        <?php if ($question['image']): ?><img class="q-image mt-3" src="<?= e(image_url($question['image'])) ?>" alt="Gambar soal" loading="lazy"><?php endif ?>
        <?php if ($question['answer_mode'] === 'text'): ?>
            <?php if ($given !== null && !$isRight): ?><div class="review-line miss"><i class="bi bi-x-lg" aria-hidden="true"></i><span>Jawabanmu: <?= e($given) ?></span></div><?php endif ?>
            <div class="review-line right"><i class="bi bi-check-lg" aria-hidden="true"></i><span>Kunci: <?= e(implode(' / ', array_column($question['options'], 'text'))) ?></span></div>
        <?php else: ?>
            <?php foreach ($question['options'] as $i => $option): $picked = is_array($given) && in_array($i, $given, true); ?>
                <div class="review-line<?= $option['correct'] ? ' right' : ($picked ? ' miss' : '') ?>">
                    <i class="bi bi-<?= $option['correct'] ? 'check-lg' : ($picked ? 'x-lg' : 'dot') ?>" aria-hidden="true"></i>
                    <span><?= e($option['text']) ?><?php if ($option['correct']): ?><span class="visually-hidden"> (jawaban benar)</span><?php endif ?><?php if ($picked): ?> <strong>(pilihanmu)</strong><?php endif ?></span>
                </div>
            <?php endforeach ?>
        <?php endif ?>
        <?php if ($question['explanation']): ?><p class="mt-3 mb-0 wrap-any"><?= nl2br(e($question['explanation'])) ?></p><?php endif ?>
    </article>
<?php endforeach ?>
<?php require __DIR__ . '/../includes/footer.php';
