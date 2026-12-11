<?php
declare(strict_types=1);

// ============================================================================
// DESAPP - Notifikasi Pengguna & Persetujuan File
// Lokasi: notifications.php
// ============================================================================

define('DESAPP_INIT', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

require_login(false);

$village = get_village_profile($conn);
$pageTitle = 'Notifikasi';
$activeMenu = 'notifications';
$currentUserId = (int) $_SESSION['user_id'];

$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token keamanan tidak valid.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'mark_read') {
            $notifId = (int) ($_POST['notif_id'] ?? 0);
            if ($notifId > 0) {
                $upd = $conn->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?');
                $upd->bind_param('ii', $notifId, $currentUserId);
                $upd->execute();
                $upd->close();
                $flashSuccess = 'Notifikasi ditandai telah dibaca.';
            }
        } elseif ($action === 'mark_all_read') {
            $updAll = $conn->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0');
            $updAll->bind_param('i', $currentUserId);
            $updAll->execute();
            $updAll->close();
            $flashSuccess = 'Semua notifikasi ditandai telah dibaca.';
        }
    }
}

$detailRoutes = [
    'surat_masuk' => 'modules/surat_masuk/detail.php',
    'surat_keluar' => 'modules/surat_keluar/detail.php',
    'produk_hukum' => 'modules/produk_hukum/detail.php',
    'inventaris' => 'modules/inventaris/detail.php',
    'pelayanan' => 'modules/pelayanan/detail.php',
    'keuangan' => 'modules/keuangan/detail.php',
];

$stmt = $conn->prepare(
    'SELECT id, title, message, notif_type, module, record_id, is_read, created_at, read_at
     FROM notifications
     WHERE user_id = ?
     ORDER BY is_read ASC, created_at DESC, id DESC'
);
$stmt->bind_param('i', $currentUserId);
$stmt->execute();
$notifications = [];
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $notifications[] = $r;
}
$stmt->close();

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h1 class="h5 fw-bold text-success mb-1"><i class="bi bi-bell me-1"></i>Notifikasi Sistem</h1>
        <p class="text-muted small mb-0">Informasi pengajuan penggantian file dan status persetujuan dokumen</p>
    </div>
    <?php if (!empty($notifications)): ?>
        <form method="POST" action="<?php echo e(base_url('notifications.php')); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-outline-success btn-sm">
                <i class="bi bi-check2-all me-1"></i> Tandai Semua Dibaca
            </button>
        </form>
    <?php endif; ?>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success py-2 small"><?php echo e($flashSuccess); ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger py-2 small"><?php echo e($flashError); ?></div>
<?php endif; ?>

<div class="desapp-card p-3">
    <?php if (empty($notifications)): ?>
        <div class="text-center text-muted small py-4">Belum ada notifikasi untuk akun Anda.</div>
    <?php else: ?>
        <div class="list-group list-group-flush">
            <?php foreach ($notifications as $n): ?>
                <?php
                $isUnread = ((int) $n['is_read'] === 0);
                $mod = (string) ($n['module'] ?? '');
                $recId = (int) ($n['record_id'] ?? 0);
                $targetUrl = ($mod !== '' && $recId > 0 && isset($detailRoutes[$mod]))
                    ? base_url($detailRoutes[$mod] . '?id=' . $recId)
                    : '';
                ?>
                <div class="list-group-item py-3 <?php echo $isUnread ? 'bg-success-subtle bg-opacity-25' : ''; ?>">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-2">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="fw-semibold small <?php echo $isUnread ? 'text-success' : 'text-dark'; ?>">
                                    <?php echo e((string) $n['title']); ?>
                                </span>
                                <?php if ($isUnread): ?>
                                    <span class="badge bg-success" style="font-size: 0.7rem;">Baru</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-secondary mb-1"><?php echo e((string) $n['message']); ?></div>
                            <div class="text-muted" style="font-size: 0.75rem;">
                                <i class="bi bi-clock me-1"></i><?php echo e((string) $n['created_at']); ?>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2">
                            <?php if ($targetUrl !== ''): ?>
                                <a href="<?php echo e($targetUrl); ?>" class="btn btn-outline-success btn-sm">
                                    <i class="bi bi-box-arrow-up-right me-1"></i>Lihat Arsip
                                </a>
                            <?php endif; ?>
                            <?php if ($isUnread): ?>
                                <form method="POST" action="<?php echo e(base_url('notifications.php')); ?>" class="d-inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="mark_read">
                                    <input type="hidden" name="notif_id" value="<?php echo (int) $n['id']; ?>">
                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Tandai Dibaca</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>