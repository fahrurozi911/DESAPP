<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Tambah & Edit Dokumen Keuangan Desa + Upload PDF & Pendukung
// Lokasi: modules/keuangan/form.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/archive_helper.php';

require_role(['Admin', 'Petugas']);

$village = get_village_profile($conn);
$activeMenu = 'keuangan';

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEdit = $editId > 0;
$pageTitle = $isEdit ? 'Edit Dokumen Keuangan Desa' : 'Tambah Dokumen Keuangan Desa';

$docTypes = [
    'APBDes',
    'Realisasi Anggaran',
    'Laporan Pertanggungjawaban (LPJ)',
    'LPJ Dana Desa / ADD',
    'Buku Kas Umum (BKU)',
    'Dokumen Keuangan Lainnya',
];

$fundingSources = [
    'APBDes',
    'Dana Desa (DD)',
    'Alokasi Dana Desa (ADD)',
    'Bantuan pemerintah',
    'Hibah',
    'Sumber lainnya',
];

$data = [
    'nomor_register' => '',
    'budget_year' => date('Y'),
    'doc_type' => 'APBDes',
    'doc_number' => '',
    'doc_date' => date('Y-m-d'),
    'title' => '',
    'funding_source' => 'APBDes',
    'amount' => '0',
    'notes' => '',
];

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM keuangan WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        http_response_code(404);
        exit('Data keuangan desa tidak ditemukan.');
    }
    $data = array_merge($data, $existing);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $data['budget_year'] = trim((string) ($_POST['budget_year'] ?? date('Y')));
        $data['doc_type'] = trim((string) ($_POST['doc_type'] ?? ''));
        $data['doc_number'] = trim((string) ($_POST['doc_number'] ?? ''));
        $data['doc_date'] = trim((string) ($_POST['doc_date'] ?? ''));
        $data['title'] = trim((string) ($_POST['title'] ?? ''));
        $data['funding_source'] = trim((string) ($_POST['funding_source'] ?? ''));
        $rawAmount = str_replace(',', '.', trim((string) ($_POST['amount'] ?? '0')));
        $data['amount'] = $rawAmount;
        $data['notes'] = trim((string) ($_POST['notes'] ?? ''));

        if (!preg_match('/^\d{4}$/', $data['budget_year'])) {
            $errors[] = 'Tahun anggaran wajib berupa 4 digit angka.';
        }
        if (!in_array($data['doc_type'], $docTypes, true)) {
            $errors[] = 'Jenis dokumen keuangan tidak valid.';
        }
        if ($data['doc_number'] === '') {
            $errors[] = 'Nomor dokumen wajib diisi.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['doc_date'])) {
            $errors[] = 'Tanggal dokumen wajib diisi dengan format yang valid.';
        }
        if ($data['title'] === '') {
            $errors[] = 'Uraian atau judul dokumen wajib diisi.';
        }
        if ($data['funding_source'] === '') {
            $errors[] = 'Sumber dana wajib diisi.';
        }
        if (!is_numeric($data['amount']) || (float) $data['amount'] < 0) {
            $errors[] = 'Jumlah anggaran/nominal harus berupa angka non-negatif.';
        }

        // Validasi file dokumen utama PDF (wajib saat tambah baru)
        $mainFileUpload = null;
        if (!$isEdit) {
            if (!isset($_FILES['file_utama']) || (int) $_FILES['file_utama']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'File dokumen utama dalam format PDF wajib diunggah.';
            } else {
                $resMain = validate_and_store_upload($_FILES['file_utama'], 'keuangan', 'pdf', 15728640); // Maks 15 MB
                if (!$resMain['ok']) {
                    $errors[] = 'File utama: ' . $resMain['error'];
                } else {
                    $mainFileUpload = $resMain;
                }
            }
        }

        // Validasi file pendukung (PDF atau gambar JPG/JPEG/PNG, opsional multi-file)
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
                $resSup = validate_and_store_upload($singleFile, 'keuangan', 'any', 10485760);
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
                $yearInt = (int) $data['budget_year'];
                $amountFloat = (float) $data['amount'];
                $notesVal = $data['notes'] !== '' ? $data['notes'] : null;

                if (!$isEdit) {
                    $regNum = generate_register_number($conn, 'keuangan', $yearInt);

                    $ins = $conn->prepare(
                        'INSERT INTO keuangan
                            (nomor_register, budget_year, doc_type, doc_number, doc_date, title, funding_source, amount, notes, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->bind_param(
                        'sisssssdsi',
                        $regNum,
                        $yearInt,
                        $data['doc_type'],
                        $data['doc_number'],
                        $data['doc_date'],
                        $data['title'],
                        $data['funding_source'],
                        $amountFloat,
                        $notesVal,
                        $userId
                    );
                    $ins->execute();
                    $recordId = (int) $conn->insert_id;
                    $ins->close();

                    $fIns = $conn->prepare(
                        "INSERT INTO arsip_files
                            (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                         VALUES ('keuangan', ?, 'utama', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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
                             VALUES ('keuangan', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'create', 'keuangan', 'Menambahkan dokumen keuangan ' . $regNum . ' (' . $data['title'] . ')', $recordId);
                    $conn->commit();
                    redirect_to('modules/keuangan/index.php?msg=created');
                } else {
                    $upd = $conn->prepare(
                        'UPDATE keuangan
                         SET budget_year = ?, doc_type = ?, doc_number = ?, doc_date = ?, title = ?, funding_source = ?, amount = ?, notes = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param(
                        'isssssdsi',
                        $yearInt,
                        $data['doc_type'],
                        $data['doc_number'],
                        $data['doc_date'],
                        $data['title'],
                        $data['funding_source'],
                        $amountFloat,
                        $notesVal,
                        $editId
                    );
                    $upd->execute();
                    $upd->close();

                    foreach ($supportUploads as $sup) {
                        $sIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('keuangan', ?, 'pendukung', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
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

                    log_activity($conn, 'update', 'keuangan', 'Memperbarui metadata keuangan ' . $data['nomor_register'], $editId);
                    $conn->commit();
                    redirect_to('modules/keuangan/index.php?msg=updated');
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
                error_log('Gagal simpan keuangan: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan data keuangan ke database.';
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
    <a href="<?php echo e(base_url('modules/keuangan/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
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
                <label for="budget_year" class="form-label small fw-semibold">Tahun Anggaran <span class="text-danger">*</span></label>
                <input type="number" class="form-control form-control-sm" id="budget_year" name="budget_year"
                       min="2000" max="2100" value="<?php echo e((string) $data['budget_year']); ?>" required>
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
                <label for="doc_number" class="form-label small fw-semibold">Nomor Dokumen <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="doc_number" name="doc_number"
                       value="<?php echo e((string) $data['doc_number']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="doc_date" class="form-label small fw-semibold">Tanggal Dokumen <span class="text-danger">*</span></label>
                <input type="date" class="form-control form-control-sm" id="doc_date" name="doc_date"
                       value="<?php echo e((string) $data['doc_date']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="funding_source" class="form-label small fw-semibold">Sumber Dana <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="funding_source" name="funding_source"
                       list="keuFundingList" value="<?php echo e((string) $data['funding_source']); ?>" required>
                <datalist id="keuFundingList">
                    <?php foreach ($fundingSources as $fs): ?>
                        <option value="<?php echo e($fs); ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div class="col-md-8">
                <label for="title" class="form-label small fw-semibold">Uraian / Judul Dokumen <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="title" name="title"
                       value="<?php echo e((string) $data['title']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="amount" class="form-label small fw-semibold">Jumlah Anggaran / Nominal (Rp) <span class="text-danger">*</span></label>
                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="amount" name="amount"
                       value="<?php echo e((string) $data['amount']); ?>" required>
            </div>

            <?php if (!$isEdit): ?>
                <div class="col-md-6">
                    <label for="file_utama" class="form-label small fw-semibold">File Dokumen Utama (PDF, maks 15 MB) <span class="text-danger">*</span></label>
                    <input type="file" class="form-control form-control-sm" id="file_utama" name="file_utama" accept=".pdf,application/pdf" required>
                </div>
            <?php endif; ?>

            <div class="col-md-6">
                <label for="file_pendukung" class="form-label small fw-semibold">File Pendukung (PDF / JPG / JPEG / PNG, opsional)</label>
                <input type="file" class="form-control form-control-sm" id="file_pendukung" name="file_pendukung[]"
                       accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" multiple>
            </div>

            <div class="col-12">
                <label for="notes" class="form-label small fw-semibold">Keterangan</label>
                <textarea class="form-control form-control-sm" id="notes" name="notes" rows="3"><?php echo e((string) ($data['notes'] ?? '')); ?></textarea>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-desapp btn-sm px-4">
                <i class="bi bi-save me-1"></i> Simpan Dokumen Keuangan
            </button>
            <a href="<?php echo e(base_url('modules/keuangan/index.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>