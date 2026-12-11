<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Konfigurasi Koneksi Database (MySQLi dengan Prepared Statements)
// Lokasi: config/database.php
// ============================================================================

if (!defined('DESAPP_INIT')) {
    http_response_code(403);
    exit('Akses langsung dilarang.');
}

// Sesuaikan kredensial sesuai lingkungan (XAMPP lokal atau InfinityFree)
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'desapp_db');
define('DB_CHARSET', 'utf8mb4');

date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset(DB_CHARSET);
    $conn->query("SET time_zone = '+07:00'");
} catch (mysqli_sql_exception $e) {
    error_log('Koneksi database DESAPP gagal: ' . $e->getMessage());
    http_response_code(500);
    exit('Terjadi gangguan koneksi ke basis data. Silakan hubungi administrator.');
}