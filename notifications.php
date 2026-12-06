<?php
/**
 * Notification centre for every signed-in user.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];

// Mark a single notification as read and follow its destination.
if (isset($_GET['read'])) {
    $notificationId = (int) $_GET['read'];
    $stmt = db()->prepare('SELECT * FROM notifications WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$notificationId, $userId]);
    $notification = $stmt->fetch();
    if ($notification) {
        db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')
            ->execute([$notificationId, $userId]);
        $target = trim((string) $notification['link']);
        if ($target !== '' && !preg_match('#^https?://#i', $target)) {
            redirect($target);
        }
    }
    redirect('notifications.php');
}

if (is_post() && ($_GET['action'] ?? '') === 'read_all') {
    verify_csrf();
    db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$userId]);
    flash('success', 'All notifications have been marked as read.');
    redirect('notifications.php');
}

$unreadCount = unread_notification_count($userId);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;
$total = (int) db()->query('SELECT COUNT(*) FROM notifications WHERE user_id = ' . $userId)->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();

$pageTitle = 'Notifications';
$pageSubtitle = 'Updates about your requests, complaints and barangay activity.';
$activeNav = 'notifications';
$breadcrumbs = [['label' => 'Notifications']];
$pageActions = $total > 0 ? '<form method="post" action="' . e(url('notifications.php?action=read_all')) . '" data-loading>'
    . csrf_field()
    . '<button type="submit" class="btn btn-soft btn-sm"><i class="bi bi-check2-all"></i> Mark all as read</button>'
    . '</form>' : '';

$pageScripts = '';
require __DIR__ . '/includes/header.php';
?>

<?= render_flashes() ?>

<div class="card-ui">
    <div class="card-head">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-bell"></i> Your notifications</h2>
            <p class="card-subtitle"><?= number_format($total) ?> notification<?= $total === 1 ? '' : 's' ?> in total</p>
        </div>
        <div class="card-tools">
            <span class="chip chip-neutral"><i class="bi bi-envelope-open"></i> <?= $unreadCount ?> unread</span>
        </div>
    </div>

    <?php if (!$notifications): ?>
        <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-bell-slash"></i></div>
            <strong>No notifications yet</strong>
            <p>Updates about your service requests and barangay announcements will appear here.</p>
            <a class="btn btn-soft" href="<?= dashboard_url() ?>"><i class="bi bi-arrow-left"></i> Back to dashboard</a>
        </div>
    <?php else: ?>
        <div class="card-body-ui p-0">
            <?php foreach ($notifications as $n): ?>
                <?php $isUnread = (int) $n['is_read'] === 0; ?>
                <a class="d-flex gap-3 align-items-start px-4 py-3 text-decoration-none"
                   style="border-bottom:1px solid #eef2f7;<?= $isUnread ? 'background:#f7faff;' : '' ?>"
                   href="<?= url('notifications.php?read=' . (int) $n['id']) ?>">
                    <span class="notif-icon" style="width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;<?= $isUnread ? 'background:#14406b;color:#fff' : 'background:#eef3f9;color:#5b6b80' ?>">
                        <i class="bi <?= $isUnread ? 'bi-bell-fill' : 'bi-check2' ?>"></i>
                    </span>
                    <span class="flex-grow-1 min-w-0">
                        <span class="d-flex align-items-center gap-2 flex-wrap">
                            <strong style="font-size:13.5px;color:#0b1f33"><?= e($n['title']) ?></strong>
                            <?php if ($isUnread): ?><span class="chip" style="background:#e8f0fe;color:#2f6fed">New</span><?php endif; ?>
                        </span>
                        <span class="d-block" style="font-size:12.5px;color:#5b6b80;line-height:1.55;margin-top:3px"><?= e($n['message']) ?></span>
                        <span class="d-block" style="font-size:10.5px;color:#9aa8b8;margin-top:5px">
                            <i class="bi bi-clock"></i> <?= e(time_ago($n['created_at'])) ?>
                            <?php if (!empty($n['link'])): ?>
                                <span class="mx-1">·</span> Click to open
                            <?php endif; ?>
                        </span>
                    </span>
                    <i class="bi bi-chevron-right" style="color:#b8c4d3;font-size:12px;margin-top:10px"></i>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($meta['pages'] > 1): ?>
            <div class="table-footer"><?= pagination_html($meta, [], 'notifications.php') ?></div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
