<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Dashboard Utama (Ringkasan Arsip, Grafik, Aktivitas & Notifikasi)
// Lokasi: index.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';

function count_active_records(mysqli $conn, string $table): int
{
    $allowedTables = [
        'surat_masuk',
        'surat_keluar',
        'produk_hukum',
        'inventaris',
        'pelayanan',
        'dokumen_keuangan',
        'dokumen_perencanaan',
    ];
    if (!in_array($table, $allowedTables, true)) {
        return 0;
    }

    $sql = "SELECT COUNT(*) AS total FROM `{$table}` WHERE deleted_at IS NULL";
    $res = $conn->query($sql);
    $row = $res ? $res->fetch_assoc() : null;
    return $row ? (int) $row['total'] : 0;
}

$counts = [
    'surat_masuk' => count_active_records($conn, 'surat_masuk'),
    'surat_keluar' => count_active_records($conn, 'surat_keluar'),
    'produk_hukum' => count_active_records($conn, 'produk_hukum'),
    'inventaris' => count_active_records($conn, 'inventaris'),
    'pelayanan' => count_active_records($conn, 'pelayanan'),
    'dokumen_keuangan' => count_active_records($conn, 'dokumen_keuangan'),
    'dokumen_perencanaan' => count_active_records($conn, 'dokumen_perencanaan'),
];

$totalAllArsip = array_sum($counts);

// Rekap jumlah arsip per tahun berdasarkan tanggal dibuat pada masing-masing modul
$yearTotals = [];
$unionSql = "
    SELECT YEAR(created_at) AS thn FROM surat_masuk WHERE deleted_at IS NULL
    UNION ALL
    SELECT YEAR(created_at) AS thn FROM surat_keluar WHERE deleted_at IS NULL
    UNION ALL
    SELECT YEAR(created_at) AS thn FROM produk_hukum WHERE deleted_at IS NULL
    UNION ALL
    SELECT YEAR(created_at) AS thn FROM inventaris WHERE deleted_at IS NULL
    UNION ALL
    SELECT YEAR(created_at) AS thn FROM pelayanan WHERE deleted_at IS NULL
    UNION ALL
    SELECT YEAR(created_at) AS thn FROM dokumen_keuangan WHERE deleted_at IS NULL
    UNION ALL
    SELECT YEAR(created_at) AS thn FROM dokumen_perencanaan WHERE deleted_at IS NULL
";
$yrRes = $conn->query("SELECT thn, COUNT(*) AS jml FROM ({$unionSql}) AS all_docs GROUP BY thn ORDER BY thn ASC");
if ($yrRes) {
    while ($r = $yrRes->fetch_assoc()) {
        if ($r['thn'] !== null) {
            $yearTotals[(string) $r['thn']] = (int) $r['jml'];
        }
    }
}

// Aktivitas terbaru
$recentActivities = [];
$actStmt = $conn->prepare(
    'SELECT action, module, operator_name, description, created_at
     FROM activity_logs
     ORDER BY created_at DESC, id DESC
     LIMIT 8'
);
$actStmt->execute();
$actRes = $actStmt->get_result();
while ($row = $actRes->fetch_assoc()) {
    $recentActivities[] = $row;
}
$actStmt->close();

// Notifikasi pengguna & pengajuan penggantian file menunggu persetujuan
$userId = (int) $_SESSION['user_id'];
$userNotifs = [];
$notifStmt = $conn->prepare(
    'SELECT id, title, message, notif_type, is_read, created_at
     FROM notifications
     WHERE user_id = ?
     ORDER BY is_read ASC, created_at DESC
     LIMIT 6'
);
$notifStmt->bind_param('i', $userId);
$notifStmt->execute();
$notifRes = $notifStmt->get_result();
while ($row = $notifRes->fetch_assoc()) {
    $userNotifs[] = $row;
}
$notifStmt->close();

