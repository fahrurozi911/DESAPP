<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Modul Pelayanan Masyarakat (Arsip Surat Selesai Diterbitkan)
// Lokasi: modules/pelayanan/index.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Pelayanan Masyarakat';$activeMenu = 'pelayanan';

$canWrite = is_admin() || is_petugas();
$flashSuccess = '';$flashError = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {$flashSuccess = 'Arsip surat pelayanan masyarakat berhasil ditambahkan.';
    } elseif ($_GET['msg'] === 'updated') {$flashSuccess = 'Metadata arsip pelayanan masyarakat berhasil diperbarui.';
    } elseif ($_GET['msg'] === 'deleted') {$flashSuccess = 'Arsip pelayanan masyarakat dipindahkan ke Tempat Sampah.';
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
        if ($id <= 0) {$flashError = 'ID arsip tidak valid.';
        } else {
            $sel =$conn->prepare('SELECT id, nomor_register, service_type, applicant_name FROM pelayanan WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $sel->bind_param('i',$id);
            $sel->execute();$row = $sel->get_result()->fetch_assoc();$sel->close();

            if (!$row) {$flashError = 'Data pelayanan tidak ditemukan.';
            } else {
                $conn->begin_transaction();
                try {
                    $del =$conn->prepare('UPDATE pelayanan SET deleted_at = NOW() WHERE id = ?');
                    $del->bind_param('i',$id);
                    $del->execute();$del->close();

                    $summary = $row['service_type'] . ' - ' .$row['applicant_name'];
                    $performedBy = (int)$_SESSION['user_id'];
                    $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;

                    $tlog =$conn->prepare(
                        "INSERT INTO trash_logs (module, record_id, nomor_register, record_summary, action, performed_by, pegawai_id)
                         VALUES ('pelayanan', ?, ?, ?, 'soft_delete', ?, ?)"
                    );
                    $tlog->bind_param('issii',$id, $row['nomor_register'],$summary, $performedBy,$opPegawaiId);
                    $tlog->execute();$tlog->close();

                    log_activity($conn, 'soft_delete', 'pelayanan', 'Memindahkan arsip pelayanan ke tempat sampah: ' . $row['nomor_register'] . ' (' .$summary . ')', $id);$conn->commit();
                    redirect_to('modules/pelayanan/index.php?msg=deleted');
                } catch (Throwable $e) {$conn->rollback();
                    error_log('Gagal soft delete pelayanan: ' . $e->getMessage());$flashError = 'Terjadi kesalahan saat menghapus arsip pelayanan.';
                }
            }
        }
    }
}

$serviceTypes = [
    'Surat Keterangan Usaha (SKU)',
    'Surat Keterangan Tidak Mampu (SKTM)',
    'Surat Keterangan Domisili',
    'Surat Pengantar SKCK',
    'Surat Kelahiran',
    'Surat Kematian',
    'Surat Pengantar Nikah N1–N4',
    'Surat Pindah',
];

$q = trim((string) ($_GET['q'] ?? ''));
$serviceFilter = trim((string) ($_GET['service_type'] ?? ''));
$yearFilter = trim((string) ($_GET['year'] ?? ''));

$where = ['p.deleted_at IS NULL'];
$types = '';$params = [];

if ($q !== '') {$where[] = '(p.nomor_register LIKE ? OR p.service_type LIKE ? OR p.applicant_nik LIKE ? OR p.applicant_name LIKE ? OR p.purpose LIKE ? OR p.signatory LIKE ?)';
    $like = '%' . $q . '%';$types .= 'ssssss';
    array_push($params, $like,$like, $like,$like, $like,$like);
}

if ($serviceFilter !== '' && in_array($serviceFilter,$serviceTypes, true)) {
    $where[] = 'p.service_type = ?';$types .= 's';
    $params[] =$serviceFilter;
}

if ($yearFilter !== '' && preg_match('/^\d{4}$/',$yearFilter)) {
    $where[] = 'YEAR(p.letter_date) = ?';$types .= 'i';
    $params[] = (int)$yearFilter;
}

$sql = "SELECT p.*,
        (SELECT COUNT(*) FROM arsip_files af WHERE af.module = 'pelayanan' AND af.record_id = p.id AND af.is_active = 1 AND af.deleted_at IS NULL) AS active_files_count
        FROM pelayanan p
        WHERE " . implode(' AND ', $where) . '
        ORDER BY p.letter_date DESC, p.id DESC';

