<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Detail Inventaris Desa, Riwayat File & Persetujuan Penggantian PDF
// Lokasi: modules/inventaris/detail.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/archive_helper.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Detail Inventaris Desa';
$activeMenu = 'inventaris';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    redirect_to('modules/inventaris/index.php');
}

$stmt = $conn->prepare(
    'SELECT inv.*, u.full_name AS creator_name
     FROM inventaris inv
     LEFT JOIN users u ON u.id = inv.created_by
     WHERE inv.id = ? AND inv.deleted_at IS NULL
     LIMIT 1'
);
$stmt->bind_param('i', $id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$item) {
    http_response_code(404);
    exit('Data inventaris tidak ditemukan.');
}

$flashSuccess = '';
$flashError = '';

// Aksi 1: Pengajuan penggantian dokumen kepemilikan PDF (Admin & Petugas)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_replace') {
    if (!is_admin() && !is_petugas()) {
        http_response_code(403);
        exit('Anda tidak memiliki izin mengajukan penggantian dokumen.');
    }

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token keamanan tidak valid.';
    } else {
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reason === '') {
            $flashError = 'Alasan penggantian dokumen wajib diisi.';
        } elseif (!isset($_FILES['new_file']) || (int) $_FILES['new_file']['error'] === UPLOAD_ERR_NO_FILE) {
            $flashError = 'Pilih berkas PDF dokumen kepemilikan pengganti terlebih dahulu.';
        } else {
            $uploadRes = validate_and_store_upload($_FILES['new_file'], 'inventaris', 'pdf', 10485760);
            if (!$uploadRes['ok']) {
                $flashError = $uploadRes['error'];
            } else {
                $conn->begin_transaction();
                try {
                    $curStmt = $conn->prepare(
                        "SELECT id, version_number FROM arsip_files
                         WHERE module = 'inventaris' AND record_id = ? AND file_role = 'dokumen_kepemilikan' AND is_active = 1 AND deleted_at IS NULL
                         ORDER BY version_number DESC LIMIT 1"
                    );
                    $curStmt->bind_param('i', $id);
                    $curStmt->execute();
                    $curFile = $curStmt->get_result()->fetch_assoc();
                    $curStmt->close();

                    $maxStmt = $conn->prepare(
                        "SELECT COALESCE(MAX(version_number), 0) AS max_v FROM arsip_files
                         WHERE module = 'inventaris' AND record_id = ? AND file_role = 'dokumen_kepemilikan'"
                    );
                    $maxStmt->bind_param('i', $id);
                    $maxStmt->execute();
                    $nextVersion = ((int) ($maxStmt->get_result()->fetch_assoc()['max_v'] ?? 0)) + 1;
                    $maxStmt->close();

                    $userId = (int) $_SESSION['user_id'];
                    $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;

                    $insF = $conn->prepare(
                        "INSERT INTO arsip_files
                            (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                         VALUES ('inventaris', ?, 'dokumen_kepemilikan', ?, ?, ?, ?, ?, ?, 0, ?, ?)"
                    );
                    $insF->bind_param(
                        'iissssiii',
                        $id,
                        $nextVersion,
                        $uploadRes['original_name'],
                        $uploadRes['stored_name'],
                        $uploadRes['file_path'],
                        $uploadRes['mime_type'],
                        $uploadRes['file_size'],
                        $userId,
                        $opPegawaiId
                    );
                    $insF->execute();
                    $newFileId = (int) $conn->insert_id;
                    $insF->close();

                    $oldFileId = $curFile ? (int) $curFile['id'] : null;
                    $insA = $conn->prepare(
                        "INSERT INTO file_approvals
                            (module, record_id, old_file_id, file_id, reason, status, requested_by, pegawai_id)
                         VALUES ('inventaris', ?, ?, ?, ?, 'pending', ?, ?)"
                    );
                    $insA->bind_param('iiisii', $id, $oldFileId, $newFileId, $reason, $userId, $opPegawaiId);
                    $insA->execute();
                    $insA->close();

                    $admRes = $conn->query("SELECT u.id FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.role_name = 'Admin' AND u.is_active = 1");
                    if ($admRes) {
                        $nTitle = 'Pengajuan Penggantian Dokumen Inventaris';
                        $nMsg = 'Pengajuan penggantian dokumen kepemilikan untuk ' . (string) $item['nomor_register'] . ': ' . $reason;
                        $nStmt = $conn->prepare(
                            "INSERT INTO notifications (user_id, title, message, notif_type, module, record_id)
                             VALUES (?, ?, ?, 'file_approval_request', 'inventaris', ?)"
                        );
                        while ($adm = $admRes->fetch_assoc()) {
                            $admId = (int) $adm['id'];
                            $nStmt->bind_param('issi', $admId, $nTitle, $nMsg, $id);
                            $nStmt->execute();
                        }
                        $nStmt->close();
                    }

                    log_activity($conn, 'request_file_replace', 'inventaris', 'Mengajukan penggantian dokumen kepemilikan inventaris ' . (string) $item['nomor_register'] . ' (Alasan: ' . $reason . ')', $id);
                    $conn->commit();
                    $flashSuccess = 'Pengajuan penggantian dokumen kepemilikan berhasil dikirim dan menunggu persetujuan Admin.';
                } catch (Throwable $e) {
                    $conn->rollback();
                    if (!empty($uploadRes['file_path'])) {
                        @unlink(__DIR__ . '/../../' . $uploadRes['file_path']);
                    }
                    error_log('Gagal ajukan penggantian file inventaris: ' . $e->getMessage());
                    $flashError = 'Gagal menyimpan pengajuan penggantian dokumen.';
                }
            }
        }
    }
}

