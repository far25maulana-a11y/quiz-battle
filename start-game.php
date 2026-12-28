<?php
/** POST {session_id} - guru menekan tombol Mulai. */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

require_method('POST');
$user = require_teacher_api();
$session = find_own_session(input_id(json_input(), 'session_id'), (int) $user['id']);

start_game((int) $session['id']);
log_activity('mulai_permainan', $session['quiz_title'], (int) $user['id'], (int) $session['id']);

json_response(['ok' => true]);