$stmt = $conn->prepare($sql);
if ($types !== '') {$stmt->bind_param($types, ...$params);
}
$stmt->execute();$rows = [];
$res =$stmt->get_result();
while ($r =$res->fetch_assoc()) {
    $rows[] =$r;
}
$stmt->close();

$years = [];
$yrRes =$conn->query('SELECT DISTINCT YEAR(letter_date) AS thn FROM pelayanan WHERE deleted_at IS NULL ORDER BY thn DESC');
if ($yrRes) {
    while ($yr =$yrRes->fetch_assoc()) {
        if (!empty($yr['thn'])) {
            $years[] = (string)$yr['thn'];
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-file-earmark-person me-1"></i>Arsip Pelayanan Masyarakat</h1>
        <p class="text-muted small mb-0">Penyimpanan arsip surat pelayanan masyarakat yang sudah selesai diterbitkan di <?php echo e($village['village_name']); ?></p>
    </div>
    <?php if ($canWrite): ?>
        <a href="<?php echo e(base_url('modules/pelayanan/form.php')); ?>" class="btn btn-desapp btn-sm">
            <i class="bi bi-plus-circle me-1"></i> Tambah Arsip Surat Selesai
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
    <form method="GET" action="<?php echo e(base_url('modules/pelayanan/index.php')); ?>" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="q" class="form-label small fw-semibold mb-1">Pencarian</label>
            <input type="text" class="form-control form-control-sm" id="q" name="q"
                   value="<?php echo e($q); ?>" placeholder="No. register, NIK, nama pemohon, tujuan, penandatangan...">
        </div>
        <div class="col-md-4">
            <label for="service_type" class="form-label small fw-semibold mb-1">Jenis Layanan</label>
            <select class="form-select form-select-sm" id="service_type" name="service_type">
                <option value="">Semua Jenis Layanan</option>
                <?php foreach ($serviceTypes as$st): ?>
                    <option value="<?php echo e($st); ?>" <?php echo $serviceFilter ===$st ? 'selected' : ''; ?>><?php echo e($st); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="year" class="form-label small fw-semibold mb-1">Tahun</label>
            <select class="form-select form-select-sm" id="year" name="year">
                <option value="">Semua Tahun</option>
                <?php foreach ($years as$yr): ?>
                    <option value="<?php echo e($yr); ?>" <?php echo $yearFilter ===$yr ? 'selected' : ''; ?>><?php echo e($yr); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-desapp btn-sm w-100"><i class="bi bi-search me-1"></i>Filter</button>
            <a href="<?php echo e(base_url('modules/pelayanan/index.php')); ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
                <i class="bi bi-arrow-counterclockwise"></i>
            </a>
        </div>
    </form>
</div>

<!-- Tabel Pelayanan Masyarakat -->
<div class="desapp-card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>No. Register</th>
                    <th>Tgl. Surat</th>
                    <th>Jenis Layanan</th>
                    <th>Pemohon & NIK</th>
                    <th>Tujuan & Penandatangan</th>
                    <th>Berkas</th>
                    <th class="text-end" style="width: 170px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Belum ada arsip surat pelayanan masyarakat yang sesuai.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as$row): ?>
                        <tr>
                            <td class="fw-semibold text-success"><?php echo e((string) $row['nomor_register']); ?></td>
                            <td><?php echo e((string) $row['letter_date']); ?></td>
                            <td>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                    <?php echo e((string) $row['service_type']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="fw-semibold"><?php echo e((string) $row['applicant_name']); ?></div>
                                <div class="text-muted" style="font-size: 0.76rem;">NIK: <?php echo e((string) $row['applicant_nik']); ?></div>
                            </td>
                            <td>
                                <div><?php echo e((string) $row['purpose']); ?></div>
                                <div class="text-muted" style="font-size: 0.76rem;">TTD: <?php echo e((string) $row['signatory']); ?></div>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?php echo (int) $row['active_files_count']; ?> berkas</span>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo e(base_url('modules/pelayanan/detail.php?id=' . (int) $row['id'])); ?>"
                                   class="btn btn-outline-success btn-sm" title="Detail & Versi File">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php if ($canWrite): ?>
                                    <a href="<?php echo e(base_url('modules/pelayanan/form.php?id=' . (int) $row['id'])); ?>"
                                       class="btn btn-outline-primary btn-sm" title="Edit Metadata">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if (is_admin()): ?>
                                    <form method="POST" action="<?php echo e(base_url('modules/pelayanan/index.php')); ?>" class="d-inline"
                                          onsubmit="return confirm('Pindahkan arsip pelayanan ini ke Tempat Sampah?');">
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