$pendingApprovals = [];
if (is_admin()) {
    $appStmt = $conn->prepare(
        "SELECT fa.id, fa.module, fa.record_id, fa.reason, fa.created_at,
                COALESCE(p.full_name, u.full_name) AS requester_label
         FROM file_approvals fa
         INNER JOIN users u ON u.id = fa.requested_by
         LEFT JOIN pegawai p ON p.id = fa.pegawai_id
         WHERE fa.status = 'pending'
         ORDER BY fa.created_at DESC
         LIMIT 6"
    );
    $appStmt->execute();
    $appRes = $appStmt->get_result();
    while ($row = $appRes->fetch_assoc()) {
        $pendingApprovals[] = $row;
    }
    $appStmt->close();
}

$categoryLabels = [
    'Surat Masuk' => $counts['surat_masuk'],
    'Surat Keluar' => $counts['surat_keluar'],
    'Produk Hukum' => $counts['produk_hukum'],
    'Inventaris' => $counts['inventaris'],
    'Pelayanan' => $counts['pelayanan'],
    'Keuangan' => $counts['dokumen_keuangan'],
    'Perencanaan' => $counts['dokumen_perencanaan'],
];

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1">Dashboard Pengelolaan Arsip</h1>
        <p class="text-muted small mb-0">Ringkasan arsip administrasi <?php echo e($village['village_name']); ?></p>
    </div>
    <div class="small text-muted">
        Sesi aktif sejak: <strong><?php echo e((string) ($_SESSION['login_time'] ?? '-')); ?></strong>
    </div>
</div>

<!-- Kartu Ringkasan Total Arsip & Kategori -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-4 col-xl-3">
        <div class="desapp-card p-3 h-100 d-flex align-items-center justify-content-between">
            <div>
                <div class="text-muted small">Total Arsip</div>
                <div class="fs-4 fw-bold text-success"><?php echo number_format($totalAllArsip); ?></div>
            </div>
            <div class="stat-icon-box"><i class="bi bi-collection"></i></div>
        </div>
    </div>

    <?php
    $statCards = [
        ['Surat Masuk', $counts['surat_masuk'], 'bi-box-arrow-in-down'],
        ['Surat Keluar', $counts['surat_keluar'], 'bi-box-arrow-up'],
        ['Produk Hukum', $counts['produk_hukum'], 'bi-journal-bookmark'],
        ['Inventaris Desa', $counts['inventaris'], 'bi-box-seam'],
        ['Dokumen Pelayanan', $counts['pelayanan'], 'bi-file-earmark-person'],
        ['Dokumen Keuangan', $counts['dokumen_keuangan'], 'bi-cash-stack'],
        ['Dokumen Perencanaan', $counts['dokumen_perencanaan'], 'bi-diagram-3'],
    ];
    foreach ($statCards as [$label, $val, $icon]):
    ?>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="desapp-card p-3 h-100 d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small"><?php echo e($label); ?></div>
                    <div class="fs-5 fw-bold text-dark"><?php echo number_format($val); ?></div>
                </div>
                <div class="stat-icon-box"><i class="bi <?php echo e($icon); ?>"></i></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Grafik Kategori & Tahun (Visualisasi Ringkas Berbasis HTML/CSS Tanpa Ketergantungan Eksternal) -->
<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="desapp-card p-3 h-100">
            <h2 class="h6 fw-bold text-success mb-3"><i class="bi bi-bar-chart-steps me-1"></i>Jumlah Arsip Berdasarkan Kategori</h2>
            <?php $maxCat = max(1, max($categoryLabels)); ?>
            <?php foreach ($categoryLabels as $catName => $catCount): ?>
                <?php $pct = round(($catCount / $maxCat) * 100); ?>
                <div class="mb-2">
                    <div class="d-flex justify-content-between small mb-1">
                        <span><?php echo e($catName); ?></span>
                        <strong><?php echo number_format($catCount); ?></strong>
                    </div>
                    <div class="progress" style="height: 8px; background-color: #eaf6f0;">
                        <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $pct; ?>%;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="desapp-card p-3 h-100">
            <h2 class="h6 fw-bold text-success mb-3"><i class="bi bi-calendar3 me-1"></i>Jumlah Arsip Berdasarkan Tahun</h2>
            <?php if (empty($yearTotals)): ?>
                <p class="text-muted small mb-0">Belum ada data arsip tercatat per tahun.</p>
            <?php else: ?>
                <?php $maxYr = max(1, max($yearTotals)); ?>
                <?php foreach ($yearTotals as $yr => $yrCount): ?>
                    <?php $pctYr = round(($yrCount / $maxYr) * 100); ?>
                    <div class="mb-2">
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Tahun <?php echo e($yr); ?></span>
                            <strong><?php echo number_format($yrCount); ?></strong>
                        </div>
                        <div class="progress" style="height: 8px; background-color: #eaf6f0;">
                            <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $pctYr; ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Aktivitas Terbaru, Notifikasi & Informasi Akun -->
