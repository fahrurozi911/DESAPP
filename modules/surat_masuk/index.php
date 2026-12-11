<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Modul Surat Masuk (Daftar, Pencarian, Filter & Soft Delete)
// Lokasi: modules/surat_masuk/index.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Surat Masuk';
$activeMenu = 'surat_masuk';

$canWrite = is_admin() || is_petugas();
$flashSuccess = '';
$flashError = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {
        $flashSuccess = 'Arsip surat masuk berhasil ditambahkan.';
    } elseif ($_GET['msg'] === 'updated') {
        $flashSuccess = 'Metadata surat masuk berhasil diperbarui.';
    } elseif ($_GET['msg'] === 'deleted') {
        $flashSuccess = 'Arsip surat masuk dipindahkan ke Tempat Sampah.';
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
            $sel = $conn->prepare('SELECT id, nomor_register, letter_number, subject FROM surat_masuk WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $sel->bind_param('i', $id);
            $sel->execute();
            $row = $sel->get_result()->fetch_assoc();
            $sel->close();

            if (!$row) {
                $flashError = 'Data surat masuk tidak ditemukan.';
            } else {
                $conn->begin_transaction();
                try {
                    $del = $conn->prepare('UPDATE surat_masuk SET deleted_at = NOW() WHERE id = ?');
                    $del->bind_param('i', $id);
                    $del->execute();
                    $del->close();

                    $summary = $row['letter_number'] . ' - ' . $row['subject'];
                    $performedBy = (int) $_SESSION['user_id'];
                    $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;

                    $tlog = $conn->prepare(
                        "INSERT INTO trash_logs (module, record_id, nomor_register, record_summary, action, performed_by, pegawai_id)
                         VALUES ('surat_masuk', ?, ?, ?, 'soft_delete', ?, ?)"
                    );
                    $tlog->bind_param('issii', $id, $row['nomor_register'], $summary, $performedBy, $opPegawaiId);
                    $tlog->execute();
                    $tlog->close();

                    log_activity($conn, 'soft_delete', 'surat_masuk', 'Memindahkan surat masuk ke tempat sampah: ' . $row['nomor_register'] . ' (' . $summary . ')', $id);
                    $conn->commit();
                    redirect_to('modules/surat_masuk/index.php?msg=deleted');
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('Gagal soft delete surat_masuk: ' . $e->getMessage());
                    $flashError = 'Terjadi kesalahan saat menghapus arsip surat masuk.';
                }
            }
        }
    }
}

