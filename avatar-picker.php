<?php
/**
 * Pilihan karakter dan foto di halaman masuk siswa. Dijalankan oleh avatar-picker.js.
 * Opsional: $avatar (avatar_of()) bila siswa ini sudah bergabung.
 */
declare(strict_types=1);

$avatar ??= null;
?>
<fieldset class="picker mb-3" id="picker" data-character="<?= e($avatar['character'] ?? '') ?>" data-photo="<?= e($avatar['photo'] ?? '') ?>">
    <legend class="form-label">Karakter balapmu</legend>
    <div class="picker-stage">
        <div class="avatar" id="pickerPreview"></div>
        <div class="picker-tools">
            <label class="btn btn-primary only-touch"><i class="bi bi-camera-fill" aria-hidden="true"></i> Ambil selfie<input class="visually-hidden" type="file" accept="image/*" capture="user" data-photo-input></label>
            <label class="btn btn-quiet"><i class="bi bi-image" aria-hidden="true"></i> Pilih foto<input class="visually-hidden" type="file" accept="image/*" data-photo-input></label>
            <div id="pickerAdjust" hidden>
                <label class="form-label" for="pickerZoom">Geser foto, lalu atur besarnya</label>
                <input class="form-range" type="range" id="pickerZoom" min="1" max="4" step="0.01" value="1">
                <button class="btn btn-remove btn-sm" type="button" id="pickerRemove">Hapus foto</button>
            </div>
            <p class="form-text mb-0" id="pickerNote">Fotomu jadi wajah karakter ini. Boleh juga tanpa foto.</p>
        </div>
    </div>
    <div class="picker-shelf">
        <?php foreach (CHARACTERS as $key => $label): ?>
            <label title="<?= e($label) ?>"><input class="visually-hidden" type="radio" name="character" value="<?= $key ?>"><span class="avatar"><?= character_svg($key) ?></span><span class="visually-hidden"><?= e($label) ?></span></label>
        <?php endforeach ?>
    </div>
</fieldset>