<div class="row g-3">
    <div class="col-lg-5">
        <div class="desapp-card p-3 h-100">
            <h2 class="h6 fw-bold text-success mb-3"><i class="bi bi-clock-history me-1"></i>Aktivitas Pengguna Terbaru</h2>
            <?php if (empty($recentActivities)): ?>
                <p class="text-muted small mb-0">Belum ada aktivitas tercatat.</p>
            <?php else: ?>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($recentActivities as $act): ?>
                        <li class="list-group-item px-0">
                            <div class="fw-semibold text-dark"><?php echo e((string) $act['description']); ?></div>
                            <div class="text-muted" style="font-size: 0.76rem;">
                                Operator: <?php echo e((string) ($act['operator_name'] ?? '-')); ?> &bull;
                                Modul: <?php echo e((string) $act['module']); ?> &bull;
                                <?php echo e((string) $act['created_at']); ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="desapp-card p-3 h-100">
            <h2 class="h6 fw-bold text-success mb-3"><i class="bi bi-bell me-1"></i>Notifikasi & Pengajuan File</h2>

            <?php if (is_admin()): ?>
                <div class="mb-3">
                    <div class="small fw-semibold mb-1">Menunggu Persetujuan Penggantian File (<?php echo count($pendingApprovals); ?>)</div>
                    <?php if (empty($pendingApprovals)): ?>
                        <div class="text-muted small">Tidak ada pengajuan penggantian file yang tertunda.</div>
                    <?php else: ?>
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($pendingApprovals as $app): ?>
                                <li class="list-group-item px-0">
                                    <div class="fw-semibold">Modul <?php echo e((string) $app['module']); ?> #<?php echo (int) $app['record_id']; ?></div>
                                    <div class="text-muted">Oleh: <?php echo e((string) $app['requester_label']); ?> &mdash; <?php echo e((string) $app['reason']); ?></div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <hr>
            <?php endif; ?>

            <div class="small fw-semibold mb-1">Notifikasi Akun</div>
            <?php if (empty($userNotifs)): ?>
                <div class="text-muted small">Belum ada notifikasi baru.</div>
            <?php else: ?>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($userNotifs as $nt): ?>
                        <li class="list-group-item px-0">
                            <div class="fw-semibold"><?php echo e((string) $nt['title']); ?></div>
                            <div class="text-muted"><?php echo e((string) $nt['message']); ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-3">
        <div class="desapp-card p-3 h-100">
            <h2 class="h6 fw-bold text-success mb-3"><i class="bi bi-person-badge me-1"></i>Informasi Akun & Sesi</h2>
            <dl class="row small mb-0">
                <dt class="col-5 text-muted">Akun</dt>
                <dd class="col-7 fw-semibold"><?php echo e((string) ($_SESSION['username'] ?? '-')); ?></dd>

                <dt class="col-5 text-muted">Peran</dt>
                <dd class="col-7"><?php echo e(current_role()); ?></dd>

                <dt class="col-5 text-muted">Operator</dt>
                <dd class="col-7"><?php echo e((string) ($_SESSION['operator_name'] ?? '-')); ?></dd>

                <dt class="col-5 text-muted">Waktu Login</dt>
                <dd class="col-7"><?php echo e((string) ($_SESSION['login_time'] ?? '-')); ?></dd>

                <?php if (!empty($_SESSION['expires_at'])): ?>
                    <dt class="col-5 text-muted">Masa Aktif</dt>
                    <dd class="col-7"><?php echo e((string) $_SESSION['expires_at']); ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>