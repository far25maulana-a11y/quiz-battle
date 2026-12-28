<?php
/**
 * Fungsi umum: dimuat paling awal oleh setiap halaman dan API.
 * Isi: penanganan error, URL, output aman, CSRF, flash message,
 * pembatasan percobaan, log aktivitas, dan upload gambar.
 */
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';

require_once APP_ROOT . '/config/app.php';
require_once APP_ROOT . '/config/database.php';

date_default_timezone_set(APP_TIMEZONE);
mb_internal_encoding('UTF-8');
ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

/** Kesalahan yang pesannya memang boleh dibaca pengguna. */
class UserError extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'invalid', public readonly int $httpStatus = 422)
    {
        parent::__construct($message);
    }
}

// ---------------------------------------------------------------------
// Penanganan error
// ---------------------------------------------------------------------

/** Menerjemahkan error koneksi database menjadi petunjuk perbaikan. */
function database_error_hint(Throwable $e): ?string
{
    if (!$e instanceof PDOException) {
        return null;
    }
    $message = $e->getMessage();
    if (IS_HOSTING) {
        return str_contains($message, '[42S02]')
            ? 'Database di hosting masih kosong. Buka phpMyAdmin di hosting, lalu impor file .sql dari laptop.'
            : 'Database di hosting belum tersambung. Periksa bagian HOSTING di config/database.php.';
    }

    return match (true) {
        str_contains($message, '[1049]') || str_contains($message, '[42S02]')
            => 'Database quiz_battle belum lengkap. Buka phpMyAdmin, pilih Import, lalu impor file database/quiz_battle.sql.',
        str_contains($message, '[2002]')
            => 'MySQL belum menyala. Buka XAMPP Control Panel, lalu tekan Start pada baris MySQL.',
        str_contains($message, '[1045]') || str_contains($message, '[1698]')
            => 'Username atau password MySQL salah. Periksa DB_USER dan DB_PASS di config/database.php.',
        default => null,
    };
}

set_exception_handler(static function (Throwable $e): void {
    error_log('[quiz-battle] ' . $e::class . ': ' . $e->getMessage() . ' di ' . $e->getFile() . ':' . $e->getLine());

    $isUserError = $e instanceof UserError;
    $message = $isUserError
        ? $e->getMessage()
        : (database_error_hint($e) ?? 'Terjadi kesalahan di server. Detailnya tercatat di log error Apache.');
    if (APP_DEBUG && !$isUserError) {
        $message .= ' [' . $e->getMessage() . ']';
    }
    $status = $isUserError ? $e->httpStatus : 500;

    if (defined('IS_API')) {
        json_response(['ok' => false, 'error' => $message, 'code' => $isUserError ? $e->errorCode : 'server'], $status);
    }

    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
    }
    $css = e(asset('css/app.css'));
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Ada masalah</title><link rel="stylesheet" href="' . $css . '"></head><body class="error-page"><main class="error-box">'
        . '<h1>Halaman ini tidak bisa dibuka</h1><p>' . e($message) . '</p>'
        . '<p><a href="' . e(url('index.php')) . '">Kembali ke halaman utama</a></p></main></body></html>';
    exit;
});

// ---------------------------------------------------------------------
// URL dan output
// ---------------------------------------------------------------------

/** Escape teks sebelum ditulis ke HTML (pencegah XSS). */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Alamat dasar aplikasi, misalnya "/quiz-battle". Terdeteksi dari lokasi folder. */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $root   = str_replace('\\', '/', (string) realpath(APP_ROOT));
        $script = str_replace('\\', '/', (string) realpath((string) $_SERVER['SCRIPT_FILENAME']));
        $name   = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);
        $inside = substr($script, strlen($root)); // contoh: /admin/dashboard.php
        // Windows tidak membedakan huruf besar dan kecil pada nama folder, URL membedakannya.
        $matches = $inside !== '' && strcasecmp(substr($name, -strlen($inside)), $inside) === 0;
        $base   = $matches ? substr($name, 0, -strlen($inside)) : '';
        $base   = rtrim($base, '/');
    }

    return $base;
}

