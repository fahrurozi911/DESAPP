<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Fungsi Bantuan, Keamanan, Profil Desa & Audit Log
// Lokasi: includes/functions.php
// ============================================================================

if (!defined('DESAPP_INIT')) {
    http_response_code(403);
    exit('Akses langsung dilarang.');
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url(string $path = ''): string
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = str_replace('\\', '/', dirname($scriptName));

    // Jika diakses dari dalam /modules/<nama_modul>/, naikkan ke root aplikasi
    $pos = strpos($dir, '/modules/');
    if ($pos !== false) {
        $dir = substr($dir, 0, $pos);
    }

    $dir = rtrim($dir, '/');
    $path = ltrim($path, '/');

    return ($dir === '' ? '' : $dir) . ($path === '' ? '/' : '/' . $path);
}

function redirect_to(string $path): void
{
    if (preg_match('#^https?://#i', $path)) {
        header('Location: ' . $path);
        exit;
    }
    header('Location: ' . base_url($path));
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf_token(?string $token): bool
{
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function get_client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function get_village_profile(mysqli $conn): array
{
    static $cachedProfile = null;
    if ($cachedProfile !== null) {
        return $cachedProfile;
    }

    $stmt = $conn->prepare(
        'SELECT id, village_name, district_name, regency_name, province_name, address, phone, email, logo_path, register_formats_json
         FROM village_profile
         ORDER BY id ASC
         LIMIT 1'
    );
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    if (!$row) {
        $row = [
            'id' => 1,
            'village_name' => 'Desa Margamulya',
            'district_name' => 'Cileles',
            'regency_name' => 'Lebak',
            'province_name' => 'Banten',
            'address' => 'Jl. Kantor Desa Margamulya, Kec. Cileles, Kab. Lebak, Prov. Banten',
            'phone' => '',
            'email' => '',
            'logo_path' => 'assets/images/logo-desa.png',
            'register_formats_json' => null,
        ];
    }

    $cachedProfile = $row;
    return $cachedProfile;
}

function get_active_pegawai_list(mysqli $conn): array
{
    $stmt = $conn->prepare(
        'SELECT id, full_name, nik, niap
         FROM pegawai
         WHERE is_active = 1 AND deleted_at IS NULL
         ORDER BY full_name ASC'
    );
    $stmt->execute();
    $res = $stmt->get_result();
    $items = [];
    while ($row = $res->fetch_assoc()) {
        $items[] = $row;
    }
    $stmt->close();
    return $items;
}

function get_pegawai_by_id(mysqli $conn, int $pegawaiId): ?array
{
    $stmt = $conn->prepare(
        'SELECT id, full_name, nik, is_active
         FROM pegawai
         WHERE id = ? AND deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->bind_param('i', $pegawaiId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}

function log_activity(
    mysqli $conn,
    string $action,
    string $module,
    string $description,
    ?int $recordId = null,
    ?int $overrideUserId = null,
    ?int $overridePegawaiId = null,
    ?string $overrideOperatorName = null
): void {
    $userId = $overrideUserId ?? (isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
    $pegawaiId = $overridePegawaiId ?? (isset($_SESSION['pegawai_id']) && $_SESSION['pegawai_id'] !== null ? (int) $_SESSION['pegawai_id'] : null);
    $operatorName = $overrideOperatorName ?? ($_SESSION['operator_name'] ?? ($_SESSION['full_name'] ?? null));
    $ip = get_client_ip();

    try {
        $stmt = $conn->prepare(
            'INSERT INTO activity_logs
                (user_id, pegawai_id, operator_name, action, module, record_id, description, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param(
            'iisssiss',
            $userId,
            $pegawaiId,
            $operatorName,
            $action,
            $module,
            $recordId,
            $description,
            $ip
        );
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('Gagal mencatat activity_logs: ' . $e->getMessage());
    }
}