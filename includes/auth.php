<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Manajemen Session, Autentikasi, Role & Pemilihan Operator Petugas
// Lokasi: includes/auth.php
// ============================================================================

if (!defined('DESAPP_INIT')) {
    http_response_code(403);
    exit('Akses langsung dilarang.');
}

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    session_name('DESAPPSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function current_role(): string
{
    return (string) ($_SESSION['role_name'] ?? '');
}

function is_admin(): bool
{
    return current_role() === 'Admin';
}

function is_petugas(): bool
{
    return current_role() === 'Petugas';
}

function is_pemeriksa(): bool
{
    return current_role() === 'Pemeriksa';
}

function is_logged_in(): bool
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role_name'])) {
        return false;
    }

    // Cek kedaluwarsa akun (khusus Pemeriksa atau akun bertanggal kedaluwarsa)
    if (!empty($_SESSION['expires_at'])) {
        $expTs = strtotime((string) $_SESSION['expires_at']);
        if ($expTs !== false && time() > $expTs) {
            return false;
        }
    }

    return true;
}

function petugas_needs_operator_selection(): bool
{
    return is_petugas() && empty($_SESSION['pegawai_id']);
}

function require_login(bool $allowPendingOperator = false): void
{
    if (!is_logged_in()) {
        session_unset();
        session_destroy();
        redirect_to('login.php?expired=1');
    }

    if (!$allowPendingOperator && petugas_needs_operator_selection()) {
        redirect_to('login.php?step=operator');
    }
}

function require_role(array $allowedRoles): void
{
    require_login(false);
    $role = current_role();
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        exit('Anda tidak memiliki hak akses untuk membuka halaman atau menjalankan aksi ini.');
    }
}

function can_access_module(string $moduleKey): bool
{
    $role = current_role();
    if ($role === '') {
        return false;
    }

    $adminOnlyModules = [
        'aktivitas',
        'trash',
        'users',
        'settings',
        'backup',
    ];

    if (in_array($moduleKey, $adminOnlyModules, true)) {
        return $role === 'Admin';
    }

    $allowedModules = [
        'dashboard',
        'surat_masuk',
        'surat_keluar',
        'produk_hukum',
        'inventaris',
        'pegawai',
        'pelayanan',
        'keuangan',
        'perencanaan',
        'laporan',
    ];

    return in_array($moduleKey, $allowedModules, true);
}

function check_login_rate_limit(string $username): array
{
    $key = strtolower(trim($username));
    if (!isset($_SESSION['login_attempts'][$key])) {
        $_SESSION['login_attempts'][$key] = ['count' => 0, 'lock_until' => 0];
    }

    $entry = $_SESSION['login_attempts'][$key];
    $now = time();

    if (!empty($entry['lock_until']) && $now < (int) $entry['lock_until']) {
        $remaining = (int) $entry['lock_until'] - $now;
        return [
            'allowed' => false,
            'message' => 'Terlalu banyak percobaan login gagal. Coba lagi dalam ' . $remaining . ' detik.',
        ];
    }

    if (!empty($entry['lock_until']) && $now >= (int) $entry['lock_until']) {
        $_SESSION['login_attempts'][$key] = ['count' => 0, 'lock_until' => 0];
    }

    return ['allowed' => true, 'message' => ''];
}

function record_failed_login(string $username): void
{
    $key = strtolower(trim($username));
    if (!isset($_SESSION['login_attempts'][$key])) {
        $_SESSION['login_attempts'][$key] = ['count' => 0, 'lock_until' => 0];
    }

    $_SESSION['login_attempts'][$key]['count'] = (int) $_SESSION['login_attempts'][$key]['count'] + 1;
    if ($_SESSION['login_attempts'][$key]['count'] >= 5) {
        $_SESSION['login_attempts'][$key]['lock_until'] = time() + 120; // Kunci 2 menit setelah 5x gagal
    }
}

function clear_failed_login(string $username): void
{
    $key = strtolower(trim($username));
    if (isset($_SESSION['login_attempts'][$key])) {
        unset($_SESSION['login_attempts'][$key]);
    }
}