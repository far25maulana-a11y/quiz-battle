<?php
/**
 * Mesin permainan: membuat pertandingan, memindahkan tahap, mengacak
 * pilihan jawaban, menilai jawaban, dan menyusun peringkat.
 *
 * Alur status:  waiting -> question -> reveal -> question -> ... -> finished
 *
 * Tidak ada proses yang berjalan di belakang layar. Setiap kali HP siswa atau
 * layar guru bertanya status, settle_session() memeriksa apakah waktu soal
 * sudah habis dan, bila perlu, memindahkan tahapnya. Baris game_sessions
 * dikunci saat perpindahan, jadi dua request bersamaan tidak bisa bentrok.
 */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/avatar.php';

function now_ms(): int
{
    return (int) floor(microtime(true) * 1000);
}

/** Menjalankan $work dalam transaksi. Deadlock (1213) dicoba ulang. */
function in_transaction(callable $work): mixed
{
    $pdo = db();
    for ($attempt = 1; ; $attempt++) {
        $pdo->beginTransaction();
        try {
            $result = $work($pdo);
            $pdo->commit();

            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($attempt < 4 && $e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1213) {
                usleep(random_int(5, 30) * 1000);
                continue;
            }
            throw $e;
        }
    }
}

function is_duplicate_key(PDOException $e): bool
{
    return (int) ($e->errorInfo[1] ?? 0) === 1062;
}

function fetch_session(int $sessionId, string $lock = ''): array
{
    $stmt = db()->prepare('SELECT * FROM game_sessions WHERE id = ? ' . $lock);
    $stmt->execute([$sessionId]);

    return $stmt->fetch() ?: throw new UserError('Permainan tidak ditemukan.', 'not_found', 404);
}

// ---------------------------------------------------------------------
// Membuat dan memulai pertandingan
// ---------------------------------------------------------------------

/** Memeriksa apakah sebuah soal sudah lengkap untuk dimainkan. */
function question_problem(array $question, array $options): ?string
{
    $correct = count(array_filter($options, static fn ($o) => (bool) $o['is_correct']));
    if ($question['type'] === 'image_guess' && !$question['image']) {
        return 'gambar belum ada';
    }
    if ($question['answer_mode'] === 'text') {
        return $correct > 0 ? null : 'jawaban yang diterima belum diisi';
    }

    return match (true) {
        count($options) < 2 => 'pilihan jawaban kurang dari dua',
        $correct === 0      => 'kunci jawaban belum dipilih',
        $correct === count($options) => 'semua pilihan ditandai benar',
        default => null,
    };
}

/** Semua soal sebuah kuis beserta pilihannya, urut posisi. */
function load_quiz_questions(int $quizId): array
{
    $stmt = db()->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY position, id');
    $stmt->execute([$quizId]);
    $questions = [];
    foreach ($stmt as $row) {
        $questions[$row['id']] = $row + ['options' => []];
    }
    $stmt = db()->prepare(
        'SELECT o.* FROM question_options o JOIN questions q ON q.id = o.question_id
         WHERE q.quiz_id = ? ORDER BY o.position, o.id'
    );
    $stmt->execute([$quizId]);
    foreach ($stmt as $row) {
        $questions[$row['question_id']]['options'][] = $row;
    }

    return array_values($questions);
}

/** Melempar UserError yang menyebut nomor soal bila kuis belum siap. */
function assert_quiz_playable(array $questions): void
{
    if (!$questions) {
        throw new UserError('Kuis ini belum punya soal. Tambahkan minimal satu soal dulu.');
    }
    foreach ($questions as $i => $question) {
        $problem = question_problem($question, $question['options']);
        if ($problem !== null) {
            throw new UserError('Soal nomor ' . ($i + 1) . ' belum siap: ' . $problem . '.');
        }
    }
}

