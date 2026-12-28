<?php
/**
 * Identitas siswa selama satu pertandingan.
 *
 * Siswa tidak punya akun. Saat bergabung, browsernya menerima token acak di
 * cookie HttpOnly; database hanya menyimpan sidik (sha256) token itu. Karena
 * tidak memakai session PHP, polling banyak siswa tetap ringan.
 */
declare(strict_types=1);

require_once __DIR__ . '/game_engine.php';

const PLAYER_COOKIE = 'qb_player';
const JOIN_MAX_FAILURES   = 30;  // per alamat IP; satu sekolah bisa berbagi satu IP
const JOIN_WINDOW_SECONDS = 300;

function player_token(): string
{
    $token = $_COOKIE[PLAYER_COOKIE] ?? '';

    return is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) ? $token : '';
}

/** Token anti-CSRF siswa, diturunkan dari token pemain. */
function player_csrf(): string
{
    return hash_hmac('sha256', 'csrf-siswa', player_token());
}

function require_player_csrf(): void
{
    $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (player_token() === '' || !hash_equals(player_csrf(), $sent)) {
        throw new UserError('Halaman sudah kedaluwarsa. Muat ulang halaman, lalu coba lagi.', 'csrf', 403);
    }
}

function current_participant(): ?array
{
    $token = player_token();
    if ($token === '') {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM game_participants WHERE token_hash = ?');
    $stmt->execute([hash('sha256', $token)]);

    return $stmt->fetch() ?: null;
}

function require_participant(): array
{
    $participant = current_participant();
    if ($participant === null || $participant['status'] === 'kicked') {
        if (defined('IS_API')) {
            throw $participant === null
                ? new UserError('Kamu belum bergabung ke permainan.', 'not_joined', 401)
                : new UserError('Guru mengeluarkanmu dari permainan ini.', 'kicked', 403);
        }
        redirect('student/index.php', $participant === null ? [] : ['info' => 'keluar']);
    }

    return $participant;
}

/** Menandai siswa masih terhubung, paling sering sekali tiap 8 detik. */
function touch_participant(array $participant): void
{
    if (strtotime($participant['last_seen_at']) < time() - 8) {
        db()->prepare('UPDATE game_participants SET last_seen_at = NOW() WHERE id = ?')->execute([$participant['id']]);
    }
}

/** Mencari permainan yang kodenya masih berlaku. Tebakan yang salah dihitung. */
function find_joinable_session(string $code): array
{
    $bucket = rate_limit_bucket('join', client_ip());
    rate_limit_guard($bucket, JOIN_MAX_FAILURES, JOIN_WINDOW_SECONDS);

    $session = null;
    if (preg_match('/^\d{6}$/', $code)) {
        $stmt = db()->prepare(
            "SELECT * FROM game_sessions WHERE code = ? AND status IN ('waiting','question','reveal') AND expires_at > NOW()"
        );
        $stmt->execute([$code]);
        $session = $stmt->fetch() ?: null;
    }
    if ($session === null) {
        rate_limit_hit($bucket, JOIN_WINDOW_SECONDS);
        throw new UserError('Kode tidak ditemukan. Periksa lagi enam angka di layar guru.', 'code', 404);
    }

    return $session;
}

/** Mendaftarkan siswa ke ruang tunggu, menyimpan karakternya, dan memasang cookie-nya. */
function join_game(string $code, string $name, string $character = '', string $photo = ''): array
{
    $name = trim((string) preg_replace('/\s+/u', ' ', $name));
    $length = mb_strlen($name);
    if ($length < 2 || $length > 30) {
        throw new UserError('Nama harus 2 sampai 30 huruf.', 'name');
    }
    if (!preg_match("/^[\p{L}\p{M}\p{N} .,'_\-]+$/u", $name)) {
        throw new UserError('Nama hanya boleh berisi huruf, angka, spasi, titik, koma, dan tanda hubung.', 'name');
    }

    if (!isset(CHARACTERS[$character])) {
        $character = array_rand(CHARACTERS);
    }

    $found = find_joinable_session($code);
    ensure_avatar_table();
    $existing = current_participant();
    if ($existing && (int) $existing['session_id'] === (int) $found['id']) {
        if ($existing['status'] === 'kicked') {
            throw new UserError('Guru mengeluarkanmu dari permainan ini.', 'kicked', 403);
        }

        // Perangkat ini sudah bergabung: cukup ganti karakter dan fotonya.
        save_avatar((int) $found['id'], (int) $existing['id'], $character, store_avatar_photo($photo));

        return $existing;
    }

    $token = bin2hex(random_bytes(32));
    $photoPath = store_avatar_photo($photo);
    try {
        $id = in_transaction(static function (PDO $pdo) use ($found, $name, $token, $character, $photoPath): int {
            $session = fetch_session((int) $found['id'], 'FOR UPDATE');
            $running = in_array($session['status'], ['question', 'reveal'], true);
            if ($session['is_locked'] || ($running && !$session['allow_late_join'])) {
                throw new UserError($running ? 'Permainan sudah dimulai.' : 'Guru sudah menutup ruang tunggu.', 'locked', 403);
            }
            if (!$running && $session['status'] !== 'waiting') {
                throw new UserError('Permainan ini sudah selesai.', 'finished', 409);
            }
            $count = $pdo->prepare("SELECT COUNT(*) FROM game_participants WHERE session_id = ? AND status = 'active'");
            $count->execute([$session['id']]);
            if ((int) $count->fetchColumn() >= (int) $session['max_participants']) {
                throw new UserError('Ruang tunggu sudah penuh.', 'full', 403);
            }

            $pdo->prepare('INSERT INTO game_participants (session_id, name, token_hash) VALUES (?, ?, ?)')
                ->execute([$session['id'], $name, hash('sha256', $token)]);
            $participantId = (int) $pdo->lastInsertId();
            save_avatar((int) $session['id'], $participantId, $character, $photoPath);
            if ($running) {
                // Yang terlambat dianggap tidak menjawab soal yang sudah ditutup.
                $closed = (int) $session['current_position'] - ($session['status'] === 'question' ? 1 : 0);
                record_missing_answers($pdo, (int) $session['id'], fetch_game_questions((int) $session['id'], $closed), $participantId);
            }

            return $participantId;
        });
    } catch (Throwable $e) {
        delete_photo_file($photoPath); // batal bergabung: fotonya jangan tertinggal
        if ($e instanceof PDOException && is_duplicate_key($e)) {
            throw new UserError('Nama itu sudah dipakai. Tambahkan inisial atau nomor absen.', 'name_taken', 409);
        }
        throw $e;
    }

    setcookie(PLAYER_COOKIE, $token, [
        'expires'  => time() + 86400,
        'path'     => base_path() . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[PLAYER_COOKIE] = $token;

    return ['id' => $id, 'session_id' => $found['id'], 'name' => $name, 'status' => 'active'];
}
