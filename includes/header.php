<?php
/**
 * Application shell header (admin, staff, captain and resident portals).
 *
 * Expected variables (all optional):
 *   $pageTitle, $pageSubtitle, $pageActions, $activeNav, $breadcrumbs, $layout
 *   $extraHead, $pageScripts
 */
if (!defined('B360_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

$user = current_user();
if (!$user) {
    redirect('auth/login.php');
}

$roleSlug = $user['role_slug'];
$layout = $layout ?? ($roleSlug === 'resident' ? 'resident' : 'admin');
$pageTitle = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$pageActions = $pageActions ?? '';
$activeNav = $activeNav ?? '';
$breadcrumbs = $breadcrumbs ?? [['label' => $pageTitle]];
$extraHead = $extraHead ?? '';
$pageScripts = $pageScripts ?? '';

$unreadCount = unread_notification_count((int) $user['id']);
$notifItems = recent_notifications((int) $user['id'], 5);

$pendingRequests = 0;
$pendingComplaints = 0;
if ($layout === 'admin') {
    try {
        $pendingRequests = (int) db()->query("SELECT COUNT(*) FROM service_requests WHERE status IN ('Pending','Under Review','For Compliance')")->fetchColumn();
        $pendingComplaints = (int) db()->query("SELECT COUNT(*) FROM complaints WHERE status IN ('Pending','In Progress')")->fetchColumn();
    } catch (Throwable $e) {
        // ignore dashboard badge failures
    }
}

$siteName = setting('barangay_name', 'Barangay San Isidro');
$portalLabel = $layout === 'resident' ? 'Resident Portal' : 'Administration Console';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <meta name="description" content="Barangay Information System of <?= e($siteName) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('css/app.css') ?>" rel="stylesheet">
    <?= $extraHead ?>
</head>
<body class="app-body">
<div class="app-shell">
    <?php if ($layout === 'resident'): ?>
        <?php require __DIR__ . '/sidebar_resident.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/sidebar_admin.php'; ?>
    <?php endif; ?>

    <div class="app-main">
        <header class="topbar">
            <button type="button" class="icon-btn d-lg-none" id="sidebarToggle" aria-label="Open navigation">
                <i class="bi bi-list"></i>
            </button>

            <div class="topbar-context">
                <i class="bi bi-buildings" style="color:#2f6fed;font-size:16px"></i>
                <span><?= e($siteName) ?></span>
                <span class="dot"></span>
                <strong><?= e($portalLabel) ?></strong>
            </div>

            <div class="topbar-spacer"></div>

            <div class="topbar-actions">
                <span class="d-none d-xl-inline-flex text-muted-2" style="font-size:12px;padding-right:8px">
                    <?= e(date('l, F j, Y')) ?>
                </span>

                <button type="button" class="icon-btn" id="themeToggle" aria-label="Toggle dark mode" style="width:36px;height:36px;padding:0;border-radius:50%;display:flex;align-items:center;justify-content:center;">
                    <i class="bi bi-moon-stars-fill text-muted-2" id="themeIconLight" style="display:none"></i>
                    <i class="bi bi-sun text-navy" id="themeIconDark"></i>
                </button>

                <a class="icon-btn d-none d-sm-inline-flex" href="<?= url('index.php') ?>" title="View public website" aria-label="View public website">
                    <i class="bi bi-globe2"></i>
                </a>

                <div class="dropdown">
                    <button class="icon-btn" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications">
                        <i class="bi bi-bell"></i>
                        <?php if ($unreadCount > 0): ?>
                            <span class="dot-count"><?= $unreadCount > 9 ? '9+' : $unreadCount ?></span>
                        <?php endif; ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end notif-menu">
                        <div class="notif-head">
                            <strong>Notifications</strong>
                            <?php if ($unreadCount > 0): ?>
                                <span class="chip chip-neutral"><?= $unreadCount ?> new</span>
                            <?php endif; ?>
                        </div>
                        <div class="notif-list">
                            <?php if (!$notifItems): ?>
                                <div class="notif-empty">
                                    <i class="bi bi-bell-slash"></i>
                                    You're all caught up.
                                </div>
                            <?php else: ?>
                                <?php foreach ($notifItems as $n): ?>
                                    <a class="notif-item <?= ((int) $n['is_read'] === 0) ? 'unread' : '' ?>"
                                       href="<?= url('notifications.php?read=' . (int) $n['id']) ?>">
                                        <span class="notif-icon"><i class="bi bi-<?= ((int) $n['is_read'] === 0) ? 'bell-fill' : 'check2' ?>"></i></span>
                                        <span class="notif-body">
                                            <strong><?= e($n['title']) ?></strong>
                                            <p><?= e($n['message']) ?></p>
                                            <span class="notif-time"><?= e(time_ago($n['created_at'])) ?></span>
                                        </span>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div style="padding:6px 8px 8px">
                            <a class="btn btn-soft btn-sm w-100" href="<?= url('notifications.php') ?>">View all notifications</a>
                        </div>
                    </div>
                </div>

                <div class="dropdown">
                    <button class="topbar-profile" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar"><?= e(initials_from_name($user['first_name'] . ' ' . $user['last_name'])) ?></span>
                        <span class="profile-meta">
                            <strong><?= e($user['first_name'] . ' ' . $user['last_name']) ?></strong>
                            <span><?= e(role_label($roleSlug)) ?></span>
                        </span>
                        <i class="bi bi-chevron-down" style="font-size:11px;color:#8b99aa"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end" style="min-width:230px">
                        <div class="dropdown-header" style="line-height:1.4">
                            <?= e($user['first_name'] . ' ' . $user['last_name']) ?><br>
                            <span style="text-transform:none;letter-spacing:0;font-weight:500;color:#8b99aa"><?= e($user['email']) ?></span>
                        </div>
                        <div class="dropdown-divider"></div>
                        <?php if ($layout === 'resident'): ?>
                            <a class="dropdown-item" href="<?= url('resident/profile.php') ?>"><i class="bi bi-person-circle"></i> My profile</a>
                        <?php endif; ?>
                        <a class="dropdown-item" href="<?= url('account.php') ?>"><i class="bi bi-shield-lock"></i> Account &amp; security</a>
                        <a class="dropdown-item" href="<?= url('index.php') ?>"><i class="bi bi-globe2"></i> View public website</a>
                        <div class="dropdown-divider"></div>
                        <form method="post" action="<?= url('actions/auth.php?action=logout') ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="dropdown-item" style="color:#c0392b"><i class="bi bi-box-arrow-right" style="color:#c0392b"></i> Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="page">
            <div class="page-head">
                <div class="page-head-left">
                    <?php if (count($breadcrumbs) > 1): ?>
                        <nav class="crumb" aria-label="Breadcrumb">
                            <?php foreach ($breadcrumbs as $i => $crumb): ?>
                                <?php if ($i > 0): ?><i class="bi bi-chevron-right"></i><?php endif; ?>
                                <?php if (!empty($crumb['url']) && $i < count($breadcrumbs) - 1): ?>
                                    <a href="<?= e($crumb['url']) ?>"><?= e($crumb['label']) ?></a>
                                <?php else: ?>
                                    <span><?= e($crumb['label']) ?></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>
                    <h1 class="page-title"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle): ?>
                        <p class="page-subtitle"><?= e($pageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($pageActions): ?>
                    <div class="page-actions"><?= $pageActions ?></div>
                <?php endif; ?>
            </div>

            <?= render_flashes() ?>
