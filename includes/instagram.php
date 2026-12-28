<?php
/**
 * Data postingan Instagram target.
 *
 * Aplikasi hanya menyimpan username, tautan, dan deskripsi yang diketik guru.
 * Tidak ada login Instagram, tidak ada password, dan tidak ada like otomatis.
 */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/** Memeriksa link dan merapikannya ke bentuk resmi, tanpa parameter pelacak. */
function normalize_instagram_url(string $url): string
{
    $url = trim($url);
    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . $url;
    }
    $pattern = '#^https?://(?:www\.|m\.)?instagram\.com/(?:[A-Za-z0-9._]{1,30}/)?(p|reel|reels|tv)/([A-Za-z0-9_\-]{5,64})/?(?:[?\#].*)?$#i';
    if (!preg_match($pattern, $url, $match)) {
        throw new UserError('Link harus menuju satu postingan, contoh: https://www.instagram.com/p/ABC123xyz/');
    }
    $kind = strtolower($match[1]) === 'p' || strtolower($match[1]) === 'tv' ? 'p' : 'reel';

    return "https://www.instagram.com/{$kind}/{$match[2]}/";
}

function normalize_instagram_username(string $username): string
{
    $username = strtolower(ltrim(trim($username), '@'));
    if (!preg_match('/^(?!.*\.\.)(?!\.)[a-z0-9._]{1,30}(?<!\.)$/', $username)) {
        throw new UserError('Username Instagram hanya berisi huruf, angka, titik, dan garis bawah (maksimal 30).');
    }

    return $username;
}

function instagram_targets_of(int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM instagram_targets WHERE user_id = ? ORDER BY is_default DESC, updated_at DESC, id DESC');
    $stmt->execute([$userId]);

    return $stmt->fetchAll();
}

function find_instagram_target(?int $targetId): ?array
{
    if (!$targetId) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM instagram_targets WHERE id = ?');
    $stmt->execute([$targetId]);

    return $stmt->fetch() ?: null;
}

/** Tulisan pendek untuk pilihan di dropdown. */
function instagram_target_label(array $target): string
{
    $text = $target['description'] !== '' ? $target['description'] : $target['post_url'];

    return '@' . $target['username'] . ' - ' . mb_strimwidth($text, 0, 50, '...');
}

/** Pilihan <option> target Instagram untuk form kuis dan layar permainan. */
function instagram_target_options(int $userId, ?int $selected, string $emptyLabel): string
{
    $html = '<option value="0">' . e($emptyLabel) . '</option>';
    foreach (instagram_targets_of($userId) as $target) {
        $html .= sprintf(
            '<option value="%d"%s>%s</option>',
            $target['id'],
            (int) $target['id'] === $selected ? ' selected' : '',
            e(instagram_target_label($target) . ($target['is_default'] ? ' (utama)' : ''))
        );
    }

    return $html;
}
