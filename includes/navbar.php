<?php
declare(strict_types=1);

if (!defined('DESAPP_INIT')) {
    http_response_code(403);
    exit('Akses langsung dilarang.');
}

$village = $village ?? get_village_profile($conn);
$roleName = current_role();
$operatorLabel = $_SESSION['operator_name'] ?? ($_SESSION['full_name'] ?? '-');
?>
<header class="desapp-topbar d-flex align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-outline-success btn-sm d-lg-none" id="btnMobileSidebarToggle" aria-label="Buka Menu">
            <i class="bi bi-list"></i>
        </button>

        <div class="btn-group btn-group-sm d-none d-lg-inline-flex" role="group" aria-label="Kontrol Ukuran Sidebar">
            <button type="button" class="btn btn-outline-success" id="btnSidebarExpand" title="Sidebar Normal / Diperbesar">
                <i class="bi bi-layout-sidebar"></i>
            </button>
            <button type="button" class="btn btn-outline-success" id="btnSidebarCompact" title="Perkecil Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
            <button type="button" class="btn btn-outline-secondary" id="btnSidebarHide" title="Sembunyikan Sidebar">
                <i class="bi bi-eye-slash"></i>
            </button>
        </div>

        <div class="ms-1 d-none d-md-block">
            <div class="fw-semibold text-dark lh-1" style="font-size: 0.9rem;">
                Pemerintah <?php echo e($village['village_name']); ?>
            </div>
            <div class="text-muted" style="font-size: 0.74rem;">
                <?php echo e($village['address']); ?>
            </div>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
            <i class="bi bi-person-check me-1"></i><?php echo e($operatorLabel); ?> (<?php echo e($roleName); ?>)
        </span>

        <a href="<?php echo e(base_url('logout.php')); ?>" class="btn btn-outline-danger btn-sm">
            <i class="bi bi-box-arrow-right me-1"></i><span class="d-none d-sm-inline">Keluar</span>
        </a>
    </div>
</header>

<main class="desapp-content">