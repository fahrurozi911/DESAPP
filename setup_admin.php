<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Skrip Setup Akun Admin Awal (Hapus Setelah Selesai Digunakan)
// Lokasi: setup_admin.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $fullName === '' || strlen($password) < 6) {
        $error = 'Username, nama lengkap, dan kata sandi (minimal 6 karakter) wajib diisi.';
    } else {
        try {
            // Pastikan role Admin ada
            $roleStmt = $conn->prepare("SELECT id FROM roles WHERE role_name = 'Admin' LIMIT 1");
            $roleStmt->execute();
            $roleRow = $roleStmt->get_result()->fetch_assoc();
            $roleStmt->close();

            if (!$roleRow) {
                $insRole = $conn->prepare("INSERT INTO roles (role_name, description) VALUES ('Admin', 'Administrator sistem')");
                $insRole->execute();
                $roleId = (int) $conn->insert_id;
                $insRole->close();
            } else {
                $roleId = (int) $roleRow['id'];
            }

            // Cek apakah username sudah dipakai
            $chk = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $chk->bind_param('s', $username);
            $chk->execute();
            $exists = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($exists) {
                $error = 'Username "' . e($username) . '" sudah terdaftar. Gunakan username lain.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $conn->prepare(
                    'INSERT INTO users (role_id, username, full_name, password_hash, is_active)
                     VALUES (?, ?, ?, ?, 1)'
                );
                $ins->bind_param('isss', $roleId, $username, $fullName, $hash);
                $ins->execute();
                $ins->close();

                $message = 'Akun Admin berhasil dibuat! Silakan login dengan username "' . e($username) . '" lalu hapus file setup_admin.php.';
            }
        } catch (Throwable $e) {
            error_log('Error setup_admin.php: ' . $e->getMessage());
            $error = 'Gagal membuat akun admin. Periksa koneksi dan tabel database.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Admin Awal - DESAPP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-3">
    <div class="card shadow-sm border-success-subtle" style="max-width: 440px; width: 100%;">
        <div class="card-body p-4">
            <h1 class="h5 fw-bold text-success mb-1">Setup Akun Admin Awal</h1>
            <p class="text-muted small mb-3">Buat akun administrator pertama untuk menguji coba DESAPP. Hapus file ini setelah selesai.</p>

            <?php if ($message !== ''): ?>
                <div class="alert alert-success small"><?php echo $message; ?></div>
                <a href="login.php" class="btn btn-success w-100">Ke Halaman Login</a>
            <?php else: ?>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger small"><?php echo e($error); ?></div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Username Admin</label>
                        <input type="text" name="username" class="form-control" required placeholder="contoh: admin_desa">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Lengkap</label>
                        <input type="text" name="full_name" class="form-control" required placeholder="contoh: Administrator Desa">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Kata Sandi (min. 6 karakter)</label>
                        <input type="password" name="password" class="form-control" required minlength="6">
                    </div>
                    <button type="submit" class="btn btn-success w-100 fw-semibold">Buat Akun Admin</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>