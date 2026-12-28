<?php
/**
 * GET - peringkat.
 * Guru: ?session_id=...   Siswa: tanpa parameter (memakai permainannya sendiri).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

require_method('GET');
$myId = null;
if (isset($_GET['session_id'])) {
    $user = require_teacher_api();
    $session = find_own_session(input_id($_GET, 'session_id'), (int) $user['id']);
} else {
    $participant = require_participant();
    $myId = (int) $participant['id'];
    $session = fetch_session((int) $participant['session_id']);
}

// Skor yang berubah di tengah soal akan membocorkan siapa yang menjawab benar.
if ($session['status'] === 'question') {
    json_response(['ok' => true, 'status' => 'question', 'available' => false, 'rows' => []]);
}

$ranked = rank_participants((int) $session['id']);
$rows = leaderboard_rows($ranked);
if ($myId !== null) {
    foreach ($ranked as $i => $row) {
        $rows[$i]['me'] = (int) $row['id'] === $myId;
    }
}

json_response(['ok' => true, 'status' => $session['status'], 'available' => true, 'rows' => $rows]);
