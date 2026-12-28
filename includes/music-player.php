<?php
/**
 * Tombol dan volume musik di layar guru. Suaranya diputar oleh assets/js/music.js.
 *
 * Variabel yang disiapkan halaman: $userId, dan $musicPhase bila tahapnya tetap
 * (di layar permainan tahapnya diatur oleh assets/js/host.js).
 */
declare(strict_types=1);
?>
<div class="music" id="music" data-phase="<?= e($musicPhase ?? '') ?>" data-tracks="<?= e(json_encode(music_playlist($userId), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
    <button class="btn btn-quiet btn-sm" type="button" id="musicToggle" aria-pressed="false"><i class="bi bi-volume-mute" aria-hidden="true"></i> <span>Musik</span></button>
    <input class="form-range" type="range" id="musicVolume" min="0" max="100" step="5" aria-label="Volume musik">
</div>
