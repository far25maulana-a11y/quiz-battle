<?php
/**
 * Posisi balapan. Jauhnya lari mengikuti poin: jawaban benar memberi poin dasar,
 * jawaban cepat memberi bonus. Karena itu urutan di lintasan selalu sama dengan
 * papan peringkat. Hanya dipakai setelah soal ditutup, jadi tidak membocorkan
 * siapa yang benar saat soal masih terbuka.
 */
declare(strict_types=1);

require_once __DIR__ . '/game_engine.php';

const RACE_TIE_GAP = 0.012; // jarak antar siswa berpoin sama; yang lebih cepat di depan

/** Semua pelari pada soal yang baru ditutup, urut peringkat. from dan to: 0 = garis start, 1 = finis. */
function race_runners(array $session): array
{
    $sessionId = (int) $session['id'];
    $isFinal = (int) $session['current_position'] >= (int) $session['total_questions'];

    $stmt = db()->prepare('SELECT SUM(points) AS points, COUNT(*) AS total FROM game_questions WHERE session_id = ?');
    $stmt->execute([$sessionId]);
    $quiz = $stmt->fetch();
    $perfect = (int) $quiz['points'] + ($session['speed_bonus_enabled'] ? (int) $session['speed_bonus_max'] * (int) $quiz['total'] : 0);

    $stmt = db()->prepare(
        'SELECT a.participant_id, a.points_awarded, a.response_time_ms, a.is_correct FROM participant_answers a
         JOIN game_questions q ON q.id = a.game_question_id WHERE q.session_id = ? AND q.position = ?'
    );
    $stmt->execute([$sessionId, $session['current_position']]);
    $answers = array_column($stmt->fetchAll(), null, 'participant_id');

    $after = [];
    $before = [];
    foreach (rank_participants($sessionId) as $row) {
        $id = (int) $row['id'];
        $answer = $answers[$id] ?? ['points_awarded' => 0, 'response_time_ms' => 0, 'is_correct' => 0];
        $after[$id] = ['score' => (int) $row['score'], 'time' => (int) $row['total_time_ms'], 'id' => $id];
        $before[$id] = ['score' => $after[$id]['score'] - (int) $answer['points_awarded'], 'time' => $after[$id]['time'] - (int) $answer['response_time_ms'], 'id' => $id];
        $runners[$id] = [
            'id'      => $id,
            'name'    => $row['name'],
            'rank'    => $row['rank'],
            'score'   => $after[$id]['score'],
            'gain'    => (int) $answer['points_awarded'],
            'correct' => (bool) $answer['is_correct'],
        ];
    }
    if ($after === []) {
        return [];
    }
    uasort($before, static fn ($a, $b) => [$b['score'], $a['time'], $a['id']] <=> [$a['score'], $b['time'], $b['id']]);

    $from = race_positions($before, $perfect);
    // Soal terakhir: semua berlari sampai juara menyentuh garis finis.
    $to = race_positions($after, $isFinal ? reset($after)['score'] : $perfect);
    $rankBefore = array_flip(array_keys($before));

    return array_values(array_map(static fn ($runner) => $runner + [
        'from'        => $from[$runner['id']],
        'to'          => $to[$runner['id']],
        'rank_before' => $rankBefore[$runner['id']] + 1,
    ], $runners));
}

/** Mengubah skor menjadi posisi 0..1. $rows sudah urut dari yang terdepan. */
function race_positions(array $rows, int $goal): array
{
    $goal = max(1, $goal);
    $scores = array_values(array_unique(array_column($rows, 'score')));
    $sizes = array_count_values(array_column($rows, 'score'));
    $positions = [];
    $steps = 0;
    $last = null;
    foreach ($rows as $id => $row) {
        $score = $row['score'];
        if ($last === null || $last['score'] !== $score) {
            $steps = 0;
            // Jarak seri tidak boleh sampai menyusul kelompok skor di bawahnya.
            $below = $scores[array_search($score, $scores, true) + 1] ?? 0;
            $gap = min(RACE_TIE_GAP, max(0, $score - $below) / $goal * 0.5 / $sizes[$score]);
        } elseif ($last['time'] !== $row['time']) {
            $steps++;
        }
        $positions[$id] = round(max(0, min(1, $score / $goal - $steps * $gap)), 4);
        $last = $row;
    }

    return $positions;
}
