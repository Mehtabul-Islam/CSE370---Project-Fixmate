<?php
// F12 — In-app notifications. The database triggers write them when a booking, status, payment or dispute changes.
// Opening this page marks them as read.
require __DIR__ . '/../includes/app.php';
require_login();

$notifications = query("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT 100", [$me['user_id']])->fetchAll();
query("UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL", [$me['user_id']]);

// Where a click leads
function link_for(array $n, string $role): string {
    if ($n['type'] === 'Dispute') return 'f11_disputes.php';
    if ($n['type'] === 'Booking' && $role === 'Technician') return 'f07_jobs.php';
    return 'f07_jobs.php?request=' . $n['request_id'];
}

$icons = ['Booking' => 'bi-calendar-check', 'Status' => 'bi-tools', 'Payment' => 'bi-cash-coin', 'Dispute' => 'bi-flag'];
$page_title = 'Notifications';
require __DIR__ . '/../includes/header.php';
?>
<div class="fm-narrow">
    <h1 class="mb-4">Notifications</h1>
    <?php if (!$notifications): ?><div class="alert alert-info">Nothing yet. Updates about your bookings appear here.</div><?php else: ?>
    <div class="list-group">
        <?php foreach ($notifications as $n): ?>
            <a class="list-group-item list-group-item-action d-flex gap-3 <?= $n['read_at'] ? '' : 'fm-unread' ?>" href="<?= link_for($n, $me['role']) ?>">
                <i class="bi <?= $icons[$n['type']] ?? 'bi-bell' ?>"></i><span><?= e($n['message']) ?><br><span class="text-muted small"><?= show_moment($n['created_at']) ?><?= $n['read_at'] ? '' : ', new' ?></span></span></a>
        <?php endforeach; ?>
    </div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
