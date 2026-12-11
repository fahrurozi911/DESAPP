<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Modul Pegawai Desa (Daftar, Pencarian, Filter & Soft Delete)
// Lokasi: modules/pegawai/index.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Pegawai Desa';
$activeMenu = 'pegawai';

$canWrite = is_admin() || is_petugas();
$flashSuccess = '';
$flashError = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {
        $flashSuccess = 'Data pegawai desa berhasil ditambahkan.';
    } elseif ($_GET['msg'] === 'updated') {
        $flashSuccess = 'Data pegawai desa berhasil diperbarui.';
    } elseif ($_GET['msg'] === 'deleted') {
        $flashSuccess = 'Data pegawai dipindahkan ke Tempat Sampah.';
    }
}

// Proses Soft Delete (Khusus Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'soft_delete') {
    if (!is_admin()) {
        http_response_code(403);
        exit('Hanya Admin yang dapat menghapus data pegawai.');
    }

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token keamanan tidak valid.';
    } else {
        $targetId = (int) ($_POST['id'] ?? 0);
        if ($targetId <= 0) {
            $flashError = 'ID pegawai tidak valid.';
        } else {
            $sel = $conn->prepare('SELECT id, nomor_register, full_name, nik FROM pegawai WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $sel->bind_param('i', $targetId);
            $sel->execute();
            $pgw = $sel->get_result()->fetch_assoc();
            $sel->close();

            if (!$pgw) {
                $flashError = 'Data pegawai tidak ditemukan atau sudah dihapus.';
            } else {
                $conn->begin_transaction();
                try {
                    $del = $conn->prepare('UPDATE pegawai SET deleted_at = NOW(), is_active = 0 WHERE id = ?');
                    $del->bind_param('i', $targetId);
                    $del->execute();
                    $del->close();

                    $summary = $pgw['full_name'] . ' (NIK: ' . $pgw['nik'] . ')';
                    $performedBy = (int) $_SESSION['user_id'];
                    $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;

                    $tlog = $conn->prepare(
                        "INSERT INTO trash_logs (module, record_id, nomor_register, record_summary, action, performed_by, pegawai_id)
                         VALUES ('pegawai', ?, ?, ?, 'soft_delete', ?, ?)"
                    );
                    $tlog->bind_param('issii', $targetId, $pgw['nomor_register'], $summary, $performedBy, $opPegawaiId);
                    $tlog->execute();
                    $tlog->close();

                    log_activity($conn, 'soft_delete', 'pegawai', 'Memindahkan data pegawai ke tempat sampah: ' . $summary, $targetId);
                    $conn->commit();
                    redirect_to('modules/pegawai/index.php?msg=deleted');
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('Gagal soft delete pegawai: ' . $e->getMessage());
                    $flashError = 'Terjadi kesalahan saat menghapus data pegawai.';
                }
            }
        }
    }
}

// Pencarian & Filter
$keyword = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$genderFilter = trim((string) ($_GET['gender'] ?? ''));

$whereClauses = ['deleted_at IS NULL'];
$types = '';
$params = [];

