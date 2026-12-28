<?php
/** Papan peringkat dari server. Butuh: $rows (results_to_rows()). */
declare(strict_types=1);
?>
<ol class="board">
    <?php foreach ($rows as $row): ?>
        <li<?= $row['me'] ? ' class="me"' : '' ?>>
            <span class="place"><?= $row['rank'] ?></span>
            <span class="who"><?= e($row['name']) ?><small><?= $row['correct'] ?> benar, <?= $row['wrong'] ?> salah<?= $row['empty'] ? ', ' . $row['empty'] . ' kosong' : '' ?>, <?= e($row['time']) ?></small></span>
            <span class="pts"><?= format_number($row['score']) ?></span>
        </li>
    <?php endforeach ?>
</ol>
