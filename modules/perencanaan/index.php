<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Modul Perencanaan Desa (Daftar, Pencarian, Filter & Soft Delete)
// Lokasi: modules/perencanaan/index.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Perencanaan Desa';
$activeMenu = 'perencanaan';

$canWrite = is_admin() || is_petugas();
$flashSuccess = '';
$flashError = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {
        $flashSuccess = 'Arsip perencanaan desa berhasil ditambahkan.';
    } elseif ($_GET['msg'] === 'updated') {
        $flashSuccess = 'Metadata perencanaan desa berhasil diperbarui.';
    } elseif ($_GET['msg'] === 'deleted') {
        $flashSuccess = 'Arsip perencanaan desa dipindahkan ke Tempat Sampah.';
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
            $flashError = 'ID arsip tidak valid.';
        } else {
            $sel = $conn->prepare('SELECT id, nomor_register, doc_type, title FROM perencanaan WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $sel->bind_param('i', $id);
            $sel->execute();
            $row = $sel->get_result()->fetch_assoc();
            $sel->close();

            if (!$row) {
                $flashError = 'Data perencanaan tidak ditemukan.';
            } else {
                $conn->begin_transaction();
                try {
                    $del = $conn->prepare('UPDATE perencanaan SET deleted_at = NOW() WHERE id = ?');
                    $del->bind_param('i', $id);
                    $del->execute();
                    $del->close();

                    $summary = $row['doc_type'] . ' - ' . $row['title'];
                    $performedBy = (int) $_SESSION['user_id'];
                    $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;

                    $tlog = $conn->prepare(
                        "INSERT INTO trash_logs (module, record_id, nomor_register, record_summary, action, performed_by, pegawai_id)
                         VALUES ('perencanaan', ?, ?, ?, 'soft_delete', ?, ?)"
                    );
                    $tlog->bind_param('issii', $id, $row['nomor_register'], $summary, $performedBy, $opPegawaiId);
                    $tlog->execute();
                    $tlog->close();

                    log_activity($conn, 'soft_delete', 'perencanaan', 'Memindahkan arsip perencanaan ke tempat sampah: ' . $row['nomor_register'] . ' (' . $summary . ')', $id);
                    $conn->commit();
                    redirect_to('modules/perencanaan/index.php?msg=deleted');
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('Gagal soft delete perencanaan: ' . $e->getMessage());
                    $flashError = 'Terjadi kesalahan saat menghapus arsip perencanaan.';
                }
            }
        }
    }
}

$docTypes = [
    'RPJMDes',
    'RKPDes',
    'Berita Acara Musrenbang',
    'Dokumen Perencanaan Lainnya',
];

$q = trim((string) ($_GET['q'] ?? ''));
$typeFilter = trim((string) ($_GET['doc_type'] ?? ''));
$yearFilter = trim((string) ($_GET['year'] ?? ''));

$where = ['p.deleted_at IS NULL'];
$types = '';
$params = [];

if ($q !== '') {
    $where[] = '(p.nomor_register LIKE ? OR p.doc_number LIKE ? OR p.title LIKE ? OR p.period_label LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}

if ($typeFilter !== '' && in_array($typeFilter, $docTypes, true)) {
    $where[] = 'p.doc_type = ?';
    $types .= 's';
    $params[] = $typeFilter;
}

if ($yearFilter !== '' && preg_match('/^\d{4}$/', $yearFilter)) {
    $where[] = 'p.planning_year = ?';
    $types .= 'i';
    $params[] = (int) $yearFilter;
}

$sql = "SELECT p.*,
        (SELECT COUNT(*) FROM arsip_files af WHERE af.module = 'perencanaan' AND af.record_id = p.id AND af.is_active = 1 AND af.deleted_at IS NULL) AS active_files_count
        FROM perencanaan p
        WHERE " . implode(' AND ', $where) . '
        ORDER BY p.planning_year DESC, p.doc_date DESC, p.id DESC';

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
$yrRes = $conn->query('SELECT DISTINCT planning_year AS thn FROM perencanaan WHERE deleted_at IS NULL ORDER BY thn DESC');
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
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-calendar2-check me-1"></i>Perencanaan Pembangunan Desa</h1>
        <p class="text-muted small mb-0">Pengelolaan arsip RPJMDes, RKPDes, Musrenbang, dan dokumen perencanaan <?php echo e($village['village_name']); ?></p>
    </div>
    <?php if ($canWrite): ?>
        <a href="<?php echo e(base_url('modules/perencanaan/form.php')); ?>" class="btn btn-desapp btn-sm">
            <i class="bi bi-plus-circle me-1"></i> Tambah Dokumen Perencanaan
        </a>
    <?php endif; ?>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success py-2 small"><?php echo e($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger py-2 small"><?php echo e($flashError); ?></div>
<?php endif; ?>

<div class="desapp-card p-3 mb-3">
    <form method="GET" action="<?php echo e(base_url('modules/perencanaan/index.php')); ?>" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="q" class="form-label small fw-semibold mb-1">Pencarian</label>
            <input type="text" class="form-control form-control-sm" id="q" name="q"
                   value="<?php echo e($q); ?>" placeholder="No. register, no. dokumen, judul, atau periode...">
        </div>
        <div class="col-md-4">
            <label for="doc_type" class="form-label small fw-semibold mb-1">Jenis Dokumen</label>
            <select class="form-select form-select-sm" id="doc_type" name="doc_type">
                <option value="">Semua Jenis</option>
                <?php foreach ($docTypes as $dt): ?>
                    <option value="<?php echo e($dt); ?>" <?php echo $typeFilter === $dt ? 'selected' : ''; ?>><?php echo e($dt); ?></option>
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
            <a href="<?php echo e(base_url('modules/perencanaan/index.php')); ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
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
                    <th>No. Register</th>
                    <th>Tahun & Tgl. Dok.</th>
                    <th>Jenis & No. Dokumen</th>
                    <th>Judul & Periode</th>
                    <th>Berkas</th>
                    <th class="text-end" style="width: 170px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Belum ada data perencanaan desa yang sesuai.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td class="fw-semibold text-success"><?php echo e((string) $row['nomor_register']); ?></td>
                            <td>
                                <span class="badge bg-light text-dark border"><?php echo e((string) $row['planning_year']); ?></span>
                                <div class="text-muted" style="font-size: 0.76rem;"><?php echo e((string) $row['doc_date']); ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold text-success"><?php echo e((string) $row['doc_type']); ?></div>
                                <div class="text-muted" style="font-size: 0.76rem;">No: <?php echo e((string) ($row['doc_number'] ?: '-')); ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?php echo e((string) $row['title']); ?></div>
                                <?php if (!empty($row['period_label'])): ?>
                                    <div class="text-muted" style="font-size: 0.76rem;">Periode: <?php echo e((string) $row['period_label']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?php echo (int) $row['active_files_count']; ?> berkas</span>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo e(base_url('modules/perencanaan/detail.php?id=' . (int) $row['id'])); ?>"
                                   class="btn btn-outline-success btn-sm" title="Detail & Versi File">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php if ($canWrite): ?>
                                    <a href="<?php echo e(base_url('modules/perencanaan/form.php?id=' . (int) $row['id'])); ?>"
                                       class="btn btn-outline-primary btn-sm" title="Edit Metadata">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if (is_admin()): ?>
                                    <form method="POST" action="<?php echo e(base_url('modules/perencanaan/index.php')); ?>" class="d-inline"
                                          onsubmit="return confirm('Pindahkan arsip perencanaan ini ke Tempat Sampah?');">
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