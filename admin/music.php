<?php
/** Pengaturan musik: unggah lagu dan pilih musik untuk tiap tahap permainan. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/music.php';

$user = require_login();
$userId = (int) $user['id'];
$error = null;

if (is_post()) {
    try {
        require_csrf();
        switch ($_POST['action'] ?? '') {
            case 'upload':
                $id = store_uploaded_music($_FILES['music'] ?? null, input_text($_POST, 'title', 120), $userId);
                $phases = array_intersect(array_keys(MUSIC_PHASES), (array) ($_POST['phases'] ?? []));
                foreach ($phases as $phase) {
                    save_music_choice($userId, $phase, 'track:' . $id);
                }
                $title = find_own_track($id, $userId)['title'];
                log_activity('unggah_musik', $title, $userId);
                flash('success', "Musik \"{$title}\" ditambahkan" . ($phases ? ' dan langsung dipakai di permainan.' : '.'));
                redirect('admin/music.php');

            case 'choose':
                foreach (array_keys(MUSIC_PHASES) as $phase) {
                    save_music_choice($userId, $phase, input_text($_POST, 'choice_' . $phase, 60));
                }
                flash('success', 'Pilihan musik disimpan. Muat ulang layar permainan yang sedang terbuka.');
                redirect('admin/music.php');

            case 'delete':
                delete_music_track(input_id($_POST, 'id'), $userId);
                flash('success', 'Musik dihapus. Tahap yang memakainya kembali ke musik bawaan.');
                redirect('admin/music.php');
        }
    } catch (UserError $e) {
        $error = $e->errorCode === 'too_large'
            ? 'File musik terlalu besar. Ukuran maksimal ' . intdiv(music_max_bytes(), 1048576) . ' MB.'
            : $e->getMessage();
    }
}

$tracks = music_tracks_of($userId);
$choices = music_choices_of($userId);
$maxBytes = music_max_bytes();

$pageTitle = 'Musik';
$layout = 'admin';
$activeMenu = 'music';
$scripts = ['js/music-page.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Musik</h1></div>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<p class="soft">Musik berbunyi dari komputer guru dan berulang otomatis sampai tahapnya berganti. HP siswa tidak ikut berbunyi.</p>
<div class="row g-4 mb-4">
    <div class="col-xl-6">
        <form class="panel h-100" method="post" enctype="multipart/form-data">
            <h2>Tambah musik</h2>
            <?= csrf_field() ?><input type="hidden" name="action" value="upload">
            <div class="mb-3">
                <label class="form-label" for="musicFile">File musik</label>
                <input class="form-control" type="file" id="musicFile" name="music" accept=".mp3,.ogg,.wav,.m4a,audio/*" data-max="<?= $maxBytes ?>" required>
                <div class="form-text">MP3, OGG, WAV, atau M4A, maksimal <?= intdiv($maxBytes, 1048576) ?> MB. Pakai lagu yang boleh Anda putar di kelas.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="musicTitle">Judul</label>
                <input class="form-control" id="musicTitle" name="title" maxlength="120" placeholder="Kosongkan untuk memakai nama file">
            </div>
            <fieldset class="mb-3">
                <legend class="form-label fs-6">Langsung putar di tahap</legend>
                <?php foreach (MUSIC_PHASES as $phase => $label): ?>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="use_<?= $phase ?>" name="phases[]" value="<?= $phase ?>" checked><label class="form-check-label" for="use_<?= $phase ?>"><?= e($label) ?></label></div>
                <?php endforeach ?>
            </fieldset>
            <button class="btn btn-primary">Tambah musik</button>
        </form>
    </div>
    <div class="col-xl-6">
        <form class="panel h-100" method="post">
            <h2>Musik tiap tahap</h2>
            <?= csrf_field() ?><input type="hidden" name="action" value="choose">
            <?php foreach (MUSIC_PHASES as $phase => $label): ?>
                <div class="mb-3">
                    <label class="form-label" for="choice_<?= $phase ?>"><?= e($label) ?></label>
                    <select class="form-select" id="choice_<?= $phase ?>" name="choice_<?= $phase ?>">
                        <option value="off"<?= $choices[$phase] === 'off' ? ' selected' : '' ?>>Tanpa musik</option>
                        <optgroup label="Musik bawaan">
                            <?php foreach (MUSIC_BUILTINS as $key => $title): ?><option value="builtin:<?= $key ?>"<?= $choices[$phase] === "builtin:{$key}" ? ' selected' : '' ?>><?= e($title) ?></option><?php endforeach ?>
                        </optgroup>
                        <?php if ($tracks): ?>
                            <optgroup label="Musik Anda">
                                <?php foreach ($tracks as $track): ?><option value="track:<?= (int) $track['id'] ?>"<?= $choices[$phase] === "track:{$track['id']}" ? ' selected' : '' ?>><?= e($track['title']) ?></option><?php endforeach ?>
                            </optgroup>
                        <?php endif ?>
                    </select>
                </div>
            <?php endforeach ?>
            <p class="form-text">Saat jawaban dibahas, musik soal tetap berputar dengan volume lebih kecil.</p>
            <button class="btn btn-primary">Simpan pilihan</button>
        </form>
    </div>
</div>
<section class="panel">
    <h2>Daftar musik</h2>
    <ul class="music-list">
        <?php foreach ($tracks as $track): ?>
            <li>
                <div class="wrap-any"><strong><?= e($track['title']) ?></strong><div class="soft small"><?= e(number_format(max(0.1, $track['size_bytes'] / 1048576), 1, ',', '.')) ?> MB, ditambahkan <?= e(format_datetime($track['created_at'])) ?></div></div>
                <audio controls loop preload="none" src="<?= e(url($track['file_path'])) ?>"></audio>
                <form method="post" data-confirm="Hapus musik ini?" data-confirm-text="Tahap yang memakainya kembali ke musik bawaan." data-confirm-yes="Hapus"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $track['id'] ?>"><button class="btn btn-remove btn-sm">Hapus</button></form>
            </li>
        <?php endforeach ?>
        <?php foreach (MUSIC_BUILTINS as $key => $title): ?>
            <li>
                <div><strong><?= e($title) ?></strong><div class="soft small">Musik bawaan</div></div>
                <audio controls loop preload="none" src="<?= e(asset("audio/{$key}.mp3")) ?>"></audio>
            </li>
        <?php endforeach ?>
    </ul>
</section>
<?php require __DIR__ . '/../includes/footer.php';
