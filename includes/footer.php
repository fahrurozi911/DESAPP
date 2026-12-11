<?php
declare(strict_types=1);

if (!defined('DESAPP_INIT')) {
    http_response_code(403);
    exit('Akses langsung dilarang.');
}

$village = $village ?? get_village_profile($conn);
?>
</main>

<footer class="desapp-footer d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
    <div>
        <strong>DESAPP</strong> — Digitalisasi Sistem Pengelolaan Arsip Desa &bull; <?php echo e($village['village_name']); ?>
    </div>
    <div>
        &copy; <?php echo date('Y'); ?> Pemerintah <?php echo e($village['village_name']); ?>
    </div>
</footer>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?php echo e(base_url('assets/js/app.js')); ?>"></script>
</body>
</html>