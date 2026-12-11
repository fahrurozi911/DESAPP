<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Rekap Laporan & Ekspor (CSV & Cetak Siap PDF)
// Lokasi: reports.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Rekap Laporan & Ekspor';
$activeMenu = 'reports';

$moduleConfigs = [
    'surat_masuk' => [
        'label' => 'Surat Masuk',
        'table' => 'surat_masuk',
        'date_col' => 'received_date',
        'year_expr' => 'YEAR(received_date)',
        'month_expr' => 'MONTH(received_date)',
        'order_by' => 'received_date DESC, id DESC',
        'headers' => ['No. Register', 'Tgl. Terima', 'No. Surat', 'Tgl. Surat', 'Pengirim', 'Perihal', 'Status', 'Keterangan'],
        'select_cols' => ['nomor_register', 'received_date', 'letter_number', 'letter_date', 'sender', 'subject', 'status', 'notes'],
    ],
    'surat_keluar' => [
        'label' => 'Surat Keluar',
        'table' => 'surat_keluar',
        'date_col' => 'sent_date',
        'year_expr' => 'YEAR(sent_date)',
        'month_expr' => 'MONTH(sent_date)',
        'order_by' => 'sent_date DESC, id DESC',
        'headers' => ['No. Register', 'Tgl. Kirim', 'No. Surat', 'Penerima', 'Perihal', 'Dikirim Oleh Bagian', 'Status', 'Keterangan'],
        'select_cols' => ['nomor_register', 'sent_date', 'letter_number', 'recipient', 'subject', 'sent_by_unit', 'status', 'notes'],
    ],
    'produk_hukum' => [
        'label' => 'Produk Hukum',
        'table' => 'produk_hukum',
        'date_col' => 'enacted_date',
        'year_expr' => 'regulation_year',
        'month_expr' => 'MONTH(enacted_date)',
        'order_by' => 'regulation_year DESC, enacted_date DESC, id DESC',
        'headers' => ['No. Register', 'Jenis Peraturan', 'No. Peraturan', 'Tahun', 'Judul', 'Tentang', 'Tgl. Penetapan', 'Tgl. Pengundangan'],
        'select_cols' => ['nomor_register', 'regulation_type', 'regulation_number', 'regulation_year', 'title', 'about', 'enacted_date', 'promulgated_date'],
    ],
    'inventaris' => [
        'label' => 'Inventaris Desa',
        'table' => 'inventaris',
        'date_col' => 'acquired_date',
        'year_expr' => 'acquired_year',
        'month_expr' => 'MONTH(acquired_date)',
        'order_by' => 'acquired_year DESC, id DESC',
        'headers' => ['No. Register', 'Kode Barang', 'Nama Barang/Bangunan', 'Asal Usul', 'Sumber Dana', 'Tahun', 'Jumlah', 'Satuan', 'Nilai Perolehan', 'Kondisi', 'Lokasi'],
        'select_cols' => ['nomor_register', 'item_code', 'item_name', 'origin', 'funding_source', 'acquired_year', 'quantity', 'unit', 'acquisition_value', 'condition_status', 'location'],
    ],
    'pelayanan' => [
        'label' => 'Pelayanan Masyarakat',
        'table' => 'pelayanan',
        'date_col' => 'letter_date',
        'year_expr' => 'YEAR(letter_date)',
        'month_expr' => 'MONTH(letter_date)',
        'order_by' => 'letter_date DESC, id DESC',
        'headers' => ['No. Register', 'Tgl. Surat', 'Jenis Layanan', 'NIK Pemohon', 'Nama Pemohon', 'Alamat', 'Tujuan Surat', 'Penandatangan'],
        'select_cols' => ['nomor_register', 'letter_date', 'service_type', 'applicant_nik', 'applicant_name', 'address', 'purpose', 'signatory'],
    ],
    'keuangan' => [
        'label' => 'Keuangan Desa',
        'table' => 'keuangan',
        'date_col' => 'doc_date',
        'year_expr' => 'budget_year',
        'month_expr' => 'MONTH(doc_date)',
        'order_by' => 'budget_year DESC, doc_date DESC, id DESC',
        'headers' => ['No. Register', 'Tahun Anggaran', 'Jenis Dokumen', 'No. Dokumen', 'Tgl. Dokumen', 'Uraian/Judul', 'Sumber Dana', 'Nominal (Rp)', 'Keterangan'],
        'select_cols' => ['nomor_register', 'budget_year', 'doc_type', 'doc_number', 'doc_date', 'title', 'funding_source', 'amount', 'notes'],
    ],
];