/** Membuka ruang tunggu baru untuk sebuah kuis. Mengembalikan id permainan. */
function create_game_session(array $quiz, int $userId): int
{
    $questions = load_quiz_questions((int) $quiz['id']);
    assert_quiz_playable($questions);
    $total = min(count($questions), (int) ($quiz['question_limit'] ?? count($questions)));

    $targetId = $quiz['instagram_target_id'];
    if ($targetId === null) {
        $stmt = db()->prepare('SELECT id FROM instagram_targets WHERE user_id = ? AND is_default = 1 LIMIT 1');
        $stmt->execute([$userId]);
        $targetId = $stmt->fetchColumn() ?: null;
    }

    $insert = db()->prepare(
        'INSERT INTO game_sessions
            (quiz_id, user_id, quiz_title, code, total_questions, shuffle_seed, shuffle_options, wrong_penalty,
             speed_bonus_enabled, speed_bonus_max, win_title, win_message, win_champion_text, instagram_target_id, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . GAME_CODE_HOURS . ' HOUR))'
    );
    for ($attempt = 1; ; $attempt++) {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            $insert->execute([
                $quiz['id'], $userId, $quiz['title'], $code, $total, bin2hex(random_bytes(16)),
                $quiz['shuffle_options'], $quiz['wrong_penalty'], $quiz['speed_bonus_enabled'], $quiz['speed_bonus_max'],
                $quiz['win_title'], $quiz['win_message'], $quiz['win_champion_text'], $targetId,
            ]);
            break;
        } catch (PDOException $e) {
            if ($attempt >= 10 || !is_duplicate_key($e)) {
                throw $e; // kode sudah pernah dipakai: coba kode lain, maksimal 10 kali
            }
        }
    }
    $sessionId = (int) db()->lastInsertId();
    log_activity('buat_permainan', $quiz['title'] . ' (kode ' . $code . ')', $userId, $sessionId);

    return $sessionId;
}

