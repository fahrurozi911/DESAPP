<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Modul Inventaris Desa (Daftar, Pencarian, Filter & Soft Delete)
// Lokasi: modules/inventaris/index.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Inventaris Desa';
$activeMenu = 'inventaris';

$canWrite = is_admin() || is_petugas();
$flashSuccess = '';
$flashError = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {
        $flashSuccess = 'Data inventaris desa berhasil ditambahkan.';
    } elseif ($_GET['msg'] === 'updated') {
        $flashSuccess = 'Data inventaris desa berhasil diperbarui.';
    } elseif ($_GET['msg'] === 'deleted') {
        $flashSuccess = 'Data inventaris dipindahkan ke Tempat Sampah.';
    }
}

// Soft Delete (Khusus Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'soft_delete') {
    if (!is_admin()) {
        http_response_code(403);
        exit('Hanya Admin yang dapat memindahkan arsip ke Tempat Sampah.');
    }

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token keamanan tidak valid.';
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $flashError = 'ID inventaris tidak valid.';
        } else {
            $sel = $conn->prepare('SELECT id, nomor_register, item_code, item_name FROM inventaris WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $sel->bind_param('i', $id);
            $sel->execute();
            $row = $sel->get_result()->fetch_assoc();
            $sel->close();

            if (!$row) {
                $flashError = 'Data inventaris tidak ditemukan.';
            } else {
                $conn->begin_transaction();
                try {
                    $del = $conn->prepare('UPDATE inventaris SET deleted_at = NOW() WHERE id = ?');
                    $del->bind_param('i', $id);
                    $del->execute();
                    $del->close();

                    $summary = $row['item_code'] . ' - ' . $row['item_name'];
                    $performedBy = (int) $_SESSION['user_id'];
                    $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;

                    $tlog = $conn->prepare(
                        "INSERT INTO trash_logs (module, record_id, nomor_register, record_summary, action, performed_by, pegawai_id)
                         VALUES ('inventaris', ?, ?, ?, 'soft_delete', ?, ?)"
                    );
                    $tlog->bind_param('issii', $id, $row['nomor_register'], $summary, $performedBy, $opPegawaiId);
                    $tlog->execute();
                    $tlog->close();

                    log_activity($conn, 'soft_delete', 'inventaris', 'Memindahkan inventaris ke tempat sampah: ' . $row['nomor_register'] . ' (' . $summary . ')', $id);
                    $conn->commit();
                    redirect_to('modules/inventaris/index.php?msg=deleted');
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('Gagal soft delete inventaris: ' . $e->getMessage());
                    $flashError = 'Terjadi kesalahan saat menghapus data inventaris.';
                }
            }
        }
    }
}

$validOrigins = ['Pembelian', 'Bantuan pemerintah', 'Hibah/donasi', 'Kekayaan asli desa'];
$validConditions = ['Baik', 'Rusak ringan', 'Rusak berat'];

$q = trim((string) ($_GET['q'] ?? ''));
$originFilter = trim((string) ($_GET['origin'] ?? ''));
$conditionFilter = trim((string) ($_GET['condition'] ?? ''));
$yearFilter = trim((string) ($_GET['year'] ?? ''));

$where = ['inv.deleted_at IS NULL'];
$types = '';
$params = [];

if ($q !== '') {
    $where[] = '(inv.nomor_register LIKE ? OR inv.item_name LIKE ? OR inv.item_code LIKE ? OR inv.brand_type LIKE ? OR inv.location LIKE ? OR inv.person_in_charge LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'ssssss';
    array_push($params, $like, $like, $like, $like, $like, $like);
}

if ($originFilter !== '' && in_array($originFilter, $validOrigins, true)) {
    $where[] = 'inv.origin = ?';
    $types .= 's';
    $params[] = $originFilter;
}

if ($conditionFilter !== '' && in_array($conditionFilter, $validConditions, true)) {
    $where[] = 'inv.condition_status = ?';
    $types .= 's';
    $params[] = $conditionFilter;
}

if ($yearFilter !== '' && preg_match('/^\d{4}$/', $yearFilter)) {
    $where[] = 'inv.acquired_year = ?';
    $types .= 'i';
    $params[] = (int) $yearFilter;
}

$sql = "SELECT inv.*,
        (SELECT af.id FROM arsip_files af WHERE af.module = 'inventaris' AND af.record_id = inv.id AND af.file_role = 'foto' AND af.is_active = 1 AND af.deleted_at IS NULL ORDER BY af.version_number DESC LIMIT 1) AS active_photo_id
        FROM inventaris inv
        WHERE " . implode(' AND ', $where) . '
        ORDER BY inv.acquired_year DESC, inv.id DESC';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$rows = [];
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $rows[] = $r;
}
$stmt->close();

