<?php
/** Menyimpan, menduplikasi, dan menghapus kuis serta soalnya. */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/game_engine.php';

const MAX_OPTIONS = 6;
const MAX_QUESTIONS_PER_QUIZ = 200;

function default_quiz(): array
{
    return [
        'id' => 0, 'title' => '', 'subject' => '', 'class_level' => '', 'description' => '', 'cover_image' => null,
        'question_limit' => null, 'default_duration' => 20, 'default_points' => 100, 'wrong_penalty' => 0,
        'speed_bonus_enabled' => 1, 'speed_bonus_max' => 50, 'shuffle_questions' => 1, 'shuffle_options' => 1,
        'win_title' => 'PERTANDINGAN SELESAI!',
        'win_message' => 'Selamat kepada para pemenang! Kalian telah menunjukkan kemampuan terbaik.',
        'win_champion_text' => 'Juara pertama hari ini adalah [NAMA] dengan perolehan [SKOR] poin!',
        'instagram_target_id' => null,
    ];
}

/** Membaca form kuis. Nilai kosong pada teks kemenangan kembali ke bawaan. */
function quiz_from_input(array $input, array $quiz, int $userId): array
{
    $defaults = default_quiz();
    $quiz['title'] = input_text($input, 'title', 150);
    $quiz['subject'] = input_text($input, 'subject', 80);
    $quiz['class_level'] = input_text($input, 'class_level', 50);
    $quiz['description'] = input_text($input, 'description', 1000, true);
    $quiz['question_limit'] = input_int($input, 'question_limit', 0, MAX_QUESTIONS_PER_QUIZ, 0) ?: null;
    $quiz['default_duration'] = input_int($input, 'default_duration', 5, 300, 20);
    $quiz['default_points'] = input_int($input, 'default_points', 1, 10000, 100);
    $quiz['wrong_penalty'] = input_int($input, 'wrong_penalty', 0, 10000, 0);
    $quiz['speed_bonus_max'] = input_int($input, 'speed_bonus_max', 0, 10000, 50);
    foreach (['speed_bonus_enabled', 'shuffle_questions', 'shuffle_options'] as $flag) {
        $quiz[$flag] = empty($input[$flag]) ? 0 : 1;
    }
    $quiz['win_title'] = input_text($input, 'win_title', 100) ?: $defaults['win_title'];
    $quiz['win_message'] = input_text($input, 'win_message', 500, true) ?: $defaults['win_message'];
    $quiz['win_champion_text'] = input_text($input, 'win_champion_text', 300) ?: $defaults['win_champion_text'];

    $quiz['instagram_target_id'] = null;
    $targetId = input_id($input, 'instagram_target_id');
    if ($targetId) {
        $stmt = db()->prepare('SELECT id FROM instagram_targets WHERE id = ? AND user_id = ?');
        $stmt->execute([$targetId, $userId]);
        $quiz['instagram_target_id'] = $stmt->fetchColumn() ?: null;
    }

    return $quiz;
}

const QUIZ_COLUMNS = [
    'title', 'subject', 'class_level', 'description', 'cover_image', 'question_limit', 'default_duration', 'default_points',
    'wrong_penalty', 'speed_bonus_enabled', 'speed_bonus_max', 'shuffle_questions', 'shuffle_options',
    'win_title', 'win_message', 'win_champion_text', 'instagram_target_id',
];

function save_quiz(array $quiz, int $userId): int
{
    $values = array_map(static fn ($column) => $quiz[$column], QUIZ_COLUMNS);
    if ($quiz['id']) {
        $sets = implode(', ', array_map(static fn ($column) => "{$column} = ?", QUIZ_COLUMNS));
        db()->prepare("UPDATE quizzes SET {$sets} WHERE id = ? AND user_id = ?")->execute([...$values, $quiz['id'], $userId]);

        return (int) $quiz['id'];
    }
    $marks = implode(', ', array_fill(0, count(QUIZ_COLUMNS) + 1, '?'));
    db()->prepare('INSERT INTO quizzes (user_id, ' . implode(', ', QUIZ_COLUMNS) . ") VALUES ({$marks})")->execute([$userId, ...$values]);

    return (int) db()->lastInsertId();
}

