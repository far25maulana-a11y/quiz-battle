<?php
/** Musik latar layar guru: daftar lagu, pilihan tiap tahap, dan pemeriksaan file unggahan. */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

const MUSIC_MAX_BYTES = 20 * 1024 * 1024; // 20 MB

const MUSIC_PHASES = [
    'lobby'    => 'Ruang tunggu',
    'question' => 'Saat soal',
    'winners'  => 'Pengumuman juara',
];

/** Musik bawaan di assets/audio. Kunci = nama file tanpa .mp3. */
const MUSIC_BUILTINS = [
    'ruang-tunggu' => 'Santai',
    'saat-soal'    => 'Tegang',
    'juara'        => 'Kemenangan',
];

const MUSIC_DEFAULTS = ['lobby' => 'ruang-tunggu', 'question' => 'saat-soal', 'winners' => 'juara'];

// ---------------------------------------------------------------------
// Data
// ---------------------------------------------------------------------

/** Membuat tabel musik bila belum ada, supaya database lama tidak perlu diimpor ulang. */
function ensure_music_tables(): void
{
    try {
        db()->query('SELECT 1 FROM music_choices LIMIT 0');
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
        $sql = (string) file_get_contents(APP_ROOT . '/database/musik.sql');
        preg_match_all('/^CREATE TABLE.*?;$/ms', $sql, $statements);
        foreach ($statements[0] as $statement) {
            db()->exec($statement);
        }
    }
}

function music_tracks_of(int $userId): array
{
    ensure_music_tables();
    $stmt = db()->prepare('SELECT * FROM music_tracks WHERE user_id = ? ORDER BY id DESC');
    $stmt->execute([$userId]);

    return $stmt->fetchAll();
}

/** Pilihan tiap tahap sebagai teks: "track:12", "builtin:juara", atau "off". */
function music_choices_of(int $userId): array
{
    ensure_music_tables();
    $choices = array_map(static fn (string $name): string => 'builtin:' . $name, MUSIC_DEFAULTS);
    $stmt = db()->prepare('SELECT phase, track_id, builtin FROM music_choices WHERE user_id = ?');
    $stmt->execute([$userId]);
    foreach ($stmt as $row) {
        $choices[$row['phase']] = match (true) {
            $row['track_id'] !== null => 'track:' . $row['track_id'],
            $row['builtin'] !== null  => 'builtin:' . $row['builtin'],
            default                   => 'off',
        };
    }

    return $choices;
}

function save_music_choice(int $userId, string $phase, string $choice): void
{
    $trackId = null;
    $builtin = null;
    if (preg_match('/^track:(\d{1,10})$/', $choice, $match)) {
        $trackId = (int) find_own_track((int) $match[1], $userId)['id'];
    } elseif (str_starts_with($choice, 'builtin:') && isset(MUSIC_BUILTINS[substr($choice, 8)])) {
        $builtin = substr($choice, 8);
    } elseif ($choice !== 'off') {
        throw new UserError('Pilihan musik tidak dikenal.');
    }
    if (!isset(MUSIC_PHASES[$phase])) {
        throw new UserError('Tahap permainan tidak dikenal.');
    }
    db()->prepare(
        'INSERT INTO music_choices (user_id, phase, track_id, builtin) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE track_id = VALUES(track_id), builtin = VALUES(builtin)'
    )->execute([$userId, $phase, $trackId, $builtin]);
}

function find_own_track(int $id, int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM music_tracks WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);

    return $stmt->fetch() ?: throw new UserError('Musik tidak ditemukan.', 'not_found', 404);
}

/** Menghapus lagu. Tahap yang memakainya kembali ke musik bawaan. */
function delete_music_track(int $id, int $userId): void
{
    $track = find_own_track($id, $userId);
    db()->prepare('DELETE FROM music_tracks WHERE id = ?')->execute([$id]);
    if (preg_match('#^assets/uploads/music/[a-f0-9]{32}\.(mp3|ogg|wav|m4a)$#', $track['file_path'])) {
        @unlink(APP_ROOT . '/' . $track['file_path']);
    }
}

/** Judul dan alamat musik tiap tahap untuk pemutar. null = tanpa musik. */
function music_playlist(int $userId): array
{
    $tracks = array_column(music_tracks_of($userId), null, 'id');
    $playlist = [];
    foreach (music_choices_of($userId) as $phase => $choice) {
        [$kind, $key] = explode(':', $choice . ':');
        $playlist[$phase] = match ($kind) {
            'track'   => ['title' => $tracks[$key]['title'], 'url' => url($tracks[$key]['file_path'])],
            'builtin' => ['title' => MUSIC_BUILTINS[$key], 'url' => asset("audio/{$key}.mp3")],
            default   => null,
        };
    }

    return $playlist;
}

// ---------------------------------------------------------------------
// Unggahan
// ---------------------------------------------------------------------

/** Ukuran terbesar yang diterima, mengikuti batas aplikasi dan php.ini. */
function music_max_bytes(): int
{
    $limits = [MUSIC_MAX_BYTES];
    foreach (['upload_max_filesize', 'post_max_size'] as $key) {
        $bytes = ini_parse_quantity_compat((string) ini_get($key));
        if ($bytes > 0) {
            $limits[] = $bytes;
        }
    }

    return min($limits);
}

