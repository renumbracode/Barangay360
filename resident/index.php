<?php
/**
 * Resident dashboard: a personal overview of services, requests and community updates.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_resident();

$user = current_user();
$userId = (int) $user['id'];
$residentId = (int) ($user['resident_id'] ?? 0);

$resident = null;
$requestStats = ['total' => 0, 'active' => 0, 'ready' => 0, 'released' => 0];
$openComplaints = 0;
$recentRequests = [];
$latestAnnouncements = [];
$upcomingPrograms = [];
$unreadCount = 0;
$recentNotifications = [];

try {
    if ($residentId > 0) {
        $stmt = db()->prepare('SELECT r.*, h.household_number, h.head_name
                               FROM residents r LEFT JOIN households h ON h.id = r.household_id
                               WHERE r.id = ? LIMIT 1');
        $stmt->execute([$residentId]);
        $resident = $stmt->fetch() ?: null;

        $stmt = db()->prepare("SELECT COUNT(*) AS total,
                                      COALESCE(SUM(status IN ('Pending','Under Review','For Compliance')), 0) AS active,
                                      COALESCE(SUM(status = 'Ready for Pickup'), 0) AS ready,
                                      COALESCE(SUM(status = 'Released'), 0) AS released
                               FROM service_requests WHERE resident_id = ?");
        $stmt->execute([$residentId]);
        $requestStats = array_map('intval', $stmt->fetch() ?: $requestStats);

        $stmt = db()->prepare("SELECT COUNT(*) FROM complaints WHERE resident_id = ? AND status IN ('Pending','In Progress')");
        $stmt->execute([$residentId]);
        $openComplaints = (int) $stmt->fetchColumn();

        $stmt = db()->prepare('SELECT r.*, s.name AS service_name, s.icon AS service_icon
                               FROM service_requests r
                               JOIN service_types s ON s.id = r.service_type_id
                               WHERE r.resident_id = ?
                               ORDER BY r.submitted_at DESC LIMIT 5');
        $stmt->execute([$residentId]);
        $recentRequests = $stmt->fetchAll();
    }

    $latestAnnouncements = db()->query("SELECT * FROM announcements
                                        WHERE is_published = 1
                                        ORDER BY COALESCE(published_at, created_at) DESC LIMIT 3")->fetchAll();
    $upcomingPrograms = db()->query("SELECT * FROM programs
                                     WHERE status IN ('Planned','Ongoing')
                                     ORDER BY COALESCE(start_date, '9999-12-31') ASC LIMIT 3")->fetchAll();
    $unreadCount = unread_notification_count($userId);
    $recentNotifications = recent_notifications($userId, 4);
} catch (Throwable $e) {
    error_log('[Barangay360] Resident dashboard query failed: ' . $e->getMessage());
}

$firstName = $resident['first_name'] ?? $user['first_name'];
$isVerified = $resident && (int) $resident['verified'] === 1;

$pageTitle = 'Dashboard';
$pageSubtitle = 'Your barangay services, requests and community updates at a glance.';
$activeNav = 'dashboard';
$breadcrumbs = [['label' => 'Dashboard']];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('resident/profile.php') . '"><i class="bi bi-person-circle"></i> My profile</a>'
    . '<a class="btn btn-navy btn-sm" href="' . url('resident/request_new.php') . '"><i class="bi bi-file-earmark-plus"></i> New request</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<div class="hero-strip">
    <div>
        <h2>Good day, <?= e($firstName) ?>.</h2>
        <p>
            <?php if (!$resident): ?>
                Your account is not yet linked to a resident record. Please contact the barangay office to complete your profile.
            <?php elseif ($requestStats['active'] > 0): ?>
                You have <?= (int) $requestStats['active'] ?> request<?= $requestStats['active'] === 1 ? '' : 's' ?> in progress and <?= (int) $unreadCount ?> unread notification<?= $unreadCount === 1 ? '' : 's' ?>.
            <?php else: ?>
                Everything looks up to date. You can request a barangay certificate or browse the latest community announcements.
            <?php endif; ?>
        </p>
    </div>
    <div class="hero-strip-actions">
        <a class="btn btn-accent btn-sm" href="<?= url('resident/request_new.php') ?>"><i class="bi bi-file-earmark-plus"></i> Request a certificate</a>
        <a class="btn btn-light-navy btn-sm" href="<?= url('resident/announcements.php') ?>"><i class="bi bi-megaphone"></i> Announcements</a>
    </div>
</div>

<?php if (!$resident): ?>
    <div class="card-ui mt-1">
        <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-person-exclamation"></i></div>
            <strong>Resident record not linked</strong>
            <p>Your sign-in account is active, but it is not connected to a resident profile yet. Visit or call the barangay office so staff can link your record.</p>
            <a class="btn btn-soft" href="<?= url('account.php') ?>"><i class="bi bi-shield-lock"></i> Account settings</a>
        </div>
    </div>
<?php else: ?>
    <div class="card-ui mb-1">
        <div class="card-body-ui">
            <div class="profile-hero">
                <?php if (!empty($resident['photo'])): ?>
                    <span class="avatar avatar-xl" style="display:flex"><img src="<?= e(url($resident['photo'])) ?>" alt=""></span>
                <?php else: ?>
                    <span class="avatar avatar-xl" style="display:flex"><?= e(initials_from_name(full_name($resident))) ?></span>
                <?php endif; ?>
                <div class="profile-info">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h2><?= e(full_name($resident)) ?></h2>
                        <?= $isVerified
                            ? '<span class="badge-status is-approved">Verified resident</span>'
                            : '<span class="badge-status is-pending">Pending verification</span>' ?>
                    </div>
                    <div class="profile-meta-line">
                        <span><i class="bi bi-person-vcard"></i> <?= e($resident['resident_code']) ?></span>
                        <span class="dot"></span>
                        <span><i class="bi bi-geo-alt"></i> <?= e($resident['purok']) ?></span>
                        <span class="dot"></span>
                        <span><i class="bi bi-calendar3"></i> <?= e(age_from_dob($resident['birth_date'])) ?> years old</span>
                        <span class="dot"></span>
                        <span><i class="bi bi-house"></i> <?= e($resident['household_number'] ?: 'No household set') ?></span>
                    </div>
                </div>
                <a class="btn btn-soft btn-sm" href="<?= url('resident/profile.php') ?>"><i class="bi bi-pencil"></i> Update profile</a>
            </div>
        </div>
    </div>

    <div class="stat-grid">
        <a class="stat-card" href="<?= url('resident/requests.php?status=active') ?>">
            <span class="stat-icon tone-amber"><i class="bi bi-hourglass-split"></i></span>
            <div class="stat-meta">
                <span class="stat-label">Active Requests</span>
                <span class="stat-value"><?= number_format((int) $requestStats['active']) ?></span>
                <span class="stat-foot"><i class="bi bi-files"></i> <?= number_format((int) $requestStats['total']) ?> total submitted</span>
            </div>
        </a>
        <a class="stat-card" href="<?= url('resident/requests.php?status=Ready for Pickup') ?>">
            <span class="stat-icon tone-teal"><i class="bi bi-bag-check"></i></span>
            <div class="stat-meta">
                <span class="stat-label">Ready for Pickup</span>
                <span class="stat-value"><?= number_format((int) $requestStats['ready']) ?></span>
                <span class="stat-foot"><i class="bi bi-building-check"></i> Visit the barangay office</span>
            </div>
        </a>
        <a class="stat-card" href="<?= url('resident/requests.php?status=Released') ?>">
            <span class="stat-icon tone-green"><i class="bi bi-award"></i></span>
            <div class="stat-meta">
                <span class="stat-label">Released Certificates</span>
                <span class="stat-value"><?= number_format((int) $requestStats['released']) ?></span>
                <span class="stat-foot"><i class="bi bi-printer"></i> View and print anytime</span>
            </div>
        </a>
        <a class="stat-card" href="<?= url('resident/complaints.php') ?>">
            <span class="stat-icon tone-red"><i class="bi bi-chat-left-text"></i></span>
            <div class="stat-meta">
                <span class="stat-label">Open Complaints</span>
                <span class="stat-value"><?= number_format($openComplaints) ?></span>
                <span class="stat-foot"><i class="bi bi-shield-check"></i> Being handled by staff</span>
            </div>
        </a>
    </div>

    <div class="row g-4">
        <div class="col-xl-7">
            <div class="card-ui h-100 mb-0">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-files"></i> My recent requests</h2>
                        <p class="card-subtitle">Track the latest status of your certificate requests</p>
                    </div>
                    <a class="btn btn-soft btn-sm" href="<?= url('resident/requests.php') ?>">View all <i class="bi bi-arrow-right"></i></a>
                </div>
                <div class="table-responsive">
                    <table class="table-ui">
                        <thead>
                            <tr><th>Reference</th><th>Service</th><th>Submitted</th><th>Status</th><th class="cell-actions">Action</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$recentRequests): ?>
                                <tr><td colspan="5"><div class="table-empty"><i class="bi bi-file-earmark-text"></i><strong>No requests yet</strong><span>Request a barangay certificate to get started.</span></div></td></tr>
                            <?php endif; ?>
                            <?php foreach ($recentRequests as $r): ?>
                                <tr>
                                    <td><span class="cell-main"><?= e($r['reference_no']) ?></span><div class="cell-sub"><?= e(time_ago($r['submitted_at'])) ?></div></td>
                                    <td><i class="bi <?= e($r['service_icon'] ?: 'bi-file-earmark-text') ?>" style="color:#2f6fed"></i> <?= e($r['service_name']) ?></td>
                                    <td><?= e(format_date($r['submitted_at'])) ?></td>
                                    <td><?= status_badge($r['status']) ?></td>
                                    <td class="cell-actions"><a class="btn btn-soft btn-sm" href="<?= url('resident/request_view.php?id=' . (int) $r['id']) ?>" title="Track request"><i class="bi bi-eye"></i></a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card-ui mb-0">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-lightning-charge"></i> Quick actions</h2>
                        <p class="card-subtitle">Common barangay services</p>
                    </div>
                </div>
                <div class="card-body-ui py-2">
                    <a class="list-row" href="<?= url('resident/request_new.php') ?>">
                        <span class="list-icon"><i class="bi bi-file-earmark-plus"></i></span>
                        <span class="list-body"><strong>Request a certificate</strong><p>Clearance, indigency, residency and more.</p></span>
                        <i class="bi bi-chevron-right" style="color:#b8c4d3"></i>
                    </a>
                    <a class="list-row" href="<?= url('resident/complaints.php?new=1') ?>">
                        <span class="list-icon" style="background:#fdecec;color:#c0392b"><i class="bi bi-chat-left-text"></i></span>
                        <span class="list-body"><strong>File a complaint</strong><p>Report a community concern to the barangay.</p></span>
                        <i class="bi bi-chevron-right" style="color:#b8c4d3"></i>
                    </a>
                    <a class="list-row" href="<?= url('resident/announcements.php') ?>">
                        <span class="list-icon" style="background:#fef4d8;color:#a16207"><i class="bi bi-megaphone"></i></span>
                        <span class="list-body"><strong>Read announcements</strong><p>Advisories, assemblies and community news.</p></span>
                        <i class="bi bi-chevron-right" style="color:#b8c4d3"></i>
                    </a>
                    <a class="list-row" href="<?= url('notifications.php') ?>">
                        <span class="list-icon" style="background:#e2f6ee;color:#12805c"><i class="bi bi-bell"></i></span>
                        <span class="list-body"><strong>Notifications <?php if ($unreadCount > 0): ?><span class="chip" style="background:#e8f0fe;color:#2f6fed"><?= (int) $unreadCount ?> new</span><?php endif; ?></strong><p>Updates about your requests and complaints.</p></span>
                        <i class="bi bi-chevron-right" style="color:#b8c4d3"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mt-1">
        <div class="col-xl-7">
            <div class="card-ui h-100 mb-0">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-megaphone"></i> Latest announcements</h2>
                        <p class="card-subtitle">Official updates from your barangay</p>
                    </div>
                    <a class="btn btn-soft btn-sm" href="<?= url('resident/announcements.php') ?>">View all</a>
                </div>
                <div class="card-body-ui py-2">
                    <?php if (!$latestAnnouncements): ?>
                        <div class="table-empty"><i class="bi bi-megaphone"></i><strong>No announcements yet</strong><span>Community updates will appear here.</span></div>
                    <?php endif; ?>
                    <?php foreach ($latestAnnouncements as $a): ?>
                        <a class="list-row" href="<?= url('announcement.php?id=' . (int) $a['id']) ?>">
                            <span class="list-icon"><i class="bi bi-megaphone"></i></span>
                            <span class="list-body">
                                <strong><?= e($a['title']) ?></strong>
                                <p><?= e(excerpt((string) $a['content'], 120)) ?></p>
                                <span class="list-meta">
                                    <span class="chip chip-neutral" style="font-size:10px"><?= e($a['category']) ?></span>
                                    <span><?= e(format_date($a['published_at'] ?: $a['created_at'])) ?></span>
                                </span>
                            </span>
                            <i class="bi bi-chevron-right" style="color:#b8c4d3"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card-ui h-100 mb-0">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-calendar-event"></i> Upcoming programs</h2>
                        <p class="card-subtitle">Activities you can join</p>
                    </div>
                    <a class="btn btn-soft btn-sm" href="<?= url('programs.php') ?>">Public page</a>
                </div>
                <div class="card-body-ui py-2">
                    <?php if (!$upcomingPrograms): ?>
                        <div class="table-empty"><i class="bi bi-calendar"></i><strong>No upcoming programs</strong><span>New community activities will be posted here.</span></div>
                    <?php endif; ?>
                    <?php foreach ($upcomingPrograms as $p): ?>
                        <div class="list-row">
                            <span class="list-icon" style="background:#e8f0fe;color:#2f6fed"><i class="bi bi-calendar2-week"></i></span>
                            <span class="list-body">
                                <strong><?= e($p['title']) ?></strong>
                                <p><?= e($p['location'] ?: 'Barangay-wide') ?></p>
                                <span class="list-meta">
                                    <?= status_badge($p['status']) ?>
                                    <span><?= e(format_date($p['start_date'], 'To be scheduled')) ?></span>
                                </span>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($recentNotifications): ?>
        <div class="card-ui mt-4">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-bell"></i> Recent notifications</h2>
                    <p class="card-subtitle">Updates about your transactions</p>
                </div>
                <a class="btn btn-soft btn-sm" href="<?= url('notifications.php') ?>">Open notification center</a>
            </div>
            <div class="card-body-ui py-2">
                <?php foreach ($recentNotifications as $n): ?>
                    <a class="activity-item text-decoration-none" href="<?= url('notifications.php?read=' . (int) $n['id']) ?>">
                        <span class="activity-dot"><i class="bi <?= (int) $n['is_read'] === 0 ? 'bi-bell-fill' : 'bi-check2' ?>"></i></span>
                        <div class="flex-grow-1">
                            <div class="activity-text"><strong><?= e($n['title']) ?></strong> — <?= e($n['message']) ?></div>
                            <div class="activity-time"><?= e(time_ago($n['created_at'])) ?><?= (int) $n['is_read'] === 0 ? ' · Unread' : '' ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