function url(string $path = '', array $query = []): string
{
    return base_path() . '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
}

/** URL aset dengan penanda versi supaya browser memuat file terbaru. */
function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . $path;

    return url('assets/' . $path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** URL gambar yang path-nya tersimpan di database. */
function image_url(?string $path): ?string
{
    return $path === null || $path === '' ? null : url($path);
}

function is_https(): bool
{
    return !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
}

/** Alamat lengkap yang bisa dibuka HP siswa di jaringan Wi-Fi yang sama. */
function student_join_url(string $code = ''): string
{
    if (APP_LAN_URL !== '') {
        $base = rtrim(APP_LAN_URL, '/');
    } else {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        if (!preg_match('/^[a-z0-9.\-]+(:\d+)?$|^\[[0-9a-f:]+\](:\d+)?$/i', $host)) {
            $host = 'localhost';
        }
        if (preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', $host, $match)) {
            $lanIp = detect_lan_ip();
            if ($lanIp !== null) {
                $host = $lanIp . ($match[2] ?? '');
            }
        }
        $base = (is_https() ? 'https' : 'http') . '://' . $host . base_path();
    }

    return $base . '/' . ($code !== '' ? '?kode=' . $code : '');
}

/** Mencari IP komputer ini di jaringan lokal (tidak mengirim data apa pun). */
function detect_lan_ip(): ?string
{
    $candidates = [];
    $socket = @stream_socket_client('udp://192.0.2.1:9', $code, $error, 0.2);
    if ($socket !== false) {
        $candidates[] = strtok((string) stream_socket_get_name($socket, false), ':');
        fclose($socket);
    }
    foreach (gethostbynamel((string) gethostname()) ?: [] as $ip) {
        $candidates[] = $ip;
    }
    foreach ($candidates as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !str_starts_with($ip, '127.') && $ip !== '0.0.0.0') {
            return $ip;
        }
    }

    return null;
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query), true, 303);
    exit;
}

function json_response(array $data, int $status = 200): never
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        // Tanpa ini tiap HP yang polling menahan satu thread Apache terus-menerus,
        // padahal XAMPP hanya punya 150 thread.
        header('Connection: close');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Header keamanan untuk halaman HTML. */
function send_page_headers(bool $allowInstagram = false): void
{
    $ig = $allowInstagram ? ' https://www.instagram.com' : '';
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'{$ig}; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; frame-src" . ($ig ?: " 'none'")
        . "; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
}

// ---------------------------------------------------------------------
// Session, CSRF, dan pesan sekali tampil
// ---------------------------------------------------------------------

/** $readOnly membuka session tanpa menguncinya, penting untuk polling. */
function start_session(bool $readOnly = false): void
{
    if (session_status() === PHP_SESSION_ACTIVE || isset($GLOBALS['session_loaded'])) {
        return;
    }
    $lifetime = 8 * 3600;
    // Folder session sendiri, supaya tidak ikut terhapus oleh aplikasi XAMPP lain.
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'quiz_battle_sessions';
    if (is_dir($dir) || @mkdir($dir, 0700, true)) {
        session_save_path($dir);
    }
    ini_set('session.gc_maxlifetime', (string) $lifetime);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '200');
    ini_set('session.use_strict_mode', '1');
    session_name('QBSESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start($readOnly ? ['read_and_close' => true] : []);
    $GLOBALS['session_loaded'] = true;
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Menghentikan request POST yang tidak berasal dari halaman aplikasi ini. */
function require_csrf(): void
{
    start_session();
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && !defined('IS_API')) {
        throw new UserError('Kiriman terlalu besar. Gunakan gambar yang lebih kecil dari ' . (int) (UPLOAD_MAX_BYTES / 1048576) . ' MB.', 'too_large', 413);
    }
    $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        throw new UserError('Halaman sudah kedaluwarsa. Muat ulang halaman, lalu coba lagi.', 'csrf', 403);
    }
}

function flash(string $type, string $message): void
{
    start_session();
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    start_session();
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);

    return $items;
}

