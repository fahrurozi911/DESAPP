<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Tempat Sampah Arsip (Restore & Hapus Permanen - Khusus Admin)
// Lokasi: trash.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

require_role(['Admin']);

$village = get_village_profile($conn);
$pageTitle = 'Tempat Sampah';
$activeMenu = 'trash';

$moduleMeta = [
    'surat_masuk' => [
        'label' => 'Surat Masuk',
        'table' => 'surat_masuk',
        'summary_sql' => "CONCAT(letter_number, ' - ', subject)",
        'detail_path' => 'modules/surat_masuk/detail.php',
    ],
    'surat_keluar' => [
        'label' => 'Surat Keluar',
        'table' => 'surat_keluar',
        'summary_sql' => "CONCAT(letter_number, ' - ', subject)",
        'detail_path' => 'modules/surat_keluar/detail.php',
    ],
    'produk_hukum' => [
        'label' => 'Produk Hukum',
        'table' => 'produk_hukum',
        'summary_sql' => "CONCAT(regulation_type, ' No. ', regulation_number, ' - ', title)",
        'detail_path' => 'modules/produk_hukum/detail.php',
    ],
    'inventaris' => [
        'label' => 'Inventaris Desa',
        'table' => 'inventaris',
        'summary_sql' => "CONCAT(item_code, ' - ', item_name)",
        'detail_path' => 'modules/inventaris/detail.php',
    ],
    'pelayanan' => [
        'label' => 'Pelayanan Masyarakat',
        'table' => 'pelayanan',
        'summary_sql' => "CONCAT(service_type, ' - ', applicant_name)",
        'detail_path' => 'modules/pelayanan/detail.php',
    ],
    'keuangan' => [
        'label' => 'Keuangan Desa',
        'table' => 'keuangan',
        'summary_sql' => "CONCAT(doc_type, ' (', doc_number, ') - ', title)",
        'detail_path' => 'modules/keuangan/detail.php',
    ],
];

