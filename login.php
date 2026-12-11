<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Halaman Login & Pemilihan Operator (Akun Bersama Petugas)
// Lokasi: login.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$village = get_village_profile($conn);
$errorMessage = '';
$infoMessage = '';

if (isset($_GET['expired']) && $_GET['expired'] === '1') {
    $infoMessage = 'Sesi telah berakhir atau akun sudah melewati masa berlaku. Silakan login kembali.';
}

// Jika sudah login penuh, langsung arahkan ke dashboard
if (is_logged_in() && !petugas_needs_operator_selection()) {
    redirect_to('index.php');
}

// Proses 1: Submit kredensial login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'login') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $errorMessage = 'Username dan kata sandi wajib diisi.';
        } else {
            $rate = check_login_rate_limit($username);
            if (!$rate['allowed']) {
                $errorMessage = $rate['message'];
            } else {
                $stmt = $conn->prepare(
                    'SELECT u.id, u.role_id, u.username, u.full_name, u.password_hash, u.is_active, u.expires_at, r.role_name
                     FROM users u
                     INNER JOIN roles r ON r.id = u.role_id
                     WHERE u.username = ?
                     LIMIT 1'
                );
                $stmt->bind_param('s', $username);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $passwordValid = $user && password_verify($password, (string) $user['password_hash']);

                if (!$user || !$passwordValid) {
                    record_failed_login($username);
                    log_activity(
                        $conn,
                        'login_failed',
                        'auth',
                        'Percobaan login gagal untuk username: ' . $username,
                        null,
                        $user ? (int) $user['id'] : null,
                        null,
                        $username
                    );
                    $errorMessage = 'Username atau kata sandi tidak sesuai.';
                } elseif ((int) $user['is_active'] !== 1) {
                    $errorMessage = 'Akun Anda sedang dinonaktifkan. Hubungi Administrator.';
                } elseif (!empty($user['expires_at']) && time() > strtotime((string) $user['expires_at'])) {
                    $errorMessage = 'Akun ini sudah melewati tanggal kedaluwarsa.';
                } else {
                    clear_failed_login($username);
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['role_id'] = (int) $user['role_id'];
                    $_SESSION['role_name'] = (string) $user['role_name'];
                    $_SESSION['username'] = (string) $user['username'];
                    $_SESSION['full_name'] = (string) $user['full_name'];
                    $_SESSION['expires_at'] = $user['expires_at'];
                    $_SESSION['login_time'] = date('Y-m-d H:i:s');

                    $upd = $conn->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
                    $uid = (int) $user['id'];
                    $upd->bind_param('i', $uid);
                    $upd->execute();
                    $upd->close();

                    if ($_SESSION['role_name'] === 'Petugas') {
                        $_SESSION['pegawai_id'] = null;
                        $_SESSION['operator_name'] = null;
                        log_activity(
                            $conn,
                            'login_pending_operator',
                            'auth',
                            'Akun bersama Petugas login; menunggu pemilihan nama pegawai operator.',
                            null,
                            $uid,
                            null,
                            (string) $user['full_name']
                        );
                        redirect_to('login.php?step=operator');
                    } else {
                        $_SESSION['pegawai_id'] = null;
                        $_SESSION['operator_name'] = (string) $user['full_name'];
                        log_activity(
                            $conn,
                            'login',
                            'auth',
                            'Login berhasil sebagai ' . $_SESSION['role_name'] . ' (' . $_SESSION['full_name'] . ').',
                            null,
                            $uid,
                            null,
                            $_SESSION['operator_name']
                        );
                        redirect_to('index.php');
                    }
                }
            }
        }
    }
}

// Proses 2: Pemilihan operator pegawai untuk akun bersama Petugas
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'select_operator') {
    require_login(true);

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } elseif (!is_petugas()) {
        redirect_to('index.php');
    } else {
        $pegawaiId = (int) ($_POST['pegawai_id'] ?? 0);
        $pegawai = $pegawaiId > 0 ? get_pegawai_by_id($conn, $pegawaiId) : null;

        if (!$pegawai || (int) $pegawai['is_active'] !== 1) {
            $errorMessage = 'Silakan pilih data pegawai aktif yang sedang bertugas.';
        } else {
            $_SESSION['pegawai_id'] = (int) $pegawai['id'];
            $_SESSION['operator_name'] = (string) $pegawai['full_name'];

            log_activity(
                $conn,
                'select_operator',
                'auth',
                'Operator bertugas dipilih pada akun bersama Petugas: ' . $_SESSION['operator_name'] . '.',
                null,
                (int) $_SESSION['user_id'],
                (int) $pegawai['id'],
                (string) $pegawai['full_name']
            );
            redirect_to('index.php');
        }
    }
}

