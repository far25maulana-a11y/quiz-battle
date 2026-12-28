<?php
/** Bagian bawah halaman HTML: penutup tata letak, dialog konfirmasi, dan skrip. */
declare(strict_types=1);
?>
<?php if ($layout === 'admin'): ?>
    </main>
</div>
<?php elseif ($layout === 'student'): ?>
</main>
<?php endif ?>
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body pt-4 px-4"><h2 id="confirmTitle"></h2><p class="soft mb-0" id="confirmText"></p></div>
            <div class="modal-footer px-4 pb-4">
                <button type="button" class="btn btn-quiet" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary" id="confirmYes"></button>
            </div>
        </div>
    </div>
</div>
<div class="toast-stack" id="toasts" role="status" aria-live="polite"></div>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($scripts as $script): ?>
<script src="<?= e(asset($script)) ?>"></script>
<?php endforeach ?>
</body>
</html>