$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $module = (string) ($_POST['module'] ?? '');
        $recordId = (int) ($_POST['record_id'] ?? 0);

        if (!isset($moduleMeta[$module]) || $recordId <= 0) {
            $flashError = 'Parameter modul atau ID arsip tidak valid.';
        } else {
            $meta = $moduleMeta[$module];
            $table = $meta['table'];

            if ($action === 'restore') {
                $selSql = "SELECT id, nomor_register, {$meta['summary_sql']} AS summary_text FROM {$table} WHERE id = ? AND deleted_at IS NOT NULL LIMIT 1";
                $sel = $conn->prepare($selSql);
                $sel->bind_param('i', $recordId);
                $sel->execute();
                $row = $sel->get_result()->fetch_assoc();
                $sel->close();

                if (!$row) {
                    $flashError = 'Data arsip di Tempat Sampah tidak ditemukan.';
                } else {
                    $conn->begin_transaction();
                    try {
                        $rest = $conn->prepare("UPDATE {$table} SET deleted_at = NULL WHERE id = ?");
                        $rest->bind_param('i', $recordId);
                        $rest->execute();
                        $rest->close();

                        $performedBy = (int) $_SESSION['user_id'];
                        $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;
                        $regNum = (string) $row['nomor_register'];
                        $summary = (string) $row['summary_text'];

                        $tlog = $conn->prepare(
                            'INSERT INTO trash_logs (module, record_id, nomor_register, record_summary, action, performed_by, pegawai_id)
                             VALUES (?, ?, ?, ?, ?, ?, ?)'
                        );
                        $actRestore = 'restore';
                        $tlog->bind_param('sissiii', $module, $recordId, $regNum, $summary, $actRestore, $performedBy, $opPegawaiId);
                        $tlog->execute();
                        $tlog->close();

                        log_activity($conn, 'restore', $module, 'Memulihkan arsip ' . $regNum . ' (' . $summary . ') dari Tempat Sampah', $recordId);
                        $conn->commit();
                        $flashSuccess = 'Arsip ' . e($regNum) . ' berhasil dipulihkan ke modul ' . e($meta['label']) . '.';
                    } catch (Throwable $e) {
                        $conn->rollback();
                        error_log('Gagal restore arsip ' . $module . ': ' . $e->getMessage());
                        $flashError = 'Terjadi kesalahan saat memulihkan arsip.';
                    }
                }
            } elseif ($action === 'permanent_delete') {
                $selSql = "SELECT id, nomor_register, {$meta['summary_sql']} AS summary_text FROM {$table} WHERE id = ? AND deleted_at IS NOT NULL LIMIT 1";
                $sel = $conn->prepare($selSql);
                $sel->bind_param('i', $recordId);
                $sel->execute();
                $row = $sel->get_result()->fetch_assoc();
                $sel->close();

                if (!$row) {
                    $flashError = 'Data arsip di Tempat Sampah tidak ditemukan.';
                } else {
                    $conn->begin_transaction();
                    try {
                        $fStmt = $conn->prepare('SELECT file_path FROM arsip_files WHERE module = ? AND record_id = ?');
                        $fStmt->bind_param('si', $module, $recordId);
                        $fStmt->execute();
                        $fRes = $fStmt->get_result();
                        $pathsToDelete = [];
                        while ($fRow = $fRes->fetch_assoc()) {
                            if (!empty($fRow['file_path'])) {
                                $pathsToDelete[] = (string) $fRow['file_path'];
                            }
                        }
                        $fStmt->close();

                        $performedBy = (int) $_SESSION['user_id'];
                        $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;
                        $regNum = (string) $row['nomor_register'];
                        $summary = (string) $row['summary_text'];

                        $tlog = $conn->prepare(
                            'INSERT INTO trash_logs (module, record_id, nomor_register, record_summary, action, performed_by, pegawai_id)
                             VALUES (?, ?, ?, ?, ?, ?, ?)'
                        );
                        $actPerm = 'permanent_delete';
                        $tlog->bind_param('sissiii', $module, $recordId, $regNum, $summary, $actPerm, $performedBy, $opPegawaiId);
                        $tlog->execute();
                        $tlog->close();

                        $delFiles = $conn->prepare('DELETE FROM arsip_files WHERE module = ? AND record_id = ?');
                        $delFiles->bind_param('si', $module, $recordId);
                        $delFiles->execute();
                        $delFiles->close();

                        $delRec = $conn->prepare("DELETE FROM {$table} WHERE id = ?");
                        $delRec->bind_param('i', $recordId);
                        $delRec->execute();
                        $delRec->close();

                        log_activity($conn, 'permanent_delete', $module, 'Menghapus permanen arsip ' . $regNum . ' (' . $summary . ')', $recordId);
                        $conn->commit();

                        $baseDir = realpath(__DIR__);
                        foreach ($pathsToDelete as $relPath) {
                            $fullPath = realpath(__DIR__ . '/' . ltrim($relPath, '/\\'));
                            if ($baseDir && $fullPath && strpos($fullPath, $baseDir) === 0 && is_file($fullPath)) {
                                @unlink($fullPath);
                            }
                        }

                        $flashSuccess = 'Arsip ' . e($regNum) . ' beserta berkas terkait telah dihapus secara permanen.';
                    } catch (Throwable $e) {
                        $conn->rollback();
                        error_log('Gagal permanent delete arsip ' . $module . ': ' . $e->getMessage());
                        $flashError = 'Terjadi kesalahan saat menghapus arsip secara permanen.';
                    }
                }
            }
        }
    }
}

$moduleFilter = trim((string) ($_GET['module'] ?? ''));
$q = trim((string) ($_GET['q'] ?? ''));

