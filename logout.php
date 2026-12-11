<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Proses Logout & Pencatatan Aktivitas
// Lokasi: logout.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    log_activity(
        $conn,
        'logout',
        'auth',
        'Pengguna ' . ($_SESSION['username'] ?? '-') . ' keluar dari sistem.',
        null,
        isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null,
        $_SESSION['operator_name'] ?? ($_SESSION['full_name'] ?? null)
    );
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'] ?? '/',
        $params['domain'] ?? '',
        (bool) ($params['secure'] ?? false),
        (bool) ($params['httponly'] ?? true)
    );
}

session_destroy();
redirect_to('login.php');