/** Tombol "Mulai": menyalin soal ke pertandingan ini lalu membuka soal pertama. */
function start_game(int $sessionId): void
{
    in_transaction(static function (PDO $pdo) use ($sessionId): void {
        $session = fetch_session($sessionId, 'FOR UPDATE');
        if ($session['status'] !== 'waiting') {
            throw new UserError('Permainan ini sudah dimulai.', 'state', 409);
        }
        $count = $pdo->prepare("SELECT COUNT(*) FROM game_participants WHERE session_id = ? AND status = 'active'");
        $count->execute([$sessionId]);
        if ((int) $count->fetchColumn() === 0) {
            throw new UserError('Belum ada siswa yang bergabung.', 'empty', 409);
        }

        $stmt = $pdo->prepare('SELECT * FROM quizzes WHERE id = ?');
        $stmt->execute([$session['quiz_id']]);
        $quiz = $stmt->fetch() ?: throw new UserError('Kuisnya sudah dihapus. Batalkan permainan ini.', 'state', 409);

        $questions = load_quiz_questions((int) $quiz['id']);
        assert_quiz_playable($questions);
        if ($quiz['shuffle_questions']) {
            shuffle_secure($questions);
        }
        if ($quiz['question_limit'] !== null) {
            $questions = array_slice($questions, 0, (int) $quiz['question_limit']);
        }

        $insert = $pdo->prepare(
            'INSERT INTO game_questions
                (session_id, question_id, position, type, answer_mode, question_text, image, explanation, options_json, duration_seconds, points)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($questions as $i => $q) {
            $options = array_map(
                static fn ($o) => ['text' => $o['option_text'], 'correct' => (bool) $o['is_correct']],
                $q['options']
            );
            $insert->execute([
                $sessionId, $q['id'], $i + 1, $q['type'], $q['answer_mode'], $q['question_text'], $q['image'],
                $q['explanation'], json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $q['duration_seconds'], $q['points'],
            ]);
        }

        // Aturan terbaru dari kuis berlaku sejak tombol Mulai ditekan.
        $pdo->prepare(
            'UPDATE game_sessions SET quiz_title = ?, total_questions = ?, shuffle_options = ?, wrong_penalty = ?,
                speed_bonus_enabled = ?, speed_bonus_max = ?, win_title = ?, win_message = ?, win_champion_text = ?, started_at = NOW()
             WHERE id = ?'
        )->execute([
            $quiz['title'], count($questions), $quiz['shuffle_options'], $quiz['wrong_penalty'], $quiz['speed_bonus_enabled'],
            $quiz['speed_bonus_max'], $quiz['win_title'], $quiz['win_message'], $quiz['win_champion_text'], $sessionId,
        ]);
        open_question($pdo, $sessionId, 1, (int) $questions[0]['duration_seconds']);
    });
}

/** Fisher-Yates dengan random_int (acak yang tidak bisa ditebak). */
function shuffle_secure(array &$items): void
{
    for ($i = count($items) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
    }
}

// ---------------------------------------------------------------------
// Perpindahan tahap
// ---------------------------------------------------------------------

function open_question(PDO $pdo, int $sessionId, int $position, int $durationSeconds): void
{
    $starts = now_ms() + GAME_COUNTDOWN_MS;
    $pdo->prepare(
        "UPDATE game_sessions SET status = 'question', current_position = ?, question_starts_ms = ?, question_ends_ms = ?,
            reveal_started_ms = NULL, state_version = state_version + 1 WHERE id = ?"
    )->execute([$position, $starts, $starts + $durationSeconds * 1000, $sessionId]);
}

/** Menutup soal: siswa yang belum menjawab dicatat "tidak menjawab". */
function close_question(int $sessionId, int $position): void
{
    in_transaction(static function (PDO $pdo) use ($sessionId, $position): void {
        $session = fetch_session($sessionId, 'FOR UPDATE');
        if ($session['status'] !== 'question' || (int) $session['current_position'] !== $position) {
            return; // request lain sudah menutupnya
        }
        $question = fetch_game_question($sessionId, $position);
        record_missing_answers($pdo, $sessionId, [$question]);
        $pdo->prepare(
            "UPDATE game_sessions SET status = 'reveal', reveal_started_ms = ?, state_version = state_version + 1 WHERE id = ?"
        )->execute([now_ms(), $sessionId]);
    });
}

/** Menulis baris "tidak menjawab" agar statistik dan waktu tiap siswa lengkap. */
function record_missing_answers(PDO $pdo, int $sessionId, array $questions, ?int $participantId = null): void
{
    foreach ($questions as $question) {
        $durationMs = (int) $question['duration_seconds'] * 1000;
        $only = $participantId === null ? '' : ' AND p.id = ' . $participantId;
        $missing = $pdo->prepare(
            "SELECT p.id FROM game_participants p
             LEFT JOIN participant_answers a ON a.participant_id = p.id AND a.game_question_id = ?
             WHERE p.session_id = ? AND p.status = 'active' AND a.id IS NULL{$only}"
        );
        $missing->execute([$question['id'], $sessionId]);
        $insert = $pdo->prepare(
            'INSERT INTO participant_answers (session_id, participant_id, game_question_id, answer_json, is_answered, response_time_ms)
             VALUES (?, ?, ?, NULL, 0, ?)'
        );
        $addTime = $pdo->prepare('UPDATE game_participants SET total_time_ms = total_time_ms + ? WHERE id = ?');
        foreach ($missing->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $insert->execute([$sessionId, $id, $question['id'], $durationMs]);
            $addTime->execute([$durationMs, $id]);
        }
    }
}

/** Dari papan skor ke soal berikutnya, atau ke hasil akhir bila soal habis. */
function advance_game(int $sessionId, int $position): void
{
    in_transaction(static function (PDO $pdo) use ($sessionId, $position): void {
        $session = fetch_session($sessionId, 'FOR UPDATE');
        if ($session['status'] !== 'reveal' || (int) $session['current_position'] !== $position) {
            return;
        }
        if ($position >= (int) $session['total_questions']) {
            finalize_results($pdo, $session);

            return;
        }
        $next = fetch_game_question($sessionId, $position + 1);
        open_question($pdo, $sessionId, $position + 1, (int) $next['duration_seconds']);
    });
}

/** Tombol "Akhiri": soal yang sedang tampil ditutup, sisanya tidak dihitung. */
function finish_game(int $sessionId): void
{
    $session = fetch_session($sessionId);
    if ($session['status'] === 'question') {
        close_question($sessionId, (int) $session['current_position']);
    }
    in_transaction(static function (PDO $pdo) use ($sessionId): void {
        $session = fetch_session($sessionId, 'FOR UPDATE');
        if ($session['status'] === 'reveal') {
            finalize_results($pdo, $session);
        } elseif ($session['status'] === 'question') {
            throw new UserError('Soal baru saja berganti. Tekan Akhiri sekali lagi.', 'state', 409);
        }
    });
}

function cancel_game(int $sessionId): void
{
    db()->prepare(
        "UPDATE game_sessions SET status = 'cancelled', finished_at = NOW(), state_version = state_version + 1
         WHERE id = ? AND status = 'waiting'"
    )->execute([$sessionId]);
}

function finalize_results(PDO $pdo, array $session): void
{
    $sessionId = (int) $session['id'];
    $played = (int) $session['current_position'];
    $insert = $pdo->prepare(
        'INSERT INTO game_results
            (session_id, participant_id, final_rank, score, correct_count, wrong_count, unanswered_count, total_time_ms, accuracy)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (rank_participants($sessionId) as $row) {
        $correct = (int) $row['correct_count'];
        $wrong = (int) $row['wrong_count'];
        $insert->execute([
            $sessionId, $row['id'], $row['rank'], $row['score'], $correct, $wrong,
            max(0, $played - $correct - $wrong), $row['total_time_ms'], $played ? round($correct / $played * 100, 2) : 0,
        ]);
    }
    $pdo->prepare(
        "UPDATE game_sessions SET status = 'finished', finished_at = NOW(), total_questions = ?, state_version = state_version + 1 WHERE id = ?"
    )->execute([$played, $sessionId]);
    $pdo->prepare('DELETE FROM game_questions WHERE session_id = ? AND position > ?')->execute([$sessionId, $played]);
}

/**
 * Dipanggil setiap polling. Mengembalikan keadaan terbaru setelah
 * perpindahan otomatis (waktu habis, semua sudah menjawab, lanjut otomatis).
 */
function settle_session(int $sessionId): array
{
    $session = fetch_session($sessionId);
    $position = (int) $session['current_position'];
    $now = now_ms();

    // Permainan yang ditinggalkan guru ditutup, supaya HP siswa berhenti polling.
    if (in_array($session['status'], ['waiting', 'question', 'reveal'], true) && strtotime($session['expires_at']) < time()) {
        $session['status'] === 'waiting' ? cancel_game($sessionId) : finish_game($sessionId);

        return fetch_session($sessionId);
    }

    if ($session['status'] === 'question') {
        $timeUp = $now > (int) $session['question_ends_ms'] + GAME_ANSWER_GRACE_MS;
        if ($timeUp || ($now > (int) $session['question_starts_ms'] && everyone_answered($sessionId, $position))) {
            close_question($sessionId, $position);

            return fetch_session($sessionId);
        }
    } elseif ($session['status'] === 'reveal' && $session['auto_advance']
        && $now > (int) $session['reveal_started_ms'] + GAME_AUTO_REVEAL_MS) {
        advance_game($sessionId, $position);

        return fetch_session($sessionId);
    }

    return $session;
}

/** Siswa yang HP-nya terputus lebih dari 20 detik tidak ditunggu. */
function everyone_answered(int $sessionId, int $position): bool
{
    $stmt = db()->prepare(
        "SELECT COUNT(a.id) AS answered,
                SUM(a.id IS NULL AND p.last_seen_at > DATE_SUB(NOW(), INTERVAL 20 SECOND)) AS pending
         FROM game_participants p
         JOIN game_questions q ON q.session_id = p.session_id AND q.position = ?
         LEFT JOIN participant_answers a ON a.participant_id = p.id AND a.game_question_id = q.id
         WHERE p.session_id = ? AND p.status = 'active'"
    );
    $stmt->execute([$position, $sessionId]);
    $row = $stmt->fetch();

    return (int) $row['answered'] > 0 && (int) $row['pending'] === 0;
}

/** Menutup permainan yang ditinggalkan melewati masa berlaku kodenya. */
function expire_old_sessions(int $userId): void
{
    db()->prepare(
        "UPDATE game_sessions SET status = 'cancelled', finished_at = NOW(), state_version = state_version + 1
         WHERE user_id = ? AND status = 'waiting' AND expires_at < NOW()"
    )->execute([$userId]);
    $stmt = db()->prepare("SELECT id FROM game_sessions WHERE user_id = ? AND status IN ('question','reveal') AND expires_at < NOW()");
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
        finish_game((int) $id);
    }
}

// ---------------------------------------------------------------------
// Pengacakan posisi pilihan jawaban
// ---------------------------------------------------------------------

/**
 * Bilangan acak 0..$max yang selalu sama untuk kunci yang sama.
 * Dengan begitu urutan tidak berubah saat siswa memuat ulang halaman,
 * tetapi tidak bisa ditebak tanpa shuffle_seed yang hanya ada di server.
 */
function seeded_int(string $seed, string $key, int $max): int
{
    if ($max <= 0) {
        return 0;
    }
    $range = $max + 1;
    $limit = intdiv(0x100000000, $range) * $range;
    for ($try = 0; ; $try++) {
        $number = hexdec(substr(hash_hmac('sha256', $key . '|' . $try, $seed), 0, 8));
        if ($number < $limit) {
            return $number % $range;
        }
    }
}

/**
 * Menentukan urutan pilihan untuk satu siswa di semua soal sampai $upTo.
 *
 * Hasil: [posisi soal => [indeks opsi asli, ...]] sesuai urutan tampil.
 *
 * Aturannya:
 *  1. Tiap siswa mendapat urutan sendiri, jadi menyontek posisi tidak berguna.
 *  2. Tempat jawaban benar diundi lebih dulu. Tempat yang sudah dua kali
 *     berturut-turut, atau sudah jauh lebih sering dipakai, tidak ikut diundi.
 *  3. Pilihan lain diacak dengan Fisher-Yates ke tempat yang tersisa.
 */
function option_orders(array $questions, string $seed, int $participantId, bool $shuffle, int $upTo): array
{
    $orders = [];
    $history = []; // jumlah opsi => daftar tempat jawaban benar sebelumnya

    foreach ($questions as $question) {
        $position = (int) $question['position'];
        if ($position > $upTo) {
            break;
        }
        $options = $question['options'];
        $n = count($options);
        if ($question['answer_mode'] === 'text' || !$shuffle || $n < 2) {
            $orders[$position] = range(0, max(0, $n - 1));
            continue;
        }

        $key = $participantId . '|' . $position;
        $correct = array_keys(array_filter($options, static fn ($o) => $o['correct']));
        $anchor = $correct[seeded_int($seed, $key . '|kunci', count($correct) - 1)];

        $past = $history[$n] ?? [];
        $slots = array_values(array_filter(range(0, $n - 1), static fn ($slot) => slot_allowed($slot, $n, $past)));
        $slots = $slots ?: range(0, $n - 1);
        $slot = $slots[seeded_int($seed, $key . '|tempat', count($slots) - 1)];
        $history[$n][] = $slot;

        $others = array_values(array_diff(range(0, $n - 1), [$anchor]));
        for ($i = count($others) - 1; $i > 0; $i--) {
            $j = seeded_int($seed, $key . '|acak' . $i, $i);
            [$others[$i], $others[$j]] = [$others[$j], $others[$i]];
        }
        array_splice($others, $slot, 0, [$anchor]);
        $orders[$position] = $others;
    }

    return $orders;
}

function slot_allowed(int $slot, int $optionCount, array $past): bool
{
    // Dua pilihan (benar/salah) diberi batas lebih longgar. Kalau terlalu
    // ketat, siswa bisa menebak jawaban dari tempat sebelumnya.
    $maxRun = $optionCount === 2 ? 4 : 2;
    $recent = array_slice($past, -$maxRun);
    if (count($recent) === $maxRun && array_unique($recent) === [$slot]) {
        return false;
    }
    $used = count(array_keys($past, $slot, true));

    return $used <= intdiv(count($past), $optionCount) + 1;
}

// ---------------------------------------------------------------------
// Membaca soal pertandingan
// ---------------------------------------------------------------------

function decode_game_question(array $row): array
{
    $row['options'] = json_decode($row['options_json'], true, 8, JSON_THROW_ON_ERROR);
    unset($row['options_json']);

    return $row;
}

function fetch_game_question(int $sessionId, int $position): array
{
    $stmt = db()->prepare('SELECT * FROM game_questions WHERE session_id = ? AND position = ?');
    $stmt->execute([$sessionId, $position]);
    $row = $stmt->fetch() ?: throw new UserError('Soal tidak ditemukan.', 'not_found', 404);

    return decode_game_question($row);
}

function fetch_game_questions(int $sessionId, int $upTo = PHP_INT_MAX): array
{
    $stmt = db()->prepare('SELECT * FROM game_questions WHERE session_id = ? AND position <= ? ORDER BY position');
    $stmt->execute([$sessionId, $upTo]);

    return array_map(decode_game_question(...), $stmt->fetchAll());
}

/** Urutan pilihan untuk satu siswa pada satu soal. */
function participant_option_order(array $session, int $participantId, int $position): array
{
    $questions = fetch_game_questions((int) $session['id'], $position);

    return option_orders($questions, $session['shuffle_seed'], $participantId, (bool) $session['shuffle_options'], $position)[$position];
}

// ---------------------------------------------------------------------
// Penilaian
// ---------------------------------------------------------------------

/** Menyamakan bentuk tulisan: huruf kecil, spasi rapi, tanpa tanda baca di ujung. */
function normalize_text_answer(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $text = (string) preg_replace('/\s+/u', ' ', $text);

    return trim((string) preg_replace('/^[\s.,!?;:"\'`]+|[\s.,!?;:"\'`]+$/u', '', $text));
}

/** $answer berisi daftar indeks opsi asli, atau teks untuk soal mengetik. */
function is_answer_correct(array $question, array|string $answer): bool
{
    if ($question['answer_mode'] === 'text') {
        $given = normalize_text_answer((string) $answer);
        foreach ($question['options'] as $option) {
            if ($given !== '' && $given === normalize_text_answer($option['text'])) {
                return true;
            }
        }

        return false;
    }
    $correct = array_keys(array_filter($question['options'], static fn ($o) => $o['correct']));
    sort($answer);

    return $answer === $correct; // semua yang benar dipilih, tidak lebih dan tidak kurang
}

/** Rumus nilai. Bonus penuh untuk jawaban seketika, turun sampai nol saat waktu habis. */
function calculate_points(array $session, array $question, bool $isCorrect, int $elapsedMs): array
{
    if (!$isCorrect) {
        return ['base' => -(int) $session['wrong_penalty'], 'bonus' => 0];
    }
    $durationMs = (int) $question['duration_seconds'] * 1000;
    $left = max(0, $durationMs - $elapsedMs) / $durationMs;

    return [
        'base'  => (int) $question['points'],
        'bonus' => $session['speed_bonus_enabled'] ? (int) round((int) $session['speed_bonus_max'] * $left) : 0,
    ];
}

/**
 * Menyimpan dan menilai jawaban siswa.
 * $input: ['choices' => [nomor tempat yang diketuk]] atau ['text' => '...'].
 */
function submit_answer(array $participant, int $position, array $input): void
{
    $participantId = (int) $participant['id'];
    $sessionId = (int) $participant['session_id'];
    $receivedAt = now_ms();

    try {
        in_transaction(static function (PDO $pdo) use ($participantId, $sessionId, $position, $input, $receivedAt): void {
            // Kunci bersama: banyak siswa boleh menjawab serentak, tetapi soal
            // tidak bisa ditutup di tengah proses penyimpanan jawaban.
            $session = fetch_session($sessionId, 'LOCK IN SHARE MODE');
            if ($session['status'] !== 'question' || (int) $session['current_position'] !== $position
                || $receivedAt > (int) $session['question_ends_ms'] + GAME_ANSWER_GRACE_MS) {
                throw new UserError('Waktu untuk soal ini sudah habis.', 'closed', 409);
            }
            if ($receivedAt < (int) $session['question_starts_ms']) {
                throw new UserError('Soal belum dibuka.', 'too_early', 409);
            }

            $question = fetch_game_question($sessionId, $position);
            $answer = read_answer_input($session, $question, $participantId, $position, $input);

            $durationMs = (int) $question['duration_seconds'] * 1000;
            $elapsed = min($durationMs, $receivedAt - (int) $session['question_starts_ms']);
            $isCorrect = is_answer_correct($question, $answer);
            $points = calculate_points($session, $question, $isCorrect, $elapsed);

            $stmt = $pdo->prepare('SELECT score, status FROM game_participants WHERE id = ? FOR UPDATE');
            $stmt->execute([$participantId]);
            $current = $stmt->fetch();
            if (!$current || $current['status'] !== 'active') {
                throw new UserError('Kamu sudah dikeluarkan dari permainan ini.', 'kicked', 403);
            }
            // Pengurangan poin tidak membuat skor turun di bawah nol.
            $awarded = max(-(int) $current['score'], $points['base'] + $points['bonus']);

            $pdo->prepare(
                'INSERT INTO participant_answers
                    (session_id, participant_id, game_question_id, answer_json, is_correct, base_points, bonus_points, points_awarded, response_time_ms)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $sessionId, $participantId, $question['id'], json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                (int) $isCorrect, $points['base'], $points['bonus'], $awarded, $elapsed,
            ]);
            $pdo->prepare(
                'UPDATE game_participants SET score = score + ?, correct_count = correct_count + ?, wrong_count = wrong_count + ?,
                    total_time_ms = total_time_ms + ?, last_seen_at = NOW() WHERE id = ?'
            )->execute([$awarded, (int) $isCorrect, (int) !$isCorrect, $elapsed, $participantId]);
        });
    } catch (PDOException $e) {
        if (is_duplicate_key($e)) {
            throw new UserError('Jawabanmu untuk soal ini sudah terkunci.', 'already_answered', 409);
        }
        throw $e;
    }
}

