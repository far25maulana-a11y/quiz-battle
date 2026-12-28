<?php
/**
 * Karakter balap siswa: tubuh lucu dari assets/img/karakter dan foto wajahnya.
 *
 * Menambah karakter baru: taruh gambar SVG di folder itu (kepala tetap di titik
 * 60,46 dengan jari-jari 30), lalu daftarkan nama filenya di CHARACTERS.
 */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/** Kunci = nama file SVG. */
const CHARACTERS = [
    'kucing'   => 'Kucing',
    'kelinci'  => 'Kelinci',
    'dino'     => 'Dino',
    'panda'    => 'Panda',
    'robot'    => 'Robot',
    'pinguin'  => 'Pinguin',
    'lebah'    => 'Lebah',
    'katak'    => 'Katak',
    'astronot' => 'Astronot',
    'gurita'   => 'Gurita',
    'ayam'     => 'Anak ayam',
    'unikorn'  => 'Unikorn',
];

const AVATAR_COLORS     = 4;          // karakter yang sama dalam satu ruang diberi warna berbeda
const PHOTO_MAX_BYTES   = 200 * 1024; // browser siswa sudah mengecilkan foto jadi sekitar 20 KB
const PHOTO_MAX_SIDE    = 1024;
const PHOTO_KEEP_DAYS   = 7;          // foto siswa dihapus otomatis setelah sekian hari
const PHOTO_PATH_FORMAT = '#^assets/uploads/avatars/[a-f0-9]{32}\.jpg$#';

// ---------------------------------------------------------------------
// Data
// ---------------------------------------------------------------------

/** Membuat tabel karakter bila belum ada, supaya database lama tidak perlu diimpor ulang. */
function ensure_avatar_table(): void
{
    try {
        db()->query('SELECT 1 FROM participant_avatars LIMIT 0');
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
        $sql = (string) file_get_contents(APP_ROOT . '/database/avatar.sql');
        preg_match('/^CREATE TABLE.*?;$/ms', $sql, $statement);
        db()->exec($statement[0]);
    }
}

/** Karakter semua peserta satu permainan: [participant_id => {character, color, photo}]. */
function session_avatars(int $sessionId): array
{
    try {
        $stmt = db()->prepare(
            'SELECT a.participant_id, a.character_key, a.color, a.photo_path FROM participant_avatars a
             JOIN game_participants p ON p.id = a.participant_id WHERE p.session_id = ?'
        );
        $stmt->execute([$sessionId]);
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02') {
            return []; // belum ada siswa yang memilih karakter
        }
        throw $e;
    }
    $avatars = [];
    foreach ($stmt as $row) {
        $avatars[(int) $row['participant_id']] = [
            'character' => $row['character_key'],
            'color'     => (int) $row['color'],
            'photo'     => image_url($row['photo_path']),
        ];
    }

    return $avatars;
}

/** Peserta tanpa pilihan (permainan lama) mendapat karakter tetap sesuai nomornya. */
function avatar_of(array $avatars, int $participantId): array
{
    $avatar = $avatars[$participantId] ?? null;
    if ($avatar === null || !isset(CHARACTERS[$avatar['character']])) {
        $keys = array_keys(CHARACTERS);
        $avatar = ['character' => $keys[$participantId % count($keys)], 'color' => 0, 'photo' => $avatar['photo'] ?? null];
    }

    return $avatar;
}

/** Menyimpan karakter dan foto. Foto lama peserta ini ikut dihapus. */
function save_avatar(int $sessionId, int $participantId, string $character, ?string $photoPath): void
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM participant_avatars a JOIN game_participants p ON p.id = a.participant_id
         WHERE p.session_id = ? AND a.character_key = ? AND a.participant_id <> ?'
    );
    $stmt->execute([$sessionId, $character, $participantId]);
    $color = (int) $stmt->fetchColumn() % AVATAR_COLORS;

    forget_photos($sessionId, $participantId);
    db()->prepare(
        'INSERT INTO participant_avatars (participant_id, character_key, color, photo_path) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE character_key = VALUES(character_key), color = VALUES(color),
             photo_path = VALUES(photo_path), created_at = NOW()'
    )->execute([$participantId, $character, $color, $photoPath]);
}

// ---------------------------------------------------------------------
// Foto
// ---------------------------------------------------------------------

/**
 * Memeriksa dan menyimpan foto wajah kiriman join.js (data URL JPEG).
 * Teks kosong berarti siswa tidak memakai foto. Mengembalikan path-nya.
 */