// Filter & Pencarian
$q = trim((string) ($_GET['q'] ?? ''));
$yearFilter = trim((string) ($_GET['year'] ?? ''));
$monthFilter = trim((string) ($_GET['month'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));

$where = ['sm.deleted_at IS NULL'];
$types = '';
$params = [];

if ($q !== '') {
    $where[] = '(sm.nomor_register LIKE ? OR sm.letter_number LIKE ? OR sm.sender LIKE ? OR sm.subject LIKE ? OR sm.forwarded_to LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'sssss';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($yearFilter !== '' && preg_match('/^\d{4}$/', $yearFilter)) {
    $where[] = 'YEAR(sm.received_date) = ?';
    $types .= 'i';
    $params[] = (int) $yearFilter;
}

if ($monthFilter !== '' && preg_match('/^(0?[1-9]|1[0-2])$/', $monthFilter)) {
    $where[] = 'MONTH(sm.received_date) = ?';
    $types .= 'i';
    $params[] = (int) $monthFilter;
}

$validStatuses = ['Diterima', 'Diproses', 'Diteruskan', 'Selesai'];
if ($statusFilter !== '' && in_array($statusFilter, $validStatuses, true)) {
    $where[] = 'sm.status = ?';
    $types .= 's';
    $params[] = $statusFilter;
}

$sql = "SELECT sm.*,
        (SELECT COUNT(*) FROM arsip_files af WHERE af.module = 'surat_masuk' AND af.record_id = sm.id AND af.is_active = 1 AND af.deleted_at IS NULL) AS active_files_count
        FROM surat_masuk sm
        WHERE " . implode(' AND ', $where) . '
        ORDER BY sm.received_date DESC, sm.id DESC';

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

// Daftar tahun tersedia untuk dropdown filter
$years = [];
$yrRes = $conn->query('SELECT DISTINCT YEAR(received_date) AS thn FROM surat_masuk WHERE deleted_at IS NULL ORDER BY thn DESC');
if ($yrRes) {
    while ($yr = $yrRes->fetch_assoc()) {
        if (!empty($yr['thn'])) {
            $years[] = (string) $yr['thn'];
        }
    }
}

$months = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
];

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-box-arrow-in-down me-1"></i>Agenda Surat Masuk</h1>
        <p class="text-muted small mb-0">Pengelolaan arsip surat yang diterima Pemerintah <?php echo e($village['village_name']); ?></p>
    </div>
    <?php if ($canWrite): ?>
        <a href="<?php echo e(base_url('modules/surat_masuk/form.php')); ?>" class="btn btn-desapp btn-sm">
            <i class="bi bi-plus-circle me-1"></i> Tambah Surat Masuk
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
    <form method="GET" action="<?php echo e(base_url('modules/surat_masuk/index.php')); ?>" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="q" class="form-label small fw-semibold mb-1">Pencarian</label>
            <input type="text" class="form-control form-control-sm" id="q" name="q"
                   value="<?php echo e($q); ?>" placeholder="No. register, no. surat, pengirim, perihal...">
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
        <div class="col-md-2">
            <label for="month" class="form-label small fw-semibold mb-1">Bulan</label>
            <select class="form-select form-select-sm" id="month" name="month">
                <option value="">Semua Bulan</option>
                <?php foreach ($months as $mKey => $mLabel): ?>
                    <option value="<?php echo e($mKey); ?>" <?php echo $monthFilter === $mKey ? 'selected' : ''; ?>><?php echo e($mLabel); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="status" class="form-label small fw-semibold mb-1">Status</label>
            <select class="form-select form-select-sm" id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach ($validStatuses as $st): ?>
                    <option value="<?php echo e($st); ?>" <?php echo $statusFilter === $st ? 'selected' : ''; ?>><?php echo e($st); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-desapp btn-sm w-100"><i class="bi bi-search me-1"></i>Filter</button>
            <a href="<?php echo e(base_url('modules/surat_masuk/index.php')); ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
                <i class="bi bi-arrow-counterclockwise"></i>
            </a>
        </div>
    </form>
</div>

<!-- Tabel Surat Masuk -->
<div class="desapp-card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>No. Register</th>
                    <th>Tgl. Diterima</th>
                    <th>No. & Tgl. Surat</th>
                    <th>Pengirim</th>
                    <th>Perihal</th>
                    <th>Status</th>
                    <th>File Aktif</th>
                    <th class="text-end" style="width: 170px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Belum ada data surat masuk yang sesuai.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td class="fw-semibold text-success"><?php echo e((string) $row['nomor_register']); ?></td>
                            <td><?php echo e((string) $row['received_date']); ?></td>
                            <td>
                                <div class="fw-semibold"><?php echo e((string) $row['letter_number']); ?></div>
                                <div class="text-muted" style="font-size: 0.76rem;">Tgl. Surat: <?php echo e((string) $row['letter_date']); ?></div>
                            </td>
                            <td><?php echo e((string) $row['sender']); ?></td>
                            <td>
                                <div class="fw-semibold"><?php echo e((string) $row['subject']); ?></div>
                                <?php if (!empty($row['forwarded_to'])): ?>
                                    <div class="text-muted" style="font-size: 0.76rem;">Diteruskan: <?php echo e((string) $row['forwarded_to']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                    <?php echo e((string) $row['status']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?php echo (int) $row['active_files_count']; ?> berkas</span>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo e(base_url('modules/surat_masuk/detail.php?id=' . (int) $row['id'])); ?>"
                                   class="btn btn-outline-success btn-sm" title="Detail & Versi File">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php if ($canWrite): ?>
                                    <a href="<?php echo e(base_url('modules/surat_masuk/form.php?id=' . (int) $row['id'])); ?>"
                                       class="btn btn-outline-primary btn-sm" title="Edit Metadata">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if (is_admin()): ?>
                                    <form method="POST" action="<?php echo e(base_url('modules/surat_masuk/index.php')); ?>" class="d-inline"
                                          onsubmit="return confirm('Pindahkan surat masuk ini ke Tempat Sampah?');">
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