/** Memeriksa bentuk jawaban dan menerjemahkan tempat yang diketuk ke opsi asli. */
function read_answer_input(array $session, array $question, int $participantId, int $position, array $input): array|string
{
    if ($question['answer_mode'] === 'text') {
        $text = input_text($input, 'text', 200);
        if ($text === '') {
            throw new UserError('Tulis jawabanmu dulu.', 'empty');
        }

        return $text;
    }

    $slots = $input['choices'] ?? null;
    if (!is_array($slots) || !$slots) {
        throw new UserError('Pilih jawabanmu dulu.', 'empty');
    }
    $order = participant_option_order($session, $participantId, $position);
    $chosen = [];
    foreach ($slots as $slot) {
        if (!is_int($slot) || !isset($order[$slot])) {
            throw new UserError('Pilihan itu tidak ada.', 'invalid');
        }
        $chosen[$order[$slot]] = true;
    }
    if ($question['type'] !== 'multiple_answer' && count($chosen) > 1) {
        throw new UserError('Soal ini hanya menerima satu jawaban.', 'invalid');
    }

    return array_keys($chosen);
}

// ---------------------------------------------------------------------
// Peringkat
// ---------------------------------------------------------------------

/** Urutan juara: skor tertinggi, lalu waktu tercepat, lalu jawaban benar terbanyak. */
function rank_participants(int $sessionId): array
{
    $stmt = db()->prepare(
        "SELECT id, name, score, correct_count, wrong_count, total_time_ms
         FROM game_participants WHERE session_id = ? AND status = 'active'
         ORDER BY score DESC, total_time_ms ASC, correct_count DESC, id ASC"
    );
    $stmt->execute([$sessionId]);
    $rows = $stmt->fetchAll();
    foreach ($rows as $i => &$row) {
        $row['rank'] = $i + 1;
    }

    return $rows;
}

