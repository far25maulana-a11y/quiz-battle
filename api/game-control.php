<?php
/**
 * POST {session_id, action, ...} - kendali guru selama pertandingan.
 *   close   tutup soal sekarang        next    lanjut ke soal berikutnya / hasil akhir
 *   finish  akhiri pertandingan        cancel  batalkan ruang tunggu
 *   set     ubah opsi (auto_advance, is_locked, allow_late_join)
 *   kick    keluarkan peserta          instagram  ganti postingan target
 */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

require_method('POST');
$user = require_teacher_api();
$input = json_input();
$session = find_own_session(input_id($input, 'session_id'), (int) $user['id']);
$sessionId = (int) $session['id'];
// Posisi yang dilihat guru saat menekan tombol. Klik ganda jadi tidak melompati soal.
$position = input_int($input, 'position', 0, 65535, 0);

switch ($input['action'] ?? '') {
    case 'close':
        if ($session['status'] === 'question' && now_ms() < (int) $session['question_starts_ms']) {
            throw new UserError('Tunggu sampai soal terbuka.', 'too_early', 409);
        }
        close_question($sessionId, $position);
        break;

    case 'next':
        advance_game($sessionId, $position);
        break;

    case 'finish':
        finish_game($sessionId);
        log_activity('akhiri_permainan', $session['quiz_title'], (int) $user['id'], $sessionId);
        break;

    case 'cancel':
        cancel_game($sessionId);
        log_activity('batalkan_permainan', $session['quiz_title'], (int) $user['id'], $sessionId);
        break;

    case 'set':
        $column = $input['option'] ?? '';
        if (!in_array($column, ['auto_advance', 'is_locked', 'allow_late_join'], true)) {
            throw new UserError('Pengaturan tidak dikenal.');
        }
        db()->prepare("UPDATE game_sessions SET {$column} = ? WHERE id = ?")->execute([empty($input['value']) ? 0 : 1, $sessionId]);
        break;

    case 'kick':
        kick_participant($sessionId, input_id($input, 'participant_id'));
        break;

    case 'instagram':
        $targetId = input_id($input, 'target_id') ?: null;
        if ($targetId !== null) {
            $stmt = db()->prepare('SELECT 1 FROM instagram_targets WHERE id = ? AND user_id = ?');
            $stmt->execute([$targetId, $user['id']]);
            $stmt->fetchColumn() ?: throw new UserError('Postingan itu tidak ada di daftar Anda.', 'not_found', 404);
        }
        db()->prepare('UPDATE game_sessions SET instagram_target_id = ? WHERE id = ?')->execute([$targetId, $sessionId]);
        break;

    default:
        throw new UserError('Perintah tidak dikenal.');
}

json_response(['ok' => true]);
