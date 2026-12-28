<?php
/**
 * GET ?session_id= - polling layar guru.
 * Layar ini biasanya diproyeksikan ke kelas, jadi kunci jawaban juga
 * tidak dikirim ke sini sebelum soal ditutup.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';
require __DIR__ . '/../includes/race.php';

require_method('GET');
$user = require_teacher_api();
$sessionId = (int) find_own_session(input_id($_GET, 'session_id'), (int) $user['id'])['id'];
$session = settle_session($sessionId);
$position = (int) $session['current_position'];
$status = $session['status'];

$stmt = db()->prepare(
    "SELECT p.id, p.name, p.last_seen_at > DATE_SUB(NOW(), INTERVAL 20 SECOND) AS online,
            COALESCE(a.is_answered, 0) AS answered
     FROM game_participants p
     LEFT JOIN game_questions q ON q.session_id = p.session_id AND q.position = ?
     LEFT JOIN participant_answers a ON a.participant_id = p.id AND a.game_question_id = q.id
     WHERE p.session_id = ? AND p.status = 'active' ORDER BY p.id"
);
$stmt->execute([$position, $sessionId]);
$avatars = session_avatars($sessionId);
$participants = array_map(static fn ($p) => [
    'id' => (int) $p['id'], 'name' => $p['name'], 'online' => (bool) $p['online'], 'answered' => (bool) $p['answered'],
    'avatar' => avatar_of($avatars, (int) $p['id']),
], $stmt->fetchAll());

$data = [
    'ok'           => true,
    'status'       => $status,
    'version'      => (int) $session['state_version'],
    'position'     => $position,
    'total'        => (int) $session['total_questions'],
    'poll_ms'      => $status === 'question' ? 1000 : poll_interval($status),
    'participants' => $participants,
    'answered'     => count(array_filter($participants, static fn ($p) => $p['answered'])),
    'options'      => [
        'auto_advance'    => (bool) $session['auto_advance'],
        'is_locked'       => (bool) $session['is_locked'],
        'allow_late_join' => (bool) $session['allow_late_join'],
    ],
];

if ($status === 'question' || $status === 'reveal') {
    $data += timing_info($session);
    $question = fetch_game_question($sessionId, $position);
    $isText = $question['answer_mode'] === 'text';
    if ($status === 'reveal' || $data['starts_in'] === 0) {
        $data['question'] = [
            'label'    => QUESTION_TYPES[$question['type']],
            'mode'     => $isText ? 'text' : ($question['type'] === 'multiple_answer' ? 'multi' : 'single'),
            'text'     => $question['question_text'],
            'image'    => image_url($question['image']),
            'options'  => $isText ? [] : array_column($question['options'], 'text'),
            'points'   => (int) $question['points'],
            'duration' => (int) $question['duration_seconds'] * 1000,
        ];
    }

    if ($status === 'reveal') {
        $stmt = db()->prepare('SELECT answer_json, is_correct FROM participant_answers WHERE game_question_id = ? AND is_answered = 1');
        $stmt->execute([$question['id']]);
        $votes = array_fill(0, count($question['options']), 0);
        $correctTotal = 0;
        foreach ($stmt as $row) {
            $correctTotal += (int) $row['is_correct'];
            if (!$isText) {
                foreach (json_decode($row['answer_json'], true) as $index) {
                    $votes[$index]++;
                }
            }
        }
        $data['result'] = [
            'correct_options' => $isText ? [] : array_keys(array_filter($question['options'], static fn ($o) => $o['correct'])),
            'correct_text'    => $isText ? implode(' / ', array_column($question['options'], 'text')) : null,
            'votes'           => $isText ? [] : $votes,
            'correct_total'   => $correctTotal,
            'explanation'     => (string) $question['explanation'],
        ];
        $data['leaderboard'] = array_slice(leaderboard_rows(rank_participants($sessionId)), 0, 10);
        $data['race'] = race_runners($session);
        $data['reveal_left'] = $session['auto_advance']
            ? max(0, (int) $session['reveal_started_ms'] + GAME_AUTO_REVEAL_MS - now_ms())
            : null;
    }
}

json_response($data);