// Aksi 2: Admin menyetujui atau menolak pengajuan penggantian dokumen kepemilikan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['approve_file', 'reject_file'], true)) {
    if (!is_admin()) {
        http_response_code(403);
        exit('Hanya Admin yang dapat menyetujui atau menolak penggantian dokumen.');
    }

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token keamanan tidak valid.';
    } else {
        $approvalId = (int) ($_POST['approval_id'] ?? 0);
        $reviewNote = trim((string) ($_POST['review_note'] ?? ''));
        $isApprove = ($_POST['action'] === 'approve_file');

        $appStmt = $conn->prepare(
            "SELECT * FROM file_approvals
             WHERE id = ? AND module = 'inventaris' AND record_id = ? AND status = 'pending'
             LIMIT 1"
        );
        $appStmt->bind_param('ii', $approvalId, $id);
        $appStmt->execute();
        $approval = $appStmt->get_result()->fetch_assoc();
        $appStmt->close();

        if (!$approval) {
            $flashError = 'Pengajuan dokumen tidak ditemukan atau sudah diproses.';
        } else {
            $conn->begin_transaction();
            try {
                $adminId = (int) $_SESSION['user_id'];
                $newStatus = $isApprove ? 'approved' : 'rejected';
                $noteVal = $reviewNote !== '' ? $reviewNote : null;

                $updApp = $conn->prepare(
                    'UPDATE file_approvals
                     SET status = ?, reviewed_by = ?, review_note = ?, reviewed_at = NOW()
                     WHERE id = ?'
                );
                $updApp->bind_param('sisi', $newStatus, $adminId, $noteVal, $approvalId);
                $updApp->execute();
                $updApp->close();

                if ($isApprove) {
                    $deactOld = $conn->prepare(
                        "UPDATE arsip_files SET is_active = 0
                         WHERE module = 'inventaris' AND record_id = ? AND file_role = 'dokumen_kepemilikan'"
                    );
                    $deactOld->bind_param('i', $id);
                    $deactOld->execute();
                    $deactOld->close();

                    $newFileId = (int) $approval['file_id'];
                    $actNew = $conn->prepare('UPDATE arsip_files SET is_active = 1 WHERE id = ?');
                    $actNew->bind_param('i', $newFileId);
                    $actNew->execute();
                    $actNew->close();
                }

                $requesterId = (int) $approval['requested_by'];
                $nTitle = $isApprove ? 'Pengajuan Penggantian Dokumen Disetujui' : 'Pengajuan Penggantian Dokumen Ditolak';
                $nMsg = 'Pengajuan penggantian dokumen inventaris ' . (string) $item['nomor_register'] . ' telah ' . ($isApprove ? 'disetujui' : 'ditolak') . ' oleh Admin.';
                $nType = $isApprove ? 'file_approved' : 'file_rejected';
                $nStmt = $conn->prepare(
                    'INSERT INTO notifications (user_id, title, message, notif_type, module, record_id)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $modStr = 'inventaris';
                $nStmt->bind_param('issssi', $requesterId, $nTitle, $nMsg, $nType, $modStr, $id);
                $nStmt->execute();
                $nStmt->close();

                log_activity(
                    $conn,
                    $isApprove ? 'approve_file' : 'reject_file',
                    'inventaris',
                    ($isApprove ? 'Menyetujui' : 'Menolak') . ' penggantian dokumen kepemilikan inventaris ' . (string) $item['nomor_register'],
                    $id
                );

                $conn->commit();
                $flashSuccess = $isApprove
                    ? 'Penggantian dokumen disetujui. Dokumen baru kini aktif dan versi lama tetap tersimpan di riwayat file.'
                    : 'Pengajuan penggantian dokumen ditolak. Dokumen lama tetap menjadi versi aktif.';
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Gagal proses approval file inventaris: ' . $e->getMessage());
                $flashError = 'Terjadi kesalahan saat memproses persetujuan dokumen.';
            }
        }
    }
}

