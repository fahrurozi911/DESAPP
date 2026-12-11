<?php
declare(strict_types=1);

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

require_role(['Admin']);

$village = get_village_profile($conn);
$pageTitle = 'Manajemen Pengguna';
$activeMenu = 'users';

$flashSuccess = '';
$flashError = '';

$rolesList = [];
$rRes = $conn->query('SELECT id, role_name, description FROM roles ORDER BY id ASC');
if ($rRes) {
    while ($rRow = $rRes->fetch_assoc()) {
        $rolesList[] = $rRow;
    }
}

$editUser = [
    'id' => 0,
    'username' => '',
    'full_name' => '',
    'role_id' => $rolesList[0]['id'] ?? 1,
    'is_active' => 1,
];

if (isset($_GET['edit']) && (int) $_GET['edit'] > 0) {
    $euId = (int) $_GET['edit'];
    $euStmt = $conn->prepare('SELECT id, username, full_name, role_id, is_active FROM users WHERE id = ? LIMIT 1');
    $euStmt->bind_param('i', $euId);
    $euStmt->execute();
    $foundU = $euStmt->get_result()->fetch_assoc();
    $euStmt->close();
    if ($foundU) {
        $editUser = array_merge($editUser, $foundU);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $action = (string) ($_POST['action'] ?? 'save');

        if ($action === 'toggle_user') {
            $uid = (int) ($_POST['id'] ?? 0);
            $newActive = ((int) ($_POST['is_active'] ?? 0) === 1) ? 1 : 0;
            if ($uid <= 0) {
                $flashError = 'ID pengguna tidak valid.';
            } elseif ($uid === (int) $_SESSION['user_id'] && $newActive === 0) {
                $flashError = 'Anda tidak dapat menonaktifkan akun yang sedang digunakan.';
            } else {
                $tStmt = $conn->prepare('UPDATE users SET is_active = ? WHERE id = ?');
                $tStmt->bind_param('ii', $newActive, $uid);
                $tStmt->execute();
                $tStmt->close();

                log_activity($conn, 'update', 'users', 'Mengubah status aktif pengguna ID #' . $uid . ' menjadi ' . ($newActive === 1 ? 'Aktif' : 'Nonaktif'), $uid);
                $flashSuccess = 'Status aktif akun pengguna berhasil diperbarui.';
            }
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $username = trim((string) ($_POST['username'] ?? ''));
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $roleId = (int) ($_POST['role_id'] ?? 0);
            $password = (string) ($_POST['password'] ?? '');
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            $editUser = [
                'id' => $id,
                'username' => $username,
                'full_name' => $fullName,
                'role_id' => $roleId,
                'is_active' => $isActive,
            ];

            $validRoleIds = array_map(static fn(array $r): int => (int) $r['id'], $rolesList);

            if ($username === '' || !preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
                $flashError = 'Username wajib diisi (3–50 karakter: huruf, angka, titik, garis bawah, atau strip).';
            } elseif ($fullName === '') {
                $flashError = 'Nama lengkap pengguna wajib diisi.';
            } elseif (!in_array($roleId, $validRoleIds, true)) {
                $flashError = 'Role pengguna tidak valid.';
            } elseif ($id === 0 && strlen($password) < 6) {
                $flashError = 'Password untuk akun baru minimal 6 karakter.';
            } elseif ($id > 0 && $password !== '' && strlen($password) < 6) {
                $flashError = 'Password baru minimal 6 karakter.';
            } elseif ($id > 0 && $id === (int) $_SESSION['user_id'] && $isActive === 0) {
                $flashError = 'Anda tidak dapat menonaktifkan akun sendiri yang sedang login.';
            } else {
                $conn->begin_transaction();
                try {
                    if ($id === 0) {
                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        $ins = $conn->prepare(
                            'INSERT INTO users (username, password_hash, full_name, role_id, is_active)
                             VALUES (?, ?, ?, ?, ?)'
                        );
                        $ins->bind_param('sssii', $username, $hash, $fullName, $roleId, $isActive);
                        $ins->execute();
                        $newUid = (int) $conn->insert_id;
                        $ins->close();

                        log_activity($conn, 'create', 'users', 'Membuat akun pengguna baru: ' . $username . ' (' . $fullName . ')', $newUid);
                        $conn->commit();
                        $flashSuccess = 'Akun pengguna baru berhasil dibuat.';
                        $editUser = ['id' => 0, 'username' => '', 'full_name' => '', 'role_id' => $rolesList[0]['id'] ?? 1, 'is_active' => 1];
                    } else {
                        if ($password !== '') {
                            $hash = password_hash($password, PASSWORD_DEFAULT);
                            $upd = $conn->prepare(
                                'UPDATE users
                                 SET username = ?, password_hash = ?, full_name = ?, role_id = ?, is_active = ?
                                 WHERE id = ?'
                            );
                            $upd->bind_param('sssiii', $username, $hash, $fullName, $roleId, $isActive, $id);
                        } else {
                            $upd = $conn->prepare(
                                'UPDATE users
                                 SET username = ?, full_name = ?, role_id = ?, is_active = ?
                                 WHERE id = ?'
                            );
                            $upd->bind_param('ssiii', $username, $fullName, $roleId, $isActive, $id);
                        }
                        $upd->execute();
                        $upd->close();

                        if ($id === (int) $_SESSION['user_id']) {
                            $_SESSION['full_name'] = $fullName;
                            foreach ($rolesList as $rl) {
                                if ((int) $rl['id'] === $roleId) {
                                    $_SESSION['role_name'] = (string) $rl['role_name'];
                                    break;
                                }
                            }
                        }

                        log_activity($conn, 'update', 'users', 'Memperbarui akun pengguna: ' . $username . ' (' . $fullName . ')', $id);
                        $conn->commit();
                        $flashSuccess = 'Akun pengguna berhasil diperbarui.';
                        $editUser = ['id' => 0, 'username' => '', 'full_name' => '', 'role_id' => $rolesList[0]['id'] ?? 1, 'is_active' => 1];
                    }
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('Gagal simpan user: ' . $e->getMessage());
                    $flashError = 'Gagal menyimpan akun pengguna. Pastikan username belum digunakan.';
                }
            }
        }
    }
}

