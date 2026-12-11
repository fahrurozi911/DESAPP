<?php
declare(strict_types=1);

if (!defined('DESAPP_INIT')) {
    http_response_code(403);
    exit('Akses langsung dilarang.');
}

$village = $village ?? get_village_profile($conn);
$activeMenu = $activeMenu ?? 'dashboard';
$isAgendaActive = in_array($activeMenu, ['surat_masuk', 'surat_keluar'], true);
?>
<aside class="desapp-sidebar" aria-label="Navigasi Utama DESAPP">
    <div class="desapp-sidebar-header">
        <div class="d-flex align-items-center gap-2">
            <?php if (!empty($village['logo_path']) && file_exists(__DIR__ . '/../' . ltrim((string) $village['logo_path'], '/'))): ?>
                <img src="<?php echo e(base_url((string) $village['logo_path'])); ?>" alt="Logo Desa" style="width: 36px; height: 36px; object-fit: contain;" class="flex-shrink-0">
            <?php else: ?>
                <div class="stat-icon-box" style="width: 36px; height: 36px; font-size: 1rem;">
                    <i class="bi bi-archive-fill"></i>
                </div>
            <?php endif; ?>
            <div class="sidebar-village-meta overflow-hidden">
                <div class="fw-bold text-success lh-1">DESAPP</div>
                <div class="small fw-semibold text-truncate"><?php echo e($village['village_name']); ?></div>
                <div class="text-muted text-truncate" style="font-size: 0.72rem;">
                    Kec. <?php echo e($village['district_name']); ?>, Kab. <?php echo e($village['regency_name']); ?>
                </div>
            </div>
        </div>
    </div>

    <nav class="desapp-nav">
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo $activeMenu === 'dashboard' ? 'active' : ''; ?>" href="<?php echo e(base_url('index.php')); ?>" title="Dashboard">
                    <i class="bi bi-speedometer2"></i>
                    <span class="sidebar-label">Dashboard</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link d-flex justify-content-between align-items-center <?php echo $isAgendaActive ? 'active' : ''; ?>"
                   data-bs-toggle="collapse" href="#menuAgendaSurat" role="button"
                   aria-expanded="<?php echo $isAgendaActive ? 'true' : 'false'; ?>" title="Agenda Surat">
                    <span class="d-flex align-items-center gap-2">
                        <i class="bi bi-envelope-paper"></i>
                        <span class="sidebar-label">Agenda Surat</span>
                    </span>
                    <i class="bi bi-chevron-down submenu-arrow small"></i>
                </a>
                <div class="collapse <?php echo $isAgendaActive ? 'show' : ''; ?>" id="menuAgendaSurat">
                    <ul class="nav flex-column desapp-submenu">
                        <li class="nav-item">
                            <a class="nav-link <?php echo $activeMenu === 'surat_masuk' ? 'active' : ''; ?>" href="<?php echo e(base_url('modules/surat_masuk/index.php')); ?>" title="Surat Masuk">
                                <i class="bi bi-box-arrow-in-down"></i>
                                <span class="sidebar-label">Surat Masuk</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $activeMenu === 'surat_keluar' ? 'active' : ''; ?>" href="<?php echo e(base_url('modules/surat_keluar/index.php')); ?>" title="Surat Keluar">
                                <i class="bi bi-box-arrow-up"></i>
                                <span class="sidebar-label">Surat Keluar</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo $activeMenu === 'produk_hukum' ? 'active' : ''; ?>" href="<?php echo e(base_url('modules/produk_hukum/index.php')); ?>" title="Produk Hukum">
                    <i class="bi bi-journal-bookmark"></i>
                    <span class="sidebar-label">Produk Hukum</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo $activeMenu === 'inventaris' ? 'active' : ''; ?>" href="<?php echo e(base_url('modules/inventaris/index.php')); ?>" title="Inventaris Desa">
                    <i class="bi bi-box-seam"></i>
                    <span class="sidebar-label">Inventaris Desa</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo $activeMenu === 'pegawai' ? 'active' : ''; ?>" href="<?php echo e(base_url('modules/pegawai/index.php')); ?>" title="Pegawai Desa">
                    <i class="bi bi-people"></i>
                    <span class="sidebar-label">Pegawai Desa</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo $activeMenu === 'pelayanan' ? 'active' : ''; ?>" href="<?php echo e(base_url('modules/pelayanan/index.php')); ?>" title="Pelayanan Masyarakat">
                    <i class="bi bi-file-earmark-person"></i>
                    <span class="sidebar-label">Pelayanan Masyarakat</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo $activeMenu === 'keuangan' ? 'active' : ''; ?>" href="<?php echo e(base_url('modules/keuangan/index.php')); ?>" title="Keuangan Desa">
                    <i class="bi bi-cash-stack"></i>
                    <span class="sidebar-label">Keuangan Desa</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo $activeMenu === 'perencanaan' ? 'active' : ''; ?>" href="<?php echo e(base_url('modules/perencanaan/index.php')); ?>" title="Perencanaan Desa">
                    <i class="bi bi-diagram-3"></i>
                    <span class="sidebar-label">Perencanaan Desa</span>
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo $activeMenu === 'laporan' ? 'active' : ''; ?>" href="<?php echo e(base_url('reports.php')); ?>" title="Laporan Arsip">
                    <i class="bi bi-file-earmark-bar-graph"></i>
                    <span class="sidebar-label">Laporan Arsip</span>
                </a>
            </li>

            <?php if (is_admin()): ?>
                <hr class="my-2 text-muted">
                <li class="nav-item">
                    <a class="nav-link <?php echo in_array($activeMenu, ['logs', 'aktivitas'], true) ? 'active' : ''; ?>" href="<?php echo e(base_url('logs.php')); ?>" title="Riwayat Aktivitas">
                        <i class="bi bi-clock-history"></i>
                        <span class="sidebar-label">Riwayat Aktivitas</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $activeMenu === 'trash' ? 'active' : ''; ?>" href="<?php echo e(base_url('trash.php')); ?>" title="Tempat Sampah">
                        <i class="bi bi-trash3"></i>
                        <span class="sidebar-label">Tempat Sampah</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $activeMenu === 'users' ? 'active' : ''; ?>" href="<?php echo e(base_url('users.php')); ?>" title="Manajemen Pengguna">
                        <i class="bi bi-shield-lock"></i>
                        <span class="sidebar-label">Manajemen Pengguna</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $activeMenu === 'settings' ? 'active' : ''; ?>" href="<?php echo e(base_url('settings.php')); ?>" title="Pengaturan">
                        <i class="bi bi-gear"></i>
                        <span class="sidebar-label">Pengaturan</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $activeMenu === 'backup' ? 'active' : ''; ?>" href="<?php echo e(base_url('backup.php')); ?>" title="Backup Data">
                        <i class="bi bi-database-down"></i>
                        <span class="sidebar-label">Backup Data</span>
                    </a>
                </li>
            <?php endif; ?>
        </ul>
    </nav>
</aside>

<div class="desapp-main-area">