<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Helper Nomor Register Otomatis & Manajemen File Arsip Aman
// Lokasi: includes/archive_helper.php
// ============================================================================

if (!defined('DESAPP_INIT')) {
    http_response_code(403);
    exit('Akses langsung dilarang.');
}

function get_default_register_formats(): array
{
    return [
        'pegawai' => '{NO3}/PGW/{YEAR}',
        'surat_masuk' => '{NO3}/SM/{YEAR}',
        'surat_keluar' => '{NO3}/SK/{YEAR}',
        'produk_hukum' => '{NO3}/PH/{YEAR}',
        'inventaris' => '{NO3}/INV/{YEAR}',
        'pelayanan' => '{NO3}/LYN/{YEAR}',
        'dokumen_keuangan' => '{NO3}/KEU/{YEAR}',
        'dokumen_perencanaan' => '{NO3}/REN/{YEAR}',
    ];
}

function get_module_register_format(mysqli $conn, string $module): string
{
    $defaults = get_default_register_formats();
    $profile = get_village_profile($conn);

    if (!empty($profile['register_formats_json'])) {
        $decoded = json_decode((string) $profile['register_formats_json'], true);
        if (is_array($decoded) && !empty($decoded[$module])) {
            return (string) $decoded[$module];
        }
    }

    return $defaults[$module] ?? '{NO3}/ARS/{YEAR}';
}

/**
 * Menghasilkan nomor register unik per modul & tahun menggunakan transaksi & row lock.
 * Wajib dipanggil di dalam transaksi database aktif atau mandiri.
 */
function generate_register_number(mysqli $conn, string $module, ?int $year = null): string
{
    $yearNum = $year ?? (int) date('Y');
    $format = get_module_register_format($conn, $module);

    // Pastikan baris counter tersedia tanpa gagal jika terjadi race condition
    $ins = $conn->prepare(
        'INSERT IGNORE INTO register_counters (module, year_num, last_number, prefix_format)
         VALUES (?, ?, 0, ?)'
    );
    $ins->bind_param('sis', $module, $yearNum, $format);
    $ins->execute();
    $ins->close();

    // Kunci baris counter hingga transaksi selesai
    $sel = $conn->prepare(
        'SELECT id, last_number FROM register_counters WHERE module = ? AND year_num = ? FOR UPDATE'
    );
    $sel->bind_param('si', $module, $yearNum);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();
    $sel->close();

    $nextNum = ((int) ($row['last_number'] ?? 0)) + 1;

    $upd = $conn->prepare(
        'UPDATE register_counters SET last_number = ?, prefix_format = ? WHERE module = ? AND year_num = ?'
    );
    $upd->bind_param('issi', $nextNum, $format, $module, $yearNum);
    $upd->execute();
    $upd->close();

    $no3 = str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
    $no4 = str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);

    return str_replace(
        ['{NO3}', '{NO4}', '{NO}', '{YEAR}'],
        [$no3, $no4, (string) $nextNum, (string) $yearNum],
        $format
    );
}

/**
 * Validasi dan simpan file upload ke folder uploads/<module>/
 * $allowedKind: 'pdf' | 'image'
 */
function validate_and_store_upload(
    array $fileInput,
    string $moduleFolder,
    string $allowedKind = 'pdf',
    int $maxBytes = 5242880 // 5 MB default agar ramah InfinityFree
): array {
    if (!isset($fileInput['error']) || is_array($fileInput['error'])) {
        return ['ok' => false, 'error' => 'Format unggahan berkas tidak valid.'];
    }

    if ((int) $fileInput['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Berkas belum dipilih.'];
    }

    if ((int) $fileInput['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Terjadi kesalahan saat mengunggah berkas (kode: ' . (int) $fileInput['error'] . ').'];
    }

    $size = (int) ($fileInput['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        $maxMb = round($maxBytes / 1048576, 1);
        return ['ok' => false, 'error' => 'Ukuran berkas harus antara 1 byte hingga ' . $maxMb . ' MB.'];
    }

    $originalName = basename((string) ($fileInput['name'] ?? 'file'));
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = (string) $finfo->file((string) $fileInput['tmp_name']);

    if ($allowedKind === 'image') {
        $allowedExt = ['jpg', 'jpeg', 'png'];
        $allowedMime = ['image/jpeg', 'image/png'];
        if (!in_array($ext, $allowedExt, true) || !in_array($detectedMime, $allowedMime, true)) {
            return ['ok' => false, 'error' => 'Format foto harus JPG, JPEG, atau PNG yang valid.'];
        }
    } else {
        if ($ext !== 'pdf' || $detectedMime !== 'application/pdf') {
            return ['ok' => false, 'error' => 'Format dokumen harus berupa berkas PDF yang valid.'];
        }
    }

    $safeFolder = preg_replace('/[^a-z0-9_]/', '', strtolower($moduleFolder));
    $targetDir = dirname(__DIR__) . '/uploads/' . $safeFolder;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        return ['ok' => false, 'error' => 'Direktori penyimpanan server tidak dapat dibuat.'];
    }

    $storedName = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $relativePath = 'uploads/' . $safeFolder . '/' . $storedName;
    $fullPath = dirname(__DIR__) . '/' . $relativePath;

    if (!move_uploaded_file((string) $fileInput['tmp_name'], $fullPath)) {
        return ['ok' => false, 'error' => 'Gagal memindahkan berkas ke folder penyimpanan server.'];
    }

    return [
        'ok' => true,
        'original_name' => $originalName,
        'stored_name' => $storedName,
        'file_path' => $relativePath,
        'mime_type' => $detectedMime,
        'file_size' => $size,
    ];
}