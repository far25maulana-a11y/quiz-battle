<?php
/** Halaman masuk siswa: kode permainan dan nama. */
declare(strict_types=1);

require_once __DIR__ . '/../includes/student.php';

$code = is_string($_GET['kode'] ?? null) && preg_match('/^\d{6}$/', $_GET['kode']) ? $_GET['kode'] : '';
$ongoing = null;
$participant = current_participant();
if ($participant !== null && $participant['status'] === 'active') {
    $session = settle_session((int) $participant['session_id']);
    if (in_array($session['status'], ['waiting', 'question', 'reveal'], true) && ($code === '' || $code === $session['code'])) {
        $ongoing = $session;
        $avatar = avatar_of(session_avatars((int) $session['id']), (int) $participant['id']);
    }
}

$info = match ($_GET['info'] ?? '') {
    'keluar' => 'Guru mengeluarkanmu dari permainan itu.',
    'batal'  => 'Guru membatalkan permainan itu. Tunggu kode yang baru.',
    default  => null,
};

$pageTitle = 'Ikut bermain';
$layout = 'plain';
$styles = ['css/avatar.css'];
$scripts = ['js/avatar-picker.js', 'js/join.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="split-page">
    <main class="entry">
        <span class="brand brand-full"><img src="<?= e(asset('img/logo-furqquiz.webp')) ?>" width="760" height="529" alt="<?= e(APP_NAME) ?>"></span>
        <?php if ($info !== null): ?><div class="alert alert-info" role="status"><?= e($info) ?></div><?php endif ?>
        <?php if ($ongoing): ?>
            <div class="alert alert-info">Kamu masih terdaftar sebagai <strong><?= e($participant['name']) ?></strong> di "<?= e($ongoing['quiz_title']) ?>".
                <a class="btn btn-primary w-100 mt-3" href="<?= e(url($ongoing['status'] === 'waiting' ? 'student/lobby.php' : 'student/play.php')) ?>">Lanjutkan bermain</a>
            </div>
        <?php endif ?>
        <form id="joinForm" novalidate>
            <div class="mb-3">
                <label class="form-label" for="code">Kode permainan</label>
                <input class="form-control code-input" id="code" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" value="<?= e($code) ?>" placeholder="000000" autocomplete="off" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="name">Nama kamu</label>
                <input class="form-control form-control-lg" id="name" name="name" maxlength="30" autocomplete="nickname" required>
            </div>
            <?php require __DIR__ . '/../includes/avatar-picker.php' ?>
            <div class="alert alert-danger" id="joinError" role="alert" hidden></div>
            <button class="btn btn-go w-100" id="joinButton">Ikut bermain</button>
        </form>
        <div class="entry-teacher">
            <p>Untuk guru</p>
            <div class="entry-teacher-buttons">
                <a class="btn btn-primary" href="<?= e(url('admin/login.php')) ?>"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Login akun</a>
                <?php if (REGISTRATION_MODE !== 'tutup'): ?><a class="btn btn-quiet" href="<?= e(url('admin/register.php')) ?>"><i class="bi bi-person-plus" aria-hidden="true"></i> Daftar akun</a><?php endif ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../includes/footer.php';
