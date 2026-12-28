<?php
/** Form tambah dan edit soal. Bagian jawaban berubah mengikuti jenis soal. */
declare(strict_types=1);

require __DIR__ . '/../includes/quiz.php';

$user = require_login();
$userId = (int) $user['id'];
$questionId = input_id($_GET, 'id');

if ($questionId) {
    $question = find_own_question($questionId, $userId);
    $quiz = find_own_quiz((int) $question['quiz_id'], $userId);
} else {
    $quiz = find_own_quiz(input_id($_GET, 'quiz_id'), $userId);
    $lastType = is_string($_GET['type'] ?? null) && isset(QUESTION_TYPES[$_GET['type']]) ? $_GET['type'] : 'multiple_choice';
    $question = [
        'id' => 0, 'quiz_id' => $quiz['id'], 'type' => $lastType, 'answer_mode' => 'choice', 'question_text' => '', 'image' => null,
        'explanation' => null, 'duration_seconds' => $quiz['default_duration'], 'points' => $quiz['default_points'], 'options' => [],
    ];
}

$error = null;
if (is_post()) {
    require_csrf();
    $oldImage = $question['image'];
    $newImage = null;
    try {
        $question = question_from_input($_POST, $question);
        $newImage = store_uploaded_image($_FILES['image'] ?? null, 'questions');
        if ($newImage !== null) {
            $question['image'] = $newImage;
        } elseif (!empty($_POST['remove_image'])) {
            $question['image'] = null;
        }
        assert_question_complete($question);
        in_transaction(static function () use ($question, $quiz): void {
            $question['id'] ? update_question($question) : insert_question((int) $quiz['id'], $question);
        });
        if ($oldImage !== $question['image']) {
            delete_image_if_unused($oldImage);
        }
        flash('success', 'Soal disimpan.');
        if (($_POST['after'] ?? '') === 'another') {
            redirect('admin/question-form.php', ['quiz_id' => $quiz['id'], 'type' => $question['type']]);
        }
        redirect('admin/questions.php', ['quiz_id' => $quiz['id']]);
    } catch (UserError $e) {
        $error = $e->getMessage();
        delete_image_if_unused($newImage);
        $question['image'] = $oldImage;
        if ($newImage !== null) {
            $error .= ' Pilih ulang gambarnya sebelum menyimpan.';
        }
    }
}

// Isian awal tiap bagian jawaban, diambil dari pilihan yang tersimpan.
$isText = $question['answer_mode'] === 'text';
$isTrueFalse = $question['type'] === 'true_false';
$choices = !$isText && !$isTrueFalse ? $question['options'] : [];
$choices = array_pad($choices, max(4, count($choices)), ['option_text' => '', 'is_correct' => 0]);
$accepted = $isText ? implode("\n", array_column($question['options'], 'option_text')) : '';
$trueIsRight = $isTrueFalse && !empty($question['options'][0]['is_correct']);
$falseIsRight = $isTrueFalse && !empty($question['options'][1]['is_correct']);
$typeIcons = ['multiple_choice' => 'ui-radios', 'true_false' => 'check2-circle', 'multiple_answer' => 'ui-checks', 'image_guess' => 'image', 'short_answer' => 'input-cursor-text'];

$pageTitle = $questionId ? 'Edit soal' : 'Tambah soal';
$layout = 'admin';
$activeMenu = 'quizzes';
$scripts = ['js/forms.js'];
require __DIR__ . '/../includes/header.php';
?>
<a class="back-link wrap-any" href="<?= e(url('admin/questions.php', ['quiz_id' => $quiz['id']])) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e($quiz['title']) ?></a>
<div class="page-head"><h1><?= e($pageTitle) ?></h1></div>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>