$selectedModule = (string) ($_GET['module'] ?? 'surat_masuk');
if (!isset($moduleConfigs[$selectedModule])) {
    $selectedModule = 'surat_masuk';
}

$cfg = $moduleConfigs[$selectedModule];
$yearFilter = trim((string) ($_GET['year'] ?? ''));
$monthFilter = trim((string) ($_GET['month'] ?? ''));
$exportMode = (string) ($_GET['export'] ?? '');
$printMode = isset($_GET['print']) && (string) $_GET['print'] === '1';

$where = ['deleted_at IS NULL'];
$types = '';
$params = [];

if ($yearFilter !== '' && preg_match('/^\d{4}$/', $yearFilter)) {
    $where[] = "{$cfg['year_expr']} = ?";
    $types .= 'i';
    $params[] = (int) $yearFilter;
}

if ($monthFilter !== '' && preg_match('/^(0?[1-9]|1[0-2])$/', $monthFilter)) {
    $where[] = "{$cfg['month_expr']} = ?";
    $types .= 'i';
    $params[] = (int) $monthFilter;
}

$colsSql = implode(', ', $cfg['select_cols']);
$sql = "SELECT {$colsSql} FROM {$cfg['table']} WHERE " . implode(' AND ', $where) . " ORDER BY {$cfg['order_by']}";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$reportRows = [];
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $reportRows[] = $r;
}
$stmt->close();

// Ekspor CSV
if ($exportMode === 'csv') {
    $filename = 'rekap_' . $selectedModule . '_' . date('Ymd_His') . '.csv';
    log_activity(
        $conn,
        'export_csv',
        $selectedModule,
        'Mengekspor laporan CSV modul ' . $cfg['label'] . ' (' . count($reportRows) . ' baris)',
        null
    );

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM agar Excel membaca karakter Indonesia dengan benar
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, $cfg['headers']);

    foreach ($reportRows as $row) {
        $line = [];
        foreach ($cfg['select_cols'] as $col) {
            $val = (string) ($row[$col] ?? '');
            $val = str_replace(["\r\n", "\r", "\n"], ' ', $val);
            // Cegah formula injection pada spreadsheet
            if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t"], true)) {
                $val = "'" . $val;
            }
            $line[] = $val;
        }
        fputcsv($out, $line);
    }

    fclose($out);
    exit;
}

$years = [];
$yrSql = "SELECT DISTINCT {$cfg['year_expr']} AS thn FROM {$cfg['table']} WHERE deleted_at IS NULL ORDER BY thn DESC";
$yrRes = $conn->query($yrSql);
if ($yrRes) {
    while ($yr = $yrRes->fetch_assoc()) {
        if (!empty($yr['thn'])) {
            $years[] = (string) $yr['thn'];
        }
    }
}

$months = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
];

$queryBase = [
    'module' => $selectedModule,
    'year' => $yearFilter,
    'month' => $monthFilter,
];
$csvUrl = base_url('reports.php?' . http_build_query(array_merge($queryBase, ['export' => 'csv'])));
$printUrl = base_url('reports.php?' . http_build_query(array_merge($queryBase, ['print' => '1'])));

require_once __DIR__ . '/includes/header.php';
if (!$printMode) {
    require_once __DIR__ . '/includes/sidebar.php';
    require_once __DIR__ . '/includes/navbar.php';
}
?>

