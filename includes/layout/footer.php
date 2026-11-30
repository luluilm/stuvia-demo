<?php
/**
 * STUVIA - Bagian bawah setiap halaman
 * Variabel opsional:
 *   $pageScripts  array URL script tambahan (mis. Chart.js)
 *   $inlineScript string JavaScript khusus halaman
 */

$pageScripts = $pageScripts ?? [];
$flashes = take_flashes();
$openModal = take_open_modal();

$ikonFlash = [
    'success' => 'bi-check-circle-fill',
    'danger'  => 'bi-exclamation-octagon-fill',
    'warning' => 'bi-exclamation-triangle-fill',
    'info'    => 'bi-info-circle-fill',
];
?>
<!-- Footer: nama pembuat -->
<?php ob_start(); ?>
<footer class="app-footer">
    © <?= date('Y') ?> <strong>STUVIA</strong> · Dibuat oleh
    Deandra Azzahra Fadani, Faradina Bunga Ramadhany &amp; Wikky Fawwaz Al Maki
</footer>
<?php $footerHtml = ob_get_clean(); ?>

<?php if (($layout ?? 'app') === 'app'): ?>
        </div>
        <?= $footerHtml ?>
    </main>
<?php else: ?>
        <?= $footerHtml ?>
    </main>
<?php endif; ?>

<!-- Notifikasi (Toast Bootstrap) -->
<div class="toast-container position-fixed top-0 end-0 p-3" id="toastContainer" aria-live="polite" aria-atomic="true">
    <?php foreach ($flashes as $f): ?>
        <?php $tipe = in_array($f['type'], ['success', 'danger', 'warning', 'info'], true) ? $f['type'] : 'info'; ?>
        <div class="toast stuvia-toast toast-<?= e($tipe) ?>" role="<?= $tipe === 'danger' ? 'alert' : 'status' ?>"
             data-bs-autohide="<?= $tipe === 'danger' ? 'false' : 'true' ?>" data-bs-delay="5000">
            <div class="d-flex align-items-start gap-2 p-3">
                <i class="bi <?= e($ikonFlash[$tipe]) ?> toast-icon"></i>
                <div class="toast-body p-0 flex-grow-1"><?= e($f['message']) ?></div>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="toast" aria-label="Tutup"></button>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Modal konfirmasi (dipakai semua tombol hapus) -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center p-4">
                <div class="confirm-icon mb-3"><i class="bi bi-exclamation-triangle"></i></div>
                <h2 class="h5 mb-2" id="confirmModalTitle">Yakin?</h2>
                <p class="text-secondary mb-0" id="confirmModalText">Tindakan ini tidak bisa dibatalkan.</p>
            </div>
            <div class="modal-footer border-0 pt-0 px-4 pb-4 d-flex gap-2">
                <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger flex-fill" id="confirmModalOk">Ya, hapus</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php foreach ($pageScripts as $src): ?>
    <script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php if ($openModal): ?>
    <script>STUVIA.openModal(<?= json_encode($openModal) ?>);</script>
<?php endif; ?>
<?php if (!empty($inlineScript)): ?>
    <script><?= $inlineScript ?></script>
<?php endif; ?>
</body>
</html>
