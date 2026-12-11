<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Backup Database SQL (Khusus Admin)
// Lokasi: backup.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

require_role(['Admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'download_sql') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Token keamanan tidak valid.');
    }

    $dbRes = $conn->query('SELECT DATABASE() AS dbname');
    $dbRow = $dbRes ? $dbRes->fetch_assoc() : null;
    $dbName = (string) ($dbRow['dbname'] ?? 'desapp_db');

    $tables = [];
    $tRes = $conn->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"');
    if ($tRes) {
        while ($tRow = $tRes->fetch_row()) {
            $tables[] = (string) $tRow[0];
        }
    }

    log_activity($conn, 'backup_sql', 'backup', 'Mengunduh backup SQL database ' . $dbName . ' (' . count($tables) . ' tabel)', null);

    $filename = 'backup_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $dbName) . '_' . date('Ymd_His') . '.sql';

    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');

    echo "-- DESAPP SQL Backup\n";
    echo "-- Database: `{$dbName}`\n";
    echo "-- Generated At: " . date('Y-m-d H:i:s') . "\n\n";
    echo "SET NAMES utf8mb4;\n";
    echo "SET time_zone = '+07:00';\n";
    echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

    foreach ($tables as $tbl) {
        $escTbl = '`' . str_replace('`', '``', $tbl) . '`';
        $cRes = $conn->query("SHOW CREATE TABLE {$escTbl}");
        if ($cRes && ($cRow = $cRes->fetch_assoc())) {
            $createSql = (string) ($cRow['Create Table'] ?? '');
            echo "-- Struktur tabel {$escTbl}\n";
            echo "DROP TABLE IF EXISTS {$escTbl};\n";
            echo $createSql . ";\n\n";
        }

        $dRes = $conn->query("SELECT * FROM {$escTbl}");
        if ($dRes && $dRes->num_rows > 0) {
            echo "-- Data tabel {$escTbl}\n";
            while ($row = $dRes->fetch_assoc()) {
                $cols = [];
                $vals = [];
                foreach ($row as $colName => $val) {
                    $cols[] = '`' . str_replace('`', '``', (string) $colName) . '`';
                    if ($val === null) {
                        $vals[] = 'NULL';
                    } else {
                        $vals[] = "'" . $conn->real_escape_string((string) $val) . "'";
                    }
                }
                echo "INSERT INTO {$escTbl} (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n";
            }
            echo "\n";
        }
    }

    echo "SET FOREIGN_KEY_CHECKS = 1;\n";
    exit;
}

$village = get_village_profile($conn);
$pageTitle = 'Backup Data';
$activeMenu = 'backup';

$tableStats = [];
$tRes = $conn->query('SHOW TABLE STATUS');
if ($tRes) {
    while ($row = $tRes->fetch_assoc()) {
        $tableStats[] = $row;
    }
}

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-database-down me-1"></i>Backup Data Database</h1>
        <p class="text-muted small mb-0">Unduh salinan cadangan struktur dan data database DESAPP dalam format SQL</p>
    </div>
    <form method="POST" action="<?php echo e(base_url('backup.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="download_sql">
        <button type="submit" class="btn btn-desapp btn-sm">
            <i class="bi bi-download me-1"></i> Unduh Backup (.sql)
        </button>
    </form>
</div>

<div class="desapp-card p-4 mb-3">
    <h2 class="h6 fw-bold text-success mb-2">Informasi Cadangan Basis Data</h2>
    <p class="small text-muted mb-0">
        Berkas <code>.sql</code> yang diunduh berisi pernyataan <code>CREATE TABLE</code> dan <code>INSERT</code> untuk seluruh tabel pada database aktif.
        Untuk cadangan lengkap berkas arsip unggahan, sertakan juga folder <code>uploads/</code> saat menyalin proyek.
    </p>
</div>

<div class="desapp-card p-3">
    <h2 class="h6 fw-bold text-success px-2 pt-2 mb-2">Ringkasan Tabel Database</h2>
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>Nama Tabel</th>
                    <th>Perkiraan Baris</th>
                    <th>Ukuran Data (KB)</th>
                    <th>Terakhir Diperbarui</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($tableStats)): ?>
                    <tr><td colspan="4" class="text-center text-muted py-3">Informasi tabel tidak tersedia.</td></tr>
                <?php else: ?>
                    <?php foreach ($tableStats as $st): ?>
                        <tr>
                            <td class="fw-semibold"><?php echo e((string) ($st['Name'] ?? '')); ?></td>
                            <td><?php echo (int) ($st['Rows'] ?? 0); ?></td>
                            <td><?php echo number_format(((float) ($st['Data_length'] ?? 0)) / 1024, 1); ?> KB</td>
                            <td class="text-muted" style="font-size: 0.78rem;"><?php echo e((string) ($st['Update_time'] ?? '-')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>