<?php
/** Autentikasi guru dan admin. */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

const LOGIN_MAX_ATTEMPTS   = 5;
const LOGIN_WINDOW_SECONDS = 300;

const REGISTER_MAX_ACCOUNTS   = 5; // akun baru per perangkat tiap jam
const REGISTER_WINDOW_SECONDS = 3600;

/** Mencoba login. Mengembalikan data user atau melempar UserError. */
function attempt_login(string $username, string $password): array
{
    $bucket = rate_limit_bucket('login', client_ip() . '|' . mb_strtolower($username));
    rate_limit_guard($bucket, LOGIN_MAX_ATTEMPTS, LOGIN_WINDOW_SECONDS);

    $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    // Tetap menjalankan password_verify walau user tidak ada, supaya lama
    // responsnya sama dan orang tidak bisa menebak username yang terdaftar.
    $hash = $user['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    if (!password_verify($password, $hash) || !$user) {
        rate_limit_hit($bucket, LOGIN_WINDOW_SECONDS);
        log_activity('login_gagal', 'Username: ' . $username);
        throw new UserError('Username atau password salah.', 'login', 401);
    }
    if (!$user['is_active']) {
        throw new UserError('Akun ini belum aktif. Minta admin mengaktifkannya di menu Akun.', 'inactive', 403);
    }

    rate_limit_clear($bucket);
    start_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    log_activity('login', '', (int) $user['id']);

    return $user;
}

function validate_new_password(string $password): void
{
    if (mb_strlen($password) < 8) {
        throw new UserError('Password minimal 8 karakter.');
    }
    if (strlen($password) > 72) {
        throw new UserError('Password terlalu panjang. Maksimal 72 karakter.');
    }
}

/** Membuat akun dengan peran guru. Akun admin tidak pernah dibuat dari sini. */
function create_teacher(string $name, string $username, string $password, bool $isActive, bool $mustChangePassword): string
{
    $username = mb_strtolower($username);
    if ($name === '' || !preg_match('/^[a-z0-9._]{3,50}$/', $username)) {
        throw new UserError('Isi nama, dan username 3 sampai 50 karakter (huruf, angka, titik, garis bawah).');
    }
    validate_new_password($password);
    try {
        db()->prepare("INSERT INTO users (name, username, password_hash, role, is_active, must_change_password) VALUES (?, ?, ?, 'guru', ?, ?)")
            ->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), (int) $isActive, (int) $mustChangePassword]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') { // melanggar uq_users_username
            throw new UserError('Username itu sudah dipakai. Pilih username lain.');
        }
        throw $e;
    }

    return $username;
}

/** Pendaftaran mandiri dari halaman awal. Mengembalikan true bila akunnya langsung aktif. */
function register_teacher(string $name, string $username, string $password): bool
{
    if (REGISTRATION_MODE === 'tutup') {
        throw new UserError('Pendaftaran akun sedang ditutup. Hubungi admin.', 'closed', 403);
    }
    $bucket = rate_limit_bucket('register', client_ip());
    rate_limit_guard($bucket, REGISTER_MAX_ACCOUNTS, REGISTER_WINDOW_SECONDS);

    $isActive = REGISTRATION_MODE === 'langsung';
    $username = create_teacher($name, $username, $password, $isActive, false);
    rate_limit_hit($bucket, REGISTER_WINDOW_SECONDS);
    log_activity('daftar_akun', $username);

    return $isActive;
}

function logout_user(): void
{
    start_session();
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => 1, 'path' => $params['path'], 'httponly' => true, 'samesite' => 'Lax']);
    session_destroy();
}

/** User yang sedang login, atau null. Status akun dibaca ulang dari database. */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        start_session();
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $stmt = db()->prepare('SELECT id, name, username, role, must_change_password FROM users WHERE id = ? AND is_active = 1');
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
        }
    }

    return $user;
}

/** Penjaga halaman admin: wajib login, dan wajib mengganti password bawaan. */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        if (defined('IS_API')) {
            throw new UserError('Sesi login sudah berakhir. Silakan login lagi.', 'unauthenticated', 401);
        }
        redirect('admin/login.php');
    }
    if ($user['must_change_password'] && !defined('ALLOW_PASSWORD_CHANGE')) {
        if (defined('IS_API')) {
            throw new UserError('Ganti password bawaan dulu di menu Akun.', 'password_change', 403);
        }
        redirect('admin/account.php');
    }

    return $user;
}

/** Mengambil kuis milik guru ini. Kuis orang lain diperlakukan seperti tidak ada. */
function find_own_quiz(int $quizId, int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM quizzes WHERE id = ? AND user_id = ?');
    $stmt->execute([$quizId, $userId]);

    return $stmt->fetch() ?: throw new UserError('Kuis tidak ditemukan.', 'not_found', 404);
}

function find_own_session(int $sessionId, int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM game_sessions WHERE id = ? AND user_id = ?');
    $stmt->execute([$sessionId, $userId]);

    return $stmt->fetch() ?: throw new UserError('Permainan tidak ditemukan.', 'not_found', 404);
}
