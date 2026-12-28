<?php
/**
 * GET - isi soal yang sedang tampil untuk siswa ini.
 *
 * Selama soal terbuka, jawabannya hanya berisi teks pilihan sesuai urutan
 * acak milik siswa. Tidak ada kunci, tidak ada id opsi, dan tidak ada tanda
 * benar/salah. Kunci baru dikirim setelah soal ditutup (status "reveal").
 */
declare(strict_types=1);

require __DIR__ . '/../includes/api.php';
require __DIR__ . '/../includes/race.php';

require_method('GET');
$participant = require_participant();
$session = settle_session((int) $participant['session_id']);
$position = (int) $session['current_position'];

if (!in_array($session['status'], ['question', 'reveal'], true)) {
    json_response(['ok' => true, 'status' => $session['status'], 'version' => (int) $session['state_version']]);
}

$timing = timing_info($session);
$data = [
    'ok'       => true,
    'status'   => $session['status'],
    'version'  => (int) $session['state_version'],
    'position' => $position,
    'total'    => (int) $session['total_questions'],
] + $timing;

if ($session['status'] === 'question' && $timing['starts_in'] > 0) {
    json_response($data); // soal belum dibuka: siswa hanya mendapat hitung mundur
}

$question = fetch_game_question((int) $session['id'], $position);
$order = participant_option_order($session, (int) $participant['id'], $position);
$slotOf = array_flip($order);

$stmt = db()->prepare('SELECT * FROM participant_answers WHERE participant_id = ? AND game_question_id = ?');
$stmt->execute([$participant['id'], $question['id']]);
$answer = $stmt->fetch() ?: null;
$given = $answer && $answer['is_answered'] ? json_decode($answer['answer_json'], true) : null;

$isText = $question['answer_mode'] === 'text';
$data['question'] = [
    'type'     => $question['type'],
    'label'    => QUESTION_TYPES[$question['type']],
    'mode'     => $isText ? 'text' : ($question['type'] === 'multiple_answer' ? 'multi' : 'single'),
    'text'     => $question['question_text'],
    'image'    => image_url($question['image']),
    'options'  => $isText ? [] : array_map(static fn ($i) => $question['options'][$i]['text'], $order),
    'points'   => (int) $question['points'],
    'duration' => (int) $question['duration_seconds'] * 1000,
];
$data['answered'] = $given !== null;
$data['your_answer'] = match (true) {
    $given === null => null,
    $isText         => $given,
    default         => array_values(array_map(static fn ($i) => $slotOf[$i], $given)),
};

if ($session['status'] === 'reveal') {
    $ranked = rank_participants((int) $session['id']);
    $mine = array_values(array_filter($ranked, static fn ($row) => (int) $row['id'] === (int) $participant['id']))[0];
    $correct = array_keys(array_filter($question['options'], static fn ($o) => $o['correct']));
    $data['result'] = [
        'correct'      => (bool) ($answer['is_correct'] ?? false),
        'points'       => (int) ($answer['points_awarded'] ?? 0),
        'bonus'        => (int) ($answer['bonus_points'] ?? 0),
        'correct_slots' => $isText ? [] : array_values(array_map(static fn ($i) => $slotOf[$i], $correct)),
        'correct_text' => $isText ? $question['options'][0]['text'] : null,
        'explanation'  => (string) $question['explanation'],
        'score'        => (int) $mine['score'],
        'rank'         => $mine['rank'],
        'participants' => count($ranked),
    ];
    // Hanya lintasan siswa ini; karakter teman tampil di layar guru.
    $runner = array_column(race_runners($session), null, 'id')[(int) $participant['id']];
    $data['race'] = ['from' => $runner['from'], 'to' => $runner['to']];
}

json_response($data);
