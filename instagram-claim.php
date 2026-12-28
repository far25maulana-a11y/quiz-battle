<?php
/**
 * POST {claimed: true|false} - siswa menandai "Saya Sudah Like".
 * Ini murni pengakuan. Tidak dicek ke Instagram dan tidak memberi poin.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

require_method('POST');
require_player_csrf();
$participant = require_participant();
$claimed = !empty(json_input()['claimed']);
$session = fetch_session((int) $participant['session_id']);
if ($session['status'] !== 'finished' || $session['instagram_target_id'] === null) {
    throw new UserError('Tidak ada postingan untuk permainan ini.', 'state', 409);
}
db()->prepare('UPDATE game_participants SET ig_like_claimed_at = ' . ($claimed ? 'NOW()' : 'NULL') . ' WHERE id = ?')
    ->execute([$participant['id']]);

json_response(['ok' => true, 'claimed' => $claimed]);