/** Bentuk peringkat yang dikirim ke browser. */
function leaderboard_rows(array $ranked): array
{
    return array_map(static fn ($row) => [
        'rank'    => $row['rank'],
        'name'    => $row['name'],
        'score'   => (int) $row['score'],
        'correct' => (int) $row['correct_count'],
        'wrong'   => (int) $row['wrong_count'],
        'time'    => format_duration_ms((int) $row['total_time_ms']),
    ], $ranked);
}

/** Mengisi [NAMA] dan [SKOR] pada teks kemenangan. */
function champion_text(string $template, string $name, int $score): string
{
    return str_ireplace(['[NAMA]', '[SKOR]'], [$name, format_number($score)], $template);
}

/** Di ruang tunggu peserta dihapus; di tengah permainan ia ditandai keluar. */
function kick_participant(int $sessionId, int $participantId): void
{
    forget_photos($sessionId, $participantId);
    in_transaction(static function (PDO $pdo) use ($sessionId, $participantId): void {
        $session = fetch_session($sessionId, 'FOR UPDATE');
        $sql = $session['status'] === 'waiting'
            ? 'DELETE FROM game_participants WHERE id = ? AND session_id = ?'
            : "UPDATE game_participants SET status = 'kicked' WHERE id = ? AND session_id = ?";
        $pdo->prepare($sql)->execute([$participantId, $sessionId]);
    });
}

