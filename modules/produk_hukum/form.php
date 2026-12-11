<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Tambah & Edit Metadata Produk Hukum + Upload PDF
// Lokasi: modules/produk_hukum/form.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/archive_helper.php';

require_role(['Admin', 'Petugas']);

$village = get_village_profile($conn);
$activeMenu = 'produk_hukum';

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEdit = $editId > 0;
$pageTitle = $isEdit ? 'Edit Metadata Produk Hukum' : 'Tambah Produk Hukum';

$validTypes = [
    'Peraturan Desa',
    'Peraturan Bersama Kepala Desa',
    'Peraturan Kepala Desa',
];

$data = [
    'nomor_register' => '',
    'regulation_type' => 'Peraturan Desa',
    'regulation_number' => '',
    'regulation_year' => date('Y'),
    'title' => '',
    'about' => '',
    'enacted_date' => date('Y-m-d'),
    'promulgated_date' => '',
    'notes' => '',
];

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM produk_hukum WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        http_response_code(404);
        exit('Data produk hukum tidak ditemukan.');
    }
    $data = array_merge($data, $existing);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $data['regulation_type'] = (string) ($_POST['regulation_type'] ?? 'Peraturan Desa');
        $data['regulation_number'] = trim((string) ($_POST['regulation_number'] ?? ''));
        $data['regulation_year'] = trim((string) ($_POST['regulation_year'] ?? date('Y')));
        $data['title'] = trim((string) ($_POST['title'] ?? ''));
        $data['about'] = trim((string) ($_POST['about'] ?? ''));
        $data['enacted_date'] = trim((string) ($_POST['enacted_date'] ?? ''));
        $data['promulgated_date'] = trim((string) ($_POST['promulgated_date'] ?? ''));
        $data['notes'] = trim((string) ($_POST['notes'] ?? ''));

        if (!in_array($data['regulation_type'], $validTypes, true)) {
            $errors[] = 'Jenis peraturan tidak valid.';
        }
        if ($data['regulation_number'] === '') {
            $errors[] = 'Nomor peraturan wajib diisi.';
        }
        if (!preg_match('/^\d{4}$/', $data['regulation_year'])) {
            $errors[] = 'Tahun peraturan wajib berupa 4 digit angka.';
        }
        if ($data['title'] === '') {
            $errors[] = 'Judul peraturan wajib diisi.';
        }
        if ($data['about'] === '') {
            $errors[] = 'Kolom "Tentang" wajib diisi.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['enacted_date'])) {
            $errors[] = 'Tanggal penetapan wajib diisi dengan format yang valid.';
        }
        if ($data['promulgated_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['promulgated_date'])) {
            $errors[] = 'Format tanggal pengundangan tidak valid.';
        }

        // Validasi file utama PDF saat tambah baru
        $mainFileUpload = null;
        if (!$isEdit) {
            if (!isset($_FILES['file_utama']) || (int) $_FILES['file_utama']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'File dokumen utama dalam format PDF wajib diunggah.';
            } else {
                $resMain = validate_and_store_upload($_FILES['file_utama'], 'produk_hukum', 'pdf', 15728640); // Maks 15 MB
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
                $resSup = validate_and_store_upload($singleFile, 'produk_hukum', 'pdf', 15728640);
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
                $yrInt = (int) $data['regulation_year'];
                $promDateVal = $data['promulgated_date'] !== '' ? $data['promulgated_date'] : null;
                $notesVal = $data['notes'] !== '' ? $data['notes'] : null;

                if (!$isEdit) {
                    $regNum = generate_register_number($conn, 'produk_hukum', $yrInt);

                    $ins = $conn->prepare(
                        'INSERT INTO produk_hukum
                            (nomor_register, regulation_type, regulation_number, regulation_year, title, about, enacted_date, promulgated_date, notes, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->bind_param(
                        'sssississi',
                        $regNum,
                        $data['regulation_type'],
                        $data['regulation_number'],
                        $yrInt,
                        $data['title'],
                        $data['about'],
                        $data['enacted_date'],
                        $promDateVal,
                        $notesVal,
                        $userId
                    );
                    $ins->execute();
                    $recordId = (int) $conn->insert_id;
                    $ins->close();

                    $fIns = $conn->prepare(
                        "INSERT INTO arsip_files
                            (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                         VALUES ('produk_hukum', ?, 'utama', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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
                             VALUES ('produk_hukum', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'create', 'produk_hukum', 'Menambahkan produk hukum ' . $regNum . ' (' . $data['title'] . ')', $recordId);
                    $conn->commit();
                    redirect_to('modules/produk_hukum/index.php?msg=created');
                } else {
                    $upd = $conn->prepare(
                        'UPDATE produk_hukum
                         SET regulation_type = ?, regulation_number = ?, regulation_year = ?, title = ?, about = ?,
                             enacted_date = ?, promulgated_date = ?, notes = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param(
                        'ssississi',
                        $data['regulation_type'],
                        $data['regulation_number'],
                        $yrInt,
                        $data['title'],
                        $data['about'],
                        $data['enacted_date'],
                        $promDateVal,
                        $notesVal,
                        $editId
                    );
                    $upd->execute();
                    $upd->close();

                    foreach ($supportUploads as $sup) {
                        $sIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('produk_hukum', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'update', 'produk_hukum', 'Memperbarui metadata produk hukum ' . $data['nomor_register'], $editId);
                    $conn->commit();
                    redirect_to('modules/produk_hukum/index.php?msg=updated');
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
                error_log('Gagal simpan produk_hukum: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan data produk hukum ke database.';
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
        <p class="text-muted small mb-0">Penggantian dokumen utama dilakukan melalui pengajuan & persetujuan Admin pada halaman detail</p>
    </div>
    <a href="<?php echo e(base_url('modules/produk_hukum/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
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
                <label for="regulation_type" class="form-label small fw-semibold">Jenis Peraturan <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="regulation_type" name="regulation_type" required>
                    <?php foreach ($validTypes as $vt): ?>
                        <option value="<?php echo e($vt); ?>" <?php echo $data['regulation_type'] === $vt ? 'selected' : ''; ?>>
                            <?php echo e($vt); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label for="regulation_number" class="form-label small fw-semibold">Nomor Peraturan <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="regulation_number" name="regulation_number"
                       value="<?php echo e((string) $data['regulation_number']); ?>" required placeholder="Contoh: 01 Tahun 2026">
            </div>

            <div class="col-md-4">
                <label for="regulation_year" class="form-label small fw-semibold">Tahun <span class="text-danger">*</span></label>
                <input type="number" class="form-control form-control-sm" id="regulation_year" name="regulation_year"
                       min="1990" max="2100" value="<?php echo e((string) $data['regulation_year']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="enacted_date" class="form-label small fw-semibold">Tanggal Penetapan <span class="text-danger">*</span></label>
                <input type="date" class="form-control form-control-sm" id="enacted_date" name="enacted_date"
                       value="<?php echo e((string) $data['enacted_date']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="promulgated_date" class="form-label small fw-semibold">Tanggal Pengundangan</label>
                <input type="date" class="form-control form-control-sm" id="promulgated_date" name="promulgated_date"
                       value="<?php echo e((string) ($data['promulgated_date'] ?? '')); ?>">
            </div>

            <div class="col-12">
                <label for="title" class="form-label small fw-semibold">Judul Peraturan <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="title" name="title"
                       value="<?php echo e((string) $data['title']); ?>" required>
            </div>

            <div class="col-12">
                <label for="about" class="form-label small fw-semibold">Tentang <span class="text-danger">*</span></label>
                <textarea class="form-control form-control-sm" id="about" name="about" rows="2" required><?php echo e((string) $data['about']); ?></textarea>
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
                <i class="bi bi-save me-1"></i> Simpan Produk Hukum
            </button>
            <a href="<?php echo e(base_url('modules/produk_hukum/index.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>