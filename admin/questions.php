<?php
/** Daftar soal sebuah kuis: urutkan, edit, duplikasi, hapus. */
declare(strict_types=1);

require __DIR__ . '/../includes/quiz.php';

$user = require_login();
$userId = (int) $user['id'];
if (!isset($_GET['quiz_id'])) {
    redirect('admin/quizzes.php');
}
$quiz = find_own_quiz(input_id($_GET, 'quiz_id'), $userId);

if (is_post()) {
    require_csrf();
    $question = find_own_question(input_id($_POST, 'id'), $userId);
    switch ($_POST['action'] ?? '') {
        case 'up':
            move_question($question, -1);
            break;
        case 'down':
            move_question($question, 1);
            break;
        case 'duplicate':
            insert_question((int) $question['quiz_id'], $question);
            flash('success', 'Soal diduplikasi ke urutan paling bawah.');
            break;
        case 'delete':
            db()->prepare('DELETE FROM questions WHERE id = ?')->execute([$question['id']]);
            delete_image_if_unused($question['image']);
            flash('success', 'Soal dihapus.');
            break;
    }
    redirect('admin/questions.php', ['quiz_id' => $question['quiz_id']]);
}

$questions = load_quiz_questions((int) $quiz['id']);
$limit = $quiz['question_limit'] === null ? count($questions) : min((int) $quiz['question_limit'], count($questions));

$pageTitle = 'Soal: ' . $quiz['title'];
$layout = 'admin';
$activeMenu = 'quizzes';
require __DIR__ . '/../includes/header.php';
?>
<a class="back-link" href="<?= e(url('admin/quizzes.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Semua kuis</a>
<div class="page-head">
    <h1 class="wrap-any"><?= e($quiz['title']) ?></h1>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-quiet" href="<?= e(url('admin/quiz-form.php', ['id' => $quiz['id']])) ?>"><i class="bi bi-sliders"></i> Pengaturan</a>
        <a class="btn btn-<?= $questions ? 'quiet' : 'primary' ?>" href="<?= e(url('admin/question-form.php', ['quiz_id' => $quiz['id']])) ?>"><i class="bi bi-plus-lg"></i> Tambah soal</a>
        <?php if ($questions): ?>
            <form method="post" action="<?= e(url('admin/quizzes.php')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $quiz['id'] ?>"><input type="hidden" name="action" value="play"><button class="btn btn-primary"><i class="bi bi-play-fill"></i> Mainkan</button></form>
        <?php endif ?>
    </div>
</div>

<div class="panel">
    <?php if (!$questions): ?>
        <div class="empty"><i class="bi bi-patch-question" aria-hidden="true"></i><p class="mt-2 mb-0">Belum ada soal. Satu kuis boleh memakai beberapa jenis soal sekaligus.</p></div>
    <?php else: ?>
        <p class="soft"><?= count($questions) ?> soal tersimpan, <?= $limit ?> dimainkan per permainan<?= $quiz['shuffle_questions'] ? ' dengan urutan acak' : '' ?>.</p>
        <?php foreach ($questions as $i => $question): $problem = question_problem($question, $question['options']); ?>
            <article class="q-row">
                <div class="q-no"><?= $i + 1 ?></div>
                <div>
                    <div class="fw-semibold wrap-any"><?= nl2br(e($question['question_text'])) ?></div>
                    <div class="soft mt-1"><?= e(QUESTION_TYPES[$question['type']]) ?>, <?= (int) $question['duration_seconds'] ?> detik, <?= format_number((int) $question['points']) ?> poin</div>
                    <?php if ($question['image']): ?><img src="<?= e(image_url($question['image'])) ?>" alt="Gambar soal <?= $i + 1 ?>" loading="lazy"><?php endif ?>
                    <?php if ($problem !== null): ?><div class="alert alert-danger py-2 px-3 mt-2 mb-0">Belum siap dimainkan: <?= e($problem) ?>.</div><?php endif ?>
                    <div class="answers">
                        <?php foreach ($question['options'] as $option): ?>
                            <span<?= $option['is_correct'] ? ' class="right"' : '' ?>><?php if ($option['is_correct']): ?><i class="bi bi-check-lg" aria-hidden="true"></i><span class="visually-hidden">Benar: </span> <?php endif ?><?= e($option['option_text']) ?></span>
                        <?php endforeach ?>
                    </div>
                </div>
                <div class="q-tools d-flex gap-1">
                    <?php $tools = [['up', 'arrow-up', 'Naikkan', $i > 0], ['down', 'arrow-down', 'Turunkan', $i < count($questions) - 1], ['duplicate', 'copy', 'Duplikasi', true]]; ?>
                    <a class="btn btn-quiet btn-sm" href="<?= e(url('admin/question-form.php', ['id' => $question['id']])) ?>" aria-label="Edit soal <?= $i + 1 ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                    <?php foreach ($tools as [$action, $icon, $label, $enabled]): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $question['id'] ?>"><input type="hidden" name="action" value="<?= $action ?>"><button class="btn btn-quiet btn-sm" title="<?= $label ?>" aria-label="<?= $label ?> soal <?= $i + 1 ?>"<?= $enabled ? '' : ' disabled' ?>><i class="bi bi-<?= $icon ?>"></i></button></form>
                    <?php endforeach ?>
                    <form method="post" data-confirm="Hapus soal nomor <?= $i + 1 ?>?" data-confirm-text="Soal ini hilang dari kuis. Riwayat permainan lama tidak berubah." data-confirm-yes="Hapus soal"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $question['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-remove btn-sm" title="Hapus" aria-label="Hapus soal <?= $i + 1 ?>"><i class="bi bi-trash"></i></button></form>
                </div>
            </article>
        <?php endforeach ?>
    <?php endif ?>
</div>
<?php require __DIR__ . '/../includes/footer.php';
