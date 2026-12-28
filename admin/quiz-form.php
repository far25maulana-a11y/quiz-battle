<?php
/** Membuat kuis baru atau mengubah pengaturannya. */
declare(strict_types=1);

require __DIR__ . '/../includes/quiz.php';
require __DIR__ . '/../includes/instagram.php';

$user = require_login();
$userId = (int) $user['id'];
$quizId = input_id($_GET, 'id');
$quiz = $quizId ? find_own_quiz($quizId, $userId) : default_quiz();

$error = null;
if (is_post()) {
    require_csrf();
    $oldCover = $quiz['cover_image'];
    try {
        $quiz = quiz_from_input($_POST, $quiz, $userId);
        if ($quiz['title'] === '') {
            throw new UserError('Judul permainan wajib diisi.');
        }
        $newCover = store_uploaded_image($_FILES['cover'] ?? null, 'covers');
        if ($newCover !== null) {
            $quiz['cover_image'] = $newCover;
        } elseif (!empty($_POST['remove_cover'])) {
            $quiz['cover_image'] = null;
        }
        $savedId = save_quiz($quiz, $userId);
        if ($oldCover !== $quiz['cover_image']) {
            delete_image_if_unused($oldCover);
        }
        log_activity($quizId ? 'ubah_kuis' : 'buat_kuis', $quiz['title'], $userId);
        flash('success', $quizId ? 'Pengaturan kuis disimpan.' : 'Kuis dibuat. Sekarang tambahkan soalnya.');
        redirect('admin/questions.php', ['quiz_id' => $savedId]);
    } catch (UserError $e) {
        $error = $e->getMessage();
        $quiz['cover_image'] = $oldCover;
    }
}

$pageTitle = $quizId ? 'Ubah kuis' : 'Buat kuis';
$layout = 'admin';
$activeMenu = 'quizzes';
$scripts = ['js/forms.js'];
require __DIR__ . '/../includes/header.php';
?>
<a class="back-link" href="<?= e($quizId ? url('admin/questions.php', ['quiz_id' => $quizId]) : url('admin/quizzes.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali</a>
<div class="page-head"><h1><?= e($pageTitle) ?></h1></div>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>

