<?php
/** POST {code, name, character, photo} - siswa bergabung ke ruang tunggu. photo: data URL JPEG atau teks kosong. */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

require_method('POST');
require_csrf();
session_write_close();

$input = json_input(300_000); // cukup untuk foto wajah yang sudah dikecilkan browser
$participant = join_game(
    input_text($input, 'code', 10),
    input_text($input, 'name', 60),
    input_text($input, 'character', 20),
    is_string($input['photo'] ?? null) ? $input['photo'] : ''
);

json_response(['ok' => true, 'redirect' => url('student/lobby.php'), 'name' => $participant['name']]);