/** "40M" menjadi jumlah byte. (ini_parse_quantity baru ada di PHP 8.2.) */
function ini_parse_quantity_compat(string $value): int
{
    $units = ['k' => 1024, 'm' => 1024 ** 2, 'g' => 1024 ** 3];

    return (int) $value * ($units[strtolower(substr(trim($value), -1))] ?? 1);
}

/** Memeriksa dan menyimpan lagu. Mengembalikan id lagu baru. */
function store_uploaded_music(?array $file, string $title, int $userId): int
{
    ensure_music_tables();
    if ($file === null || is_array($file['error'] ?? null) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new UserError('Pilih file musiknya dulu.');
    }
    $max = music_max_bytes();
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > $max) {
        throw new UserError('File musik terlalu besar. Ukuran maksimal ' . intdiv($max, 1048576) . ' MB.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new UserError('Musik gagal diunggah. Coba pilih ulang filenya.');
    }
    $extension = detect_audio_type($file['tmp_name']);
    if ($extension === null) {
        throw new UserError('File itu bukan musik yang didukung. Gunakan MP3, OGG, WAV, atau M4A.');
    }

    if ($title === '') {
        $title = input_text(['name' => pathinfo((string) $file['name'], PATHINFO_FILENAME)], 'name', 120) ?: 'Musik tanpa judul';
    }
    $folder = APP_ROOT . '/assets/uploads/music';
    $relative = 'assets/uploads/music/' . bin2hex(random_bytes(16)) . '.' . $extension;
    if ((!is_dir($folder) && !@mkdir($folder, 0755, true)) || !move_uploaded_file($file['tmp_name'], APP_ROOT . '/' . $relative)) {
        throw new UserError('Musik tidak bisa disimpan. Pastikan folder assets/uploads boleh ditulis.', 'storage', 500);
    }
    db()->prepare('INSERT INTO music_tracks (user_id, title, file_path, size_bytes) VALUES (?, ?, ?, ?)')
        ->execute([$userId, $title, $relative, $file['size']]);

    return (int) db()->lastInsertId();
}

/** Menentukan jenis musik dari isi file, bukan dari namanya. null = bukan musik. */
function detect_audio_type(string $path): ?string
{
    $handle = fopen($path, 'rb');
    $head = (string) fread($handle, 12);
    $type = match (true) {
        str_starts_with($head, 'OggS')                                    => 'ogg',
        str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WAVE'  => 'wav',
        substr($head, 4, 4) === 'ftyp'
            && in_array(substr($head, 8, 4), ['M4A ', 'M4B ', 'mp42', 'mp41', 'isom', 'iso2', 'dash'], true) => 'm4a',
        default => null,
    };
    if ($type === null) {
        // Tag ID3 (judul, sampul) berada sebelum suara, jadi dilewati dulu.
        $start = 0;
        if (str_starts_with($head, 'ID3') && strlen($head) >= 10) {
            foreach (str_split(substr($head, 6, 4)) as $byte) {
                $start = ($start << 7) | (ord($byte) & 0x7F);
            }
            $start += 10;
        }
        fseek($handle, $start);
        $type = has_mp3_frames((string) fread($handle, 65536)) ? 'mp3' : null;
    }
    fclose($handle);

    return $type;
}

/** Benar bila ada dua frame MP3 berurutan di dalam potongan data ini. */
function has_mp3_frames(string $data): bool
{
    for ($at = strpos($data, "\xFF"); $at !== false; $at = strpos($data, "\xFF", $at + 1)) {
        $length = mp3_frame_length($data, $at);
        if ($length !== null && mp3_frame_length($data, $at + $length) !== null) {
            return true;
        }
    }

    return false;
}

/** Panjang frame MP3 (Layer III) yang mulai di posisi ini, atau null bila bukan frame. */
function mp3_frame_length(string $data, int $at): ?int
{
    if ($at + 4 > strlen($data) || $data[$at] !== "\xFF") {
        return null;
    }
    $b1 = ord($data[$at + 1]);
    $b2 = ord($data[$at + 2]);
    $version = ($b1 >> 3) & 3; // 3 = MPEG-1, 2 = MPEG-2, 0 = MPEG-2.5
    if (($b1 & 0xE0) !== 0xE0 || $version === 1 || (($b1 >> 1) & 3) !== 1) {
        return null;
    }
    $isV1 = $version === 3;
    $bitrates = $isV1
        ? [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320, 0]
        : [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160, 0];
    $bitrate = $bitrates[$b2 >> 4];
    $sampleRate = [44100, 48000, 32000, 0][($b2 >> 2) & 3] / [0 => 4, 2 => 2, 3 => 1][$version];
    if ($bitrate === 0 || $sampleRate == 0) {
        return null;
    }

    return intdiv(($isV1 ? 144 : 72) * $bitrate * 1000, (int) $sampleRate) + (($b2 >> 1) & 1);
}