// ---------------------------------------------------------------------
// Validasi input
// ---------------------------------------------------------------------

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Mengambil teks dari input: dirapikan, tanpa karakter kontrol. */
function input_text(array $source, string $key, int $maxLength, bool $multiline = false): string
{
    $value = $source[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    $value = str_replace("\r\n", "\n", $value);
    $value = (string) preg_replace($multiline ? '/[^\P{C}\n\t]+/u' : '/\p{C}+/u', '', $value);

    return mb_substr(trim($value), 0, $maxLength);
}

function input_int(array $source, string $key, int $min, int $max, int $default): int
{
    $value = filter_var($source[$key] ?? null, FILTER_VALIDATE_INT);

    return $value === false ? $default : max($min, min($max, $value));
}

function input_id(array $source, string $key): int
{
    return input_int($source, $key, 0, PHP_INT_MAX, 0);
}

// ---------------------------------------------------------------------
// Pembatasan percobaan (login dan tebakan kode)
// ---------------------------------------------------------------------

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function rate_limit_bucket(string $action, string $subject): string
{
    return hash('sha256', $action . '|' . $subject);
}

/** Melempar UserError bila jumlah percobaan gagal sudah mencapai batas. */
function rate_limit_guard(string $bucket, int $maxHits, int $windowSeconds): void
{
    $stmt = db()->prepare('SELECT hits, window_start FROM rate_limits WHERE bucket = ?');
    $stmt->execute([$bucket]);
    $row = $stmt->fetch();
    if ($row && $row['hits'] >= $maxHits) {
        $wait = $row['window_start'] + $windowSeconds - time();
        if ($wait > 0) {
            throw new UserError('Terlalu banyak percobaan. Coba lagi dalam ' . max(1, (int) ceil($wait / 60)) . ' menit.', 'rate_limited', 429);
        }
    }
}

function rate_limit_hit(string $bucket, int $windowSeconds): void
{
    $now = time();
    $stmt = db()->prepare(
        'INSERT INTO rate_limits (bucket, hits, window_start) VALUES (?, 1, ?)
         ON DUPLICATE KEY UPDATE
            hits = IF(window_start <= ?, 1, hits + 1),
            window_start = IF(window_start <= ?, ?, window_start)'
    );
    $stmt->execute([$bucket, $now, $now - $windowSeconds, $now - $windowSeconds, $now]);
    if (random_int(1, 100) === 1) {
        db()->prepare('DELETE FROM rate_limits WHERE window_start < ?')->execute([$now - 86400]);
    }
}

function rate_limit_clear(string $bucket): void
{
    db()->prepare('DELETE FROM rate_limits WHERE bucket = ?')->execute([$bucket]);
}

// ---------------------------------------------------------------------
// Log aktivitas
// ---------------------------------------------------------------------

function log_activity(string $action, string $description = '', ?int $userId = null, ?int $sessionId = null): void
{
    db()->prepare('INSERT INTO activity_logs (user_id, session_id, action, description, ip_address) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, $sessionId, $action, mb_substr($description, 0, 255), client_ip()]);
}

// ---------------------------------------------------------------------
// Upload gambar
// ---------------------------------------------------------------------

/**
 * Memeriksa dan menyimpan gambar. Mengembalikan path relatif untuk database,
 * atau null bila pengguna tidak memilih file.
 * Jenis file ditentukan dari isinya, bukan dari nama atau ekstensinya.
 */
function store_uploaded_image(?array $file, string $folder): ?string
{
    if ($file === null || is_array($file['error'] ?? null) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $maxMb = (int) (UPLOAD_MAX_BYTES / 1048576);
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > UPLOAD_MAX_BYTES) {
        throw new UserError("Gambar terlalu besar. Ukuran maksimal {$maxMb} MB.");
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new UserError('Gambar gagal diunggah. Coba pilih ulang filenya.');
    }

    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $size = @getimagesize($file['tmp_name']);
    if (!isset($extensions[$mime]) || $size === false || $size['mime'] !== $mime) {
        throw new UserError('File itu bukan gambar yang didukung. Gunakan JPG, PNG, WebP, atau GIF.');
    }
    if ($size[0] * $size[1] > UPLOAD_MAX_PIXELS) {
        throw new UserError('Resolusi gambar terlalu besar. Perkecil dulu, maksimal 25 megapiksel.');
    }

    $relative = "assets/uploads/{$folder}/" . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $target   = APP_ROOT . '/' . $relative;
    // Bila ekstensi GD aktif, gambar digambar ulang: ukurannya mengecil dan
    // data tersembunyi di dalam file ikut terbuang.
    if (!reencode_image($file['tmp_name'], $target, $mime) && !move_uploaded_file($file['tmp_name'], $target)) {
        throw new UserError('Gambar tidak bisa disimpan. Pastikan folder assets/uploads boleh ditulis.', 'storage', 500);
    }

    return $relative;
}

function reencode_image(string $source, string $target, string $mime): bool
{
    $functions = [
        'image/jpeg' => ['imagecreatefromjpeg', static fn ($im) => imagejpeg($im, $target, 85)],
        'image/png'  => ['imagecreatefrompng', static fn ($im) => imagepng($im, $target, 6)],
        'image/webp' => ['imagecreatefromwebp', static fn ($im) => imagewebp($im, $target, 85)],
    ];
    if (!isset($functions[$mime]) || !function_exists($functions[$mime][0])) {
        return false; // GIF disimpan apa adanya supaya animasinya tetap ada
    }
    [$open, $save] = $functions[$mime];
    $image = @$open($source);
    if ($image === false) {
        return false;
    }

    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $angle = [3 => 180, 6 => -90, 8 => 90][(@exif_read_data($source) ?: [])['Orientation'] ?? 0] ?? 0;
        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0);
        }
    }

    $width = imagesx($image);
    $height = imagesy($image);
    $scale = min(1, UPLOAD_MAX_SIDE / max($width, $height));
    $newWidth = max(1, (int) round($width * $scale));
    $newHeight = max(1, (int) round($height * $scale));
    $canvas = imagecreatetruecolor($newWidth, $newHeight);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    return $save($canvas);
}

