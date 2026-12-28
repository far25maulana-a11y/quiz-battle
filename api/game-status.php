<?php
/**
 * GET - polling siswa. Ringan: tanpa isi soal dan tanpa skor berjalan.
 * Skor baru dibuka setelah soal ditutup, lewat get-question.php.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

require_method('GET');
$participant = require_participant();
touch_participant($participant);
$session = settle_session((int) $participant['session_id']);

$data = [
    'ok'       => true,
    'status'   => $session['status'],
    'version'  => (int) $session['state_version'],
    'position' => (int) $session['current_position'],
    'total'    => (int) $session['total_questions'],
    'poll_ms'  => poll_interval($session['status']),
];

if ($session['status'] === 'waiting') {
    $stmt = db()->prepare("SELECT name FROM game_participants WHERE session_id = ? AND status = 'active' ORDER BY id DESC LIMIT 60");
    $stmt->execute([$session['id']]);
    $data['names'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $count = db()->prepare("SELECT COUNT(*) FROM game_participants WHERE session_id = ? AND status = 'active'");
    $count->execute([$session['id']]);
    $data['participants'] = (int) $count->fetchColumn();
} elseif ($session['status'] === 'question') {
    $data += timing_info($session);
}

json_response($data);
