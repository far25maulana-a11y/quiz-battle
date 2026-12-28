<?php
/** Dimuat paling awal oleh setiap file di folder api/. Semua jawabannya JSON. */
declare(strict_types=1);

const IS_API = true;

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/student.php';

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        throw new UserError('Metode request tidak didukung.', 'method', 405);
    }
}

/** Membaca body JSON dari fetch(). */
function json_input(int $maxBytes = 20000): array
{
    $data = json_decode((string) file_get_contents('php://input', false, null, 0, $maxBytes), true);
    if (!is_array($data)) {
        throw new UserError('Data yang dikirim tidak terbaca.', 'bad_json', 400);
    }

    return $data;
}

/** Penjaga API guru: login, token CSRF untuk POST, lalu session segera dilepas. */
function require_teacher_api(): array
{
    if (is_post()) {
        require_csrf();
    } else {
        start_session(readOnly: true);
    }
    $user = require_login();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    return $user;
}

/** Jeda polling yang disarankan server untuk tiap tahap (milidetik). */
function poll_interval(string $status): int
{
    return ['waiting' => 2000, 'question' => 1500, 'reveal' => 1500][$status] ?? 0; // 0 = berhenti
}

/** Sisa waktu relatif, supaya jam HP siswa yang meleset tidak berpengaruh. */
function timing_info(array $session): array
{
    $now = now_ms();

    return [
        'starts_in' => max(0, (int) $session['question_starts_ms'] - $now),
        'ends_in'   => max(0, (int) $session['question_ends_ms'] - $now),
    ];
}
