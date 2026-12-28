<?php
/**
 * Podium juara. Dipakai halaman hasil siswa dan layar juara guru.
 * Butuh: $session (baris game_sessions) dan $results (load_results()).
 */
declare(strict_types=1);

if (!function_exists('medal_svg')) {
    function medal_svg(int $rank): string
    {
        [$disc, $rim, $label] = [1 => ['#ffd028', '#b48a00', 'emas'], 2 => ['#e3e8ff', '#8f99cf', 'perak'], 3 => ['#e39a5b', '#9a5a22', 'perunggu']][$rank];

        return '<svg class="medal" viewBox="0 0 80 100" role="img" aria-label="Medali ' . $label . '">'
            . '<path fill="#7a3ff2" d="M14 0h22l12 46H28z"/><path fill="#1e7bff" d="M66 0H44L32 46h20z"/>'
            . '<circle cx="40" cy="66" r="32" fill="' . $rim . '"/><circle cx="40" cy="66" r="26" fill="' . $disc . '"/>'
            . '<path fill="' . $rim . '" d="m40 47 5.6 11.4 12.6 1.8-9.1 8.9 2.1 12.5L40 75.7l-11.2 5.9 2.1-12.5-9.1-8.9 12.6-1.8z"/></svg>';
    }
}

$podium = array_slice($results, 0, 3);
$champion = $podium[0] ?? null;
$avatars = $champion ? session_avatars((int) $session['id']) : [];
?>
<section class="winners">
    <h1 class="wrap-any"><?= e($session['win_title']) ?></h1>
    <p class="lead"><?= nl2br(e($session['win_message'])) ?></p>
    <?php if ($champion): ?>
        <div class="podium animate" id="podium">
            <?php foreach ([1, 0, 2] as $index): $winner = $podium[$index] ?? null; $rank = $index + 1; ?>
                <div class="spot spot-<?= $rank ?>">
                    <?php if ($winner): ?>
                        <div class="top">
                            <div class="name"><span class="visually-hidden">Juara <?= $rank ?>: </span><?= e($winner['name']) ?></div>
                            <div class="pts num"><?= format_number((int) $winner['score']) ?> poin</div>
                            <div class="winner"><?= avatar_html(avatar_of($avatars, (int) $winner['participant_id']), 'is-happy') . medal_svg($rank) ?></div>
                        </div>
                        <div class="block" aria-hidden="true"><?= $rank ?></div>
                    <?php endif ?>
                </div>
            <?php endforeach ?>
        </div>
        <div class="podium-base"></div>
        <p class="champion"><?= e(champion_text($session['win_champion_text'], $champion['name'], (int) $champion['score'])) ?></p>
    <?php else: ?>
        <p class="soft">Tidak ada peserta di permainan ini.</p>
    <?php endif ?>
</section>