<style>
@media print {
    .no-print, .desapp-sidebar, .desapp-navbar { display: none !important; }
    .desapp-main { margin-left: 0 !important; padding: 0 !important; width: 100% !important; }
    .desapp-card { box-shadow: none !important; border: 1px solid #cbd5e1 !important; }
    body { background: #ffffff !important; }
}
</style>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3 no-print">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Rekap Laporan & Ekspor Arsip</h1>
        <p class="text-muted small mb-0">Unduh rekap data terfilter dalam format CSV atau cetak laporan resmi siap PDF</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo e($csvUrl); ?>" class="btn btn-outline-success btn-sm">
            <i class="bi bi-filetype-csv me-1"></i> Ekspor CSV
        </a>
        <button type="button" onclick="window.print();" class="btn btn-desapp btn-sm">
            <i class="bi bi-printer me-1"></i> Cetak / Simpan PDF
        </button>
        <?php if ($printMode): ?>
            <a href="<?php echo e(base_url('reports.php?' . http_build_query($queryBase))); ?>" class="btn btn-outline-secondary btn-sm">
                Keluar Mode Cetak
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Filter Laporan -->
<div class="desapp-card p-3 mb-3 no-print">
    <form method="GET" action="<?php echo e(base_url('reports.php')); ?>" class="row g-2 align-items-end">
        <div class="col-md-5">
            <label for="module" class="form-label small fw-semibold mb-1">Modul Arsip</label>
            <select class="form-select form-select-sm" id="module" name="module">
                <?php foreach ($moduleConfigs as $mKey => $mCfg): ?>
                    <option value="<?php echo e($mKey); ?>" <?php echo $selectedModule === $mKey ? 'selected' : ''; ?>>
                        <?php echo e($mCfg['label']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="year" class="form-label small fw-semibold mb-1">Tahun</label>
            <select class="form-select form-select-sm" id="year" name="year">
                <option value="">Semua Tahun</option>
                <?php foreach ($years as $yr): ?>
                    <option value="<?php echo e($yr); ?>" <?php echo $yearFilter === $yr ? 'selected' : ''; ?>><?php echo e($yr); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="month" class="form-label small fw-semibold mb-1">Bulan</label>
            <select class="form-select form-select-sm" id="month" name="month">
                <option value="">Semua Bulan</option>
                <?php foreach ($months as $mKey => $mLabel): ?>
                    <option value="<?php echo e($mKey); ?>" <?php echo $monthFilter === $mKey ? 'selected' : ''; ?>><?php echo e($mLabel); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-desapp btn-sm w-100"><i class="bi bi-funnel me-1"></i>Tampilkan</button>
            <a href="<?php echo e(base_url('reports.php')); ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
                <i class="bi bi-arrow-counterclockwise"></i>
            </a>
        </div>
    </form>
</div>

<!-- Lembar Rekap Laporan -->
<div class="desapp-card p-4">
    <div class="border-bottom pb-3 mb-3">
        <div class="d-flex justify-content-between align-items-start">
            <div>
                <h2 class="h6 fw-bold text-success text-uppercase mb-1">
                    REKAPITULASI DATA <?php echo e(strtoupper($cfg['label'])); ?>
                </h2>
                <div class="small fw-semibold">
                    PEMERINTAH <?php echo e(strtoupper((string) $village['village_name'])); ?>
                    &mdash; KEC. <?php echo e(strtoupper((string) $village['district_name'])); ?>,
                    KAB. <?php echo e(strtoupper((string) $village['regency_name'])); ?>
                </div>
                <?php if (!empty($village['address'])): ?>
                    <div class="text-muted" style="font-size: 0.78rem;"><?php echo e((string) $village['address']); ?></div>
                <?php endif; ?>
            </div>
            <div class="text-end small text-muted">
                <div>Periode:
                    <strong>
                        <?php
                        $periodeLabel = 'Semua Waktu';
                        if ($yearFilter !== '' && $monthFilter !== '' && isset($months[$monthFilter])) {
                            $periodeLabel = $months[$monthFilter] . ' ' . $yearFilter;
                        } elseif ($yearFilter !== '') {
                            $periodeLabel = 'Tahun ' . $yearFilter;
                        } elseif ($monthFilter !== '' && isset($months[$monthFilter])) {
                            $periodeLabel = 'Bulan ' . $months[$monthFilter];
                        }
                        echo e($periodeLabel);
                        ?>
                    </strong>
                </div>
                <div>Total Data: <strong><?php echo count($reportRows); ?></strong> arsip</div>
                <div>Dicetak: <?php echo e(date('Y-m-d H:i')); ?></div>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 44px;">No</th>
                    <?php foreach ($cfg['headers'] as $hdr): ?>
                        <th><?php echo e($hdr); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reportRows)): ?>
                    <tr>
                        <td colspan="<?php echo count($cfg['headers']) + 1; ?>" class="text-center text-muted py-4">
                            Tidak ada data arsip untuk filter yang dipilih.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($reportRows as $idx => $r): ?>
                        <tr>
                            <td><?php echo $idx + 1; ?></td>
                            <?php foreach ($cfg['select_cols'] as $col): ?>
                                <?php
                                $cellVal = (string) ($r[$col] ?? '-');
                                if ($col === 'acquisition_value' || $col === 'amount') {
                                    $cellVal = 'Rp ' . number_format((float) $r[$col], 2, ',', '.');
                                } elseif ($cellVal === '') {
                                    $cellVal = '-';
                                }
                                ?>
                                <td><?php echo e($cellVal); ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($printMode): ?>
<script>
window.addEventListener('load', function () {
    setTimeout(function () {
        window.print();
    }, 250);
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>