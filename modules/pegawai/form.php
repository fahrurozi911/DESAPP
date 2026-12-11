<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Tambah & Edit Data Pegawai Desa
// Lokasi: modules/pegawai/form.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/archive_helper.php';

require_role(['Admin', 'Petugas']);

$village = get_village_profile($conn);
$activeMenu = 'pegawai';

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEdit = $editId > 0;
$pageTitle = $isEdit ? 'Edit Pegawai Desa' : 'Tambah Pegawai Desa';

$data = [
    'nomor_register' => '',
    'full_name' => '',
    'nik' => '',
    'niap' => '',
    'nrpdes' => '',
    'birth_place' => '',
    'birth_date' => '',
    'gender' => 'L',
    'religion' => 'Islam',
    'address' => '',
    'photo_path' => '',
    'is_active' => 1,
];

if ($isEdit) {
    $stmt = $conn->prepare('SELECT * FROM pegawai WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        http_response_code(404);
        exit('Data pegawai tidak ditemukan.');
    }
    $data = array_merge($data, $existing);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $data['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
        $data['nik'] = preg_replace('/\s+/', '', (string) ($_POST['nik'] ?? ''));
        $data['niap'] = trim((string) ($_POST['niap'] ?? ''));
        $data['nrpdes'] = trim((string) ($_POST['nrpdes'] ?? ''));
        $data['birth_place'] = trim((string) ($_POST['birth_place'] ?? ''));
        $data['birth_date'] = trim((string) ($_POST['birth_date'] ?? ''));
        $data['gender'] = (string) ($_POST['gender'] ?? 'L');
        $data['religion'] = trim((string) ($_POST['religion'] ?? ''));
        $data['address'] = trim((string) ($_POST['address'] ?? ''));
        $data['is_active'] = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

        if ($data['full_name'] === '') {
            $errors[] = 'Nama lengkap wajib diisi.';
        }
        if ($data['nik'] === '' || !preg_match('/^\d{16}$/', $data['nik'])) {
            $errors[] = 'NIK wajib terdiri dari 16 digit angka.';
        }
        if ($data['birth_place'] === '') {
            $errors[] = 'Tempat lahir wajib diisi.';
        }
        if ($data['birth_date'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['birth_date'])) {
            $errors[] = 'Tanggal lahir wajib diisi dengan format yang valid.';
        }
        if (!in_array($data['gender'], ['L', 'P'], true)) {
            $errors[] = 'Jenis kelamin tidak valid.';
        }
        if ($data['religion'] === '') {
            $errors[] = 'Agama wajib diisi.';
        }
        if ($data['address'] === '') {
            $errors[] = 'Alamat wajib diisi.';
        }

        // Cek duplikasi NIK
        if (empty($errors)) {
            if ($isEdit) {
                $chk = $conn->prepare('SELECT id FROM pegawai WHERE nik = ? AND id <> ? LIMIT 1');
                $chk->bind_param('si', $data['nik'], $editId);
            } else {
                $chk = $conn->prepare('SELECT id FROM pegawai WHERE nik = ? LIMIT 1');
                $chk->bind_param('s', $data['nik']);
            }
            $chk->execute();
            $dup = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($dup) {
                $errors[] = 'NIK sudah terdaftar pada data pegawai lain.';
            }
        }

        // Validasi & upload foto jika ada
        $uploadedPhoto = null;
        if (empty($errors) && isset($_FILES['photo']) && (int) $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $uploadRes = validate_and_store_upload($_FILES['photo'], 'pegawai', 'image', 3145728); // Maks 3 MB
            if (!$uploadRes['ok']) {
                $errors[] = $uploadRes['error'];
            } else {
                $uploadedPhoto = $uploadRes;
            }
        }

        if (empty($errors)) {
            $conn->begin_transaction();
            try {
                $userId = (int) $_SESSION['user_id'];
                $opPegawaiId = isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null;

                $niapVal = $data['niap'] !== '' ? $data['niap'] : null;
                $nrpdesVal = $data['nrpdes'] !== '' ? $data['nrpdes'] : null;
                $photoPathVal = $uploadedPhoto ? $uploadedPhoto['file_path'] : ($data['photo_path'] !== '' ? $data['photo_path'] : null);

                if (!$isEdit) {
                    $regNum = generate_register_number($conn, 'pegawai');
                    $ins = $conn->prepare(
                        'INSERT INTO pegawai
                            (nomor_register, full_name, nik, niap, nrpdes, birth_place, birth_date, gender, religion, address, photo_path, is_active, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->bind_param(
                        'sssssssssssii',
                        $regNum,
                        $data['full_name'],
                        $data['nik'],
                        $niapVal,
                        $nrpdesVal,
                        $data['birth_place'],
                        $data['birth_date'],
                        $data['gender'],
                        $data['religion'],
                        $data['address'],
                        $photoPathVal,
                        $data['is_active'],
                        $userId
                    );
                    $ins->execute();
                    $recordId = (int) $conn->insert_id;
                    $ins->close();

                    if ($uploadedPhoto) {
                        $fStmt = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('pegawai', ?, 'foto', 1, ?, ?, ?, ?, ?, 1, ?, ?)"
                        );
                        $fStmt->bind_param(
                            'issssiii',
                            $recordId,
                            $uploadedPhoto['original_name'],
                            $uploadedPhoto['stored_name'],
                            $uploadedPhoto['file_path'],
                            $uploadedPhoto['mime_type'],
                            $uploadedPhoto['file_size'],
                            $userId,
                            $opPegawaiId
                        );
                        $fStmt->execute();
                        $fStmt->close();
                    }

                    log_activity($conn, 'create', 'pegawai', 'Menambahkan data pegawai: ' . $data['full_name'] . ' (' . $regNum . ')', $recordId);
                    $conn->commit();
                    redirect_to('modules/pegawai/index.php?msg=created');
                } else {
                    $upd = $conn->prepare(
                        'UPDATE pegawai
                         SET full_name = ?, nik = ?, niap = ?, nrpdes = ?, birth_place = ?, birth_date = ?,
                             gender = ?, religion = ?, address = ?, photo_path = ?, is_active = ?
                         WHERE id = ?'
                    );
                    $upd->bind_param(
                        'ssssssssssii',
                        $data['full_name'],
                        $data['nik'],
                        $niapVal,
                        $nrpdesVal,
                        $data['birth_place'],
                        $data['birth_date'],
                        $data['gender'],
                        $data['religion'],
                        $data['address'],
                        $photoPathVal,
                        $data['is_active'],
                        $editId
                    );
                    $upd->execute();
                    $upd->close();

                    if ($uploadedPhoto) {
                        // Hitung versi foto berikutnya & catat di arsip_files
                        $vStmt = $conn->prepare("SELECT COALESCE(MAX(version_number), 0) AS max_v FROM arsip_files WHERE module = 'pegawai' AND record_id = ? AND file_role = 'foto'");
                        $vStmt->bind_param('i', $editId);
                        $vStmt->execute();
                        $nextVer = ((int) ($vStmt->get_result()->fetch_assoc()['max_v'] ?? 0)) + 1;
                        $vStmt->close();

                        $deact = $conn->prepare("UPDATE arsip_files SET is_active = 0 WHERE module = 'pegawai' AND record_id = ? AND file_role = 'foto'");
                        $deact->bind_param('i', $editId);
                        $deact->execute();
                        $deact->close();

                        $fStmt = $conn->prepare(
                            "INSERT INTO arsip_files
                                (module, record_id, file_role, version_number, original_name, stored_name, file_path, mime_type, file_size, is_active, uploaded_by, pegawai_id)
                             VALUES ('pegawai', ?, 'foto', ?, ?, ?, ?, ?, ?, 1, ?, ?)"
                        );
                        $fStmt->bind_param(
                            'iissssiii',
                            $editId,
                            $nextVer,
                            $uploadedPhoto['original_name'],
                            $uploadedPhoto['stored_name'],
                            $uploadedPhoto['file_path'],
                            $uploadedPhoto['mime_type'],
                            $uploadedPhoto['file_size'],
                            $userId,
                            $opPegawaiId
                        );
                        $fStmt->execute();
                        $fStmt->close();
                    }

                    log_activity($conn, 'update', 'pegawai', 'Memperbarui data pegawai: ' . $data['full_name'], $editId);
                    $conn->commit();
                    redirect_to('modules/pegawai/index.php?msg=updated');
                }
            } catch (Throwable $e) {
                $conn->rollback();
                if ($uploadedPhoto && !empty($uploadedPhoto['file_path'])) {
                    @unlink(__DIR__ . '/../../' . $uploadedPhoto['file_path']);
                }
                error_log('Gagal simpan pegawai: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan data pegawai ke database.';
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
        <p class="text-muted small mb-0">Lengkapi identitas pegawai desa (tidak mencakup arsip SK pengangkatan/pemberhentian)</p>
    </div>
    <a href="<?php echo e(base_url('modules/pegawai/index.php')); ?>" class="btn btn-outline-secondary btn-sm">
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

            <div class="col-md-8">
                <label for="full_name" class="form-label small fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="full_name" name="full_name"
                       value="<?php echo e((string) $data['full_name']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="nik" class="form-label small fw-semibold">NIK (16 Digit) <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" id="nik" name="nik" maxlength="16" pattern="\d{16}"
                       value="<?php echo e((string) $data['nik']); ?>" required>
            </div>

            <div class="col-md-4">
                <label for="niap" class="form-label small fw-semibold">NIAP</label>
                <input type="text" class="form-control form-control-sm" id="niap" name="niap"
                       value="<?php echo e((string) ($data['niap'] ?? '')); ?>">
            </div>

            <div class="col-md-4">
                <label for="nrpdes" class="form-label small fw-semibold">NRPDES (Opsional)</label>
                <input type="text" class="form-control form-control-sm" id="nrpdes" name="nrpdes"
                       value="<?php echo e((string) ($data['nrpdes'] ?? '')); ?>">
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
                <label for="gender" class="form-label small fw-semibold">Jenis Kelamin <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="gender" name="gender" required>
                    <option value="L" <?php echo $data['gender'] === 'L' ? 'selected' : ''; ?>>Laki-laki</option>
                    <option value="P" <?php echo $data['gender'] === 'P' ? 'selected' : ''; ?>>Perempuan</option>
                </select>
            </div>

            <div class="col-md-4">
                <label for="religion" class="form-label small fw-semibold">Agama <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="religion" name="religion" required>
                    <?php
                    $religions = ['Islam', 'Kristen Protestan', 'Katolik', 'Hindu', 'Buddha', 'Khonghucu'];
                    foreach ($religions as $rel):
                    ?>
                        <option value="<?php echo e($rel); ?>" <?php echo $data['religion'] === $rel ? 'selected' : ''; ?>>
                            <?php echo e($rel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label for="is_active" class="form-label small fw-semibold">Status Pegawai <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" id="is_active" name="is_active">
                    <option value="1" <?php echo (int) $data['is_active'] === 1 ? 'selected' : ''; ?>>Aktif (Dapat dipilih sebagai operator)</option>
                    <option value="0" <?php echo (int) $data['is_active'] === 0 ? 'selected' : ''; ?>>Tidak Aktif</option>
                </select>
            </div>

            <div class="col-md-4">
                <label for="photo" class="form-label small fw-semibold">Foto Pegawai (JPG/JPEG/PNG, maks 3 MB)</label>
                <input type="file" class="form-control form-control-sm" id="photo" name="photo" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
            </div>

            <div class="col-12">
                <label for="address" class="form-label small fw-semibold">Alamat Lengkap <span class="text-danger">*</span></label>
                <textarea class="form-control form-control-sm" id="address" name="address" rows="3" required><?php echo e((string) $data['address']); ?></textarea>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-desapp btn-sm px-4">
                <i class="bi bi-save me-1"></i> Simpan Data Pegawai
            </button>
            <a href="<?php echo e(base_url('modules/pegawai/index.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>