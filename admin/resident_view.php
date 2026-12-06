<?php
/**
 * Resident profile: personal details, household, requests and complaints.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles(['admin', 'staff']);

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT r.*, h.household_number, h.head_name AS household_head, h.purok AS household_purok,
                              h.address AS household_address, h.created_at AS household_created
                       FROM residents r
                       LEFT JOIN households h ON h.id = r.household_id
                       WHERE r.id = ? LIMIT 1');
$stmt->execute([$id]);
$resident = $stmt->fetch();
if (!$resident) {
    flash('error', 'Resident record not found.');
    redirect('admin/residents.php');
}

$stmt = db()->prepare('SELECT id, username, email, status, last_login_at, created_at
                       FROM users WHERE resident_id = ? LIMIT 1');
$stmt->execute([$id]);
$account = $stmt->fetch() ?: null;

$stmt = db()->prepare('SELECT r.*, s.name AS service_name, s.icon AS service_icon
                       FROM service_requests r JOIN service_types s ON s.id = r.service_type_id
                       WHERE r.resident_id = ? ORDER BY r.submitted_at DESC LIMIT 10');
$stmt->execute([$id]);
$requests = $stmt->fetchAll();

$stmt = db()->prepare('SELECT COUNT(*) FROM service_requests WHERE resident_id = ?');
$stmt->execute([$id]);
$totalRequests = (int) $stmt->fetchColumn();
$stmt = db()->prepare("SELECT COUNT(*) FROM service_requests WHERE resident_id = ? AND status = 'Released'");
$stmt->execute([$id]);
$releasedRequests = (int) $stmt->fetchColumn();
$stmt = db()->prepare("SELECT COUNT(*) FROM service_requests WHERE resident_id = ? AND status IN ('Pending','Under Review','For Compliance')");
$stmt->execute([$id]);
$openRequests = (int) $stmt->fetchColumn();

$stmt = db()->prepare('SELECT * FROM complaints WHERE resident_id = ? ORDER BY created_at DESC LIMIT 5');
$stmt->execute([$id]);
$complaints = $stmt->fetchAll();

$stmt = db()->prepare('SELECT p.*, b.notes FROM beneficiaries b JOIN programs p ON p.id = b.program_id
                       WHERE b.resident_id = ? ORDER BY p.start_date DESC LIMIT 6');
$stmt->execute([$id]);
$programs = $stmt->fetchAll();

$stmt = db()->prepare("SELECT * FROM activity_logs WHERE entity_type = 'resident' AND entity_id = ? ORDER BY created_at DESC LIMIT 8");
$stmt->execute([$id]);
$activity = $stmt->fetchAll();

$pageTitle = full_name($resident);
$pageSubtitle = $resident['resident_code'] . ' · Registered ' . format_date($resident['registered_at']);
$activeNav = 'residents';
$breadcrumbs = [
    ['label' => 'Residents', 'url' => url('admin/residents.php')],
    ['label' => full_name($resident)],
];

$actionButtons = '<a class="btn btn-soft btn-sm" href="' . url('admin/resident_form.php?id=' . $id) . '"><i class="bi bi-pencil"></i> Edit record</a>';
if ((int) $resident['verified'] === 0) {
    $actionButtons .= '<form method="post" action="' . url('actions/residents.php?action=verify&id=' . $id) . '" class="d-inline" data-loading>'
        . csrf_field()
        . '<button class="btn btn-success-soft btn-sm" type="submit"><i class="bi bi-patch-check"></i> Verify record</button>'
        . '</form>';
}
if ($resident['status'] === 'archived') {
    $actionButtons .= '<form method="post" action="' . url('actions/residents.php?action=restore&id=' . $id) . '" class="d-inline" data-loading>'
        . csrf_field()
        . '<button class="btn btn-soft btn-sm" type="submit"><i class="bi bi-arrow-counterclockwise"></i> Restore</button>'
        . '</form>';
} else {
    $actionButtons .= '<form method="post" action="' . url('actions/residents.php?action=archive&id=' . $id) . '" class="d-inline" data-confirm="Archive this resident record? It can be restored later." data-loading>'
        . csrf_field()
        . '<button class="btn btn-danger-soft btn-sm" type="submit"><i class="bi bi-archive"></i> Archive</button>'
        . '</form>';
}
$pageActions = $actionButtons;
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<?php if ($resident['status'] === 'archived'): ?>
    <div class="alert-ui alert-warning mb-3"><i class="bi bi-archive"></i><div>This resident record is archived. It is hidden from active lists but can be restored at any time.</div></div>
<?php endif; ?>

<div class="card-ui">
    <div class="card-body-ui">
        <div class="profile-hero">
            <?php if (!empty($resident['photo'])): ?>
                <span class="avatar avatar-xl" style="display:flex"><img src="<?= e(url($resident['photo'])) ?>" alt=""></span>
            <?php else: ?>
                <span class="avatar avatar-xl" style="display:flex"><?= e(initials_from_name(full_name($resident))) ?></span>
            <?php endif; ?>
            <div class="profile-info">
                <h2><?= e(full_name($resident)) ?></h2>
                <div class="profile-meta-line">
                    <span><?= e($resident['resident_code']) ?></span>
                    <span class="dot"></span>
                    <span><?= e($resident['gender']) ?>, <?= e(age_from_dob($resident['birth_date'])) ?> years old</span>
                    <span class="dot"></span>
                    <span><?= e($resident['purok']) ?></span>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap mt-2">
                    <?php if ($resident['status'] === 'archived'): ?>
                        <span class="badge-status is-cancelled">Archived</span>
                    <?php elseif ((int) $resident['verified'] === 1): ?>
                        <span class="badge-status is-approved"><i class="bi bi-patch-check"></i> Verified</span>
                    <?php else: ?>
                        <span class="badge-status is-pending">Pending verification</span>
                    <?php endif; ?>
                    <?php if ($account): ?>
                        <span class="chip" style="background:#e8f0fe;color:#2f6fed"><i class="bi bi-person-check"></i> Online account</span>
                    <?php else: ?>
                        <span class="chip chip-neutral"><i class="bi bi-person-dash"></i> No online account</span>
                    <?php endif; ?>
                    <span class="chip chip-neutral"><i class="bi bi-telephone"></i> <?= e($resident['contact_number'] ?: 'No contact number') ?></span>
                </div>
            </div>
            <div class="text-end">
                <div class="row g-2" style="min-width:210px">
                    <div class="col-4"><div class="mini-stat" style="padding:10px"><div><strong><?= number_format($totalRequests) ?></strong><span>Requests</span></div></div></div>
                    <div class="col-4"><div class="mini-stat" style="padding:10px"><div><strong><?= number_format($openRequests) ?></strong><span>Open</span></div></div></div>
                    <div class="col-4"><div class="mini-stat" style="padding:10px"><div><strong><?= number_format($releasedRequests) ?></strong><span>Released</span></div></div></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-person-lines-fill"></i> Personal details</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <div class="info-grid">
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Full name</dt><dd><?= e(full_name($resident)) ?></dd></div>
                        <div class="detail-row"><dt>Gender</dt><dd><?= e($resident['gender']) ?></dd></div>
                        <div class="detail-row"><dt>Date of birth</dt><dd><?= e(format_date($resident['birth_date'])) ?></dd></div>
                        <div class="detail-row"><dt>Age</dt><dd><?= e(age_from_dob($resident['birth_date'])) ?> years old</dd></div>
                        <div class="detail-row"><dt>Civil status</dt><dd><?= e($resident['civil_status']) ?></dd></div>
                        <div class="detail-row"><dt>Nationality</dt><dd><?= e($resident['nationality']) ?></dd></div>
                        <div class="detail-row"><dt>Voter status</dt><dd><?= e($resident['voter_status']) ?></dd></div>
                    </dl>
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Contact number</dt><dd><?= e($resident['contact_number'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Email address</dt><dd><?= e($resident['email'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Occupation</dt><dd><?= e($resident['occupation'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Education</dt><dd><?= e($resident['education'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Purok / Sitio</dt><dd><?= e($resident['purok']) ?></dd></div>
                        <div class="detail-row"><dt>Registered</dt><dd><?= e(format_date($resident['registered_at'])) ?></dd></div>
                        <div class="detail-row"><dt>Last updated</dt><dd><?= e(format_date($resident['updated_at'])) ?></dd></div>
                    </dl>
                </div>
                <hr class="divider">
                <div class="detail-row" style="border-bottom:0"><dt><i class="bi bi-geo-alt"></i> Complete address</dt><dd style="text-align:left;font-weight:500;max-width:70%"><?= e($resident['address'] ?: '—') ?></dd></div>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-house-door"></i> Household</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <?php if ($resident['household_number']): ?>
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Household no.</dt><dd><?= e($resident['household_number']) ?></dd></div>
                        <div class="detail-row"><dt>Head of household</dt><dd><?= e($resident['household_head'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Purok</dt><dd><?= e($resident['household_purok'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Address</dt><dd style="text-align:left;max-width:60%"><?= e($resident['household_address'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Created</dt><dd><?= e(format_date($resident['household_created'])) ?></dd></div>
                    </dl>
                <?php else: ?>
                    <div class="empty-state" style="padding:26px 10px">
                        <div class="empty-icon" style="width:52px;height:52px;font-size:22px"><i class="bi bi-house"></i></div>
                        <strong>No household linked</strong>
                        <p>Edit this record and add a household number to link it.</p>
                        <a class="btn btn-soft btn-sm" href="<?= url('admin/resident_form.php?id=' . $id) ?>"><i class="bi bi-pencil"></i> Update record</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-person-badge"></i> Online account</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <?php if ($account): ?>
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Username</dt><dd><?= e($account['username']) ?></dd></div>
                        <div class="detail-row"><dt>Email</dt><dd><?= e($account['email']) ?></dd></div>
                        <div class="detail-row"><dt>Status</dt><dd><?= status_badge(ucfirst($account['status'])) ?></dd></div>
                        <div class="detail-row"><dt>Last sign-in</dt><dd><?= e(format_datetime($account['last_login_at'])) ?></dd></div>
                    </dl>
                <?php else: ?>
                    <p class="text-muted-2" style="font-size:12.5px">This resident does not have an online portal account yet.</p>
                    <?php if (is_admin()): ?>
                        <a class="btn btn-soft-blue btn-sm" href="<?= url('admin/users.php?new=1&resident_id=' . $id) ?>"><i class="bi bi-person-plus"></i> Create portal account</a>
                    <?php else: ?>
                        <span class="chip chip-neutral">Ask an administrator to create an account</span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card-ui mt-4">
    <div class="card-head">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-file-earmark-text"></i> Service request history</h2>
            <p class="card-subtitle"><?= number_format($totalRequests) ?> request<?= $totalRequests === 1 ? '' : 's' ?> on record</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table-ui">
            <thead><tr><th>Reference</th><th>Service</th><th>Purpose</th><th>Submitted</th><th>Status</th><th class="cell-actions"></th></tr></thead>
            <tbody>
                <?php if (!$requests): ?>
                    <tr><td colspan="6"><div class="table-empty"><i class="bi bi-file-earmark"></i><strong>No service requests yet</strong><span>Requests submitted by this resident will appear here.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td><span class="cell-main"><?= e($r['reference_no']) ?></span></td>
                        <td><i class="bi <?= e($r['service_icon'] ?: 'bi-file-earmark-text') ?>" style="color:#2f6fed"></i> <?= e($r['service_name']) ?></td>
                        <td><span class="cell-sub" style="margin:0"><?= e(excerpt((string) $r['purpose'], 60)) ?></span></td>
                        <td><?= e(format_date($r['submitted_at'])) ?></td>
                        <td><?= status_badge($r['status']) ?></td>
                        <td class="cell-actions"><a class="btn btn-soft btn-sm" href="<?= url('admin/request_view.php?id=' . (int) $r['id']) ?>"><i class="bi bi-eye"></i></a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-lg-6">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-chat-left-text"></i> Complaints</h2>
                </div>
            </div>
            <div class="card-body-ui py-2">
                <?php if (!$complaints): ?>
                    <div class="table-empty"><i class="bi bi-chat-square"></i><strong>No complaints filed</strong><span>Community concerns raised by this resident will appear here.</span></div>
                <?php endif; ?>
                <?php foreach ($complaints as $c): ?>
                    <div class="list-row">
                        <span class="list-icon" style="background:#fdecec;color:#c0392b"><i class="bi bi-chat-left-text"></i></span>
                        <span class="list-body">
                            <strong><?= e($c['subject']) ?></strong>
                            <p><?= e($c['reference_no']) ?> · <?= e($c['category']) ?></p>
                            <span class="list-meta"><?= status_badge($c['status']) ?><span><?= e(format_date($c['created_at'])) ?></span></span>
                        </span>
                        <a class="btn btn-soft btn-sm" href="<?= url('admin/complaint_view.php?id=' . (int) $c['id']) ?>"><i class="bi bi-chevron-right"></i></a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-diagram-3"></i> Program participation</h2>
                </div>
            </div>
            <div class="card-body-ui py-2">
                <?php if (!$programs): ?>
                    <div class="table-empty"><i class="bi bi-diagram-3"></i><strong>Not listed as a beneficiary</strong><span>Programs this resident joins will appear here.</span></div>
                <?php endif; ?>
                <?php foreach ($programs as $p): ?>
                    <div class="list-row">
                        <span class="list-icon" style="background:#e8f0fe;color:#2f6fed"><i class="bi bi-diagram-3"></i></span>
                        <span class="list-body">
                            <strong><?= e($p['title']) ?></strong>
                            <p><?= e($p['category']) ?> · <?= e($p['location'] ?: 'Barangay-wide') ?></p>
                            <span class="list-meta"><?= status_badge($p['status']) ?><span><?= e(format_date($p['start_date'], 'No date')) ?></span></span>
                        </span>
                        <a class="btn btn-soft btn-sm" href="<?= url('admin/program_view.php?id=' . (int) $p['id']) ?>"><i class="bi bi-chevron-right"></i></a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="card-ui mt-4">
    <div class="card-head">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-clock-history"></i> Record activity</h2>
        </div>
    </div>
    <div class="card-body-ui py-2">
        <?php if (!$activity): ?>
            <div class="table-empty"><i class="bi bi-clock-history"></i><strong>No activity recorded</strong><span>Changes to this record will be listed here.</span></div>
        <?php endif; ?>
        <?php foreach ($activity as $log): ?>
            <div class="activity-item">
                <span class="activity-dot"><i class="bi bi-activity"></i></span>
                <div class="flex-grow-1">
                    <div class="activity-text"><?= e($log['description'] ?: $log['action']) ?></div>
                    <div class="activity-time"><?= e(format_datetime($log['created_at'])) ?> · <?= e($log['ip_address'] ?: 'local') ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