$years = [];
$yrRes = $conn->query('SELECT DISTINCT acquired_year AS thn FROM inventaris WHERE deleted_at IS NULL ORDER BY thn DESC');
if ($yrRes) {
    while ($yr = $yrRes->fetch_assoc()) {
        if (!empty($yr['thn'])) {
            $years[] = (string) $yr['thn'];
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-box-seam me-1"></i>Inventaris & Aset Desa</h1>
        <p class="text-muted small mb-0">Pengelolaan data barang, bangunan, dan aset milik <?php echo e($village['village_name']); ?></p>
    </div>
    <?php if ($canWrite): ?>
        <a href="<?php echo e(base_url('modules/inventaris/form.php')); ?>" class="btn btn-desapp btn-sm">
            <i class="bi bi-plus-circle me-1"></i> Tambah Aset
        </a>
    <?php endif; ?>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success py-2 small"><?php echo e($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger py-2 small"><?php echo e($flashError); ?></div>
<?php endif; ?>

<!-- Pencarian & Filter -->
<div class="desapp-card p-3 mb-3">
    <form method="GET" action="<?php echo e(base_url('modules/inventaris/index.php')); ?>" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="q" class="form-label small fw-semibold mb-1">Pencarian</label>
            <input type="text" class="form-control form-control-sm" id="q" name="q"
                   value="<?php echo e($q); ?>" placeholder="No. register, nama/kode aset, lokasi, penanggung jawab...">
        </div>
        <div class="col-md-2">
            <label for="origin" class="form-label small fw-semibold mb-1">Asal Usul</label>
            <select class="form-select form-select-sm" id="origin" name="origin">
                <option value="">Semua Asal Usul</option>
                <?php foreach ($validOrigins as $vo): ?>
                    <option value="<?php echo e($vo); ?>" <?php echo $originFilter === $vo ? 'selected' : ''; ?>><?php echo e($vo); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="condition" class="form-label small fw-semibold mb-1">Kondisi</label>
            <select class="form-select form-select-sm" id="condition" name="condition">
                <option value="">Semua Kondisi</option>
                <?php foreach ($validConditions as $vc): ?>
                    <option value="<?php echo e($vc); ?>" <?php echo $conditionFilter === $vc ? 'selected' : ''; ?>><?php echo e($vc); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="year" class="form-label small fw-semibold mb-1">Tahun</label>
            <select class="form-select form-select-sm" id="year" name="year">
                <option value="">Semua Tahun</option>
                <?php foreach ($years as $yr): ?>
                    <option value="<?php echo e($yr); ?>" <?php echo $yearFilter === $yr ? 'selected' : ''; ?>><?php echo e($yr); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-desapp btn-sm w-100"><i class="bi bi-search me-1"></i>Filter</button>
            <a href="<?php echo e(base_url('modules/inventaris/index.php')); ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
                <i class="bi bi-arrow-counterclockwise"></i>
            </a>
        </div>
    </form>
</div>

<!-- Tabel Inventaris -->
<div class="desapp-card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 56px;">Foto</th>
                    <th>No. Register</th>
                    <th>Kode & Nama Aset</th>
                    <th>Jumlah & Satuan</th>
                    <th>Nilai Perolehan</th>
                    <th>Kondisi & Lokasi</th>
                    <th class="text-end" style="width: 170px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Belum ada data inventaris yang sesuai.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td>
                                <?php if (!empty($row['active_photo_id'])): ?>
                                    <img src="<?php echo e(base_url('download.php?id=' . (int) $row['active_photo_id'] . '&view=1')); ?>"
                                         alt="Foto Aset" class="rounded border" style="width: 44px; height: 44px; object-fit: cover;">
                                <?php else: ?>
                                    <div class="stat-icon-box rounded" style="width: 44px; height: 44px; font-size: 1rem;">
                                        <i class="bi bi-box-seam"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold text-success"><?php echo e((string) $row['nomor_register']); ?></td>
                            <td>
                                <div class="fw-semibold"><?php echo e((string) $row['item_name']); ?></div>
                                <div class="text-muted" style="font-size: 0.76rem;">
                                    Kode: <?php echo e((string) $row['item_code']); ?>
                                    <?php if (!empty($row['brand_type'])): ?> &bull; <?php echo e((string) $row['brand_type']); ?><?php endif; ?>
                                </div>
                            </td>
                            <td><?php echo number_format((int) $row['quantity']); ?> <?php echo e((string) $row['unit']); ?></td>
                            <td>Rp <?php echo number_format((float) $row['acquisition_value'], 2, ',', '.'); ?></td>
                            <td>
                                <?php
                                $badgeClass = 'bg-success-subtle text-success border-success-subtle';
                                if ($row['condition_status'] === 'Rusak ringan') {
                                    $badgeClass = 'bg-warning-subtle text-warning-emphasis border-warning-subtle';
                                } elseif ($row['condition_status'] === 'Rusak berat') {
                                    $badgeClass = 'bg-danger-subtle text-danger border-danger-subtle';
                                }
                                ?>
                                <span class="badge border <?php echo $badgeClass; ?>"><?php echo e((string) $row['condition_status']); ?></span>
                                <div class="text-muted" style="font-size: 0.76rem;">Lokasi: <?php echo e((string) $row['location']); ?></div>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo e(base_url('modules/inventaris/detail.php?id=' . (int) $row['id'])); ?>"
                                   class="btn btn-outline-success btn-sm" title="Detail & Berkas">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php if ($canWrite): ?>
                                    <a href="<?php echo e(base_url('modules/inventaris/form.php?id=' . (int) $row['id'])); ?>"
                                       class="btn btn-outline-primary btn-sm" title="Edit Data">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if (is_admin()): ?>
                                    <form method="POST" action="<?php echo e(base_url('modules/inventaris/index.php')); ?>" class="d-inline"
                                          onsubmit="return confirm('Pindahkan aset ini ke Tempat Sampah?');">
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