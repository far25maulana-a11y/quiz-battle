<?php
/** Pendaftaran akun guru dari halaman awal. Cara kerjanya diatur REGISTRATION_MODE di config/app.php. */
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';

if (current_user() !== null) {
    redirect('admin/dashboard.php');
}
if (REGISTRATION_MODE === 'tutup') {
    redirect('admin/login.php');
}

$error = null;
$name = '';
$username = '';
if (is_post()) {
    $name = input_text($_POST, 'name', 100);
    $username = input_text($_POST, 'username', 50);
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    try {
        require_csrf();
        if (register_teacher($name, $username, $password)) {
            attempt_login($username, $password);
            flash('success', "Akun Anda sudah jadi. Selamat datang, {$name}!");
            redirect('admin/dashboard.php');
        }
        flash('success', 'Akun Anda sudah terdaftar. Tunggu admin mengaktifkannya, lalu login di sini.');
        redirect('admin/login.php');
    } catch (UserError $e) {
        http_response_code($e->httpStatus);
        $error = $e->getMessage();
    }
}

$pageTitle = 'Daftar akun guru';
$styles = ['css/login.css'];
$scripts = ['js/login.js', 'js/password.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="login login-register" id="login">
    <canvas class="login-scene" id="loginScene" aria-hidden="true"></canvas>
    <div class="login-stage">
        <a class="login-logo" href="<?= e(url()) ?>"><img src="<?= e(asset('img/logo-furqquiz.webp')) ?>" width="760" height="529" alt="<?= e(APP_NAME) ?>"></a>
    </div>
    <main class="login-panel">
        <h1>Daftar akun guru</h1>
        <?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="name">Nama lengkap</label>
                <input class="form-control form-control-lg" id="name" name="name" value="<?= e($name) ?>" maxlength="100" autocomplete="name" required<?= $error === null ? ' autofocus' : '' ?>>
            </div>
            <div class="mb-3">
                <label class="form-label" for="username">Username</label>
                <input class="form-control form-control-lg" id="username" name="username" value="<?= e($username) ?>" minlength="3" maxlength="50" pattern="[A-Za-z0-9._]{3,50}" title="3 sampai 50 karakter: huruf, angka, titik, atau garis bawah" autocomplete="username" autocapitalize="none" required>
                <div class="form-text">Huruf, angka, titik, atau garis bawah, tanpa spasi.</div>
            </div>
            <div class="mb-4">
                <label class="form-label" for="password">Password</label>
                <div class="password-field">
                    <input class="form-control form-control-lg" id="password" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                    <button class="password-eye" type="button" data-reveal="password" aria-label="Tampilkan password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                </div>
                <div class="form-text">Minimal 8 karakter.</div>
            </div>
            <button class="btn btn-go w-100">Daftar akun</button>
        </form>
        <div class="login-links">
            <p>Sudah punya akun? <a href="<?= e(url('admin/login.php')) ?>">Login akun</a></p>
            <p><a href="<?= e(url()) ?>">Saya siswa, mau ikut bermain</a></p>
        </div>
    </main>
</div>
<canvas class="login-light" id="loginLight" aria-hidden="true"></canvas>
<?php require __DIR__ . '/../includes/footer.php';