if ($keyword !== '') {
    $whereClauses[] = '(nomor_register LIKE ? OR full_name LIKE ? OR nik LIKE ? OR niap LIKE ? OR nrpdes LIKE ?)';
    $like = '%' . $keyword . '%';
    $types .= 'sssss';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($statusFilter === '1' || $statusFilter === '0') {
    $whereClauses[] = 'is_active = ?';
    $types .= 'i';
    $params[] = (int) $statusFilter;
}

if ($genderFilter === 'L' || $genderFilter === 'P') {
    $whereClauses[] = 'gender = ?';
    $types .= 's';
    $params[] = $genderFilter;
}

$sql = 'SELECT id, nomor_register, full_name, nik, niap, nrpdes, gender, photo_path, is_active, created_at
        FROM pegawai
        WHERE ' . implode(' AND ', $whereClauses) . '
        ORDER BY is_active DESC, full_name ASC';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$pegawaiRows = [];
while ($row = $result->fetch_assoc()) {
    $pegawaiRows[] = $row;
}
$stmt->close();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-people me-1"></i>Data Pegawai Desa</h1>
        <p class="text-muted small mb-0">Identitas pegawai <?php echo e($village['village_name']); ?> sekaligus daftar operator akun bersama Petugas</p>
    </div>
    <?php if ($canWrite): ?>
        <a href="<?php echo e(base_url('modules/pegawai/form.php')); ?>" class="btn btn-desapp btn-sm">
            <i class="bi bi-plus-circle me-1"></i> Tambah Pegawai
        </a>
    <?php endif; ?>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success py-2 small"><?php echo e($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger py-2 small"><?php echo e($flashError); ?></div>
<?php endif; ?>

<!-- Form Pencarian & Filter -->
<div class="desapp-card p-3 mb-3">
    <form method="GET" action="<?php echo e(base_url('modules/pegawai/index.php')); ?>" class="row g-2 align-items-end">
        <div class="col-md-5">
            <label for="q" class="form-label small fw-semibold mb-1">Pencarian</label>
            <input type="text" class="form-control form-control-sm" id="q" name="q"
                   value="<?php echo e($keyword); ?>" placeholder="Cari nama, NIK, NIAP, NRPDES, atau nomor register...">
        </div>
        <div class="col-md-3">
            <label for="status" class="form-label small fw-semibold mb-1">Status Pegawai</label>
            <select class="form-select form-select-sm" id="status" name="status">
                <option value="">Semua Status</option>
                <option value="1" <?php echo $statusFilter === '1' ? 'selected' : ''; ?>>Aktif</option>
                <option value="0" <?php echo $statusFilter === '0' ? 'selected' : ''; ?>>Tidak Aktif</option>
            </select>
        </div>
        <div class="col-md-2">
            <label for="gender" class="form-label small fw-semibold mb-1">Jenis Kelamin</label>
            <select class="form-select form-select-sm" id="gender" name="gender">
                <option value="">Semua</option>
                <option value="L" <?php echo $genderFilter === 'L' ? 'selected' : ''; ?>>Laki-laki</option>
                <option value="P" <?php echo $genderFilter === 'P' ? 'selected' : ''; ?>>Perempuan</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-desapp btn-sm w-100"><i class="bi bi-search me-1"></i>Cari</button>
            <a href="<?php echo e(base_url('modules/pegawai/index.php')); ?>" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
                <i class="bi bi-arrow-counterclockwise"></i>
            </a>
        </div>
    </form>
</div>

<!-- Tabel Daftar Pegawai -->
<div class="desapp-card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 50px;">Foto</th>
                    <th>No. Register</th>
                    <th>Nama Lengkap</th>
                    <th>NIK</th>
                    <th>NIAP / NRPDES</th>
                    <th>L/P</th>
                    <th>Status</th>
                    <th class="text-end" style="width: 175px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pegawaiRows)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Belum ada data pegawai desa yang sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pegawaiRows as $row): ?>
                        <tr>
                            <td>
                                <?php if (!empty($row['photo_path']) && file_exists(__DIR__ . '/../../' . ltrim((string) $row['photo_path'], '/'))): ?>
                                    <img src="<?php echo e(base_url((string) $row['photo_path'])); ?>" alt="Foto"
                                         class="rounded-circle border" style="width: 38px; height: 38px; object-fit: cover;">
                                <?php else: ?>
                                    <div class="stat-icon-box rounded-circle" style="width: 38px; height: 38px; font-size: 0.95rem;">
                                        <i class="bi bi-person"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold text-success"><?php echo e((string) ($row['nomor_register'] ?? '-')); ?></td>
                            <td class="fw-semibold"><?php echo e((string) $row['full_name']); ?></td>
                            <td><?php echo e((string) $row['nik']); ?></td>
                            <td>
                                <div>NIAP: <?php echo e((string) ($row['niap'] ?: '-')); ?></div>
                                <div class="text-muted" style="font-size: 0.78rem;">NRPDES: <?php echo e((string) ($row['nrpdes'] ?: '-')); ?></div>
                            </td>
                            <td><?php echo e((string) $row['gender']); ?></td>
                            <td>
                                <?php if ((int) $row['is_active'] === 1): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border">Tidak Aktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo e(base_url('modules/pegawai/detail.php?id=' . (int) $row['id'])); ?>"
                                   class="btn btn-outline-success btn-sm" title="Detail">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php if ($canWrite): ?>
                                    <a href="<?php echo e(base_url('modules/pegawai/form.php?id=' . (int) $row['id'])); ?>"
                                       class="btn btn-outline-primary btn-sm" title="Edit">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if (is_admin()): ?>
                                    <form method="POST" action="<?php echo e(base_url('modules/pegawai/index.php')); ?>" class="d-inline"
                                          onsubmit="return confirm('Pindahkan data pegawai ini ke Tempat Sampah?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="soft_delete">
                                        <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus ke Tempat Sampah">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>