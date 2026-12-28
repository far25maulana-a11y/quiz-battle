<?php
/** POST {position, choices: [0]} atau {position, text: "..."} - mengunci jawaban siswa. */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

require_method('POST');
require_player_csrf();
$participant = require_participant();
$input = json_input();

submit_answer($participant, input_int($input, 'position', 1, 65535, 0), $input);

// Sengaja tidak memberi tahu benar atau salah: soal masih terbuka untuk siswa lain.
$session = settle_session((int) $participant['session_id']);
json_response(['ok' => true, 'locked' => true, 'status' => $session['status'], 'version' => (int) $session['state_version']]);
