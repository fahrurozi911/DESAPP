<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Tambah & Edit Metadata Surat Keluar + Upload PDF
// Lokasi: modules/surat_keluar/form.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/archive_helper.php';

require_role(['Admin', 'Petugas']);

$village = get_village_profile($conn);
$activeMenu = 'surat_keluar';

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEdit = $editId > 0;
$pageTitle = $isEdit ? 'Edit Metadata Surat Keluar' : 'Tambah Surat Keluar';

$data = [
    'nomor_register' => '',
    'sent_date' => date('Y-m-d'),
    'letter_number' => '',
    'recipient' => '',
    'subject' => '',
    'sent_by_unit' => '',
    'status' => 'Diproses',
    'notes' => '',
];

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM surat_keluar WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        http_response_code(404);
        exit('Data surat keluar tidak ditemukan.');
    }
    $data = array_merge($data, $existing);
}

$validStatuses = ['Diproses', 'Dikirim', 'Selesai'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $data['sent_date'] = trim((string) ($_POST['sent_date'] ?? ''));
        $data['letter_number'] = trim((string) ($_POST['letter_number'] ?? ''));
        $data['recipient'] = trim((string) ($_POST['recipient'] ?? ''));
        $data['subject'] = trim((string) ($_POST['subject'] ?? ''));
        $data['sent_by_unit'] = trim((string) ($_POST['sent_by_unit'] ?? ''));
        $data['status'] = (string) ($_POST['status'] ?? 'Diproses');
        $data['notes'] = trim((string) ($_POST['notes'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['sent_date'])) {
            $errors[] = 'Tanggal pengiriman wajib diisi dengan format yang valid.';
        }
        if ($data['letter_number'] === '') {
            $errors[] = 'Nomor surat wajib diisi.';
        }
        if ($data['recipient'] === '') {
            $errors[] = 'Penerima surat wajib diisi.';
        }
        if ($data['subject'] === '') {
            $errors[] = 'Perihal surat wajib diisi.';
        }
        if ($data['sent_by_unit'] === '') {
            $errors[] = 'Bagian pengirim wajib diisi.';
        }
        if (!in_array($data['status'], $validStatuses, true)) {
            $errors[] = 'Status surat keluar tidak valid.';
        }

        // Validasi file utama PDF saat tambah baru
        $mainFileUpload = null;
        if (!$isEdit) {
            if (!isset($_FILES['file_utama']) || (int) $_FILES['file_utama']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'File utama surat dalam format PDF wajib diunggah.';
            } else {
                $resMain = validate_and_store_upload($_FILES['file_utama'], 'surat_keluar', 'pdf', 10485760);
                if (!$resMain['ok']) {
                    $errors[] = 'File utama: ' . $resMain['error'];
                } else {
                    $mainFileUpload = $resMain;
                }
            }
        }

        // Validasi file pendukung PDF (opsional, multi-file)
        $supportUploads = [];
        if (empty($errors) && isset($_FILES['file_pendukung']) && isset($_FILES['file_pendukung']['name']) && is_array($_FILES['file_pendukung']['name'])) {
            $totalSup = count($_FILES['file_pendukung']['name']);
            for ($i = 0; $i < $totalSup; $i++) {
                $errCode = (int) ($_FILES['file_pendukung']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                if ($errCode === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $singleFile = [
                    'name' => $_FILES['file_pendukung']['name'][$i],
                    'type' => $_FILES['file_pendukung']['type'][$i] ?? '',
                    'tmp_name' => $_FILES['file_pendukung']['tmp_name'][$i] ?? '',
                    'error' => $errCode,
                    'size' => $_FILES['file_pendukung']['size'][$i] ?? 0,
                ];
                $resSup = validate_and_store_upload($singleFile, 'surat_keluar', 'pdf', 10485760);
                if (!$resSup['ok']) {
                    $errors[] = 'File pendukung #' . ($i + 1) . ': ' . $resSup['error'];
                    break;
                }
                $supportUploads[] = $resSup;
            }
        }

        if (empty($errors)) {
            $conn->begin_transaction();
            try {
                $userId = (int) $_SESSION['user_id'];
                $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;
                $notesVal = $data['notes'] !== '' ? $data['notes'] : null;

                if (!$isEdit) {
                    $yearRef = (int) substr($data['sent_date'], 0, 4);
                    $regNum = generate_register_number($conn, 'surat_keluar', $yearRef);

                    $ins = $conn->prepare(
                        'INSERT INTO surat_keluar
                            (nomor_register, sent_date, letter_number, recipient, subject, sent_by_unit, status, notes, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->bind_param(
                        'ssssssssi',
                        $regNum,
                        $data['sent_date'],
                        $data['letter_number'],
                        $data['recipient'],
                        $data['subject'],
                        $data['sent_by_unit'],
                        $data['status'],
                        $notesVal,
                        $userId
                    );
                    $ins->execute();
                    $recordId = (int) $conn->insert_id;
                    $ins->close();

                    $fIns = $conn->prepare(
                        "INSERT INTO arsip_files
                            (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                         VALUES ('surat_keluar', ?, 'utama', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
                    );
                    $fIns->bind_param(
                        'issssiii',
                        $recordId,
                        $mainFileUpload['original_name'],
                        $mainFileUpload['stored_name'],
                        $mainFileUpload['file_path'],
                        $mainFileUpload['mime_type'],
                        $mainFileUpload['file_size'],
                        $userId,
                        $opPegawaiId
                    );
                    $fIns->execute();
                    $fIns->close();

                    foreach ($supportUploads as $sup) {
                        $sIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('surat_keluar', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
                        );
                        $sIns->bind_param(
                            'issssiii',
                            $recordId,
                            $sup['original_name'],
                            $sup['stored_name'],
                            $sup['file_path'],
                            $sup['mime_type'],
                            $sup['file_size'],
                            $userId,
                            $opPegawaiId
                        );
                        $sIns->execute();
                        $sIns->close();
                    }

                    log_activity($conn, 'create', 'surat_keluar', 'Menambahkan surat keluar ' . $regNum . ' (' . $data['letter_number'] . ')', $recordId);
                    $conn->commit();
                    redirect_to('modules/surat_keluar/index.php?msg=created');
                } else {
                    $upd = $conn->prepare(
                        'UPDATE surat_keluar
                         SET sent_date = ?, letter_number = ?, recipient = ?, subject = ?, sent_by_unit = ?, status = ?, notes = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param(
                        'sssssssi',
                        $data['sent_date'],
                        $data['letter_number'],
                        $data['recipient'],
                        $data['subject'],
                        $data['sent_by_unit'],
                        $data['status'],
                        $notesVal,
                        $editId
                    );
                    $upd->execute();
                    $upd->close();

                    foreach ($supportUploads as $sup) {
                        $sIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('surat_keluar', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
                        );
                        $sIns->bind_param(
                            'issssiii',
                            $editId,
                            $sup['original_name'],
                            $sup['stored_name'],
                            $sup['file_path'],
                            $sup['mime_type'],
                            $sup['file_size'],
                            $userId,
                            $opPegawaiId
                        );
                        $sIns->execute();
                        $sIns->close();
                    }

                    log_activity($conn, 'update', 'surat_keluar', 'Memperbarui metadata surat keluar ' . $data['nomor_register'], $editId);
                    $conn->commit();
                    redirect_to('modules/surat_keluar/index.php?msg=updated');
                }
            } catch (Throwable $e) {
                $conn->rollback();
                if ($mainFileUpload && !empty($mainFileUpload['file_path'])) {
                    @unlink(__DIR__ . '/../../' . $mainFileUpload['file_path']);
                }
                foreach ($supportUploads as $sup) {
                    if (!empty($sup['file_path'])) {
                        @unlink(__DIR__ . '/../../' . $sup['file_path']);
                    }
                }
                error_log('Gagal simpan surat_keluar: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan data surat keluar ke database.';
            }
        } else {
            if ($mainFileUpload && !empty($mainFileUpload['file_path'])) {
                @unlink(__DIR__ . '/../../' . $mainFileUpload['file_path']);
            }
            foreach ($supportUploads as $sup) {
                if (!empty($sup['file_path'])) {
                    @unlink(__DIR__ . '/../../' . $sup['file_path']);
                }
            }
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><?php echo e($pageTitle); ?></h1>
        <p class="text-muted small mb-0">Penggantian file utama dilakukan melalui pengajuan & persetujuan Admin pada halaman detail</p>
    </div>
    <a href="<?php echo e(base_url('modules/surat_keluar/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger small">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?php echo e($err); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="desapp-card p-4">
    <form method="POST" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>

        <div class="row g-3">
            <?php if ($isEdit): ?>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Nomor Register</label>
                    <input type="text" class="form-control form-control-sm bg-light" value="<?php echo e((string) $data['nomor_register']); ?>" readonly>
                </div>
            <?php endif; ?>

            <div class="col-md-4">
                <label for="sent_date" class="form-label small fw-semibold">Tanggal Pengiriman <span class="text-danger">*</span></label>
                <input type="date" class="form-control form-control-sm" id="sent_date" name="sent_date"
                       value="<?php echo e((string) $data['sent_date']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="letter_number" class="form-label small fw-semibold">Nomor Surat <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="letter_number" name="letter_number"
                       value="<?php echo e((string) $data['letter_number']); ?>" required>
            </div>

            <div class="col-md-6">
                <label for="recipient" class="form-label small fw-semibold">Penerima <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="recipient" name="recipient"
                       value="<?php echo e((string) $data['recipient']); ?>" required>
            </div>

            <div class="col-md-6">
                <label for="sent_by_unit" class="form-label small fw-semibold">Dikirim Oleh Bagian <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="sent_by_unit" name="sent_by_unit"
                       value="<?php echo e((string) $data['sent_by_unit']); ?>" required placeholder="Contoh: Sekretariat Desa / Kasi Pelayanan">
            </div>

            <div class="col-md-8">
                <label for="subject" class="form-label small fw-semibold">Perihal <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="subject" name="subject"
                       value="<?php echo e((string) $data['subject']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="status" class="form-label small fw-semibold">Status <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="status" name="status" required>
                    <?php foreach ($validStatuses as $st): ?>
                        <option value="<?php echo e($st); ?>" <?php echo $data['status'] === $st ? 'selected' : ''; ?>>
                            <?php echo e($st); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if (!$isEdit): ?>
                <div class="col-md-6">
                    <label for="file_utama" class="form-label small fw-semibold">File Utama Surat (PDF, maks 10 MB) <span class="text-danger">*</span></label>
                    <input type="file" class="form-control form-control-sm" id="file_utama" name="file_utama" accept=".pdf,application/pdf" required>
                </div>
            <?php endif; ?>

            <div class="col-md-6">
                <label for="file_pendukung" class="form-label small fw-semibold">File Pendukung (PDF, opsional, bisa lebih dari satu)</label>
                <input type="file" class="form-control form-control-sm" id="file_pendukung" name="file_pendukung[]" accept=".pdf,application/pdf" multiple>
            </div>

            <div class="col-12">
                <label for="notes" class="form-label small fw-semibold">Keterangan</label>
                <textarea class="form-control form-control-sm" id="notes" name="notes" rows="3"><?php echo e((string) ($data['notes'] ?? '')); ?></textarea>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-desapp btn-sm px-4">
                <i class="bi bi-save me-1"></i> Simpan Surat Keluar
            </button>
            <a href="<?php echo e(base_url('modules/surat_keluar/index.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>