function duplicate_quiz(array $quiz, int $userId): int
{
    return in_transaction(static function () use ($quiz, $userId): int {
        $copy = $quiz;
        $copy['id'] = 0;
        $copy['title'] = mb_substr($quiz['title'], 0, 140) . ' (salinan)';
        $newId = save_quiz($copy, $userId);
        foreach (load_quiz_questions((int) $quiz['id']) as $question) {
            insert_question($newId, $question, (int) $question['position']);
        }

        return $newId;
    });
}

function delete_quiz(array $quiz): void
{
    $stmt = db()->prepare('SELECT image FROM questions WHERE quiz_id = ? AND image IS NOT NULL');
    $stmt->execute([$quiz['id']]);
    $images = array_unique([$quiz['cover_image'], ...$stmt->fetchAll(PDO::FETCH_COLUMN)]);
    db()->prepare('DELETE FROM quizzes WHERE id = ?')->execute([$quiz['id']]);
    array_map(delete_image_if_unused(...), $images);
}

// ---------------------------------------------------------------------
// Soal
// ---------------------------------------------------------------------

/** Membaca form soal dan memeriksanya. $question['options'] ikut terisi. */
function question_from_input(array $input, array $question): array
{
    $type = is_string($input['type'] ?? null) ? $input['type'] : '';
    if (!isset(QUESTION_TYPES[$type])) {
        throw new UserError('Pilih jenis soal dulu.');
    }
    $question['type'] = $type;
    $question['question_text'] = input_text($input, 'question_text', 2000, true);
    $question['explanation'] = input_text($input, 'explanation', 2000, true) ?: null;
    $question['duration_seconds'] = input_int($input, 'duration_seconds', 5, 300, (int) $question['duration_seconds']);
    $question['points'] = input_int($input, 'points', 1, 10000, (int) $question['points']);
    $question['answer_mode'] = match ($type) {
        'short_answer' => 'text',
        'image_guess'  => ($input['answer_mode'] ?? '') === 'text' ? 'text' : 'choice',
        default        => 'choice',
    };
    $question['options'] = match (true) {
        $question['answer_mode'] === 'text' => accepted_answers_from_input($input),
        $type === 'true_false'              => true_false_from_input($input),
        default                             => options_from_input($input, $type === 'multiple_answer'),
    };

    return $question;
}

function accepted_answers_from_input(array $input): array
{
    $lines = preg_split('/\n+/', input_text($input, 'accepted_answers', 3000, true)) ?: [];
    $lines = array_slice(array_unique(array_filter(array_map(static fn ($l) => mb_substr(trim($l), 0, 200), $lines), 'strlen')), 0, 20);

    return array_map(static fn ($text) => ['option_text' => $text, 'is_correct' => 1], array_values($lines));
}

function true_false_from_input(array $input): array
{
    $answer = $input['true_false'] ?? '';

    return [
        ['option_text' => 'Benar', 'is_correct' => (int) ($answer === 'true')],
        ['option_text' => 'Salah', 'is_correct' => (int) ($answer === 'false')],
    ];
}

function options_from_input(array $input, bool $multiple): array
{
    $texts = is_array($input['options'] ?? null) ? $input['options'] : [];
    $marked = is_array($input['correct'] ?? null) ? array_map('strval', $input['correct']) : [];
    if (!$multiple) {
        $marked = array_slice($marked, 0, 1);
    }
    $options = [];
    foreach ($texts as $key => $unused) {
        $text = input_text($texts, (string) $key, 500);
        if ($text !== '') {
            $options[] = ['option_text' => $text, 'is_correct' => (int) in_array((string) $key, $marked, true)];
        } elseif (in_array((string) $key, $marked, true)) {
            throw new UserError('Pilihan yang ditandai benar masih kosong.');
        }
    }
    $lower = array_map(static fn ($o) => mb_strtolower($o['option_text']), $options);
    if (count($lower) !== count(array_unique($lower))) {
        throw new UserError('Ada dua pilihan jawaban yang sama persis.');
    }

    return array_slice($options, 0, MAX_OPTIONS);
}