$showOperatorStep = is_logged_in() && petugas_needs_operator_selection();
$pegawaiList = $showOperatorStep ? get_active_pegawai_list($conn) : [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - DESAPP | <?php echo e($village['village_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --desapp-green: #157347;
            --desapp-green-dark: #0f5132;
            --desapp-green-soft: #eef8f2;
        }
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, var(--desapp-green-soft) 0%, #f8faf9 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .login-card {
            max-width: 460px;
            width: 100%;
            border: 1px solid #d1e7dd;
            border-radius: 14px;
            box-shadow: 0 10px 30px rgba(21, 115, 71, 0.08);
            background: #ffffff;
        }
        .brand-badge {
            width: 56px;
            height: 56px;
            border-radius: 12px;
            background-color: var(--desapp-green-soft);
            color: var(--desapp-green);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
        }
        .btn-desapp {
            background-color: var(--desapp-green);
            border-color: var(--desapp-green);
            color: #fff;
        }
        .btn-desapp:hover, .btn-desapp:focus {
            background-color: var(--desapp-green-dark);
            border-color: var(--desapp-green-dark);
            color: #fff;
        }
    </style>
</head>
<body>
    <div class="login-card p-4 p-md-5">
        <div class="text-center mb-4">
            <?php if (!empty($village['logo_path']) && file_exists(__DIR__ . '/' . ltrim((string) $village['logo_path'], '/'))): ?>
                <img src="<?php echo e(base_url((string) $village['logo_path'])); ?>" alt="Logo Desa" class="mb-2" style="height: 58px; object-fit: contain;">
            <?php else: ?>
                <div class="brand-badge mb-2">
                    <i class="bi bi-archive-fill"></i>
                </div>
            <?php endif; ?>
            <h1 class="h4 fw-bold text-success mb-1">DESAPP</h1>
            <p class="small text-muted mb-1">Digitalisasi Sistem Pengelolaan Arsip Desa</p>
            <div class="fw-semibold small text-dark"><?php echo e($village['village_name']); ?></div>
            <div class="text-muted" style="font-size: 0.78rem;"><?php echo e($village['address']); ?></div>
        </div>

        <?php if ($infoMessage !== ''): ?>
            <div class="alert alert-warning py-2 small" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-1"></i><?php echo e($infoMessage); ?>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger py-2 small" role="alert">
                <i class="bi bi-x-circle-fill me-1"></i><?php echo e($errorMessage); ?>
            </div>
        <?php endif; ?>

        <?php if (!$showOperatorStep): ?>
            <form method="POST" action="<?php echo e(base_url('login.php')); ?>" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="form_action" value="login">

                <div class="mb-3">
                    <label for="username" class="form-label small fw-semibold">Username</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="username" name="username" required autocomplete="username" autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label small fw-semibold">Kata Sandi</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
                    </div>
                </div>

                <button type="submit" class="btn btn-desapp w-100 py-2 fw-semibold">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Masuk ke DESAPP
                </button>
            </form>
        <?php else: ?>
            <div class="alert alert-success bg-opacity-10 border-success-subtle small mb-3">
                <div class="fw-semibold mb-1"><i class="bi bi-person-badge me-1"></i>Pilih Pegawai Bertugas (Akun Petugas)</div>
                <p class="mb-0 text-secondary">
                    Akun <strong><?php echo e((string) ($_SESSION['username'] ?? 'petugas')); ?></strong> digunakan secara bersama.
                    Pilih nama pegawai yang sedang bertugas untuk dicatat pada riwayat aktivitas.
                </p>
            </div>

            <form method="POST" action="<?php echo e(base_url('login.php?step=operator')); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="form_action" value="select_operator">

                <div class="mb-3">
                    <label for="pegawai_id" class="form-label small fw-semibold">Nama Pegawai Operator</label>
                    <select class="form-select" id="pegawai_id" name="pegawai_id" required>
                        <option value="">-- Pilih Pegawai Aktif --</option>
                        <?php foreach ($pegawaiList as $pgw): ?>
                            <option value="<?php echo (int) $pgw['id']; ?>">
                                <?php echo e($pgw['full_name']); ?> (NIK: <?php echo e($pgw['nik']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="alert alert-light border small text-muted mb-3">
                    <i class="bi bi-info-circle me-1"></i>
                    <strong>Catatan Transparansi:</strong> Pemilihan nama operator secara manual merupakan pencatatan identitas administratif tugas dan <strong>bukan autentikasi individual</strong>; sistem tidak memverifikasi identitas fisik pengguna akun bersama.
                </div>

                <button type="submit" class="btn btn-desapp w-100 py-2 fw-semibold mb-2">
                    <i class="bi bi-check2-circle me-1"></i> Lanjutkan sebagai Operator
                </button>
                <a href="<?php echo e(base_url('logout.php')); ?>" class="btn btn-outline-secondary btn-sm w-100">
                    Keluar / Ganti Akun
                </a>
            </form>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>