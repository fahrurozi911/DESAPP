<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Manajemen Data Pegawai Desa (Khusus Admin)
// Lokasi: pegawai.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

require_role(['Admin']);

$village = get_village_profile($conn);
$pageTitle = 'Manajemen Pegawai';
$activeMenu = 'pegawai';

$flashSuccess = '';
$flashError = '';

$editRow = [
    'id' => 0,
    'nip_niap' => '',
    'full_name' => '',
    'jabatan' => '',
    'unit_kerja' => '',
    'phone' => '',
    'is_active' => 1,
];

if (isset($_GET['edit']) && (int) $_GET['edit'] > 0) {
    $eid = (int) $_GET['edit'];
    $eStmt = $conn->prepare('SELECT * FROM pegawai WHERE id = ? LIMIT 1');
    $eStmt->bind_param('i', $eid);
    $eStmt->execute();
    $found = $eStmt->get_result()->fetch_assoc();
    $eStmt->close();
    if ($found) {
        $editRow = array_merge($editRow, $found);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $action = (string) ($_POST['action'] ?? 'save');

        if ($action === 'toggle_active') {
            $pid = (int) ($_POST['id'] ?? 0);
            $newActive = ((int) ($_POST['is_active'] ?? 0) === 1) ? 1 : 0;
            if ($pid > 0) {
                $tStmt = $conn->prepare('UPDATE pegawai SET is_active = ? WHERE id = ?');
                $tStmt->bind_param('ii', $newActive, $pid);
                $tStmt->execute();
                $tStmt->close();

                log_activity($conn, 'update', 'pegawai', 'Mengubah status aktif pegawai ID #' . $pid . ' menjadi ' . ($newActive === 1 ? 'Aktif' : 'Nonaktif'), $pid);
                $flashSuccess = 'Status aktif pegawai berhasil diperbarui.';
            }
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $nipNiap = trim((string) ($_POST['nip_niap'] ?? ''));
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $jabatan = trim((string) ($_POST['jabatan'] ?? ''));
            $unitKerja = trim((string) ($_POST['unit_kerja'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            $editRow = [
                'id' => $id,
                'nip_niap' => $nipNiap,
                'full_name' => $fullName,
                'jabatan' => $jabatan,
                'unit_kerja' => $unitKerja,
                'phone' => $phone,
                'is_active' => $isActive,
            ];

            if ($fullName === '' || $jabatan === '') {
                $flashError = 'Nama lengkap dan jabatan pegawai wajib diisi.';
            } else {
                $conn->begin_transaction();
                try {
                    $nipVal = $nipNiap !== '' ? $nipNiap : null;
                    $unitVal = $unitKerja !== '' ? $unitKerja : null;
                    $phoneVal = $phone !== '' ? $phone : null;

                    if ($id > 0) {
                        $upd = $conn->prepare(
                            'UPDATE pegawai
                             SET nip_niap = ?, full_name = ?, jabatan = ?, unit_kerja = ?, phone = ?, is_active = ?
                             WHERE id = ?'
                        );
                        $upd->bind_param('sssssii', $nipVal, $fullName, $jabatan, $unitVal, $phoneVal, $isActive, $id);
                        $upd->execute();
                        $upd->close();

                        log_activity($conn, 'update', 'pegawai', 'Memperbarui data pegawai: ' . $fullName . ' (' . $jabatan . ')', $id);
                        $conn->commit();
                        $flashSuccess = 'Data pegawai berhasil diperbarui.';
                        $editRow = ['id' => 0, 'nip_niap' => '', 'full_name' => '', 'jabatan' => '', 'unit_kerja' => '', 'phone' => '', 'is_active' => 1];
                    } else {
                        $ins = $conn->prepare(
                            'INSERT INTO pegawai (nip_niap, full_name, jabatan, unit_kerja, phone, is_active)
                             VALUES (?, ?, ?, ?, ?, ?)'
                        );
                        $ins->bind_param('sssssi', $nipVal, $fullName, $jabatan, $unitVal, $phoneVal, $isActive);
                        $ins->execute();
                        $newId = (int) $conn->insert_id;
                        $ins->close();

                        log_activity($conn, 'create', 'pegawai', 'Menambahkan data pegawai: ' . $fullName . ' (' . $jabatan . ')', $newId);
                        $conn->commit();
                        $flashSuccess = 'Data pegawai baru berhasil ditambahkan.';
                        $editRow = ['id' => 0, 'nip_niap' => '', 'full_name' => '', 'jabatan' => '', 'unit_kerja' => '', 'phone' => '', 'is_active' => 1];
                    }
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('Gagal simpan pegawai: ' . $e->getMessage());
                    $flashError = 'Gagal menyimpan data pegawai. Pastikan NIP/NIAP tidak duplikat.';
                }
            }
        }
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT p.*,
        (SELECT COUNT(*) FROM users u WHERE u.pegawai_id = p.id) AS linked_users_count
        FROM pegawai p';
$types = '';
$params = [];

if ($q !== '') {
    $sql .= ' WHERE p.nip_niap LIKE ? OR p.full_name LIKE ? OR p.jabatan LIKE ? OR p.unit_kerja LIKE ?';
    $like = '%' . $q . '%';
    $types = 'ssss';
    $params = [$like, $like, $like, $like];
}
$sql .= ' ORDER BY p.is_active DESC, p.full_name ASC';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$pegawaiList = [];
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $pegawaiList[] = $r;
}
$stmt->close();

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-person-badge me-1"></i>Manajemen Pegawai</h1>
        <p class="text-muted small mb-0">Kelola data aparatur/pegawai untuk penautan akun pengguna dan audit log</p>
    </div>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success py-2 small"><?php echo e($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger py-2 small"><?php echo e($flashError); ?></div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="desapp-card p-4">
            <h2 class="h6 fw-bold text-success mb-3">
                <?php echo (int) $editRow['id'] > 0 ? 'Edit Data Pegawai' : 'Tambah Pegawai Baru'; ?>
            </h2>
            <form method="POST" action="<?php echo e(base_url('pegawai.php')); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int) $editRow['id']; ?>">

                <div class="mb-2">
                    <label for="nip_niap" class="form-label small fw-semibold">NIP / NIAP</label>
                    <input type="text" class="form-control form-control-sm" id="nip_niap" name="nip_niap"
                           value="<?php echo e((string) ($editRow['nip_niap'] ?? '')); ?>">
                </div>

                <div class="mb-2">
                    <label for="full_name" class="form-label small fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" id="full_name" name="full_name"
                           value="<?php echo e((string) $editRow['full_name']); ?>" required>
                </div>

                <div class="mb-2">
                    <label for="jabatan" class="form-label small fw-semibold">Jabatan <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" id="jabatan" name="jabatan"
                           value="<?php echo e((string) $editRow['jabatan']); ?>" required placeholder="Contoh: Sekretaris Desa / Kaur Keuangan">
                </div>

                <div class="mb-2">
                    <label for="unit_kerja" class="form-label small fw-semibold">Unit Kerja / Bagian</label>
                    <input type="text" class="form-control form-control-sm" id="unit_kerja" name="unit_kerja"
                           value="<?php echo e((string) ($editRow['unit_kerja'] ?? '')); ?>">
                </div>

                <div class="mb-2">
                    <label for="phone" class="form-label small fw-semibold">No. Telepon / HP</label>
                    <input type="text" class="form-control form-control-sm" id="phone" name="phone"
                           value="<?php echo e((string) ($editRow['phone'] ?? '')); ?>">
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1"
                           <?php echo ((int) $editRow['is_active'] === 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label small" for="is_active">Pegawai Aktif</label>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-desapp btn-sm w-100">
                        <i class="bi bi-save me-1"></i> Simpan Pegawai
                    </button>
                    <?php if ((int) $editRow['id'] > 0): ?>
                        <a href="<?php echo e(base_url('pegawai.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="desapp-card p-3 mb-3">
            <form method="GET" action="<?php echo e(base_url('pegawai.php')); ?>" class="row g-2">
                <div class="col-md-9">
                    <input type="text" class="form-control form-control-sm" name="q"
                           value="<?php echo e($q); ?>" placeholder="Cari NIP/NIAP, nama pegawai, jabatan, atau unit kerja...">
                </div>
                <div class="col-md-3 d-flex gap-1">
                    <button type="submit" class="btn btn-desapp btn-sm w-100"><i class="bi bi-search me-1"></i>Cari</button>
                    <a href="<?php echo e(base_url('pegawai.php')); ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>

        <div class="desapp-card p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>NIP / NIAP</th>
                            <th>Nama & Jabatan</th>
                            <th>Unit & Kontak</th>
                            <th>Akun</th>
                            <th>Status</th>
                            <th class="text-end" style="width: 130px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pegawaiList)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data pegawai.</td></tr>
                        <?php else: ?>
                            <?php foreach ($pegawaiList as $p): ?>
                                <tr>
                                    <td><?php echo e((string) ($p['nip_niap'] ?: '-')); ?></td>
                                    <td>
                                        <div class="fw-semibold"><?php echo e((string) $p['full_name']); ?></div>
                                        <div class="text-muted" style="font-size: 0.76rem;"><?php echo e((string) $p['jabatan']); ?></div>
                                    </td>
                                    <td>
                                        <div><?php echo e((string) ($p['unit_kerja'] ?: '-')); ?></div>
                                        <div class="text-muted" style="font-size: 0.76rem;"><?php echo e((string) ($p['phone'] ?: '-')); ?></div>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?php echo (int) $p['linked_users_count']; ?> akun</span></td>
                                    <td>
                                        <?php if ((int) $p['is_active'] === 1): ?>
                                            <span class="badge bg-success">Aktif</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Nonaktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="<?php echo e(base_url('pegawai.php?edit=' . (int) $p['id'])); ?>"
                                           class="btn btn-outline-primary btn-sm" title="Edit">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <form method="POST" action="<?php echo e(base_url('pegawai.php')); ?>" class="d-inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="toggle_active">
                                            <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                                            <input type="hidden" name="is_active" value="<?php echo ((int) $p['is_active'] === 1) ? 0 : 1; ?>">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm" title="Ubah Status Aktif">
                                                <i class="bi bi-arrow-repeat"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>