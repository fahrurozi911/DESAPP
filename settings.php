<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Pengaturan Profil Desa & Format Nomor Register (Khusus Admin)
// Lokasi: settings.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/archive_helper.php';

require_role(['Admin']);

$village = get_village_profile($conn);
$pageTitle = 'Pengaturan Sistem & Profil Desa';
$activeMenu = 'settings';

$moduleLabels = [
    'surat_masuk' => 'Surat Masuk',
    'surat_keluar' => 'Surat Keluar',
    'produk_hukum' => 'Produk Hukum',
    'inventaris' => 'Inventaris Desa',
    'pelayanan' => 'Pelayanan Masyarakat',
    'keuangan' => 'Keuangan Desa',
];

$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $section = (string) ($_POST['section'] ?? '');

        if ($section === 'village_profile') {
            $villageName = trim((string) ($_POST['village_name'] ?? ''));
            $districtName = trim((string) ($_POST['district_name'] ?? ''));
            $regencyName = trim((string) ($_POST['regency_name'] ?? ''));
            $provinceName = trim((string) ($_POST['province_name'] ?? ''));
            $address = trim((string) ($_POST['address'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $headName = trim((string) ($_POST['head_name'] ?? ''));

            if ($villageName === '' || $districtName === '' || $regencyName === '' || $provinceName === '') {
                $flashError = 'Nama desa, kecamatan, kabupaten, dan provinsi wajib diisi.';
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $flashError = 'Format alamat email desa tidak valid.';
            } else {
                $logoUpload = null;
                if (isset($_FILES['village_logo']) && (int) $_FILES['village_logo']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $resLogo = validate_and_store_upload($_FILES['village_logo'], 'settings', 'image', 2097152); // Maks 2 MB
                    if (!$resLogo['ok']) {
                        $flashError = 'Logo desa: ' . $resLogo['error'];
                    } else {
                        $logoUpload = $resLogo;
                    }
                }

                if ($flashError === '') {
                    $conn->begin_transaction();
                    try {
                        $newLogoPath = $logoUpload ? $logoUpload['file_path'] : ($village['logo_path'] ?: null);
                        $addrVal = $address !== '' ? $address : null;
                        $phoneVal = $phone !== '' ? $phone : null;
                        $emailVal = $email !== '' ? $email : null;
                        $headVal = $headName !== '' ? $headName : null;

                        $upd = $conn->prepare(
                            'UPDATE village_profile
                             SET village_name = ?, district_name = ?, regency_name = ?, province_name = ?,
                                 address = ?, phone = ?, email = ?, head_name = ?, logo_path = ?
                             WHERE id = 1'
                        );
                        $upd->bind_param(
                            'sssssssss',
                            $villageName,
                            $districtName,
                            $regencyName,
                            $provinceName,
                            $addrVal,
                            $phoneVal,
                            $emailVal,
                            $headVal,
                            $newLogoPath
                        );
                        $upd->execute();
                        $upd->close();

                        log_activity($conn, 'update', 'settings', 'Memperbarui profil desa: ' . $villageName, 1);
                        $conn->commit();

                        if ($logoUpload && !empty($village['logo_path']) && $village['logo_path'] !== $newLogoPath) {
                            $baseDir = realpath(__DIR__);
                            $oldFull = realpath(__DIR__ . '/' . ltrim((string) $village['logo_path'], '/\\'));
                            if ($baseDir && $oldFull && strpos($oldFull, $baseDir) === 0 && is_file($oldFull)) {
                                @unlink($oldFull);
                            }
                        }

                        $village = get_village_profile($conn);
                        $flashSuccess = 'Profil desa berhasil diperbarui.';
                    } catch (Throwable $e) {
                        $conn->rollback();
                        if ($logoUpload && !empty($logoUpload['file_path'])) {
                            @unlink(__DIR__ . '/' . ltrim((string) $logoUpload['file_path'], '/\\'));
                        }
                        error_log('Gagal simpan profil desa: ' . $e->getMessage());
                        $flashError = 'Gagal menyimpan profil desa ke database.';
                    }
                }
            }
        } elseif ($section === 'register_formats') {
            $postedFormats = $_POST['formats'] ?? [];
            $postedPadding = $_POST['padding'] ?? [];
            $postedReset = $_POST['reset_yearly'] ?? [];

            $validFormats = [];
            $formatErrors = [];

            foreach ($moduleLabels as $modKey => $modLabel) {
                $fmt = trim((string) ($postedFormats[$modKey] ?? ''));
                $pad = (int) ($postedPadding[$modKey] ?? 3);
                $rst = isset($postedReset[$modKey]) ? 1 : 0;

                if ($fmt === '' || strpos($fmt, '{SEQ}') === false) {
                    $formatErrors[] = 'Format ' . $modLabel . ' wajib memuat placeholder {SEQ}.';
                } elseif ($pad < 2 || $pad > 6) {
                    $formatErrors[] = 'Panjang digit nomor urut untuk ' . $modLabel . ' harus antara 2 sampai 6.';
                } else {
                    $validFormats[$modKey] = [
                        'format' => $fmt,
                        'padding' => $pad,
                        'reset_yearly' => $rst,
                    ];
                }
            }

            if (!empty($formatErrors)) {
                $flashError = implode(' ', $formatErrors);
            } else {
                $conn->begin_transaction();
                try {
                    $stmt = $conn->prepare(
                        'UPDATE register_number_formats
                         SET format_template = ?, padding_length = ?, reset_yearly = ?
                         WHERE module = ?'
                    );
                    foreach ($validFormats as $modKey => $cfg) {
                        $stmt->bind_param('siis', $cfg['format'], $cfg['padding'], $cfg['reset_yearly'], $modKey);
                        $stmt->execute();
                    }
                    $stmt->close();

                    log_activity($conn, 'update', 'settings', 'Memperbarui format nomor register otomatis untuk modul arsip', null);
                    $conn->commit();
                    $flashSuccess = 'Pengaturan format nomor register berhasil disimpan.';
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('Gagal simpan format register: ' . $e->getMessage());
                    $flashError = 'Gagal menyimpan pengaturan format nomor register.';
                }
            }
        }
    }
}

$formats = [];
$fRes = $conn->query('SELECT module, format_template, padding_length, reset_yearly FROM register_number_formats');
if ($fRes) {
    while ($fRow = $fRes->fetch_assoc()) {
        $formats[(string) $fRow['module']] = $fRow;
    }
}

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-gear me-1"></i>Pengaturan Profil Desa & Nomor Register</h1>
        <p class="text-muted small mb-0">Kelola identitas pemerintahan desa dan pola penomoran register otomatis tiap modul</p>
    </div>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success py-2 small"><?php echo e($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger py-2 small"><?php echo e($flashError); ?></div>
<?php endif; ?>

<!-- Profil Desa -->
<div class="desapp-card p-4 mb-4">
    <h2 class="h6 fw-bold text-success mb-3"><i class="bi bi-building me-1"></i>Profil Pemerintah Desa</h2>
    <form method="POST" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="section" value="village_profile">

        <div class="row g-3">
            <div class="col-md-3 text-center">
                <?php if (!empty($village['logo_path'])): ?>
                    <img src="<?php echo e(base_url(ltrim((string) $village['logo_path'], '/'))); ?>"
                         alt="Logo Desa" class="img-thumbnail mb-2" style="max-height: 110px; object-fit: contain;">
                <?php else: ?>
                    <div class="stat-icon-box rounded mx-auto mb-2" style="width: 84px; height: 84px; font-size: 2rem;">
                        <i class="bi bi-shield-check"></i>
                    </div>
                <?php endif; ?>
                <div>
                    <label for="village_logo" class="form-label small fw-semibold mb-1">Logo Desa (JPG/PNG, maks 2 MB)</label>
                    <input type="file" class="form-control form-control-sm" id="village_logo" name="village_logo"
                           accept=".jpg,.jpeg,.png,image/jpeg,image/png">
                </div>
            </div>

            <div class="col-md-9">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="village_name" class="form-label small fw-semibold">Nama Desa <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="village_name" name="village_name"
                               value="<?php echo e((string) $village['village_name']); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="head_name" class="form-label small fw-semibold">Nama Kepala Desa</label>
                        <input type="text" class="form-control form-control-sm" id="head_name" name="head_name"
                               value="<?php echo e((string) ($village['head_name'] ?? '')); ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="district_name" class="form-label small fw-semibold">Kecamatan <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="district_name" name="district_name"
                               value="<?php echo e((string) $village['district_name']); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label for="regency_name" class="form-label small fw-semibold">Kabupaten <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="regency_name" name="regency_name"
                               value="<?php echo e((string) $village['regency_name']); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label for="province_name" class="form-label small fw-semibold">Provinsi <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="province_name" name="province_name"
                               value="<?php echo e((string) $village['province_name']); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="phone" class="form-label small fw-semibold">Telepon Kantor Desa</label>
                        <input type="text" class="form-control form-control-sm" id="phone" name="phone"
                               value="<?php echo e((string) ($village['phone'] ?? '')); ?>">
                    </div>
                    <div class="col-md-6">
                        <label for="email" class="form-label small fw-semibold">Email Resmi Desa</label>
                        <input type="email" class="form-control form-control-sm" id="email" name="email"
                               value="<?php echo e((string) ($village['email'] ?? '')); ?>">
                    </div>
                    <div class="col-12">
                        <label for="address" class="form-label small fw-semibold">Alamat Kantor Desa</label>
                        <textarea class="form-control form-control-sm" id="address" name="address" rows="2"><?php echo e((string) ($village['address'] ?? '')); ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-3 text-end">
            <button type="submit" class="btn btn-desapp btn-sm px-4">
                <i class="bi bi-save me-1"></i> Simpan Profil Desa
            </button>
        </div>
    </form>
</div>

<!-- Format Nomor Register Otomatis -->
<div class="desapp-card p-4">
    <h2 class="h6 fw-bold text-success mb-1"><i class="bi bi-hash me-1"></i>Format Nomor Register Otomatis</h2>
    <p class="text-muted small mb-3">
        Gunakan placeholder <code>{SEQ}</code> untuk nomor urut dan <code>{YEAR}</code> untuk tahun dokumen (contoh: <code>{SEQ}/SM/{YEAR}</code> menghasilkan <code>001/SM/2026</code>).
    </p>

    <form method="POST" action="<?php echo e(base_url('settings.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="section" value="register_formats">

        <div class="table-responsive">
            <table class="table table-hover align-middle small mb-3">
                <thead class="table-light">
                    <tr>
                        <th>Modul</th>
                        <th>Template Format</th>
                        <th style="width: 140px;">Jumlah Digit</th>
                        <th style="width: 150px;">Reset Tiap Tahun</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($moduleLabels as $modKey => $modLabel): ?>
                        <?php
                        $cur = $formats[$modKey] ?? [
                            'format_template' => '{SEQ}/ARS/{YEAR}',
                            'padding_length' => 3,
                            'reset_yearly' => 1,
                        ];
                        ?>
                        <tr>
                            <td class="fw-semibold"><?php echo e($modLabel); ?></td>
                            <td>
                                <input type="text" class="form-control form-control-sm" name="formats[<?php echo e($modKey); ?>]"
                                       value="<?php echo e((string) $cur['format_template']); ?>" required>
                            </td>
                            <td>
                                <input type="number" class="form-control form-control-sm" name="padding[<?php echo e($modKey); ?>]"
                                       min="2" max="6" value="<?php echo (int) $cur['padding_length']; ?>" required>
                            </td>
                            <td>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="rst_<?php echo e($modKey); ?>"
                                           name="reset_yearly[<?php echo e($modKey); ?>]" value="1"
                                           <?php echo ((int) $cur['reset_yearly'] === 1) ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="rst_<?php echo e($modKey); ?>">Ya, reset</label>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="text-end">
            <button type="submit" class="btn btn-desapp btn-sm px-4">
                <i class="bi bi-save me-1"></i> Simpan Format Register
            </button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>