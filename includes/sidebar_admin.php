<?php
/**
 * Admin / staff sidebar navigation.
 * Expects: $activeNav (string), $pendingRequests, $pendingComplaints
 */
$user = current_user();
$isAdmin = is_admin();
?>
<aside class="sidebar" id="appSidebar">
    <a href="<?= dashboard_url() ?>" class="sidebar-brand">
        <div class="brand-mark"><i class="bi bi-buildings"></i></div>
        <div class="brand-text">
            <strong><?= e(APP_NAME) ?></strong>
            <span>Barangay Portal</span>
        </div>
    </a>

    <nav class="sidebar-nav">
        <div class="nav-section">Overview</div>
        <a class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="<?= url('admin/index.php') ?>">
            <i class="bi bi-grid-1x2"></i><span>Dashboard</span>
        </a>

        <div class="nav-section">Resident Services</div>
        <a class="nav-link <?= $activeNav === 'residents' ? 'active' : '' ?>" href="<?= url('admin/residents.php') ?>">
            <i class="bi bi-people"></i><span>Residents</span>
        </a>
        <a class="nav-link <?= $activeNav === 'requests' ? 'active' : '' ?>" href="<?= url('admin/requests.php') ?>">
            <i class="bi bi-file-earmark-text"></i><span>Service Requests</span>
            <?php if (!empty($pendingRequests)): ?><span class="nav-badge"><?= (int) $pendingRequests ?></span><?php endif; ?>
        </a>
        <a class="nav-link <?= $activeNav === 'complaints' ? 'active' : '' ?>" href="<?= url('admin/complaints.php') ?>">
            <i class="bi bi-chat-left-text"></i><span>Complaints</span>
            <?php if (!empty($pendingComplaints)): ?><span class="nav-badge"><?= (int) $pendingComplaints ?></span><?php endif; ?>
        </a>
        <a class="nav-link <?= $activeNav === 'officials' ? 'active' : '' ?>" href="<?= url('admin/officials.php') ?>">
            <i class="bi bi-person-badge"></i><span>Barangay Officials</span>
        </a>

        <div class="nav-section">Records &amp; Programs</div>
        <a class="nav-link <?= $activeNav === 'documents' ? 'active' : '' ?>" href="<?= url('admin/documents.php') ?>">
            <i class="bi bi-folder2-open"></i><span>Barangay Records</span>
        </a>
        <a class="nav-link <?= $activeNav === 'programs' ? 'active' : '' ?>" href="<?= url('admin/programs.php') ?>">
            <i class="bi bi-diagram-3"></i><span>Programs &amp; Projects</span>
        </a>
        <a class="nav-link <?= $activeNav === 'announcements' ? 'active' : '' ?>" href="<?= url('admin/announcements.php') ?>">
            <i class="bi bi-megaphone"></i><span>Announcements</span>
        </a>

        <div class="nav-section">Administration</div>
        <a class="nav-link <?= $activeNav === 'reports' ? 'active' : '' ?>" href="<?= url('admin/reports.php') ?>">
            <i class="bi bi-bar-chart-line"></i><span>Reports &amp; Analytics</span>
        </a>
        <?php if ($isAdmin): ?>
        <a class="nav-link <?= $activeNav === 'service-types' ? 'active' : '' ?>" href="<?= url('admin/service_types.php') ?>">
            <i class="bi bi-ui-checks-grid"></i><span>Service Types</span>
        </a>
        <a class="nav-link <?= $activeNav === 'users' ? 'active' : '' ?>" href="<?= url('admin/users.php') ?>">
            <i class="bi bi-person-gear"></i><span>User Management</span>
        </a>
        <a class="nav-link <?= $activeNav === 'logs' ? 'active' : '' ?>" href="<?= url('admin/activity_logs.php') ?>">
            <i class="bi bi-clock-history"></i><span>Activity Logs</span>
        </a>
        <a class="nav-link <?= $activeNav === 'settings' ? 'active' : '' ?>" href="<?= url('admin/settings.php') ?>">
            <i class="bi bi-gear"></i><span>Settings</span>
        </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <span class="avatar"><?= e(initials_from_name($user['first_name'] . ' ' . $user['last_name'])) ?></span>
            <div class="sidebar-user-meta">
                <strong><?= e($user['first_name'] . ' ' . $user['last_name']) ?></strong>
                <span><?= e(role_label($user['role_slug'])) ?></span>
            </div>
        </div>
        <form method="post" action="<?= url('actions/auth.php?action=logout') ?>">
            <?= csrf_field() ?>
            <button type="submit" class="sidebar-logout"><i class="bi bi-box-arrow-right"></i> Sign out</button>
        </form>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
