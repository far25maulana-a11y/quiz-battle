<?php
/** Pengaturan postingan Instagram target. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/instagram.php';

$user = require_login();
$userId = (int) $user['id'];

function find_own_target(int $id, int $userId): array
{
    $target = find_instagram_target($id);
    if ($target === null || (int) $target['user_id'] !== $userId) {
        throw new UserError('Postingan tidak ditemukan.', 'not_found', 404);
    }

    return $target;
}

function make_default_target(int $id, int $userId): void
{
    db()->prepare('UPDATE instagram_targets SET is_default = (id = ?) WHERE user_id = ?')->execute([$id, $userId]);
}

$form = ['id' => 0, 'username' => '', 'post_url' => '', 'description' => ''];
if (isset($_GET['edit'])) {
    $form = find_own_target(input_id($_GET, 'edit'), $userId);
}

$error = null;
if (is_post()) {
    require_csrf();
    $id = input_id($_POST, 'id');
    try {
        switch ($_POST['action'] ?? '') {
            case 'save':
                $existing = $id ? find_own_target($id, $userId) : null;
                $form = ['id' => $id, 'username' => input_text($_POST, 'username', 60), 'post_url' => input_text($_POST, 'post_url', 500), 'description' => input_text($_POST, 'description', 500, true)];
                $username = normalize_instagram_username($form['username']);
                $postUrl = normalize_instagram_url($form['post_url']);
                if ($existing) {
                    db()->prepare('UPDATE instagram_targets SET username = ?, post_url = ?, description = ? WHERE id = ?')
                        ->execute([$username, $postUrl, $form['description'], $id]);
                } else {
                    db()->prepare('INSERT INTO instagram_targets (user_id, username, post_url, description) VALUES (?, ?, ?, ?)')
                        ->execute([$userId, $username, $postUrl, $form['description']]);
                    $id = (int) db()->lastInsertId();
                }
                if (!empty($_POST['is_default']) || count(instagram_targets_of($userId)) === 1) {
                    make_default_target($id, $userId);
                }
                log_activity('simpan_target_instagram', '@' . $username, $userId);
                flash('success', $existing ? 'Postingan target diperbarui. Permainan yang memakainya langsung ikut berubah.' : 'Postingan target ditambahkan.');
                redirect('admin/instagram.php');

            case 'default':
                find_own_target($id, $userId);
                make_default_target($id, $userId);
                flash('success', 'Target utama diganti. Berlaku untuk permainan baru.');
                redirect('admin/instagram.php');

            case 'delete':
                find_own_target($id, $userId);
                db()->prepare('DELETE FROM instagram_targets WHERE id = ?')->execute([$id]);
                flash('success', 'Postingan target dihapus.');
                redirect('admin/instagram.php');

            case 'assign':
                $session = find_own_session(input_id($_POST, 'session_id'), $userId);
                $targetId = input_id($_POST, 'target_id') ?: null;
                if ($targetId !== null) {
                    find_own_target($targetId, $userId);
                }
                db()->prepare('UPDATE game_sessions SET instagram_target_id = ? WHERE id = ?')->execute([$targetId, $session['id']]);
                flash('success', 'Postingan untuk permainan "' . $session['quiz_title'] . '" diganti.');
                redirect('admin/instagram.php');
        }
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}

$targets = instagram_targets_of($userId);
$stmt = db()->prepare(
    "SELECT s.id, s.quiz_title, s.code, s.status, s.created_at, s.instagram_target_id,
            (SELECT COUNT(*) FROM game_participants p WHERE p.session_id = s.id AND p.ig_like_claimed_at IS NOT NULL) AS claims,
            (SELECT COUNT(*) FROM game_participants p WHERE p.session_id = s.id AND p.status = 'active') AS participants
     FROM game_sessions s WHERE s.user_id = ? AND s.status <> 'cancelled' ORDER BY s.id DESC LIMIT 10"
);
$stmt->execute([$userId]);
$sessions = $stmt->fetchAll();

$pageTitle = 'Pengaturan Instagram';
$layout = 'admin';
$activeMenu = 'instagram';
$allowInstagram = true;
$scripts = ['js/instagram.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Pengaturan Instagram</h1></div>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<div class="row g-4">
    <div class="col-xl-5">
        <form class="panel" method="post" action="<?= e(url('admin/instagram.php')) ?>">
            <h2><?= $form['id'] ? 'Ubah postingan target' : 'Tambah postingan target' ?></h2>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
            <div class="mb-3">
                <label class="form-label" for="ig_username">Username Instagram</label>
                <div class="input-group"><span class="input-group-text">@</span><input class="form-control" id="ig_username" name="username" maxlength="31" value="<?= e($form['username']) ?>" autocapitalize="none" autocomplete="off" required></div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="post_url">Link postingan</label>
                <input class="form-control" id="post_url" name="post_url" type="text" inputmode="url" maxlength="500" value="<?= e($form['post_url']) ?>" placeholder="https://www.instagram.com/p/..." required>
                <div class="form-text">Buka postingan di Instagram, tekan Bagikan, lalu Salin link.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="ig_description">Deskripsi postingan</label>
                <textarea class="form-control" id="ig_description" name="description" rows="3" maxlength="500"><?= e($form['description']) ?></textarea>
            </div>
            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="is_default" name="is_default" value="1"<?= !empty($form['is_default']) ? ' checked' : '' ?>><label class="form-check-label" for="is_default">Jadikan target utama</label></div>
            <button class="btn btn-primary"><?= $form['id'] ? 'Simpan perubahan' : 'Tambah postingan' ?></button>
            <?php if ($form['id']): ?><a class="btn btn-quiet" href="<?= e(url('admin/instagram.php')) ?>">Batal</a><?php endif ?>
        </form>
    </div>
    <div class="col-xl-7 d-grid gap-3 align-content-start">
        <?php if (!$targets): ?>
            <div class="panel empty"><i class="bi bi-instagram" aria-hidden="true"></i><p class="mt-2 mb-0">Belum ada postingan target. Setelah ditambahkan, postingan ini tampil kepada siswa di akhir permainan.</p></div>
        <?php endif ?>
        <?php foreach ($targets as $target): $id = (int) $target['id']; ?>
            <section class="panel">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                    <strong class="fs-5 wrap-any"><i class="bi bi-instagram me-1" aria-hidden="true"></i> @<?= e($target['username']) ?></strong>
                    <?php if ($target['is_default']): ?><span class="tag tag-live">Target utama</span><?php endif ?>
                </div>
                <?php if ($target['description'] !== ''): ?><p class="wrap-any mb-2"><?= nl2br(e($target['description'])) ?></p><?php endif ?>
                <a class="wrap-any" href="<?= e($target['post_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($target['post_url']) ?></a>
                <div class="ig-embed mt-3 mb-0" id="preview-<?= $id ?>"></div>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <button class="btn btn-quiet btn-sm" type="button" data-preview-target="<?= $id ?>">Lihat pratinjau</button>
                    <a class="btn btn-quiet btn-sm" href="<?= e(url('admin/instagram.php', ['edit' => $id])) ?>">Ubah</a>
                    <?php if (!$target['is_default']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="default"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-quiet btn-sm">Jadikan utama</button></form><?php endif ?>
                    <form method="post" data-confirm="Hapus postingan target ini?" data-confirm-text="Permainan yang memakainya tidak lagi menampilkan postingan." data-confirm-yes="Hapus"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-remove btn-sm">Hapus</button></form>
                </div>
            </section>
        <?php endforeach ?>
    </div>
</div>

<?php if ($sessions): ?>
<section class="panel mt-4">
    <h2>Postingan per permainan</h2>
    <p class="soft">Boleh diganti kapan saja, termasuk setelah permainan selesai. "Mengaku like" adalah pengakuan siswa, bukan verifikasi dari Instagram.</p>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Permainan</th><th>Status</th><th class="text-end">Mengaku like</th><th style="min-width: 280px">Postingan</th></tr></thead>
            <tbody>
            <?php foreach ($sessions as $session): ?>
                <tr>
                    <td class="wrap-any"><?= e($session['quiz_title']) ?><div class="soft small">Kode <?= e($session['code']) ?>, <?= e(format_datetime($session['created_at'])) ?></div></td>
                    <td><span class="tag <?= $session['status'] === 'finished' ? 'tag-done' : 'tag-live' ?>"><?= e(GAME_STATUS_LABELS[$session['status']]) ?></span></td>
                    <td class="text-end num"><?= (int) $session['claims'] ?> dari <?= (int) $session['participants'] ?></td>
                    <td>
                        <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="session_id" value="<?= (int) $session['id'] ?>">
                            <select class="form-select form-select-sm" name="target_id" aria-label="Postingan untuk permainan <?= e($session['code']) ?>"><?= instagram_target_options($userId, $session['instagram_target_id'] === null ? null : (int) $session['instagram_target_id'], 'Tidak ada') ?></select>
                            <button class="btn btn-quiet btn-sm">Ganti</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif ?>
<?php require __DIR__ . '/../includes/footer.php';