$trashItems = [];
foreach ($moduleMeta as $modKey => $meta) {
    if ($moduleFilter !== '' && $moduleFilter !== $modKey) {
        continue;
    }

    $tbl = $meta['table'];
    $sql = "SELECT id, nomor_register, {$meta['summary_sql']} AS summary_text, deleted_at
            FROM {$tbl}
            WHERE deleted_at IS NOT NULL";
    $types = '';
    $params = [];

    if ($q !== '') {
        $sql .= " AND (nomor_register LIKE ? OR {$meta['summary_sql']} LIKE ?)";
        $like = '%' . $q . '%';
        $types .= 'ss';
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= ' ORDER BY deleted_at DESC, id DESC';
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $trashItems[] = [
            'module' => $modKey,
            'module_label' => $meta['label'],
            'record_id' => (int) $r['id'],
            'nomor_register' => (string) $r['nomor_register'],
            'summary' => (string) $r['summary_text'],
            'deleted_at' => (string) $r['deleted_at'],
        ];
    }
    $stmt->close();
}

usort($trashItems, static function (array $a, array $b): int {
    return strcmp($b['deleted_at'], $a['deleted_at']);
});

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-trash3 me-1"></i>Tempat Sampah Arsip</h1>
        <p class="text-muted small mb-0">Pulihkan arsip yang terhapus sementara atau hapus permanen beserta berkas fisiknya</p>
    </div>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success py-2 small"><?php echo e($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger py-2 small"><?php echo e($flashError); ?></div>
<?php endif; ?>

<div class="desapp-card p-3 mb-3">
    <form method="GET" action="<?php echo e(base_url('trash.php')); ?>" class="row g-2 align-items-end">
        <div class="col-md-5">
            <label for="q" class="form-label small fw-semibold mb-1">Pencarian</label>
            <input type="text" class="form-control form-control-sm" id="q" name="q"
                   value="<?php echo e($q); ?>" placeholder="Cari nomor register atau ringkasan arsip...">
        </div>
        <div class="col-md-4">
            <label for="module" class="form-label small fw-semibold mb-1">Modul</label>
            <select class="form-select form-select-sm" id="module" name="module">
                <option value="">Semua Modul</option>
                <?php foreach ($moduleMeta as $mKey => $mInfo): ?>
                    <option value="<?php echo e($mKey); ?>" <?php echo $moduleFilter === $mKey ? 'selected' : ''; ?>>
                        <?php echo e($mInfo['label']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-1">
            <button type="submit" class="btn btn-desapp btn-sm w-100"><i class="bi bi-search me-1"></i>Filter</button>
            <a href="<?php echo e(base_url('trash.php')); ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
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
                    <th>Modul</th>
                    <th>No. Register</th>
                    <th>Ringkasan Arsip</th>
                    <th>Dihapus Pada</th>
                    <th class="text-end" style="width: 210px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($trashItems)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">Tidak ada arsip di Tempat Sampah.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($trashItems as $item): ?>
                        <tr>
                            <td>
                                <span class="badge bg-secondary-subtle text-secondary border">
                                    <?php echo e($item['module_label']); ?>
                                </span>
                            </td>
                            <td class="fw-semibold text-success"><?php echo e($item['nomor_register']); ?></td>
                            <td><?php echo e($item['summary']); ?></td>
                            <td class="text-muted" style="font-size: 0.78rem;"><?php echo e($item['deleted_at']); ?></td>
                            <td class="text-end">
                                <form method="POST" action="<?php echo e(base_url('trash.php')); ?>" class="d-inline"
                                      onsubmit="return confirm('Pulihkan arsip ini kembali ke modul aktif?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="module" value="<?php echo e($item['module']); ?>">
                                    <input type="hidden" name="record_id" value="<?php echo (int) $item['record_id']; ?>">
                                    <button type="submit" class="btn btn-outline-success btn-sm" title="Pulihkan">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i>Pulihkan
                                    </button>
                                </form>

                                <form method="POST" action="<?php echo e(base_url('trash.php')); ?>" class="d-inline"
                                      onsubmit="return confirm('PERINGATAN: Hapus permanen arsip beserta seluruh file fisiknya? Tindakan ini tidak dapat dibatalkan.');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="permanent_delete">
                                    <input type="hidden" name="module" value="<?php echo e($item['module']); ?>">
                                    <input type="hidden" name="record_id" value="<?php echo (int) $item['record_id']; ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus Permanen">
                                        <i class="bi bi-x-octagon"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>