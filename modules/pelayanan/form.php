<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Tambah & Edit Arsip Pelayanan Masyarakat (Surat Selesai Diterbitkan)
// Lokasi: modules/pelayanan/form.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/archive_helper.php';

require_role(['Admin', 'Petugas']);

$village = get_village_profile($conn);
$activeMenu = 'pelayanan';

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEdit = $editId > 0;
$pageTitle = $isEdit ? 'Edit Arsip Pelayanan Masyarakat' : 'Tambah Arsip Pelayanan Masyarakat';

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

$data = [
    'nomor_register' => '',
    'letter_date' => date('Y-m-d'),
    'service_type' => 'Surat Keterangan Domisili',
    'applicant_nik' => '',
    'applicant_name' => '',
    'birth_place' => '',
    'birth_date' => '',
    'address' => '',
    'purpose' => '',
    'signatory' => '',
    'notes' => '',
];

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM pelayanan WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        http_response_code(404);
        exit('Data arsip pelayanan tidak ditemukan.');
    }
    $data = array_merge($data, $existing);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $data['letter_date'] = trim((string) ($_POST['letter_date'] ?? ''));
        $data['service_type'] = trim((string) ($_POST['service_type'] ?? ''));
        $data['applicant_nik'] = preg_replace('/\s+/', '', (string) ($_POST['applicant_nik'] ?? ''));
        $data['applicant_name'] = trim((string) ($_POST['applicant_name'] ?? ''));
        $data['birth_place'] = trim((string) ($_POST['birth_place'] ?? ''));
        $data['birth_date'] = trim((string) ($_POST['birth_date'] ?? ''));
        $data['address'] = trim((string) ($_POST['address'] ?? ''));
        $data['purpose'] = trim((string) ($_POST['purpose'] ?? ''));
        $data['signatory'] = trim((string) ($_POST['signatory'] ?? ''));
        $data['notes'] = trim((string) ($_POST['notes'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['letter_date'])) {
            $errors[] = 'Tanggal surat wajib diisi dengan format yang valid.';
        }
        if (!in_array($data['service_type'], $serviceTypes, true)) {
            $errors[] = 'Jenis layanan tidak valid.';
        }
        if ($data['applicant_nik'] === '' || !preg_match('/^\d{16}$/', $data['applicant_nik'])) {
            $errors[] = 'NIK pemohon wajib terdiri dari 16 digit angka.';
        }
        if ($data['applicant_name'] === '') {
            $errors[] = 'Nama pemohon wajib diisi.';
        }
        if ($data['birth_place'] === '') {
            $errors[] = 'Tempat lahir pemohon wajib diisi.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['birth_date'])) {
            $errors[] = 'Tanggal lahir pemohon wajib diisi dengan format yang valid.';
        }
        if ($data['address'] === '') {
            $errors[] = 'Alamat pemohon wajib diisi.';
        }
        if ($data['purpose'] === '') {
            $errors[] = 'Tujuan pembuatan surat wajib diisi.';
        }
        if ($data['signatory'] === '') {
            $errors[] = 'Penandatangan surat wajib diisi.';
        }

        // Validasi file surat final dalam PDF (wajib saat tambah baru)
        $mainFileUpload = null;
        if (!$isEdit) {
            if (!isset($_FILES['file_utama']) || (int) $_FILES['file_utama']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'File surat final dalam format PDF wajib diunggah.';
            } else {
                $resMain = validate_and_store_upload($_FILES['file_utama'], 'pelayanan', 'pdf', 10485760);
                if (!$resMain['ok']) {
                    $errors[] = 'File surat final: ' . $resMain['error'];
                } else {
                    $mainFileUpload = $resMain;
                }
            }
        }

        // Validasi dokumen pendukung (scan KTP/KK/surat pengantar dalam PDF, opsional multi-file)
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
                $resSup = validate_and_store_upload($singleFile, 'pelayanan', 'pdf', 10485760);
                if (!$resSup['ok']) {
                    $errors[] = 'Dokumen pendukung #' . ($i + 1) . ': ' . $resSup['error'];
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
                    $yearRef = (int) substr($data['letter_date'], 0, 4);
                    $regNum = generate_register_number($conn, 'pelayanan', $yearRef);

                    $ins = $conn->prepare(
                        'INSERT INTO pelayanan
                            (nomor_register, letter_date, service_type, applicant_nik, applicant_name,
                             birth_place, birth_date, address, purpose, signatory, notes, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->bind_param(
                        'sssssssssssi',
                        $regNum,
                        $data['letter_date'],
                        $data['service_type'],
                        $data['applicant_nik'],
                        $data['applicant_name'],
                        $data['birth_place'],
                        $data['birth_date'],
                        $data['address'],
                        $data['purpose'],
                        $data['signatory'],
                        $notesVal,
                        $userId
                    );
                    $ins->execute();
                    $recordId = (int) $conn->insert_id;
                    $ins->close();

                    $fIns = $conn->prepare(
                        "INSERT INTO arsip_files
                            (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                         VALUES ('pelayanan', ?, 'utama', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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
                             VALUES ('pelayanan', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'create', 'pelayanan', 'Menambahkan arsip pelayanan ' . $regNum . ' (' . $data['service_type'] . ' - ' . $data['applicant_name'] . ')', $recordId);
                    $conn->commit();
                    redirect_to('modules/pelayanan/index.php?msg=created');
                } else {
                    $upd = $conn->prepare(
                        'UPDATE pelayanan
                         SET letter_date = ?, service_type = ?, applicant_nik = ?, applicant_name = ?,
                             birth_place = ?, birth_date = ?, address = ?, purpose = ?, signatory = ?, notes = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param(
                        'ssssssssssi',
                        $data['letter_date'],
                        $data['service_type'],
                        $data['applicant_nik'],
                        $data['applicant_name'],
                        $data['birth_place'],
                        $data['birth_date'],
                        $data['address'],
                        $data['purpose'],
                        $data['signatory'],
                        $notesVal,
                        $editId
                    );
                    $upd->execute();
                    $upd->close();

                    foreach ($supportUploads as $sup) {
                        $sIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('pelayanan', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'update', 'pelayanan', 'Memperbarui metadata arsip pelayanan ' . $data['nomor_register'], $editId);
                    $conn->commit();
                    redirect_to('modules/pelayanan/index.php?msg=updated');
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
                error_log('Gagal simpan pelayanan: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan data arsip pelayanan ke database.';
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
        <p class="text-muted small mb-0">Khusus arsip surat pelayanan yang telah selesai diterbitkan (bukan antrean permohonan baru)</p>
    </div>
    <a href="<?php echo e(base_url('modules/pelayanan/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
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
                <label for="letter_date" class="form-label small fw-semibold">Tanggal Surat <span class="text-danger">*</span></label>
                <input type="date" class="form-control form-control-sm" id="letter_date" name="letter_date"
                       value="<?php echo e((string) $data['letter_date']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="service_type" class="form-label small fw-semibold">Jenis Layanan <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="service_type" name="service_type" required>
                    <?php foreach ($serviceTypes as $st): ?>
                        <option value="<?php echo e($st); ?>" <?php echo $data['service_type'] === $st ? 'selected' : ''; ?>>
                            <?php echo e($st); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label for="applicant_nik" class="form-label small fw-semibold">NIK Pemohon (16 Digit) <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="applicant_nik" name="applicant_nik"
                       maxlength="16" pattern="\d{16}" value="<?php echo e((string) $data['applicant_nik']); ?>" required>
            </div>

            <div class="col-md-8">
                <label for="applicant_name" class="form-label small fw-semibold">Nama Pemohon <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="applicant_name" name="applicant_name"
                       value="<?php echo e((string) $data['applicant_name']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="birth_place" class="form-label small fw-semibold">Tempat Lahir <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="birth_place" name="birth_place"
                       value="<?php echo e((string) $data['birth_place']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="birth_date" class="form-label small fw-semibold">Tanggal Lahir <span class="text-danger">*</span></label>
                <input type="date" class="form-control form-control-sm" id="birth_date" name="birth_date"
                       value="<?php echo e((string) $data['birth_date']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="signatory" class="form-label small fw-semibold">Penandatangan <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="signatory" name="signatory"
                       value="<?php echo e((string) $data['signatory']); ?>" required placeholder="Contoh: Kepala Desa Margamulya">
            </div>

            <div class="col-12">
                <label for="address" class="form-label small fw-semibold">Alamat Pemohon <span class="text-danger">*</span></label>
                <textarea class="form-control form-control-sm" id="address" name="address" rows="2" required><?php echo e((string) $data['address']); ?></textarea>
            </div>

            <div class="col-12">
                <label for="purpose" class="form-label small fw-semibold">Tujuan Pembuatan Surat <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="purpose" name="purpose"
                       value="<?php echo e((string) $data['purpose']); ?>" required>
            </div>

            <?php if (!$isEdit): ?>
                <div class="col-md-6">
                    <label for="file_utama" class="form-label small fw-semibold">File Surat Final (PDF, maks 10 MB) <span class="text-danger">*</span></label>
                    <input type="file" class="form-control form-control-sm" id="file_utama" name="file_utama" accept=".pdf,application/pdf" required>
                </div>
            <?php endif; ?>

            <div class="col-md-6">
                <label for="file_pendukung" class="form-label small fw-semibold">Dokumen Pendukung / Scan KTP, KK, Surat Pengantar (PDF, opsional)</label>
                <input type="file" class="form-control form-control-sm" id="file_pendukung" name="file_pendukung[]" accept=".pdf,application/pdf" multiple>
            </div>

            <div class="col-12">
                <label for="notes" class="form-label small fw-semibold">Keterangan</label>
                <textarea class="form-control form-control-sm" id="notes" name="notes" rows="2"><?php echo e((string) ($data['notes'] ?? '')); ?></textarea>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-desapp btn-sm px-4">
                <i class="bi bi-save me-1"></i> Simpan Arsip Pelayanan
            </button>
            <a href="<?php echo e(base_url('modules/pelayanan/index.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>