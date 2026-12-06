<?php
/**
 * Resident portal sidebar navigation.
 * Expects: $activeNav (string), $unreadCount
 */
$user = current_user();
?>
<aside class="sidebar" id="appSidebar">
    <a href="<?= url('resident/index.php') ?>" class="sidebar-brand">
        <div class="brand-mark"><i class="bi bi-buildings"></i></div>
        <div class="brand-text">
            <strong><?= e(APP_NAME) ?></strong>
            <span>Resident Portal</span>
        </div>
    </a>

    <nav class="sidebar-nav">
        <div class="nav-section">Overview</div>
        <a class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="<?= url('resident/index.php') ?>">
            <i class="bi bi-grid-1x2"></i><span>Dashboard</span>
        </a>
        <a class="nav-link <?= $activeNav === 'profile' ? 'active' : '' ?>" href="<?= url('resident/profile.php') ?>">
            <i class="bi bi-person-circle"></i><span>My Profile</span>
        </a>

        <div class="nav-section">Services</div>
        <a class="nav-link <?= $activeNav === 'request-new' ? 'active' : '' ?>" href="<?= url('resident/request_new.php') ?>">
            <i class="bi bi-file-earmark-plus"></i><span>Request a Certificate</span>
        </a>
        <a class="nav-link <?= $activeNav === 'requests' ? 'active' : '' ?>" href="<?= url('resident/requests.php') ?>">
            <i class="bi bi-files"></i><span>My Requests</span>
        </a>
        <a class="nav-link <?= $activeNav === 'complaints' ? 'active' : '' ?>" href="<?= url('resident/complaints.php') ?>">
            <i class="bi bi-chat-left-text"></i><span>Complaints</span>
        </a>

        <div class="nav-section">Community</div>
        <a class="nav-link <?= $activeNav === 'announcements' ? 'active' : '' ?>" href="<?= url('resident/announcements.php') ?>">
            <i class="bi bi-megaphone"></i><span>Announcements</span>
        </a>
        <a class="nav-link <?= $activeNav === 'notifications' ? 'active' : '' ?>" href="<?= url('notifications.php') ?>">
            <i class="bi bi-bell"></i><span>Notifications</span>
            <?php if (!empty($unreadCount)): ?><span class="nav-badge"><?= (int) $unreadCount ?></span><?php endif; ?>
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <span class="avatar"><?= e(initials_from_name($user['first_name'] . ' ' . $user['last_name'])) ?></span>
            <div class="sidebar-user-meta">
                <strong><?= e($user['first_name'] . ' ' . $user['last_name']) ?></strong>
                <span>Resident</span>
            </div>
        </div>
        <form method="post" action="<?= url('actions/auth.php?action=logout') ?>">
            <?= csrf_field() ?>
            <button type="submit" class="sidebar-logout"><i class="bi bi-box-arrow-right"></i> Sign out</button>
        </form>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