<form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="row g-4">
        <div class="col-xl-7 d-grid gap-4 align-content-start">
            <section class="panel">
                <h2>Identitas permainan</h2>
                <div class="mb-3"><label class="form-label" for="title">Judul permainan</label><input class="form-control" id="title" name="title" maxlength="150" value="<?= e($quiz['title']) ?>" required></div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-6"><label class="form-label" for="subject">Mata pelajaran</label><input class="form-control" id="subject" name="subject" maxlength="80" value="<?= e($quiz['subject']) ?>"></div>
                    <div class="col-sm-6"><label class="form-label" for="class_level">Kelas</label><input class="form-control" id="class_level" name="class_level" maxlength="50" value="<?= e($quiz['class_level']) ?>"></div>
                </div>
                <div class="mb-3"><label class="form-label" for="description">Deskripsi</label><textarea class="form-control" id="description" name="description" rows="3" maxlength="1000"><?= e($quiz['description']) ?></textarea></div>
                <label class="form-label" for="cover">Cover permainan</label>
                <img class="cover cover-preview mb-2" id="coverPreview" src="<?= e(image_url($quiz['cover_image']) ?? '') ?>" alt="Pratinjau cover"<?= $quiz['cover_image'] ? '' : ' hidden' ?>>
                <input class="form-control" type="file" id="cover" name="cover" accept="image/jpeg,image/png,image/webp,image/gif" data-preview="coverPreview">
                <div class="form-text">JPG, PNG, WebP, atau GIF. Maksimal <?= (int) (UPLOAD_MAX_BYTES / 1048576) ?> MB. Boleh dikosongkan.</div>
                <?php if ($quiz['cover_image']): ?>
                    <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="remove_cover" name="remove_cover" value="1"><label class="form-check-label" for="remove_cover">Hapus cover ini</label></div>
                <?php endif ?>
            </section>
            <section class="panel">
                <h2>Teks kemenangan</h2>
                <div class="mb-3"><label class="form-label" for="win_title">Judul</label><input class="form-control" id="win_title" name="win_title" maxlength="100" value="<?= e($quiz['win_title']) ?>"></div>
                <div class="mb-3"><label class="form-label" for="win_message">Ucapan</label><textarea class="form-control" id="win_message" name="win_message" rows="2" maxlength="500"><?= e($quiz['win_message']) ?></textarea></div>
                <label class="form-label" for="win_champion_text">Pengumuman juara pertama</label>
                <input class="form-control" id="win_champion_text" name="win_champion_text" maxlength="300" value="<?= e($quiz['win_champion_text']) ?>">
                <div class="form-text">[NAMA] dan [SKOR] diganti otomatis dengan nama dan poin juara.</div>
            </section>
        </div>
        <div class="col-xl-5 d-grid gap-4 align-content-start">
            <section class="panel">
                <h2>Aturan main</h2>
                <div class="mb-3">
                    <label class="form-label" for="question_limit">Jumlah soal yang dimainkan</label>
                    <input class="form-control" type="number" id="question_limit" name="question_limit" min="0" max="<?= MAX_QUESTIONS_PER_QUIZ ?>" value="<?= (int) $quiz['question_limit'] ?>">
                    <div class="form-text">0 berarti semua soal. Kalau soalnya diacak, sebagian soal dipilih acak tiap permainan.</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6"><label class="form-label" for="default_duration">Durasi bawaan</label><div class="input-group"><input class="form-control" type="number" id="default_duration" name="default_duration" min="5" max="300" value="<?= (int) $quiz['default_duration'] ?>"><span class="input-group-text">detik</span></div></div>
                    <div class="col-6"><label class="form-label" for="default_points">Poin bawaan</label><div class="input-group"><input class="form-control" type="number" id="default_points" name="default_points" min="1" max="10000" value="<?= (int) $quiz['default_points'] ?>"><span class="input-group-text">poin</span></div></div>
                    <div class="col-12 form-text mt-1">Dipakai sebagai isian awal soal baru. Tiap soal tetap bisa diatur sendiri.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="wrong_penalty">Pengurangan saat salah</label>
                    <div class="input-group"><input class="form-control" type="number" id="wrong_penalty" name="wrong_penalty" min="0" max="10000" value="<?= (int) $quiz['wrong_penalty'] ?>"><span class="input-group-text">poin</span></div>
                    <div class="form-text">0 berarti jawaban salah bernilai nol.</div>
                </div>
                <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="speed_bonus_enabled" name="speed_bonus_enabled" value="1"<?= $quiz['speed_bonus_enabled'] ? ' checked' : '' ?>><label class="form-check-label" for="speed_bonus_enabled">Beri bonus kecepatan</label></div>
                <div class="mb-3">
                    <label class="form-label" for="speed_bonus_max">Bonus paling besar</label>
                    <div class="input-group"><input class="form-control" type="number" id="speed_bonus_max" name="speed_bonus_max" min="0" max="10000" value="<?= (int) $quiz['speed_bonus_max'] ?>"><span class="input-group-text">poin</span></div>
                    <div class="form-text">Makin cepat menjawab benar, makin besar bonusnya.</div>
                </div>
                <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="shuffle_questions" name="shuffle_questions" value="1"<?= $quiz['shuffle_questions'] ? ' checked' : '' ?>><label class="form-check-label" for="shuffle_questions">Acak urutan soal</label></div>
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="shuffle_options" name="shuffle_options" value="1"<?= $quiz['shuffle_options'] ? ' checked' : '' ?>><label class="form-check-label" for="shuffle_options">Acak posisi pilihan jawaban tiap siswa</label></div>
            </section>
            <section class="panel">
                <h2>Postingan Instagram</h2>
                <label class="form-label" for="instagram_target_id">Tampilkan setelah permainan</label>
                <select class="form-select" id="instagram_target_id" name="instagram_target_id"><?= instagram_target_options($userId, $quiz['instagram_target_id'] === null ? null : (int) $quiz['instagram_target_id'], 'Ikuti target utama') ?></select>
                <div class="form-text">Tambah atau ubah postingan di menu <a href="<?= e(url('admin/instagram.php')) ?>">Instagram</a>.</div>
            </section>
        </div>
    </div>
    <div class="mt-4"><button class="btn btn-primary btn-lg"><?= $quizId ? 'Simpan perubahan' : 'Buat kuis' ?></button></div>
</form>
<?php require __DIR__ . '/../includes/footer.php';
