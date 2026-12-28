<?php
/**
 * Modul Meta oEmbed (resmi), terpisah dari bagian lain aplikasi.
 *
 * Yang dilakukan : meminta kode embed satu postingan PUBLIK ke graph.facebook.com.
 * Yang TIDAK bisa: membaca jumlah like, memeriksa siapa yang like, atau memberi like.
 *
 * Aturan Meta yang dipatuhi di sini:
 *  - Hasilnya hanya untuk ditampilkan. Tidak disimpan ke database atau dianalisis.
 *  - Akun privat, akun berbatas usia, Story, dan akun yang mematikan embed
 *    tidak didukung. Dalam kasus itu aplikasi menampilkan kartu tautan biasa.
 *
 * Dokumentasi: https://developers.facebook.com/documentation/instagram-platform/oembed
 * Sejak 15 Juni 2026 endpoint ini boleh dipanggil tanpa access token.
 */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

const META_OEMBED_ENDPOINT = 'https://graph.facebook.com/v25.0/instagram_oembed';

/**
 * Mengembalikan HTML embed resmi, atau null bila tidak tersedia.
 * $postUrl harus sudah lolos normalize_instagram_url().
 */
function fetch_instagram_embed(string $postUrl): ?string
{
    if (!INSTAGRAM_OEMBED_ENABLED || !function_exists('curl_init')) {
        return null;
    }

    $curl = curl_init(META_OEMBED_ENDPOINT . '?' . http_build_query([
        'url'        => $postUrl,
        'omitscript' => 'true', // skrip embed.js dimuat terpisah oleh instagram-embed.js
        'maxwidth'   => 480,
    ]));
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($body === false || $status !== 200) {
        error_log('[quiz-battle] Meta oEmbed gagal: HTTP ' . $status . ' ' . curl_error($curl));

        return null;
    }

    return parse_instagram_embed((string) $body);
}

/** Hanya menerima jawaban yang memang berupa embed Instagram. */
function parse_instagram_embed(string $json): ?string
{
    $data = json_decode($json, true);
    $html = is_array($data) ? ($data['html'] ?? null) : null;
    if (!is_string($html) || !str_contains($html, 'instagram-media') || stripos($html, '<script') !== false) {
        return null;
    }

    return $html;
}
