<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Tambah & Edit Data Inventaris Desa + Upload Foto & Dokumen PDF
// Lokasi: modules/inventaris/form.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/archive_helper.php';

require_role(['Admin', 'Petugas']);

$village = get_village_profile($conn);
$activeMenu = 'inventaris';

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEdit = $editId > 0;
$pageTitle = $isEdit ? 'Edit Inventaris Desa' : 'Tambah Inventaris Desa';

$validOrigins = ['Pembelian', 'Bantuan pemerintah', 'Hibah/donasi', 'Kekayaan asli desa'];
$validFundingSources = [
    'APBDes',
    'Dana Desa (DD)',
    'Alokasi Dana Desa (ADD)',
    'Bantuan pemerintah',
    'Hibah',
    'Sumber lainnya',
];
$validConditions = ['Baik', 'Rusak ringan', 'Rusak berat'];

$data = [
    'nomor_register' => '',
    'item_name' => '',
    'item_code' => '',
    'brand_type' => '',
    'specification' => '',
    'origin' => 'Pembelian',
    'funding_source' => 'APBDes',
    'acquired_date' => date('Y-m-d'),
    'acquired_year' => date('Y'),
    'quantity' => 1,
    'unit' => 'Unit',
    'acquisition_value' => '0',
    'condition_status' => 'Baik',
    'location' => '',
    'person_in_charge' => '',
    'disposal_date' => '',
    'notes' => '',
];

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM inventaris WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        http_response_code(404);
        exit('Data inventaris tidak ditemukan.');
    }
    $data = array_merge($data, $existing);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $data['item_name'] = trim((string) ($_POST['item_name'] ?? ''));
        $data['item_code'] = trim((string) ($_POST['item_code'] ?? ''));
        $data['brand_type'] = trim((string) ($_POST['brand_type'] ?? ''));
        $data['specification'] = trim((string) ($_POST['specification'] ?? ''));
        $data['origin'] = (string) ($_POST['origin'] ?? 'Pembelian');
        $data['funding_source'] = trim((string) ($_POST['funding_source'] ?? 'APBDes'));
        $data['acquired_date'] = trim((string) ($_POST['acquired_date'] ?? ''));
        $data['acquired_year'] = trim((string) ($_POST['acquired_year'] ?? date('Y')));
        $data['quantity'] = (int) ($_POST['quantity'] ?? 1);
        $data['unit'] = trim((string) ($_POST['unit'] ?? ''));
        $rawVal = str_replace(',', '.', trim((string) ($_POST['acquisition_value'] ?? '0')));
        $data['acquisition_value'] = $rawVal;
        $data['condition_status'] = (string) ($_POST['condition_status'] ?? 'Baik');
        $data['location'] = trim((string) ($_POST['location'] ?? ''));
        $data['person_in_charge'] = trim((string) ($_POST['person_in_charge'] ?? ''));
        $data['disposal_date'] = trim((string) ($_POST['disposal_date'] ?? ''));
        $data['notes'] = trim((string) ($_POST['notes'] ?? ''));

        if ($data['item_name'] === '') {
            $errors[] = 'Nama barang/bangunan wajib diisi.';
        }
        if ($data['item_code'] === '') {
            $errors[] = 'Kode barang wajib diisi.';
        }
        if (!in_array($data['origin'], $validOrigins, true)) {
            $errors[] = 'Asal usul aset tidak valid.';
        }
        if ($data['funding_source'] === '') {
            $errors[] = 'Sumber dana wajib diisi.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['acquired_date'])) {
            $errors[] = 'Tanggal perolehan wajib diisi dengan format yang valid.';
        }
        if (!preg_match('/^\d{4}$/', $data['acquired_year'])) {
            $errors[] = 'Tahun perolehan wajib berupa 4 digit angka.';
        }
        if ($data['quantity'] <= 0) {
            $errors[] = 'Jumlah aset harus lebih dari 0.';
        }
        if ($data['unit'] === '') {
            $errors[] = 'Satuan aset wajib diisi.';
        }
        if (!is_numeric($data['acquisition_value']) || (float) $data['acquisition_value'] < 0) {
            $errors[] = 'Nilai perolehan harus berupa angka non-negatif.';
        }
        if (!in_array($data['condition_status'], $validConditions, true)) {
            $errors[] = 'Kondisi aset tidak valid.';
        }
        if ($data['location'] === '') {
            $errors[] = 'Lokasi aset wajib diisi.';
        }
        if ($data['disposal_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['disposal_date'])) {
            $errors[] = 'Format tanggal penghapusan tidak valid.';
        }

        // Validasi foto aset (JPG/JPEG/PNG, maks 3 MB) - wajib saat tambah baru
        $photoUpload = null;
        if (isset($_FILES['asset_photo']) && (int) $_FILES['asset_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $resPhoto = validate_and_store_upload($_FILES['asset_photo'], 'inventaris', 'image', 3145728);
            if (!$resPhoto['ok']) {
                $errors[] = 'Foto aset: ' . $resPhoto['error'];
            } else {
                $photoUpload = $resPhoto;
            }
        } elseif (!$isEdit) {
            $errors[] = 'Foto aset (JPG/JPEG/PNG) wajib diunggah saat menambah data baru.';
        }

        // Validasi dokumen kepemilikan (PDF, maks 10 MB) - wajib saat tambah baru
        $docUpload = null;
        if (isset($_FILES['ownership_doc']) && (int) $_FILES['ownership_doc']['error'] !== UPLOAD_ERR_NO_FILE) {
            $resDoc = validate_and_store_upload($_FILES['ownership_doc'], 'inventaris', 'pdf', 10485760);
            if (!$resDoc['ok']) {
                $errors[] = 'Dokumen kepemilikan: ' . $resDoc['error'];
            } else {
                $docUpload = $resDoc;
            }
        } elseif (!$isEdit) {
            $errors[] = 'Dokumen kepemilikan (PDF) wajib diunggah saat menambah data baru.';
        }

        if (empty($errors)) {
            $conn->begin_transaction();
            try {
                $userId = (int) $_SESSION['user_id'];
                $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;

                $brandVal = $data['brand_type'] !== '' ? $data['brand_type'] : null;
                $specVal = $data['specification'] !== '' ? $data['specification'] : null;
                $yearInt = (int) $data['acquired_year'];
                $qtyInt = (int) $data['quantity'];
                $valFloat = (float) $data['acquisition_value'];
                $picVal = $data['person_in_charge'] !== '' ? $data['person_in_charge'] : null;
                $dispDateVal = $data['disposal_date'] !== '' ? $data['disposal_date'] : null;
                $notesVal = $data['notes'] !== '' ? $data['notes'] : null;

                if (!$isEdit) {
                    $regNum = generate_register_number($conn, 'inventaris', $yearInt);

                    $ins = $conn->prepare(
                        'INSERT INTO inventaris
                            (nomor_register, item_name, item_code, brand_type, specification, origin, funding_source,
                             acquired_date, acquired_year, quantity, unit, acquisition_value, condition_status,
                             location, person_in_charge, disposal_date, notes, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->bind_param(
                        'ssssssssisdssssssi',
                        $regNum,
                        $data['item_name'],
                        $data['item_code'],
                        $brandVal,
                        $specVal,
                        $data['origin'],
                        $data['funding_source'],
                        $data['acquired_date'],
                        $yearInt,
                        $qtyInt,
                        $data['unit'],
                        $valFloat,
                        $data['condition_status'],
                        $data['location'],
                        $picVal,
                        $dispDateVal,
                        $notesVal,
                        $userId
                    );
                    $ins->execute();
                    $recordId = (int) $conn->insert_id;
                    $ins->close();

                    if ($photoUpload) {
                        $pIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('inventaris', ?, 'foto', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
                        );
                        $pIns->bind_param(
                            'issssiii',
                            $recordId,
                            $photoUpload['original_name'],
                            $photoUpload['stored_name'],
                            $photoUpload['file_path'],
                            $photoUpload['mime_type'],
                            $photoUpload['file_size'],
                            $userId,
                            $opPegawaiId
                        );
                        $pIns->execute();
                        $pIns->close();
                    }

                    if ($docUpload) {
                        $dIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('inventaris', ?, 'dokumen_kepemilikan', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
                        );
                        $dIns->bind_param(
                            'issssiii',
                            $recordId,
                            $docUpload['original_name'],
                            $docUpload['stored_name'],
                            $docUpload['file_path'],
                            $docUpload['mime_type'],
                            $docUpload['file_size'],
                            $userId,
                            $opPegawaiId
                        );
                        $dIns->execute();
                        $dIns->close();
                    }

                    log_activity($conn, 'create', 'inventaris', 'Menambahkan aset inventaris ' . $regNum . ' (' . $data['item_name'] . ')', $recordId);
                    $conn->commit();
                    redirect_to('modules/inventaris/index.php?msg=created');
                } else {
                    $upd = $conn->prepare(
                        'UPDATE inventaris
                         SET item_name = ?, item_code = ?, brand_type = ?, specification = ?, origin = ?, funding_source = ?,
                             acquired_date = ?, acquired_year = ?, quantity = ?, unit = ?, acquisition_value = ?,
                             condition_status = ?, location = ?, person_in_charge = ?, disposal_date = ?, notes = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param(
                        'sssssssisdssssssi',
                        $data['item_name'],
                        $data['item_code'],
                        $brandVal,
                        $specVal,
                        $data['origin'],
                        $data['funding_source'],
                        $data['acquired_date'],
                        $yearInt,
                        $qtyInt,
                        $data['unit'],
                        $valFloat,
                        $data['condition_status'],
                        $data['location'],
                        $picVal,
                        $dispDateVal,
                        $notesVal,
                        $editId
                    );
                    $upd->execute();
                    $upd->close();

                    if ($photoUpload) {
                        $pvStmt = $conn->prepare("SELECT COALESCE(MAX(version_number), 0) AS max_v FROM arsip_files WHERE module = 'inventaris' AND record_id = ? AND file_role = 'foto'");
                        $pvStmt->bind_param('i', $editId);
                        $pvStmt->execute();
                        $nextPhotoVer = ((int) ($pvStmt->get_result()->fetch_assoc()['max_v'] ?? 0)) + 1;
                        $pvStmt->close();

                        $deactP = $conn->prepare("UPDATE arsip_files SET is_active = 0 WHERE module = 'inventaris' AND record_id = ? AND file_role = 'foto'");
                        $deactP->bind_param('i', $editId);
                        $deactP->execute();
                        $deactP->close();

                        $pIns = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('inventaris', ?, 'foto', ?, ?, ?, ?, ?, ?, 1, ?, ?)"
                        );
                        $pIns->bind_param(
                            'iissssiii',
                            $editId,
                            $nextPhotoVer,
                            $photoUpload['original_name'],
                            $photoUpload['stored_name'],
                            $photoUpload['file_path'],
                            $photoUpload['mime_type'],
                            $photoUpload['file_size'],
                            $userId,
                            $opPegawaiId
                        );
                        $pIns->execute();
                        $pIns->close();
                    }

                    log_activity($conn, 'update', 'inventaris', 'Memperbarui data inventaris ' . $data['nomor_register'], $editId);
                    $conn->commit();
                    redirect_to('modules/inventaris/index.php?msg=updated');
                }
            } catch (Throwable $e) {
                $conn->rollback();
                if ($photoUpload && !empty($photoUpload['file_path'])) {
                    @unlink(__DIR__ . '/../../' . $photoUpload['file_path']);
                }
                if ($docUpload && !empty($docUpload['file_path'])) {
                    @unlink(__DIR__ . '/../../' . $docUpload['file_path']);
                }
                error_log('Gagal simpan inventaris: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan data inventaris ke database.';
            }
        } else {
            if ($photoUpload && !empty($photoUpload['file_path'])) {
                @unlink(__DIR__ . '/../../' . $photoUpload['file_path']);
            }
            if ($docUpload && !empty($docUpload['file_path'])) {
                @unlink(__DIR__ . '/../../' . $docUpload['file_path']);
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
        <p class="text-muted small mb-0">Penggantian dokumen kepemilikan PDF dilakukan melalui pengajuan & persetujuan Admin pada halaman detail</p>
    </div>
    <a href="<?php echo e(base_url('modules/inventaris/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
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
                <label for="item_code" class="form-label small fw-semibold">Kode Barang <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="item_code" name="item_code"
                       value="<?php echo e((string) $data['item_code']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="item_name" class="form-label small fw-semibold">Nama Barang / Bangunan <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="item_name" name="item_name"
                       value="<?php echo e((string) $data['item_name']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="brand_type" class="form-label small fw-semibold">Merek / Tipe</label>
                <input type="text" class="form-control form-control-sm" id="brand_type" name="brand_type"
                       value="<?php echo e((string) ($data['brand_type'] ?? '')); ?>">
            </div>

            <div class="col-md-4">
                <label for="origin" class="form-label small fw-semibold">Asal Usul <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="origin" name="origin" required>
                    <?php foreach ($validOrigins as $vo): ?>
                        <option value="<?php echo e($vo); ?>" <?php echo $data['origin'] === $vo ? 'selected' : ''; ?>><?php echo e($vo); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label for="funding_source" class="form-label small fw-semibold">Sumber Dana <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="funding_source" name="funding_source"
                       list="fundingSourceList" value="<?php echo e((string) $data['funding_source']); ?>" required>
                <datalist id="fundingSourceList">
                    <?php foreach ($validFundingSources as $fs): ?>
                        <option value="<?php echo e($fs); ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div class="col-md-4">
                <label for="acquired_date" class="form-label small fw-semibold">Tanggal Perolehan <span class="text-danger">*</span></label>
                <input type="date" class="form-control form-control-sm" id="acquired_date" name="acquired_date"
                       value="<?php echo e((string) $data['acquired_date']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="acquired_year" class="form-label small fw-semibold">Tahun Perolehan <span class="text-danger">*</span></label>
                <input type="number" class="form-control form-control-sm" id="acquired_year" name="acquired_year"
                       min="1980" max="2100" value="<?php echo e((string) $data['acquired_year']); ?>" required>
            </div>

            <div class="col-md-2">
                <label for="quantity" class="form-label small fw-semibold">Jumlah <span class="text-danger">*</span></label>
                <input type="number" class="form-control form-control-sm" id="quantity" name="quantity"
                       min="1" value="<?php echo (int) $data['quantity']; ?>" required>
            </div>

            <div class="col-md-2">
                <label for="unit" class="form-label small fw-semibold">Satuan <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="unit" name="unit"
                       value="<?php echo e((string) $data['unit']); ?>" required placeholder="Unit / Buah">
            </div>

            <div class="col-md-4">
                <label for="acquisition_value" class="form-label small fw-semibold">Nilai Perolehan (Rp) <span class="text-danger">*</span></label>
                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="acquisition_value" name="acquisition_value"
                       value="<?php echo e((string) $data['acquisition_value']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="condition_status" class="form-label small fw-semibold">Kondisi <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="condition_status" name="condition_status" required>
                    <?php foreach ($validConditions as $vc): ?>
                        <option value="<?php echo e($vc); ?>" <?php echo $data['condition_status'] === $vc ? 'selected' : ''; ?>><?php echo e($vc); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label for="location" class="form-label small fw-semibold">Lokasi <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="location" name="location"
                       value="<?php echo e((string) $data['location']); ?>" required>
            </div>

            <div class="col-md-6">
                <label for="person_in_charge" class="form-label small fw-semibold">Penanggung Jawab</label>
                <input type="text" class="form-control form-control-sm" id="person_in_charge" name="person_in_charge"
                       value="<?php echo e((string) ($data['person_in_charge'] ?? '')); ?>">
            </div>

            <div class="col-md-6">
                <label for="disposal_date" class="form-label small fw-semibold">Tanggal Penghapusan (Jika Ada)</label>
                <input type="date" class="form-control form-control-sm" id="disposal_date" name="disposal_date"
                       value="<?php echo e((string) ($data['disposal_date'] ?? '')); ?>">
            </div>

            <div class="col-md-6">
                <label for="asset_photo" class="form-label small fw-semibold">
                    Foto Aset (JPG/JPEG/PNG, maks 3 MB) <?php echo !$isEdit ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <input type="file" class="form-control form-control-sm" id="asset_photo" name="asset_photo"
                       accept=".jpg,.jpeg,.png,image/jpeg,image/png" <?php echo !$isEdit ? 'required' : ''; ?>>
            </div>

            <?php if (!$isEdit): ?>
                <div class="col-md-6">
                    <label for="ownership_doc" class="form-label small fw-semibold">
                        Dokumen Kepemilikan (PDF, maks 10 MB) <span class="text-danger">*</span>
                    </label>
                    <input type="file" class="form-control form-control-sm" id="ownership_doc" name="ownership_doc"
                           accept=".pdf,application/pdf" required>
                </div>
            <?php endif; ?>

            <div class="col-md-6">
                <label for="specification" class="form-label small fw-semibold">Spesifikasi</label>
                <textarea class="form-control form-control-sm" id="specification" name="specification" rows="2"><?php echo e((string) ($data['specification'] ?? '')); ?></textarea>
            </div>

            <div class="col-md-6">
                <label for="notes" class="form-label small fw-semibold">Keterangan</label>
                <textarea class="form-control form-control-sm" id="notes" name="notes" rows="2"><?php echo e((string) ($data['notes'] ?? '')); ?></textarea>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-desapp btn-sm px-4">
                <i class="bi bi-save me-1"></i> Simpan Data Inventaris
            </button>
            <a href="<?php echo e(base_url('modules/inventaris/index.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>