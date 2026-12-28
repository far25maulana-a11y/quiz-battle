<?php
/**
 * GET - pratinjau resmi postingan.
 * Guru: ?target_id=...   Siswa: tanpa parameter (postingan permainannya sendiri).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';
require __DIR__ . '/../includes/instagram.php';
require __DIR__ . '/../includes/meta_oembed.php';

require_method('GET');
if (isset($_GET['target_id'])) {
    $user = require_teacher_api();
    $target = find_instagram_target(input_id($_GET, 'target_id'));
    if ($target !== null && (int) $target['user_id'] !== (int) $user['id']) {
        $target = null;
    }
} else {
    $session = fetch_session((int) require_participant()['session_id']);
    $target = $session['status'] === 'finished' ? find_instagram_target((int) $session['instagram_target_id']) : null;
}
if ($target === null) {
    throw new UserError('Postingan tidak ditemukan.', 'not_found', 404);
}

$html = fetch_instagram_embed($target['post_url']);
json_response(['ok' => true, 'available' => $html !== null, 'html' => $html]);