$files = [];
$fStmt = $conn->prepare(
    "SELECT af.*, u.full_name AS uploader_name, p.full_name AS operator_pegawai
     FROM arsip_files af
     LEFT JOIN users u ON u.id = af.uploaded_by
     LEFT JOIN pegawai p ON p.id = af.pegawai_id
     WHERE af.module = 'inventaris' AND af.record_id = ? AND af.deleted_at IS NULL
     ORDER BY af.file_role ASC, af.version_number DESC, af.id DESC"
);
$fStmt->bind_param('i', $id);
$fStmt->execute();
$fRes = $fStmt->get_result();
while ($f = $fRes->fetch_assoc()) {
    $files[] = $f;
}
$fStmt->close();

$activePhoto = null;
foreach ($files as $f) {
    if ($f['file_role'] === 'foto' && (int) $f['is_active'] === 1) {
        $activePhoto = $f;
        break;
    }
}

$approvals = [];
$aStmt = $conn->prepare(
    "SELECT fa.*,
            req_u.full_name AS requester_name,
            req_p.full_name AS requester_pegawai,
            rev_u.full_name AS reviewer_name,
            nf.original_name AS new_file_name,
            nf.version_number AS new_version
     FROM file_approvals fa
     INNER JOIN users req_u ON req_u.id = fa.requested_by
     LEFT JOIN pegawai req_p ON req_p.id = fa.pegawai_id
     LEFT JOIN users rev_u ON rev_u.id = fa.reviewed_by
     LEFT JOIN arsip_files nf ON nf.id = fa.file_id
     WHERE fa.module = 'inventaris' AND fa.record_id = ?
     ORDER BY fa.created_at DESC"
);
$aStmt->bind_param('i', $id);
$aStmt->execute();
$aRes = $aStmt->get_result();
while ($a = $aRes->fetch_assoc()) {
    $approvals[] = $a;
}
$aStmt->close();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1">Detail Inventaris Desa</h1>
        <p class="text-muted small mb-0">No. Register: <strong><?php echo e((string) $item['nomor_register']); ?></strong></p>
    </div>
    <div class="d-flex gap-2">
        <?php if (is_admin() || is_petugas()): ?>
            <a href="<?php echo e(base_url('modules/inventaris/form.php?id=' . (int) $item['id'])); ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-pencil-square me-1"></i> Edit Data
            </a>
        <?php endif; ?>
        <a href="<?php echo e(base_url('modules/inventaris/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success py-2 small"><?php echo e($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger py-2 small"><?php echo e($flashError); ?></div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="desapp-card p-4 h-100">
            <h2 class="h6 fw-bold text-success mb-3">Informasi Aset & Barang</h2>
            <dl class="row small mb-0">
                <dt class="col-sm-4 text-muted">Nomor Register</dt>
                <dd class="col-sm-8 fw-semibold text-success"><?php echo e((string) $item['nomor_register']); ?></dd>

                <dt class="col-sm-4 text-muted">Kode Barang</dt>
                <dd class="col-sm-8 fw-semibold"><?php echo e((string) $item['item_code']); ?></dd>

                <dt class="col-sm-4 text-muted">Nama Barang / Bangunan</dt>
                <dd class="col-sm-8 fw-semibold"><?php echo e((string) $item['item_name']); ?></dd>

                <dt class="col-sm-4 text-muted">Merek / Tipe</dt>
                <dd class="col-sm-8"><?php echo e((string) ($item['brand_type'] ?: '-')); ?></dd>

                <dt class="col-sm-4 text-muted">Spesifikasi</dt>
                <dd class="col-sm-8"><?php echo nl2br(e((string) ($item['specification'] ?: '-'))); ?></dd>

                <dt class="col-sm-4 text-muted">Asal Usul</dt>
                <dd class="col-sm-8"><?php echo e((string) $item['origin']); ?></dd>

                <dt class="col-sm-4 text-muted">Sumber Dana</dt>
                <dd class="col-sm-8"><?php echo e((string) $item['funding_source']); ?></dd>

                <dt class="col-sm-4 text-muted">Tanggal / Tahun Perolehan</dt>
                <dd class="col-sm-8"><?php echo e((string) $item['acquired_date']); ?> (Tahun <?php echo e((string) $item['acquired_year']); ?>)</dd>

                <dt class="col-sm-4 text-muted">Jumlah & Satuan</dt>
                <dd class="col-sm-8"><?php echo number_format((int) $item['quantity']); ?> <?php echo e((string) $item['unit']); ?></dd>

                <dt class="col-sm-4 text-muted">Nilai Perolehan</dt>
                <dd class="col-sm-8 fw-semibold">Rp <?php echo number_format((float) $item['acquisition_value'], 2, ',', '.'); ?></dd>

                <dt class="col-sm-4 text-muted">Kondisi</dt>
                <dd class="col-sm-8"><?php echo e((string) $item['condition_status']); ?></dd>

                <dt class="col-sm-4 text-muted">Lokasi</dt>
                <dd class="col-sm-8"><?php echo e((string) $item['location']); ?></dd>

                <dt class="col-sm-4 text-muted">Penanggung Jawab</dt>
                <dd class="col-sm-8"><?php echo e((string) ($item['person_in_charge'] ?: '-')); ?></dd>

                <dt class="col-sm-4 text-muted">Tanggal Penghapusan</dt>
                <dd class="col-sm-8"><?php echo e((string) ($item['disposal_date'] ?: '-')); ?></dd>

                <dt class="col-sm-4 text-muted">Keterangan</dt>
                <dd class="col-sm-8"><?php echo nl2br(e((string) ($item['notes'] ?: '-'))); ?></dd>
            </dl>
        </div>
    </div>

    <div class="col-lg-4 d-flex flex-column gap-3">
        <div class="desapp-card p-3 text-center">
            <h2 class="h6 fw-bold text-success mb-2">Foto Aset Aktif</h2>
            <?php if ($activePhoto): ?>
                <img src="<?php echo e(base_url('download.php?id=' . (int) $activePhoto['id'] . '&view=1')); ?>"
                     alt="Foto Aset" class="img-thumbnail mb-2" style="max-height: 200px; object-fit: contain;">
                <div class="small text-muted"><?php echo e((string) $activePhoto['original_name']); ?> (v<?php echo (int) $activePhoto['version_number']; ?>)</div>
            <?php else: ?>
                <div class="text-muted small py-4">Belum ada foto aset aktif.</div>
            <?php endif; ?>
        </div>

        <div class="desapp-card p-3">
            <h2 class="h6 fw-bold text-success mb-2">Ajukan Penggantian Dokumen Kepemilikan</h2>
            <?php if (is_admin() || is_petugas()): ?>
                <form method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="request_replace">

                    <div class="mb-2">
                        <label for="new_file" class="form-label small fw-semibold">Dokumen PDF Pengganti <span class="text-danger">*</span></label>
                        <input type="file" class="form-control form-control-sm" id="new_file" name="new_file" accept=".pdf,application/pdf" required>
                    </div>

                    <div class="mb-2">
                        <label for="reason" class="form-label small fw-semibold">Alasan Penggantian <span class="text-danger">*</span></label>
                        <textarea class="form-control form-control-sm" id="reason" name="reason" rows="2" required
                                  placeholder="Alasan penggantian dokumen kepemilikan..."></textarea>
                    </div>

                    <button type="submit" class="btn btn-desapp btn-sm w-100">
                        <i class="bi bi-send me-1"></i> Kirim Pengajuan
                    </button>
                </form>
            <?php else: ?>
                <p class="text-muted small mb-0">Mode <strong><?php echo e(current_role()); ?></strong> hanya memiliki akses baca dan unduh.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Riwayat File -->
<div class="desapp-card p-4 mb-3">
    <h2 class="h6 fw-bold text-success mb-3"><i class="bi bi-files me-1"></i>Riwayat File Foto & Dokumen Kepemilikan</h2>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Jenis File</th>
                    <th>Versi</th>
                    <th>Nama File Asli</th>
                    <th>Ukuran</th>
                    <th>Status</th>
                    <th>Diunggah</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($files)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-3">Belum ada berkas.</td></tr>
                <?php else: ?>
                    <?php foreach ($files as $f): ?>
                        <tr>
                            <td><?php echo e((string) $f['file_role']); ?></td>
                            <td>v<?php echo (int) $f['version_number']; ?></td>
                            <td class="fw-semibold"><?php echo e((string) $f['original_name']); ?></td>
                            <td><?php echo number_format(((int) $f['file_size']) / 1024, 1); ?> KB</td>
                            <td>
                                <?php if ((int) $f['is_active'] === 1): ?>
                                    <span class="badge bg-success">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border">Riwayat / Menunggu</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-muted" style="font-size: 0.78rem;">
                                <?php echo e((string) ($f['operator_pegawai'] ?: $f['uploader_name'] ?: '-')); ?><br>
                                <?php echo e((string) $f['created_at']); ?>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo e(base_url('download.php?id=' . (int) $f['id'])); ?>" class="btn btn-outline-success btn-sm">
                                    <i class="bi bi-download me-1"></i> Unduh
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Riwayat Pengajuan Penggantian Dokumen -->
<div class="desapp-card p-4">
    <h2 class="h6 fw-bold text-success mb-3"><i class="bi bi-check2-square me-1"></i>Riwayat Pengajuan & Persetujuan Penggantian Dokumen</h2>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Tanggal</th>
                    <th>Pengaju</th>
                    <th>File Diajukan</th>
                    <th>Alasan</th>
                    <th>Status</th>
                    <?php if (is_admin()): ?>
                        <th class="text-end">Keputusan Admin</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($approvals)): ?>
                    <tr><td colspan="<?php echo is_admin() ? 6 : 5; ?>" class="text-center text-muted py-3">Belum ada pengajuan penggantian dokumen.</td></tr>
                <?php else: ?>
                    <?php foreach ($approvals as $app): ?>
                        <tr>
                            <td class="text-muted" style="font-size: 0.78rem;"><?php echo e((string) $app['created_at']); ?></td>
                            <td><?php echo e((string) ($app['requester_pegawai'] ?: $app['requester_name'])); ?></td>
                            <td>
                                <?php echo e((string) ($app['new_file_name'] ?? '-')); ?>
                                <span class="text-muted">(v<?php echo (int) ($app['new_version'] ?? 0); ?>)</span>
                            </td>
                            <td><?php echo e((string) $app['reason']); ?></td>
                            <td>
                                <?php if ($app['status'] === 'approved'): ?>
                                    <span class="badge bg-success">Disetujui</span>
                                <?php elseif ($app['status'] === 'rejected'): ?>
                                    <span class="badge bg-danger">Ditolak</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Menunggu</span>
                                <?php endif; ?>
                            </td>
                            <?php if (is_admin()): ?>
                                <td class="text-end">
                                    <?php if ($app['status'] === 'pending'): ?>
                                        <form method="POST" class="d-inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="approval_id" value="<?php echo (int) $app['id']; ?>">
                                            <button type="submit" name="action" value="approve_file" class="btn btn-success btn-sm"
                                                    onclick="return confirm('Setujui penggantian dokumen kepemilikan?');">
                                                Setujui
                                            </button>
                                            <button type="submit" name="action" value="reject_file" class="btn btn-outline-danger btn-sm"
                                                    onclick="return confirm('Tolak pengajuan penggantian dokumen ini?');">
                                                Tolak
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size: 0.76rem;">Diproses oleh <?php echo e((string) ($app['reviewer_name'] ?? 'Admin')); ?></span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>