/** Menghapus file upload bila tidak ada lagi kuis, soal, atau riwayat yang memakainya. */
function delete_image_if_unused(?string $path): void
{
    if ($path === null || !preg_match('#^assets/uploads/(covers|questions)/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $path)) {
        return;
    }
    $stmt = db()->prepare(
        'SELECT (SELECT COUNT(*) FROM quizzes WHERE cover_image = ?)
              + (SELECT COUNT(*) FROM questions WHERE image = ?)
              + (SELECT COUNT(*) FROM game_questions WHERE image = ?)'
    );
    $stmt->execute([$path, $path, $path]);
    if ((int) $stmt->fetchColumn() === 0) {
        @unlink(APP_ROOT . '/' . $path);
    }
}

// ---------------------------------------------------------------------
// Format tampilan
// ---------------------------------------------------------------------

function format_number(int|float $value): string
{
    return number_format($value, 0, ',', '.');
}

/** 83450 menjadi "1 mnt 23,5 dtk". */
function format_duration_ms(int $ms): string
{
    $minutes = intdiv($ms, 60000);
    $seconds = number_format(($ms % 60000) / 1000, 1, ',', '');

    return $minutes > 0 ? "{$minutes} mnt {$seconds} dtk" : "{$seconds} dtk";
}

function format_datetime(?string $value): string
{
    if ($value === null) {
        return '-';
    }
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $time = strtotime($value);

    return date('j ', $time) . $months[(int) date('n', $time) - 1] . date(' Y, H.i', $time);
}

const QUESTION_TYPES = [
    'multiple_choice' => 'Pilihan ganda',
    'true_false'      => 'Benar atau salah',
    'multiple_answer' => 'Lebih dari satu jawaban',
    'image_guess'     => 'Tebak gambar',
    'short_answer'    => 'Isian singkat',
];

const GAME_STATUS_LABELS = [
    'waiting'   => 'Ruang tunggu',
    'question'  => 'Berlangsung',
    'reveal'    => 'Berlangsung',
    'finished'  => 'Selesai',
    'cancelled' => 'Dibatalkan',
];
