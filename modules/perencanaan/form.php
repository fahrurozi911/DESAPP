<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Tambah & Edit Dokumen Perencanaan Desa + Upload PDF
// Lokasi: modules/perencanaan/form.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/archive_helper.php';

require_role(['Admin', 'Petugas']);

$village = get_village_profile($conn);
$activeMenu = 'perencanaan';

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEdit = $editId > 0;
$pageTitle = $isEdit ? 'Edit Dokumen Perencanaan' : 'Tambah Dokumen Perencanaan';

$docTypes = [
    'RPJMDes',
    'RKPDes',
    'Berita Acara Musrenbang',
    'Dokumen Perencanaan Lainnya',
];

$data = [
    'nomor_register' => '',
    'planning_year' => date('Y'),
    'doc_type' => 'RKPDes',
    'doc_number' => '',
    'doc_date' => date('Y-m-d'),
    'title' => '',
    'period_label' => '',
    'notes' => '',
];

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM perencanaan WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        http_response_code(404);
        exit('Data perencanaan desa tidak ditemukan.');
    }
    $data = array_merge($data, $existing);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $data['planning_year'] = trim((string) ($_POST['planning_year'] ?? date('Y')));
        $data['doc_type'] = trim((string) ($_POST['doc_type'] ?? ''));
        $data['doc_number'] = trim((string) ($_POST['doc_number'] ?? ''));
        $data['doc_date'] = trim((string) ($_POST['doc_date'] ?? ''));
        $data['title'] = trim((string) ($_POST['title'] ?? ''));
        $data['period_label'] = trim((string) ($_POST['period_label'] ?? ''));
        $data['notes'] = trim((string) ($_POST['notes'] ?? ''));

        if (!preg_match('/^\d{4}$/', $data['planning_year'])) {
            $errors[] = 'Tahun perencanaan wajib berupa 4 digit angka.';
        }
        if (!in_array($data['doc_type'], $docTypes, true)) {
            $errors[] = 'Jenis dokumen perencanaan tidak valid.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['doc_date'])) {
            $errors[] = 'Tanggal dokumen wajib diisi dengan format yang valid.';
        }
        if ($data['title'] === '') {
            $errors[] = 'Judul dokumen perencanaan wajib diisi.';
        }

        $mainFileUpload = null;
        if (!$isEdit) {
            if (!isset($_FILES['file_utama']) || (int) $_FILES['file_utama']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'File dokumen utama dalam format PDF wajib diunggah.';
            } else {
                $resMain = validate_and_store_upload($_FILES['file_utama'], 'perencanaan', 'pdf', 15728640);
                if (!$resMain['ok']) {
                    $errors[] = 'File utama: ' . $resMain['error'];
                } else {
                    $mainFileUpload = $resMain;
                }
            }
        }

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
                $resSup = validate_and_store_upload($singleFile, 'perencanaan', 'pdf', 10485760);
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
                $yearInt = (int) $data['planning_year'];
                $docNumVal = $data['doc_number'] !== '' ? $data['doc_number'] : null;
                $periodVal = $data['period_label'] !== '' ? $data['period_label'] : null;
                $notesVal = $data['notes'] !== '' ? $data['notes'] : null;

                if (!$isEdit) {
                    $regNum = generate_register_number($conn, 'perencanaan', $yearInt);

                    $ins = $conn->prepare(
                        'INSERT INTO perencanaan
                            (nomor_register, planning_year, doc_type, doc_number, doc_date, title, period_label, notes, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->bind_param(
                        'sissssssi',
                        $regNum,
                        $yearInt,
                        $data['doc_type'],
                        $docNumVal,
                        $data['doc_date'],
                        $data['title'],
                        $periodVal,
                        $notesVal,
                        $userId
                    );
                    $ins->execute();
                    $recordId = (int) $conn->insert_id;
                    $ins->close();

                    $fIns = $conn->prepare(
                        "INSERT INTO arsip_files
                            (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                         VALUES ('perencanaan', ?, 'utama', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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
                             VALUES ('perencanaan', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'create', 'perencanaan', 'Menambahkan dokumen perencanaan ' . $regNum . ' (' . $data['title'] . ')', $recordId);
                    $conn->commit();
                    redirect_to('modules/perencanaan/index.php?msg=created');
                } else {
                    $upd = $conn->prepare(
                        'UPDATE perencanaan
                         SET planning_year = ?, doc_type = ?, doc_number = ?, doc_date = ?, title = ?, period_label = ?, notes = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param(
                        'issssssi',
                        $yearInt,
                        $data['doc_type'],
                        $docNumVal,
                        $data['doc_date'],
                        $data['title'],
                        $periodVal,
                        $notesVal,
                        $editId
                    );
                    $upd->execute();
                    $upd->close();

                    foreach ($supportUploads as $sup) {
                        $sIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('perencanaan', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'update', 'perencanaan', 'Memperbarui metadata perencanaan ' . $data['nomor_register'], $editId);
                    $conn->commit();
                    redirect_to('modules/perencanaan/index.php?msg=updated');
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
                error_log('Gagal simpan perencanaan: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan data perencanaan ke database.';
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
        <p class="text-muted small mb-0">Penggantian file utama PDF dilakukan melalui pengajuan & persetujuan Admin pada halaman detail</p>
    </div>
    <a href="<?php echo e(base_url('modules/perencanaan/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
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
                <label for="planning_year" class="form-label small fw-semibold">Tahun Perencanaan <span class="text-danger">*</span></label>
                <input type="number" class="form-control form-control-sm" id="planning_year" name="planning_year"
                       min="2000" max="2100" value="<?php echo e((string) $data['planning_year']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="doc_type" class="form-label small fw-semibold">Jenis Dokumen <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="doc_type" name="doc_type" required>
                    <?php foreach ($docTypes as $dt): ?>
                        <option value="<?php echo e($dt); ?>" <?php echo $data['doc_type'] === $dt ? 'selected' : ''; ?>>
                            <?php echo e($dt); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label for="doc_number" class="form-label small fw-semibold">Nomor Dokumen</label>
                <input type="text" class="form-control form-control-sm" id="doc_number" name="doc_number"
                       value="<?php echo e((string) ($data['doc_number'] ?? '')); ?>">
            </div>

            <div class="col-md-4">
                <label for="doc_date" class="form-label small fw-semibold">Tanggal Dokumen <span class="text-danger">*</span></label>
                <input type="date" class="form-control form-control-sm" id="doc_date" name="doc_date"
                       value="<?php echo e((string) $data['doc_date']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="period_label" class="form-label small fw-semibold">Periode / Tahun Anggaran</label>
                <input type="text" class="form-control form-control-sm" id="period_label" name="period_label"
                       value="<?php echo e((string) ($data['period_label'] ?? '')); ?>" placeholder="Contoh: 2026–2031 atau TA 2026">
            </div>

            <div class="col-12">
                <label for="title" class="form-label small fw-semibold">Judul Dokumen <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="title" name="title"
                       value="<?php echo e((string) $data['title']); ?>" required>
            </div>

            <?php if (!$isEdit): ?>
                <div class="col-md-6">
                    <label for="file_utama" class="form-label small fw-semibold">File Dokumen Utama (PDF, maks 15 MB) <span class="text-danger">*</span></label>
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
                <i class="bi bi-save me-1"></i> Simpan Dokumen Perencanaan
            </button>
            <a href="<?php echo e(base_url('modules/perencanaan/index.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>