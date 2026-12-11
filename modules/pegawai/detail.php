<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Detail Data Pegawai Desa
// Lokasi: modules/pegawai/detail.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Detail Pegawai Desa';
$activeMenu = 'pegawai';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    redirect_to('modules/pegawai/index.php');
}

$stmt = $conn->prepare(
    'SELECT p.*, u.full_name AS creator_name
     FROM pegawai p
     LEFT JOIN users u ON u.id = p.created_by
     WHERE p.id = ? AND p.deleted_at IS NULL
     LIMIT 1'
);
$stmt->bind_param('i', $id);
$stmt->execute();
$pegawai = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pegawai) {
    http_response_code(404);
    exit('Data pegawai tidak ditemukan.');
}

// Riwayat unggahan foto dari arsip_files
$photoVersions = [];
$fStmt = $conn->prepare(
    "SELECT id, version_number, original_name, file_size, is_active, created_at
     FROM arsip_files
     WHERE module = 'pegawai' AND record_id = ? AND file_role = 'foto' AND deleted_at IS NULL
     ORDER BY version_number DESC"
);
$fStmt->bind_param('i', $id);
$fStmt->execute();
$fRes = $fStmt->get_result();
while ($r = $fRes->fetch_assoc()) {
    $photoVersions[] = $r;
}
$fStmt->close();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1">Detail Pegawai Desa</h1>
        <p class="text-muted small mb-0">No. Register: <strong><?php echo e((string) ($pegawai['nomor_register'] ?? '-')); ?></strong></p>
    </div>
    <div class="d-flex gap-2">
        <?php if (is_admin() || is_petugas()): ?>
            <a href="<?php echo e(base_url('modules/pegawai/form.php?id=' . (int) $pegawai['id'])); ?>" class="btn btn-desapp btn-sm">
                <i class="bi bi-pencil-square me-1"></i> Edit Data
            </a>
        <?php endif; ?>
        <a href="<?php echo e(base_url('modules/pegawai/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <div class="desapp-card p-4 text-center h-100">
            <?php if (!empty($pegawai['photo_path']) && file_exists(__DIR__ . '/../../' . ltrim((string) $pegawai['photo_path'], '/'))): ?>
                <img src="<?php echo e(base_url((string) $pegawai['photo_path'])); ?>" alt="Foto Pegawai"
                     class="img-thumbnail mb-3" style="width: 170px; height: 210px; object-fit: cover;">
            <?php else: ?>
                <div class="stat-icon-box mx-auto mb-3" style="width: 110px; height: 110px; font-size: 2.5rem;">
                    <i class="bi bi-person-badge"></i>
                </div>
            <?php endif; ?>

            <h2 class="h6 fw-bold mb-1"><?php echo e((string) $pegawai['full_name']); ?></h2>
            <div class="small text-muted mb-2">NIK: <?php echo e((string) $pegawai['nik']); ?></div>
            <?php if ((int) $pegawai['is_active'] === 1): ?>
                <span class="badge bg-success">Status: Aktif</span>
            <?php else: ?>
                <span class="badge bg-secondary">Status: Tidak Aktif</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-md-8">
        <div class="desapp-card p-4 mb-3">
            <h3 class="h6 fw-bold text-success mb-3">Informasi Identitas</h3>
            <dl class="row small mb-0">
                <dt class="col-sm-4 text-muted">Nomor Register</dt>
                <dd class="col-sm-8 fw-semibold"><?php echo e((string) ($pegawai['nomor_register'] ?? '-')); ?></dd>

                <dt class="col-sm-4 text-muted">Nama Lengkap</dt>
                <dd class="col-sm-8"><?php echo e((string) $pegawai['full_name']); ?></dd>

                <dt class="col-sm-4 text-muted">NIK</dt>
                <dd class="col-sm-8"><?php echo e((string) $pegawai['nik']); ?></dd>

                <dt class="col-sm-4 text-muted">NIAP</dt>
                <dd class="col-sm-8"><?php echo e((string) ($pegawai['niap'] ?: '-')); ?></dd>

                <dt class="col-sm-4 text-muted">NRPDES</dt>
                <dd class="col-sm-8"><?php echo e((string) ($pegawai['nrpdes'] ?: '-')); ?></dd>

                <dt class="col-sm-4 text-muted">Tempat, Tanggal Lahir</dt>
                <dd class="col-sm-8"><?php echo e((string) $pegawai['birth_place']); ?>, <?php echo e((string) $pegawai['birth_date']); ?></dd>

                <dt class="col-sm-4 text-muted">Jenis Kelamin</dt>
                <dd class="col-sm-8"><?php echo $pegawai['gender'] === 'L' ? 'Laki-laki' : 'Perempuan'; ?></dd>

                <dt class="col-sm-4 text-muted">Agama</dt>
                <dd class="col-sm-8"><?php echo e((string) $pegawai['religion']); ?></dd>

                <dt class="col-sm-4 text-muted">Alamat</dt>
                <dd class="col-sm-8"><?php echo e((string) $pegawai['address']); ?></dd>

                <dt class="col-sm-4 text-muted">Dicatat Oleh / Waktu</dt>
                <dd class="col-sm-8"><?php echo e((string) ($pegawai['creator_name'] ?? '-')); ?> &bull; <?php echo e((string) $pegawai['created_at']); ?></dd>
            </dl>
        </div>

        <?php if (!empty($photoVersions)): ?>
            <div class="desapp-card p-4">
                <h3 class="h6 fw-bold text-success mb-2">Riwayat Unggahan Foto</h3>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($photoVersions as $pv): ?>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <strong>Versi <?php echo (int) $pv['version_number']; ?></strong> &mdash; <?php echo e((string) $pv['original_name']); ?>
                                <div class="text-muted" style="font-size: 0.76rem;"><?php echo e((string) $pv['created_at']); ?></div>
                            </div>
                            <?php if ((int) $pv['is_active'] === 1): ?>
                                <span class="badge bg-success-subtle text-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge bg-light text-muted border">Arsip Lama</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>