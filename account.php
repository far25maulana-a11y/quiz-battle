<?php
/** Ganti password. Khusus admin: menambah dan menonaktifkan akun guru. */
declare(strict_types=1);

const ALLOW_PASSWORD_CHANGE = true;

require __DIR__ . '/../includes/auth.php';

$user = require_login();
$isAdmin = $user['role'] === 'admin' && !$user['must_change_password'];

$error = null;
if (is_post()) {
    require_csrf();
    try {
        $password = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        switch ($_POST['action'] ?? '') {
            case 'password':
                $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
                $stmt->execute([$user['id']]);
                $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
                if (!password_verify($current, (string) $stmt->fetchColumn())) {
                    throw new UserError('Password saat ini salah.');
                }
                validate_new_password($password);
                if ($password === $current) {
                    throw new UserError('Password baru harus berbeda dari yang lama.');
                }
                if ($password !== ($_POST['repeat_password'] ?? '')) {
                    throw new UserError('Kedua password baru tidak sama.');
                }
                db()->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                session_regenerate_id(true);
                log_activity('ganti_password', '', (int) $user['id']);
                flash('success', 'Password sudah diganti.');
                redirect($user['must_change_password'] ? 'admin/dashboard.php' : 'admin/account.php');

            case 'add_teacher':
                $isAdmin || throw new UserError('Hanya admin yang boleh menambah akun.', 'forbidden', 403);
                $username = create_teacher(input_text($_POST, 'name', 100), input_text($_POST, 'username', 50), $password, true, true);
                log_activity('tambah_guru', $username, (int) $user['id']);
                flash('success', "Akun {$username} dibuat. Guru akan diminta mengganti password saat login pertama.");
                redirect('admin/account.php');

            case 'toggle_teacher':
                $isAdmin || throw new UserError('Hanya admin yang boleh mengubah akun.', 'forbidden', 403);
                db()->prepare("UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role = 'guru'")->execute([input_id($_POST, 'id')]);
                flash('success', 'Status akun diperbarui.');
                redirect('admin/account.php');
        }
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}

$teachers = $isAdmin ? db()->query("SELECT id, name, username, is_active, last_login_at FROM users WHERE role = 'guru' ORDER BY name")->fetchAll() : [];

$pageTitle = 'Akun';
$layout = 'admin';
$activeMenu = 'account';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Akun</h1></div>
<?php if ($user['must_change_password']): ?>
    <div class="alert alert-info">Anda masih memakai password bawaan. Buat password baru dulu, lalu menu lain terbuka.</div>
<?php endif ?>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>

<div class="row g-4">
    <div class="col-lg-5">
        <form class="panel" method="post">
            <h2>Ganti password</h2>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <input type="hidden" name="username" value="<?= e($user['username']) ?>" autocomplete="username">
            <div class="mb-3">
                <label class="form-label" for="current_password">Password saat ini</label>
                <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="new_password">Password baru</label>
                <input class="form-control" type="password" id="new_password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required>
                <div class="form-text">Minimal 8 karakter.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="repeat_password">Ulangi password baru</label>
                <input class="form-control" type="password" id="repeat_password" name="repeat_password" minlength="8" maxlength="72" autocomplete="new-password" required>
            </div>
            <button class="btn btn-primary">Simpan password</button>
        </form>
    </div>
    <?php if ($isAdmin): ?>
    <div class="col-lg-7">
        <div class="panel">
            <h2>Akun guru</h2>
            <?php if ($teachers): ?>
                <div class="table-responsive mb-4">
                    <table class="table">
                        <thead><tr><th>Nama</th><th>Username</th><th>Login terakhir</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($teachers as $teacher): ?>
                            <tr>
                                <td class="wrap-any"><?= e($teacher['name']) ?></td>
                                <td><?= e($teacher['username']) ?></td>
                                <td><?= e(format_datetime($teacher['last_login_at'])) ?></td>
                                <td class="text-end">
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_teacher">
                                        <input type="hidden" name="id" value="<?= (int) $teacher['id'] ?>">
                                        <button class="btn btn-quiet btn-sm"><?= $teacher['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="soft">Belum ada akun guru lain. Setiap guru hanya melihat kuis dan permainannya sendiri.</p>
            <?php endif ?>
            <form method="post" class="row g-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_teacher">
                <div class="col-sm-6"><label class="form-label" for="t_name">Nama guru</label><input class="form-control" id="t_name" name="name" maxlength="100" required></div>
                <div class="col-sm-6"><label class="form-label" for="t_username">Username</label><input class="form-control" id="t_username" name="username" maxlength="50" pattern="[A-Za-z0-9._]{3,50}" autocomplete="off" required></div>
                <div class="col-sm-6"><label class="form-label" for="t_password">Password sementara</label><input class="form-control" type="password" id="t_password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
                <div class="col-sm-6 d-flex align-items-end"><button class="btn btn-primary">Tambah guru</button></div>
            </form>
        </div>
    </div>
    <?php endif ?>
</div>
<?php require __DIR__ . '/../includes/footer.php';
