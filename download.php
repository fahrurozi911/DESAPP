<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Endpoint Pengunduhan Dokumen Terproteksi & Tercatat di Audit Log
// Lokasi: download.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

require_login(false);

$fileId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($fileId <= 0) {
    http_response_code(400);
    exit('ID berkas tidak valid.');
}

$stmt = $conn->prepare(
    'SELECT id, module, record_id, file_role, version_number, original_name, file_path, mime_type, file_size, is_active
     FROM arsip_files
     WHERE id = ? AND deleted_at IS NULL
     LIMIT 1'
);
$stmt->bind_param('i', $fileId);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$file) {
    http_response_code(404);
    exit('Berkas tidak ditemukan.');
}

$module = (string) $file['module'];
if (!can_access_module($module)) {
    http_response_code(403);
    exit('Anda tidak memiliki hak akses untuk mengunduh berkas modul ini.');
}

$fullPath = realpath(__DIR__ . '/' . ltrim((string) $file['file_path'], '/'));
$uploadsRoot = realpath(__DIR__ . '/uploads');

if ($fullPath === false || $uploadsRoot === false || strpos($fullPath, $uploadsRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('File fisik tidak tersedia di server.');
}

log_activity(
    $conn,
    'download',
    $module,
    'Mengunduh berkas "' . (string) $file['original_name'] . '" (Versi ' . (int) $file['version_number'] . ', ' . (string) $file['file_role'] . ').',
    (int) $file['record_id']
);

$safeDownloadName = preg_replace('/[^\w.\- ]+/', '_', (string) $file['original_name']);
if ($safeDownloadName === '' || $safeDownloadName === null) {
    $safeDownloadName = 'dokumen_arsip.pdf';
}

$inline = isset($_GET['view']) && $_GET['view'] === '1';
$disposition = $inline ? 'inline' : 'attachment';

header('Content-Type: ' . (string) ($file['mime_type'] ?: 'application/octet-stream'));
header('Content-Disposition: ' . $disposition . '; filename="' . $safeDownloadName . '"');
header('Content-Length: ' . (string) filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');

readfile($fullPath);
exit;