<form method="post" enctype="multipart/form-data" id="questionForm" class="d-grid gap-4" style="max-width: 900px">
    <?= csrf_field() ?>
    <section class="panel">
        <h2>Jenis soal</h2>
        <div class="type-pick">
            <?php foreach (QUESTION_TYPES as $type => $label): ?>
                <label><input type="radio" name="type" value="<?= $type ?>"<?= $question['type'] === $type ? ' checked' : '' ?>><i class="bi bi-<?= $typeIcons[$type] ?>" aria-hidden="true"></i> <?= e($label) ?></label>
            <?php endforeach ?>
        </div>
    </section>

    <section class="panel">
        <h2>Pertanyaan</h2>
        <div class="mb-3">
            <label class="form-label" for="question_text">Teks pertanyaan</label>
            <textarea class="form-control" id="question_text" name="question_text" rows="3" maxlength="2000" required><?= e($question['question_text']) ?></textarea>
        </div>
        <label class="form-label" for="image">Gambar <span class="soft fw-normal" data-image-note></span></label>
        <img class="cover-preview mb-2 d-block" id="imagePreview" src="<?= e(image_url($question['image']) ?? '') ?>" alt="Pratinjau gambar soal"<?= $question['image'] ? '' : ' hidden' ?>>
        <input class="form-control" type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp,image/gif" data-preview="imagePreview">
        <div class="form-text">JPG, PNG, WebP, atau GIF. Maksimal <?= (int) (UPLOAD_MAX_BYTES / 1048576) ?> MB.</div>
        <?php if ($question['image']): ?>
            <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="remove_image" name="remove_image" value="1"><label class="form-check-label" for="remove_image">Hapus gambar ini</label></div>
        <?php endif ?>
    </section>

    <section class="panel">
        <h2>Jawaban</h2>
        <div class="mb-3" data-for="image_guess">
            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="answer_mode" id="mode_choice" value="choice"<?= $isText ? '' : ' checked' ?>><label class="form-check-label" for="mode_choice">Siswa memilih dari pilihan</label></div>
            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="answer_mode" id="mode_text" value="text"<?= $isText ? ' checked' : '' ?>><label class="form-check-label" for="mode_text">Siswa mengetik jawaban</label></div>
        </div>

        <fieldset data-part="options">
            <p class="soft" data-options-note></p>
            <div id="optionRows">
                <?php foreach ($choices as $i => $option): ?>
                    <div class="option-row">
                        <input class="form-check-input" type="checkbox" name="correct[]" value="<?= $i ?>" aria-label="Tandai pilihan ini benar"<?= $option['is_correct'] ? ' checked' : '' ?>>
                        <input class="form-control" name="options[<?= $i ?>]" value="<?= e($option['option_text']) ?>" maxlength="500" aria-label="Teks pilihan" placeholder="Pilihan jawaban">
                        <button class="btn btn-remove btn-sm" type="button" data-remove-option aria-label="Hapus pilihan ini"><i class="bi bi-x-lg"></i></button>
                    </div>
                <?php endforeach ?>
            </div>
            <button class="btn btn-quiet btn-sm" type="button" id="addOption" data-max="<?= MAX_OPTIONS ?>"><i class="bi bi-plus-lg"></i> Tambah pilihan</button>
        </fieldset>

        <fieldset data-part="true_false">
            <p class="soft">Pernyataan di atas itu benar atau salah?</p>
            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="true_false" id="tf_true" value="true"<?= $trueIsRight ? ' checked' : '' ?>><label class="form-check-label" for="tf_true">Benar</label></div>
            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="true_false" id="tf_false" value="false"<?= $falseIsRight ? ' checked' : '' ?>><label class="form-check-label" for="tf_false">Salah</label></div>
        </fieldset>

        <fieldset data-part="text">
            <label class="form-label" for="accepted_answers">Jawaban yang diterima</label>
            <textarea class="form-control" id="accepted_answers" name="accepted_answers" rows="4" maxlength="3000"><?= e($accepted) ?></textarea>
            <div class="form-text">Satu jawaban per baris, misalnya "Bulan" lalu "Rembulan". Huruf besar, spasi berlebih, dan tanda baca di ujung tidak dihitung salah. Baris pertama tampil sebagai kunci.</div>
        </fieldset>
    </section>

    <section class="panel">
        <h2>Waktu, poin, dan pembahasan</h2>
        <div class="row g-3 mb-3">
            <div class="col-sm-6"><label class="form-label" for="duration_seconds">Durasi menjawab</label><div class="input-group"><input class="form-control" type="number" id="duration_seconds" name="duration_seconds" min="5" max="300" value="<?= (int) $question['duration_seconds'] ?>" required><span class="input-group-text">detik</span></div></div>
            <div class="col-sm-6"><label class="form-label" for="points">Poin jawaban benar</label><div class="input-group"><input class="form-control" type="number" id="points" name="points" min="1" max="10000" value="<?= (int) $question['points'] ?>" required><span class="input-group-text">poin</span></div></div>
        </div>
        <label class="form-label" for="explanation">Pembahasan</label>
        <textarea class="form-control" id="explanation" name="explanation" rows="2" maxlength="2000"><?= e($question['explanation']) ?></textarea>
        <div class="form-text">Tampil setelah soal ditutup. Boleh dikosongkan.</div>
    </section>

    <div class="d-flex flex-wrap gap-2 align-items-center">
        <button class="btn btn-primary btn-lg">Simpan soal</button>
        <?php if (!$questionId): ?>
            <div class="form-check ms-2"><input class="form-check-input" type="checkbox" id="after" name="after" value="another"<?= isset($_GET['type']) || isset($_POST['after']) ? ' checked' : '' ?>><label class="form-check-label" for="after">Lanjut tambah soal berikutnya</label></div>
        <?php endif ?>
    </div>
</form>
<?php require __DIR__ . '/../includes/footer.php';
