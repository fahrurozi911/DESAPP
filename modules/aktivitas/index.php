<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Audit Log / Riwayat Aktivitas Pengguna (Khusus Admin)
// Lokasi: modules/aktivitas/index.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

require_role(['Admin']);

$village = get_village_profile($conn);
$pageTitle = 'Riwayat Aktivitas';
$activeMenu = 'aktivitas';

$q = trim((string) ($_GET['q'] ?? ''));
$moduleFilter = trim((string) ($_GET['module'] ?? ''));
$actionFilter = trim((string) ($_GET['action'] ?? ''));

$where = ['1=1'];
$types = '';
$params = [];

if ($q !== '') {
    $where[] = '(al.description LIKE ? OR u.full_name LIKE ? OR u.username LIKE ? OR p.full_name LIKE ? OR al.ip_address LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'sssss';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($moduleFilter !== '') {
    $where[] = 'al.module = ?';
    $types .= 's';
    $params[] = $moduleFilter;
}

if ($actionFilter !== '') {
    $where[] = 'al.action = ?';
    $types .= 's';
    $params[] = $actionFilter;
}

$sql = 'SELECT al.*, u.username, u.full_name AS user_full_name, r.role_name, p.full_name AS pegawai_name
        FROM activity_logs al
        LEFT JOIN users u ON u.id = al.user_id
        LEFT JOIN roles r ON r.id = u.role_id
        LEFT JOIN pegawai p ON p.id = COALESCE(al.pegawai_id, u.pegawai_id)
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY al.created_at DESC, al.id DESC
        LIMIT 300';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$logs = [];
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $logs[] = $r;
}
$stmt->close();

$modulesList = [];
$mRes = $conn->query('SELECT DISTINCT module FROM activity_logs WHERE module IS NOT NULL AND module <> "" ORDER BY module ASC');
if ($mRes) {
    while ($m = $mRes->fetch_assoc()) {
        $modulesList[] = (string) $m['module'];
    }
}

$actionsList = [];
$aRes = $conn->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC');
if ($aRes) {
    while ($a = $aRes->fetch_assoc()) {
        $actionsList[] = (string) $a['action'];
    }
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-clock-history me-1"></i>Riwayat Aktivitas</h1>
        <p class="text-muted small mb-0">Jejak audit login, perubahan data arsip, pengajuan & persetujuan file, serta pengelolaan sistem</p>
    </div>
</div>

<div class="desapp-card p-3 mb-3">
    <form method="GET" action="<?php echo e(base_url('modules/aktivitas/index.php')); ?>" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="q" class="form-label small fw-semibold mb-1">Pencarian</label>
            <input type="text" class="form-control form-control-sm" id="q" name="q"
                   value="<?php echo e($q); ?>" placeholder="Deskripsi aktivitas, pengguna, pegawai, atau IP...">
        </div>
        <div class="col-md-3">
            <label for="module" class="form-label small fw-semibold mb-1">Modul</label>
            <select class="form-select form-select-sm" id="module" name="module">
                <option value="">Semua Modul</option>
                <?php foreach ($modulesList as $mod): ?>
                    <option value="<?php echo e($mod); ?>" <?php echo $moduleFilter === $mod ? 'selected' : ''; ?>><?php echo e($mod); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="action" class="form-label small fw-semibold mb-1">Aksi</label>
            <select class="form-select form-select-sm" id="action" name="action">
                <option value="">Semua Aksi</option>
                <?php foreach ($actionsList as $act): ?>
                    <option value="<?php echo e($act); ?>" <?php echo $actionFilter === $act ? 'selected' : ''; ?>><?php echo e($act); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-desapp btn-sm w-100"><i class="bi bi-search me-1"></i>Filter</button>
            <a href="<?php echo e(base_url('modules/aktivitas/index.php')); ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
                <i class="bi bi-arrow-counterclockwise"></i>
            </a>
        </div>
    </form>
</div>

<div class="desapp-card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>Waktu</th>
                    <th>Pengguna & Pegawai</th>
                    <th>Modul & Aksi</th>
                    <th>Uraian Aktivitas</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">Belum ada catatan audit log yang sesuai.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $lg): ?>
                        <tr>
                            <td class="text-muted" style="font-size: 0.78rem; white-space: nowrap;"><?php echo e((string) $lg['created_at']); ?></td>
                            <td>
                                <div class="fw-semibold"><?php echo e((string) ($lg['user_full_name'] ?: $lg['username'] ?: 'Sistem')); ?></div>
                                <div class="text-muted" style="font-size: 0.75rem;">
                                    <?php echo e((string) ($lg['role_name'] ?: '-')); ?>
                                    <?php if (!empty($lg['pegawai_name'])): ?>
                                        &bull; Pegawai: <?php echo e((string) $lg['pegawai_name']); ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if (!empty($lg['module'])): ?>
                                    <span class="badge bg-light text-dark border"><?php echo e((string) $lg['module']); ?></span>
                                <?php endif; ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                    <?php echo e((string) $lg['action']); ?>
                                </span>
                            </td>
                            <td><?php echo e((string) $lg['description']); ?></td>
                            <td class="text-muted" style="font-size: 0.78rem;"><?php echo e((string) ($lg['ip_address'] ?: '-')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>