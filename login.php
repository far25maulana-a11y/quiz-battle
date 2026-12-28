<?php
/** Halaman login guru dan admin. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';

if (current_user() !== null) {
    redirect('admin/dashboard.php');
}

$error = null;
$username = '';
if (is_post()) {
    $username = input_text($_POST, 'username', 50);
    try {
        require_csrf();
        attempt_login($username, is_string($_POST['password'] ?? null) ? $_POST['password'] : '');
        redirect('admin/dashboard.php');
    } catch (UserError $e) {
        http_response_code($e->httpStatus);
        $error = $e->getMessage();
    }
}

$pageTitle = 'Login guru';
$styles = ['css/login.css'];
$scripts = ['js/login.js', 'js/password.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="login" id="login">
    <canvas class="login-scene" id="loginScene" aria-hidden="true"></canvas>
    <div class="login-stage">
        <a class="login-logo" href="<?= e(url()) ?>"><img src="<?= e(asset('img/logo-furqquiz.webp')) ?>" width="760" height="529" alt="<?= e(APP_NAME) ?>"></a>
    </div>
    <main class="login-panel">
        <h1>Login guru</h1>
        <?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
        <?php foreach (take_flashes() as $flash): ?><div class="alert alert-success" role="status"><?= e($flash['message']) ?></div><?php endforeach ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="username">Username</label>
                <input class="form-control form-control-lg" id="username" name="username" value="<?= e($username) ?>" maxlength="50" autocomplete="username" autocapitalize="none" required<?= $username === '' ? ' autofocus' : '' ?>>
            </div>
            <div class="mb-4">
                <label class="form-label" for="password">Password</label>
                <div class="password-field">
                    <input class="form-control form-control-lg" id="password" name="password" type="password" autocomplete="current-password" required<?= $username !== '' ? ' autofocus' : '' ?>>
                    <button class="password-eye" type="button" data-reveal="password" aria-label="Tampilkan password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                </div>
            </div>
            <button class="btn btn-go w-100">Masuk</button>
        </form>
        <div class="login-links">
            <?php if (REGISTRATION_MODE !== 'tutup'): ?><p>Belum punya akun? <a href="<?= e(url('admin/register.php')) ?>">Daftar akun</a></p><?php endif ?>
            <p><a href="<?= e(url()) ?>">Saya siswa, mau ikut bermain</a></p>
        </div>
    </main>
</div>
<canvas class="login-light" id="loginLight" aria-hidden="true"></canvas>
<?php require __DIR__ . '/../includes/footer.php';
