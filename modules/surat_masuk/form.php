<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Tambah & Edit Metadata Surat Masuk + Upload PDF
// Lokasi: modules/surat_masuk/form.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/archive_helper.php';

require_role(['Admin', 'Petugas']);

$village = get_village_profile($conn);
$activeMenu = 'surat_masuk';

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEdit = $editId > 0;
$pageTitle = $isEdit ? 'Edit Metadata Surat Masuk' : 'Tambah Surat Masuk';

$data = [
    'nomor_register' => '',
    'received_date' => date('Y-m-d'),
    'letter_date' => date('Y-m-d'),
    'letter_number' => '',
    'sender' => '',
    'subject' => '',
    'forwarded_to' => '',
    'status' => 'Diterima',
    'notes' => '',
];

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM surat_masuk WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        http_response_code(404);
        exit('Data surat masuk tidak ditemukan.');
    }
    $data = array_merge($data, $existing);
}

$validStatuses = ['Diterima', 'Diproses', 'Diteruskan', 'Selesai'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $data['received_date'] = trim((string) ($_POST['received_date'] ?? ''));
        $data['letter_date'] = trim((string) ($_POST['letter_date'] ?? ''));
        $data['letter_number'] = trim((string) ($_POST['letter_number'] ?? ''));
        $data['sender'] = trim((string) ($_POST['sender'] ?? ''));
        $data['subject'] = trim((string) ($_POST['subject'] ?? ''));
        $data['forwarded_to'] = trim((string) ($_POST['forwarded_to'] ?? ''));
        $data['status'] = (string) ($_POST['status'] ?? 'Diterima');
        $data['notes'] = trim((string) ($_POST['notes'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['received_date'])) {
            $errors[] = 'Tanggal diterima wajib diisi dengan format yang valid.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['letter_date'])) {
            $errors[] = 'Tanggal surat wajib diisi dengan format yang valid.';
        }
        if ($data['letter_number'] === '') {
            $errors[] = 'Nomor surat wajib diisi.';
        }
        if ($data['sender'] === '') {
            $errors[] = 'Pengirim surat wajib diisi.';
        }
        if ($data['subject'] === '') {
            $errors[] = 'Perihal surat wajib diisi.';
        }
        if (!in_array($data['status'], $validStatuses, true)) {
            $errors[] = 'Status surat tidak valid.';
        }

        // Validasi file utama PDF saat tambah data baru
        $mainFileUpload = null;
        if (!$isEdit) {
            if (!isset($_FILES['file_utama']) || (int) $_FILES['file_utama']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'File utama surat dalam format PDF wajib diunggah.';
            } else {
                $resMain = validate_and_store_upload($_FILES['file_utama'], 'surat_masuk', 'pdf', 10485760); // Maks 10 MB
                if (!$resMain['ok']) {
                    $errors[] = 'File utama: ' . $resMain['error'];
                } else {
                    $mainFileUpload = $resMain;
                }
            }
        }

        // Validasi file pendukung PDF (opsional, bisa multi file)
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
                $resSup = validate_and_store_upload($singleFile, 'surat_masuk', 'pdf', 10485760);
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
                $fwdVal = $data['forwarded_to'] !== '' ? $data['forwarded_to'] : null;
                $notesVal = $data['notes'] !== '' ? $data['notes'] : null;

                if (!$isEdit) {
                    $yearRef = (int) substr($data['received_date'], 0, 4);
                    $regNum = generate_register_number($conn, 'surat_masuk', $yearRef);

                    $ins = $conn->prepare(
                        'INSERT INTO surat_masuk
                            (nomor_register, received_date, letter_date, letter_number, sender, subject, forwarded_to, status, notes, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->bind_param(
                        'sssssssssi',
                        $regNum,
                        $data['received_date'],
                        $data['letter_date'],
                        $data['letter_number'],
                        $data['sender'],
                        $data['subject'],
                        $fwdVal,
                        $data['status'],
                        $notesVal,
                        $userId
                    );
                    $ins->execute();
                    $recordId = (int) $conn->insert_id;
                    $ins->close();

                    // Simpan metadata file utama versi 1
                    $fIns = $conn->prepare(
                        "INSERT INTO arsip_files
                            (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                         VALUES ('surat_masuk', ?, 'utama', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    // Simpan file pendukung jika ada
                    foreach ($supportUploads as $sup) {
                        $sIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('surat_masuk', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'create', 'surat_masuk', 'Menambahkan surat masuk ' . $regNum . ' (' . $data['letter_number'] . ')', $recordId);
                    $conn->commit();
                    redirect_to('modules/surat_masuk/index.php?msg=created');
                } else {
                    $upd = $conn->prepare(
                        'UPDATE surat_masuk
                         SET received_date = ?, letter_date = ?, letter_number = ?, sender = ?, subject = ?,
                             forwarded_to = ?, status = ?, notes = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param(
                        'ssssssssi',
                        $data['received_date'],
                        $data['letter_date'],
                        $data['letter_number'],
                        $data['sender'],
                        $data['subject'],
                        $fwdVal,
                        $data['status'],
                        $notesVal,
                        $editId
                    );
                    $upd->execute();
                    $upd->close();

                    // Tambahan file pendukung baru (jika diunggah saat edit)
                    foreach ($supportUploads as $sup) {
                        $sIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('surat_masuk', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'update', 'surat_masuk', 'Memperbarui metadata surat masuk ' . $data['nomor_register'], $editId);
                    $conn->commit();
                    redirect_to('modules/surat_masuk/index.php?msg=updated');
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
                error_log('Gagal simpan surat_masuk: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan data surat masuk ke database.';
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
        <p class="text-muted small mb-0">Penggantian file utama yang sudah ada dilakukan melalui pengajuan & persetujuan Admin pada halaman detail</p>
    </div>
    <a href="<?php echo e(base_url('modules/surat_masuk/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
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
                <label for="received_date" class="form-label small fw-semibold">Tanggal Diterima <span class="text-danger">*</span></label>
                <input type="date" class="form-control form-control-sm" id="received_date" name="received_date"
                       value="<?php echo e((string) $data['received_date']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="letter_date" class="form-label small fw-semibold">Tanggal Surat <span class="text-danger">*</span></label>
                <input type="date" class="form-control form-control-sm" id="letter_date" name="letter_date"
                       value="<?php echo e((string) $data['letter_date']); ?>" required>
            </div>

            <div class="col-md-6">
                <label for="letter_number" class="form-label small fw-semibold">Nomor Surat <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="letter_number" name="letter_number"
                       value="<?php echo e((string) $data['letter_number']); ?>" required>
            </div>

            <div class="col-md-6">
                <label for="sender" class="form-label small fw-semibold">Pengirim <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="sender" name="sender"
                       value="<?php echo e((string) $data['sender']); ?>" required>
            </div>

            <div class="col-md-8">
                <label for="subject" class="form-label small fw-semibold">Perihal <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="subject" name="subject"
                       value="<?php echo e((string) $data['subject']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="status" class="form-label small fw-semibold">Status Surat <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="status" name="status" required>
                    <?php foreach ($validStatuses as $st): ?>
                        <option value="<?php echo e($st); ?>" <?php echo $data['status'] === $st ? 'selected' : ''; ?>>
                            <?php echo e($st); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label for="forwarded_to" class="form-label small fw-semibold">Diteruskan Kepada</label>
                <input type="text" class="form-control form-control-sm" id="forwarded_to" name="forwarded_to"
                       value="<?php echo e((string) ($data['forwarded_to'] ?? '')); ?>" placeholder="Contoh: Sekretaris Desa / Kaur Umum">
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
                <i class="bi bi-save me-1"></i> Simpan Surat Masuk
            </button>
            <a href="<?php echo e(base_url('modules/surat_masuk/index.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>