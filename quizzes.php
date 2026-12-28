<?php
/** Daftar kuis: cari, mainkan, edit, duplikasi, hapus. */
declare(strict_types=1);

require __DIR__ . '/../includes/quiz.php';

$user = require_login();
$userId = (int) $user['id'];

if (is_post()) {
    require_csrf();
    $quiz = find_own_quiz(input_id($_POST, 'id'), $userId);
    switch ($_POST['action'] ?? '') {
        case 'play':
            try {
                redirect('admin/game.php', ['id' => create_game_session($quiz, $userId)]);
            } catch (UserError $e) {
                flash('error', $e->getMessage());
                redirect('admin/questions.php', ['quiz_id' => $quiz['id']]);
            }
        case 'duplicate':
            duplicate_quiz($quiz, $userId);
            log_activity('duplikasi_kuis', $quiz['title'], $userId);
            flash('success', 'Kuis diduplikasi. Salinannya ada di urutan teratas.');
            break;
        case 'delete':
            delete_quiz($quiz);
            log_activity('hapus_kuis', $quiz['title'], $userId);
            flash('success', 'Kuis "' . $quiz['title'] . '" dihapus. Riwayat permainannya tetap tersimpan.');
            break;
    }
    redirect('admin/quizzes.php');
}

$search = input_text($_GET, 'q', 100);
$sql = 'SELECT z.*, (SELECT COUNT(*) FROM questions q WHERE q.quiz_id = z.id) AS question_count,
               (SELECT COUNT(*) FROM game_sessions s WHERE s.quiz_id = z.id AND s.status = \'finished\') AS play_count
        FROM quizzes z WHERE z.user_id = ?';
$params = [$userId];
if ($search !== '') {
    $sql .= ' AND (z.title LIKE ? OR z.subject LIKE ? OR z.class_level LIKE ?)';
    $like = '%' . addcslashes($search, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
$stmt = db()->prepare($sql . ' ORDER BY z.created_at DESC, z.id DESC');
$stmt->execute($params);
$quizzes = $stmt->fetchAll();

$pageTitle = 'Kuis';
$layout = 'admin';
$activeMenu = 'quizzes';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <h1>Kuis</h1>
    <a class="btn btn-primary" href="<?= e(url('admin/quiz-form.php')) ?>"><i class="bi bi-plus-lg"></i> Buat kuis</a>
</div>
<form class="mb-4" role="search">
    <div class="input-group" style="max-width: 460px">
        <input class="form-control" type="search" name="q" value="<?= e($search) ?>" placeholder="Cari judul, mata pelajaran, atau kelas" aria-label="Cari kuis">
        <button class="btn btn-quiet">Cari</button>
    </div>
</form>

<?php if (!$quizzes): ?>
    <div class="panel empty">
        <i class="bi bi-collection-play" aria-hidden="true"></i>
        <p class="mt-2"><?= $search !== '' ? 'Tidak ada kuis yang cocok dengan "' . e($search) . '".' : 'Belum ada kuis. Buat yang pertama, lalu tambahkan soalnya.' ?></p>
        <a class="btn btn-primary" href="<?= e(url($search !== '' ? 'admin/quizzes.php' : 'admin/quiz-form.php')) ?>"><?= $search !== '' ? 'Tampilkan semua kuis' : 'Buat kuis' ?></a>
    </div>
<?php endif ?>

<div class="quiz-list">
<?php foreach ($quizzes as $quiz): ?>
    <article class="quiz-card">
        <?php if ($quiz['cover_image']): ?>
            <img class="cover" src="<?= e(image_url($quiz['cover_image'])) ?>" alt="">
        <?php else: ?>
            <div class="cover"></div>
        <?php endif ?>
        <div class="body">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <h2 class="wrap-any"><?= e($quiz['title']) ?></h2>
                <div class="dropdown">
                    <button class="btn btn-quiet btn-sm" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu lain untuk <?= e($quiz['title']) ?>"><i class="bi bi-three-dots"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="<?= e(url('admin/quiz-form.php', ['id' => $quiz['id']])) ?>"><i class="bi bi-sliders me-2"></i>Ubah pengaturan</a></li>
                        <li><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $quiz['id'] ?>"><input type="hidden" name="action" value="duplicate"><button class="dropdown-item"><i class="bi bi-copy me-2"></i>Duplikasi</button></form></li>
                        <li><form method="post" data-confirm="Hapus kuis ini?" data-confirm-text="Kuis &quot;<?= e($quiz['title']) ?>&quot; dan semua soalnya akan hilang. Riwayat permainan tetap ada." data-confirm-yes="Hapus kuis"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $quiz['id'] ?>"><input type="hidden" name="action" value="delete"><button class="dropdown-item text-danger-emphasis"><i class="bi bi-trash me-2"></i>Hapus</button></form></li>
                    </ul>
                </div>
            </div>
            <div class="soft wrap-any"><?= e(implode(', ', array_filter([$quiz['subject'], $quiz['class_level']]))) ?></div>
            <div class="d-flex flex-wrap gap-2">
                <span class="tag"><?= (int) $quiz['question_count'] ?> soal</span>
                <span class="tag">dimainkan <?= (int) $quiz['play_count'] ?> kali</span>
            </div>
            <div class="actions">
                <form method="post" class="flex-fill">
                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $quiz['id'] ?>"><input type="hidden" name="action" value="play">
                    <button class="btn btn-primary w-100"<?= $quiz['question_count'] ? '' : ' disabled' ?>><i class="bi bi-play-fill"></i> Mainkan</button>
                </form>
                <a class="btn btn-quiet flex-fill" href="<?= e(url('admin/questions.php', ['quiz_id' => $quiz['id']])) ?>">Kelola soal</a>
            </div>
        </div>
    </article>
<?php endforeach ?>
</div>
<?php require __DIR__ . '/../includes/footer.php';