function store_avatar_photo(string $dataUrl): ?string
{
    if ($dataUrl === '') {
        return null;
    }
    $prefix = 'data:image/jpeg;base64,';
    $bytes = str_starts_with($dataUrl, $prefix) ? base64_decode(substr($dataUrl, strlen($prefix)), true) : false;
    $size = is_string($bytes) && strlen($bytes) <= PHOTO_MAX_BYTES ? @getimagesizefromstring($bytes) : false;
    if ($size === false || $size[2] !== IMAGETYPE_JPEG || max($size[0], $size[1]) > PHOTO_MAX_SIDE) {
        throw new UserError('Foto itu tidak bisa dipakai. Pilih foto lain.', 'photo');
    }
    // Bila GD aktif, foto digambar ulang supaya data tersembunyi ikut terbuang.
    if (function_exists('imagecreatefromstring')) {
        $image = @imagecreatefromstring($bytes) ?: throw new UserError('Foto itu rusak. Pilih foto lain.', 'photo');
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
    }

    $folder = APP_ROOT . '/assets/uploads/avatars';
    $relative = 'assets/uploads/avatars/' . bin2hex(random_bytes(16)) . '.jpg';
    if ((!is_dir($folder) && !@mkdir($folder, 0755, true)) || @file_put_contents(APP_ROOT . '/' . $relative, $bytes) === false) {
        throw new UserError('Foto tidak bisa disimpan di komputer guru. Hapus fotonya dulu, lalu coba lagi.', 'photo', 500);
    }

    return $relative;
}

function delete_photo_file(?string $path): void
{
    if ($path !== null && preg_match(PHOTO_PATH_FORMAT, $path)) {
        @unlink(APP_ROOT . '/' . $path);
    }
}

/** Menghapus foto seluruh peserta permainan, atau satu peserta saja. Karakternya tetap. */
function forget_photos(int $sessionId, ?int $participantId = null): void
{
    $sql = 'participant_avatars a JOIN game_participants p ON p.id = a.participant_id %s
            WHERE p.session_id = ? AND a.photo_path IS NOT NULL' . ($participantId === null ? '' : ' AND p.id = ?');
    $params = $participantId === null ? [$sessionId] : [$sessionId, $participantId];
    try {
        $stmt = db()->prepare('SELECT a.photo_path FROM ' . sprintf($sql, ''));
        $stmt->execute($params);
        array_map(delete_photo_file(...), $stmt->fetchAll(PDO::FETCH_COLUMN));
        db()->prepare('UPDATE ' . sprintf($sql, 'SET a.photo_path = NULL'))->execute($params);
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
    }
}

/** Dipanggil saat guru membuka permainan: foto yang sudah lama dihapus dari komputer. */
function clean_old_photos(): void
{
    ensure_avatar_table();
    db()->prepare('UPDATE participant_avatars SET photo_path = NULL WHERE photo_path IS NOT NULL AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)')
        ->execute([PHOTO_KEEP_DAYS]);
    foreach (glob(APP_ROOT . '/assets/uploads/avatars/*.jpg') ?: [] as $file) {
        if (filemtime($file) < time() - PHOTO_KEEP_DAYS * 86400) {
            @unlink($file);
        }
    }
}

// ---------------------------------------------------------------------
// Tampilan
// ---------------------------------------------------------------------

/**
 * Gambar tubuh. Ditulis langsung di halaman supaya kaki dan tangannya bisa bergerak.
 * Komentar dan metadata tetap tersimpan di filenya, tetapi tidak ikut membebani halaman.
 */
function character_svg(string $character): string
{
    static $cache = [];

    return $cache[$character] ??= (string) preg_replace(
        '#<\?xml.*?\?>|<!--.*?-->|<metadata\b.*?</metadata>#s',
        '',
        (string) file_get_contents(APP_ROOT . "/assets/img/karakter/{$character}.svg")
    );
}

function avatar_html(array $avatar, string $state = ''): string
{
    return '<span class="avatar color-' . (int) $avatar['color'] . ($state === '' ? '' : ' ' . $state) . '">'
        . character_svg($avatar['character'])
        . ($avatar['photo'] === null ? '' : '<img class="avatar-photo" src="' . e($avatar['photo']) . '" alt="">')
        . '</span>';
}

/** Cetakan semua tubuh untuk avatar.js, sekali per halaman. */
function character_templates(): string
{
    $html = '';
    foreach (array_keys(CHARACTERS) as $key) {
        $html .= '<template id="character-' . $key . '">' . character_svg($key) . "</template>\n";
    }

    return $html;
}