$usersList = [];
$uSql = 'SELECT u.id, u.username, u.full_name, u.role_id, u.is_active, u.last_login_at,
                r.role_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         ORDER BY u.id ASC';
$uRes = $conn->query($uSql);
if ($uRes) {
    while ($uRow = $uRes->fetch_assoc()) {
        $usersList[] = $uRow;
    }
}

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-people me-1"></i>Manajemen Pengguna & Hak Akses</h1>
        <p class="text-muted small mb-0">Kelola akun login dan hak akses (Admin, Petugas, Pembaca)</p>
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
                <?php echo (int) $editUser['id'] > 0 ? 'Edit Akun Pengguna' : 'Tambah Akun Pengguna'; ?>
            </h2>
            <form method="POST" action="<?php echo e(base_url('users.php')); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int) $editUser['id']; ?>">

                <div class="mb-2">
                    <label for="username" class="form-label small fw-semibold">Username <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" id="username" name="username"
                           value="<?php echo e((string) $editUser['username']); ?>" required>
                </div>

                <div class="mb-2">
                    <label for="full_name" class="form-label small fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" id="full_name" name="full_name"
                           value="<?php echo e((string) $editUser['full_name']); ?>" required>
                </div>

                <div class="mb-2">
                    <label for="role_id" class="form-label small fw-semibold">Role / Hak Akses <span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm" id="role_id" name="role_id" required>
                        <?php foreach ($rolesList as $rl): ?>
                            <option value="<?php echo (int) $rl['id']; ?>" <?php echo ((int) $editUser['role_id'] === (int) $rl['id']) ? 'selected' : ''; ?>>
                                <?php echo e((string) $rl['role_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-2">
                    <label for="password" class="form-label small fw-semibold">
                        Password <?php echo (int) $editUser['id'] === 0 ? '<span class="text-danger">*</span>' : '(Kosongkan jika tidak diubah)'; ?>
                    </label>
                    <input type="password" class="form-control form-control-sm" id="password" name="password"
                           <?php echo (int) $editUser['id'] === 0 ? 'required' : ''; ?>>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1"
                           <?php echo ((int) $editUser['is_active'] === 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label small" for="is_active">Akun Aktif</label>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-desapp btn-sm w-100">
                        <i class="bi bi-save me-1"></i> Simpan Pengguna
                    </button>
                    <?php if ((int) $editUser['id'] > 0): ?>
                        <a href="<?php echo e(base_url('users.php')); ?>" class="btn btn-outline-secondary btn-sm">Batal</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="desapp-card p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Username & Nama</th>
                            <th>Role</th>
                            <th>Login Terakhir</th>
                            <th>Status</th>
                            <th class="text-end" style="width: 130px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usersList as $u): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?php echo e((string) $u['full_name']); ?></div>
                                    <div class="text-muted" style="font-size: 0.76rem;">@<?php echo e((string) $u['username']); ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                        <?php echo e((string) $u['role_name']); ?>
                                    </span>
                                </td>
                                <td class="text-muted" style="font-size: 0.76rem;">
                                    <?php echo e((string) ($u['last_login_at'] ?: 'Belum pernah')); ?>
                                </td>
                                <td>
                                    <?php if ((int) $u['is_active'] === 1): ?>
                                        <span class="badge bg-success">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Nonaktif</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo e(base_url('users.php?edit=' . (int) $u['id'])); ?>"
                                       class="btn btn-outline-primary btn-sm" title="Edit Akun">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                    <?php if ((int) $u['id'] !== (int) $_SESSION['user_id']): ?>
                                        <form method="POST" action="<?php echo e(base_url('users.php')); ?>" class="d-inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="toggle_user">
                                            <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                                            <input type="hidden" name="is_active" value="<?php echo ((int) $u['is_active'] === 1) ? 0 : 1; ?>">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm" title="Ubah Status Aktif">
                                                <i class="bi bi-arrow-repeat"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>