/** Hasil akhir satu pertandingan, urut peringkat. */
function load_results(int $sessionId): array
{
    $stmt = db()->prepare(
        'SELECT r.*, p.name, p.ig_like_claimed_at FROM game_results r
         JOIN game_participants p ON p.id = r.participant_id
         WHERE r.session_id = ? ORDER BY r.final_rank'
    );
    $stmt->execute([$sessionId]);

    return $stmt->fetchAll();
}

/** Ringkasan kelas untuk halaman juara dan laporan. */
function results_summary(array $results): array
{
    $count = count($results);

    return [
        'participants'  => $count,
        'average_score' => $count ? (int) round(array_sum(array_column($results, 'score')) / $count) : 0,
        'accuracy'      => $count ? (int) round(array_sum(array_map('floatval', array_column($results, 'accuracy'))) / $count) : 0,
        'fastest_ms'    => $count ? min(array_map('intval', array_column($results, 'total_time_ms'))) : 0,
    ];
}

/** Bentuk hasil akhir yang sama dengan papan peringkat langsung. */
function results_to_rows(array $results, ?int $myParticipantId = null): array
{
    return array_map(static fn ($r) => [
        'rank' => (int) $r['final_rank'], 'name' => $r['name'], 'score' => (int) $r['score'], 'correct' => (int) $r['correct_count'],
        'wrong' => (int) $r['wrong_count'], 'empty' => (int) $r['unanswered_count'], 'time' => format_duration_ms((int) $r['total_time_ms']),
        'me' => (int) $r['participant_id'] === $myParticipantId,
    ], $results);
}