function assert_question_complete(array $question): void
{
    if ($question['question_text'] === '') {
        throw new UserError('Tulis pertanyaannya dulu.');
    }
    $problem = question_problem($question, $question['options']);
    if ($problem !== null) {
        throw new UserError('Soal belum lengkap: ' . $problem . '.');
    }
}

function insert_question(int $quizId, array $question, ?int $position = null): int
{
    if ($position === null) {
        $stmt = db()->prepare('SELECT COALESCE(MAX(position), 0) + 1, COUNT(*) FROM questions WHERE quiz_id = ?');
        $stmt->execute([$quizId]);
        [$position, $count] = $stmt->fetch(PDO::FETCH_NUM);
        if ($count >= MAX_QUESTIONS_PER_QUIZ) {
            throw new UserError('Satu kuis paling banyak berisi ' . MAX_QUESTIONS_PER_QUIZ . ' soal.');
        }
    }
    db()->prepare(
        'INSERT INTO questions (quiz_id, type, answer_mode, question_text, image, explanation, duration_seconds, points, position)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $quizId, $question['type'], $question['answer_mode'], $question['question_text'], $question['image'],
        $question['explanation'], $question['duration_seconds'], $question['points'], $position,
    ]);
    $id = (int) db()->lastInsertId();
    insert_options($id, $question['options']);

    return $id;
}

function update_question(array $question): void
{
    db()->prepare(
        'UPDATE questions SET type = ?, answer_mode = ?, question_text = ?, image = ?, explanation = ?, duration_seconds = ?, points = ? WHERE id = ?'
    )->execute([
        $question['type'], $question['answer_mode'], $question['question_text'], $question['image'],
        $question['explanation'], $question['duration_seconds'], $question['points'], $question['id'],
    ]);
    db()->prepare('DELETE FROM question_options WHERE question_id = ?')->execute([$question['id']]);
    insert_options((int) $question['id'], $question['options']);
}

function insert_options(int $questionId, array $options): void
{
    $stmt = db()->prepare('INSERT INTO question_options (question_id, option_text, is_correct, position) VALUES (?, ?, ?, ?)');
    foreach (array_values($options) as $i => $option) {
        $stmt->execute([$questionId, $option['option_text'], $option['is_correct'], $i + 1]);
    }
}

function find_own_question(int $questionId, int $userId): array
{
    $stmt = db()->prepare('SELECT q.* FROM questions q JOIN quizzes z ON z.id = q.quiz_id WHERE q.id = ? AND z.user_id = ?');
    $stmt->execute([$questionId, $userId]);
    $question = $stmt->fetch() ?: throw new UserError('Soal tidak ditemukan.', 'not_found', 404);
    $stmt = db()->prepare('SELECT * FROM question_options WHERE question_id = ? ORDER BY position, id');
    $stmt->execute([$questionId]);

    return $question + ['options' => $stmt->fetchAll()];
}

/** Menukar posisi soal dengan tetangganya, lalu merapikan nomor urut. */
function move_question(array $question, int $direction): void
{
    in_transaction(static function (PDO $pdo) use ($question, $direction): void {
        $stmt = $pdo->prepare('SELECT id FROM questions WHERE quiz_id = ? ORDER BY position, id FOR UPDATE');
        $stmt->execute([$question['quiz_id']]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $from = array_search((int) $question['id'], $ids, true);
        $to = $from + $direction;
        if ($from === false || !isset($ids[$to])) {
            return;
        }
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        $update = $pdo->prepare('UPDATE questions SET position = ? WHERE id = ?');
        foreach ($ids as $i => $id) {
            $update->execute([$i + 1, $id]);
        }
    });
}
