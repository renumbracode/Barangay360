<?php
/**
 * Administrative dashboard.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$user = current_user();

$totalResidents = 0;
$maleResidents = 0;
$femaleResidents = 0;
$verifiedResidents = 0;
$pendingRequests = 0;
$reviewRequests = 0;
$approvedRequests = 0;
$releasedRequests = 0;
$ongoingPrograms = 0;
$completedPrograms = 0;
$openComplaints = 0;
$totalRequests = 0;

$monthlyLabels = [];
$monthlyCounts = [];
$purokLabels = [];
$purokCounts = [];
$ageLabels = ['0–17', '18–24', '25–34', '35–44', '45–54', '55–64', '65+'];
$ageCounts = array_fill(0, 7, 0);
$recentResidents = [];
$recentRequests = [];
$recentActivity = [];
$upcomingPrograms = [];
$latestAnnouncements = [];

try {
    $totalResidents = (int) db()->query("SELECT COUNT(*) FROM residents WHERE status = 'active'")->fetchColumn();
    $maleResidents = (int) db()->query("SELECT COUNT(*) FROM residents WHERE status = 'active' AND gender = 'Male'")->fetchColumn();
    $femaleResidents = (int) db()->query("SELECT COUNT(*) FROM residents WHERE status = 'active' AND gender = 'Female'")->fetchColumn();
    $verifiedResidents = (int) db()->query("SELECT COUNT(*) FROM residents WHERE status = 'active' AND verified = 1")->fetchColumn();
    $totalRequests = (int) db()->query('SELECT COUNT(*) FROM service_requests')->fetchColumn();
    $pendingRequests = (int) db()->query("SELECT COUNT(*) FROM service_requests WHERE status = 'Pending'")->fetchColumn();
    $reviewRequests = (int) db()->query("SELECT COUNT(*) FROM service_requests WHERE status IN ('Under Review','For Compliance')")->fetchColumn();
    $approvedRequests = (int) db()->query("SELECT COUNT(*) FROM service_requests WHERE status IN ('Approved','Ready for Pickup','Released')")->fetchColumn();
    $releasedRequests = (int) db()->query("SELECT COUNT(*) FROM service_requests WHERE status = 'Released'")->fetchColumn();
    $ongoingPrograms = (int) db()->query("SELECT COUNT(*) FROM programs WHERE status = 'Ongoing'")->fetchColumn();
    $completedPrograms = (int) db()->query("SELECT COUNT(*) FROM programs WHERE status = 'Completed'")->fetchColumn();
    $openComplaints = (int) db()->query("SELECT COUNT(*) FROM complaints WHERE status IN ('Pending','In Progress')")->fetchColumn();

    // Monthly requests - last 6 months including the current one.
    for ($i = 5; $i >= 0; $i--) {
        $monthlyLabels[] = date('M Y', strtotime('-' . $i . ' months'));
    }
    $monthlyCounts = array_fill(0, 6, 0);
    $stmt = db()->query("SELECT DATE_FORMAT(submitted_at, '%Y-%m') AS ym, COUNT(*) AS total
                         FROM service_requests
                         WHERE submitted_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                         GROUP BY ym");
    $byMonth = [];
    foreach ($stmt->fetchAll() as $row) {
        $byMonth[$row['ym']] = (int) $row['total'];
    }
    for ($i = 5; $i >= 0; $i--) {
        $key = date('Y-m', strtotime('-' . $i . ' months'));
        $monthlyCounts[5 - $i] = $byMonth[$key] ?? 0;
    }

    // Population per purok.
    $stmt = db()->query("SELECT purok, COUNT(*) AS total FROM residents
                         WHERE status = 'active' GROUP BY purok ORDER BY total DESC LIMIT 8");
    foreach ($stmt->fetchAll() as $row) {
        $purokLabels[] = $row['purok'];
        $purokCounts[] = (int) $row['total'];
    }

    // Age distribution.
    $ageRows = db()->query("SELECT CASE
            WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) < 18 THEN 0
            WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 18 AND 24 THEN 1
            WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 25 AND 34 THEN 2
            WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 35 AND 44 THEN 3
            WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 45 AND 54 THEN 4
            WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 55 AND 64 THEN 5
            ELSE 6 END AS bucket, COUNT(*) AS total
        FROM residents WHERE status = 'active' GROUP BY bucket")->fetchAll();
    foreach ($ageRows as $row) {
        $index = (int) $row['bucket'];
        if (isset($ageCounts[$index])) {
            $ageCounts[$index] = (int) $row['total'];
        }
    }

    $recentResidents = db()->query("SELECT * FROM residents WHERE status = 'active' ORDER BY registered_at DESC, id DESC LIMIT 5")->fetchAll();
    $recentRequests = db()->query("SELECT r.*, s.name AS service_name, CONCAT(res.first_name, ' ', res.last_name) AS resident_name
                                   FROM service_requests r
                                   JOIN service_types s ON s.id = r.service_type_id
                                   JOIN residents res ON res.id = r.resident_id
                                   ORDER BY r.submitted_at DESC LIMIT 6")->fetchAll();
    $recentActivity = db()->query("SELECT l.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name
                                   FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
                                   ORDER BY l.created_at DESC LIMIT 7")->fetchAll();
    $upcomingPrograms = db()->query("SELECT * FROM programs
                                     WHERE status IN ('Planned','Ongoing')
                                     ORDER BY COALESCE(start_date, '9999-12-31') ASC LIMIT 4")->fetchAll();
    $latestAnnouncements = db()->query("SELECT * FROM announcements WHERE is_published = 1 ORDER BY published_at DESC LIMIT 3")->fetchAll();
} catch (Throwable $e) {
    error_log('[Barangay360] Dashboard query failed: ' . $e->getMessage());
}

$pageTitle = 'Dashboard';
$pageSubtitle = 'A live overview of residents, services and community programs.';
$activeNav = 'dashboard';
$breadcrumbs = [['label' => 'Dashboard']];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('admin/reports.php') . '"><i class="bi bi-bar-chart-line"></i> Reports</a>'
    . '<a class="btn btn-navy btn-sm" href="' . url('admin/residents.php?new=1') . '"><i class="bi bi-person-plus"></i> Add resident</a>';

$monthlyLabelsJson = json_encode($monthlyLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$monthlyCountsJson = json_encode($monthlyCounts);
$ageLabelsJson = json_encode($ageLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$ageCountsJson = json_encode($ageCounts);
$purokLabelsJson = json_encode($purokLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$purokCountsJson = json_encode($purokCounts);

$pageScripts = '<script src="' . asset('vendor/chartjs/chart.umd.min.js') . '"></script>' . <<<HTML
<script>
(function () {
    const navy = '#14406b', blue = '#2f6fed', light = '#8ab6ff', green = '#12805c', amber = '#d9a441';
    Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
    Chart.defaults.font.size = 11;
    Chart.defaults.color = '#5b6b80';

    const monthly = document.getElementById('monthlyChart');
    if (monthly) {
        new Chart(monthly, {
            type: 'line',
            data: {
                labels: {$monthlyLabelsJson},
                datasets: [{
                    label: 'Requests submitted',
                    data: {$monthlyCountsJson},
                    borderColor: blue,
                    backgroundColor: 'rgba(47,111,237,.10)',
                    fill: true,
                    tension: .38,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: blue,
                    pointBorderWidth: 2,
                    pointRadius: 4
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f7' } }, x: { grid: { display: false } } }
            }
        });
    }

    const age = document.getElementById('ageChart');
    if (age) {
        new Chart(age, {
            type: 'doughnut',
            data: {
                labels: {$ageLabelsJson},
                datasets: [{
                    data: {$ageCountsJson},
                    backgroundColor: ['#8ab6ff','#2f6fed','#14406b','#12805c','#d9a441','#8b6bd9','#94a3b8'],
                    borderWidth: 2, borderColor: '#fff'
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false, cutout: '62%',
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 9, boxHeight: 9, usePointStyle: true, pointStyle: 'circle', padding: 12 } } }
            }
        });
    }

    const purok = document.getElementById('purokChart');
    if (purok) {
        new Chart(purok, {
            type: 'bar',
            data: {
                labels: {$purokLabelsJson},
                datasets: [{
                    label: 'Residents',
                    data: {$purokCountsJson},
                    backgroundColor: 'rgba(20,64,107,.82)',
                    borderRadius: 6,
                    maxBarThickness: 34
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f7' } }, x: { grid: { display: false } } }
            }
        });
    }
})();
</script>
HTML;

require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="hero-strip">
    <div>
        <h2>Welcome back, <?= e($user['first_name']) ?>.</h2>
        <p>There <?= ($pendingRequests + $reviewRequests) === 1 ? 'is 1 request' : 'are ' . number_format($pendingRequests + $reviewRequests) . ' requests' ?> waiting for review today, and <?= number_format($openComplaints) ?> open complaint<?= $openComplaints === 1 ? '' : 's' ?> to follow up.</p>
    </div>
    <div class="hero-strip-actions">
        <a class="btn btn-accent btn-sm" href="<?= url('admin/requests.php?status=Pending') ?>"><i class="bi bi-inbox"></i> Review requests</a>
        <a class="btn btn-light-navy btn-sm" href="<?= url('admin/complaints.php') ?>"><i class="bi bi-chat-left-text"></i> Complaints</a>
    </div>
</div>

<div class="stat-grid cols-6">
    <a class="stat-card" href="<?= url('admin/residents.php') ?>">
        <span class="stat-icon tone-navy"><i class="bi bi-people"></i></span>
        <div class="stat-meta">
            <span class="stat-label">Total Residents</span>
            <span class="stat-value"><?= number_format($totalResidents) ?></span>
            <span class="stat-foot"><i class="bi bi-gender-male"></i> <?= number_format($maleResidents) ?> male · <i class="bi bi-gender-female"></i> <?= number_format($femaleResidents) ?> female</span>
        </div>
    </a>
    <a class="stat-card" href="<?= url('admin/requests.php?status=Pending') ?>">
        <span class="stat-icon tone-amber"><i class="bi bi-hourglass-split"></i></span>
        <div class="stat-meta">
            <span class="stat-label">Pending Requests</span>
            <span class="stat-value"><?= number_format($pendingRequests) ?></span>
            <span class="stat-foot"><i class="bi bi-search"></i> <?= number_format($reviewRequests) ?> under review</span>
        </div>
    </a>
    <a class="stat-card" href="<?= url('admin/requests.php?status=Approved') ?>">
        <span class="stat-icon tone-green"><i class="bi bi-check2-circle"></i></span>
        <div class="stat-meta">
            <span class="stat-label">Approved / Released</span>
            <span class="stat-value"><?= number_format($approvedRequests) ?></span>
            <span class="stat-foot"><i class="bi bi-box-seam"></i> <?= number_format($releasedRequests) ?> released</span>
        </div>
    </a>
    <a class="stat-card" href="<?= url('admin/programs.php?status=Ongoing') ?>">
        <span class="stat-icon tone-blue"><i class="bi bi-diagram-3"></i></span>
        <div class="stat-meta">
            <span class="stat-label">Ongoing Programs</span>
            <span class="stat-value"><?= number_format($ongoingPrograms) ?></span>
            <span class="stat-foot"><i class="bi bi-check2-all"></i> <?= number_format($completedPrograms) ?> completed</span>
        </div>
    </a>
    <a class="stat-card" href="<?= url('admin/programs.php?status=Completed') ?>">
        <span class="stat-icon tone-teal"><i class="bi bi-flag"></i></span>
        <div class="stat-meta">
            <span class="stat-label">Completed Projects</span>
            <span class="stat-value"><?= number_format($completedPrograms) ?></span>
            <span class="stat-foot"><i class="bi bi-people"></i> Community impact</span>
        </div>
    </a>
    <a class="stat-card" href="<?= url('admin/complaints.php') ?>">
        <span class="stat-icon tone-red"><i class="bi bi-chat-left-text"></i></span>
        <div class="stat-meta">
            <span class="stat-label">Open Complaints</span>
            <span class="stat-value"><?= number_format($openComplaints) ?></span>
            <span class="stat-foot"><i class="bi bi-shield-check"></i> <?= number_format($verifiedResidents) ?> verified residents</span>
        </div>
    </a>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-graph-up"></i> Service requests trend</h2>
                    <p class="card-subtitle">Requests submitted over the last six months</p>
                </div>
                <span class="chip chip-neutral"><?= number_format($totalRequests) ?> all time</span>
            </div>
            <div class="card-body-ui">
                <div class="chart-box"><canvas id="monthlyChart"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-pie-chart"></i> Age distribution</h2>
                    <p class="card-subtitle">Active residents by age group</p>
                </div>
            </div>
            <div class="card-body-ui">
                <div class="chart-box"><canvas id="ageChart"></canvas></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-inbox"></i> Recent service requests</h2>
                    <p class="card-subtitle">The latest submissions from residents</p>
                </div>
                <a class="btn btn-soft btn-sm" href="<?= url('admin/requests.php') ?>">View all <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="table-responsive">
                <table class="table-ui">
                    <thead>
                        <tr><th>Reference</th><th>Resident</th><th>Service</th><th>Status</th><th class="cell-actions">Action</th></tr>
                    </thead>
                    <tbody>
                        <?php if (!$recentRequests): ?>
                            <tr><td colspan="5"><div class="table-empty"><i class="bi bi-inbox"></i><strong>No requests yet</strong><span>New requests will appear here.</span></div></td></tr>
                        <?php endif; ?>
                        <?php foreach ($recentRequests as $r): ?>
                            <tr>
                                <td><span class="cell-main"><?= e($r['reference_no']) ?></span><div class="cell-sub"><?= e(time_ago($r['submitted_at'])) ?></div></td>
                                <td><span class="cell-main"><?= e($r['resident_name']) ?></span></td>
                                <td><?= e($r['service_name']) ?></td>
                                <td><?= status_badge($r['status']) ?></td>
                                <td class="cell-actions"><a class="btn btn-soft btn-sm" href="<?= url('admin/request_view.php?id=' . (int) $r['id']) ?>"><i class="bi bi-eye"></i></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-person-plus"></i> Recent registrations</h2>
                    <p class="card-subtitle">Newest resident records</p>
                </div>
                <a class="btn btn-soft btn-sm" href="<?= url('admin/residents.php') ?>">All residents</a>
            </div>
            <div class="card-body-ui py-2">
                <?php if (!$recentResidents): ?>
                    <div class="table-empty"><i class="bi bi-people"></i><strong>No residents yet</strong><span>Add the first resident record.</span></div>
                <?php endif; ?>
                <?php foreach ($recentResidents as $res): ?>
                    <div class="list-row">
                        <span class="avatar" style="width:38px;height:38px;font-size:11px"><?= e(initials_from_name(full_name($res))) ?></span>
                        <span class="list-body">
                            <strong><?= e(full_name($res)) ?></strong>
                            <p><?= e($res['purok']) ?> · <?= e(age_from_dob($res['birth_date'])) ?> years old</p>
                            <span class="list-meta">
                                <span><?= e($res['resident_code']) ?></span>
                                <?php if ((int) $res['verified'] === 1): ?><span class="chip" style="background:#e2f6ee;color:#12805c;font-size:10px">Verified</span><?php else: ?><span class="chip" style="background:#fef4d8;color:#a16207;font-size:10px">Unverified</span><?php endif; ?>
                            </span>
                        </span>
                        <a class="btn btn-soft btn-sm" href="<?= url('admin/resident_view.php?id=' . (int) $res['id']) ?>"><i class="bi bi-chevron-right"></i></a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-5">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-geo-alt"></i> Residents per purok</h2>
                    <p class="card-subtitle">Population distribution by purok/sitio</p>
                </div>
            </div>
            <div class="card-body-ui">
                <div class="chart-box sm"><canvas id="purokChart"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-megaphone"></i> Latest announcements</h2>
                </div>
                <a class="btn btn-soft btn-sm" href="<?= url('admin/announcements.php') ?>">Manage</a>
            </div>
            <div class="card-body-ui py-2">
                <?php if (!$latestAnnouncements): ?>
                    <div class="table-empty"><i class="bi bi-megaphone"></i><strong>No announcements</strong><span>Publish community updates here.</span></div>
                <?php endif; ?>
                <?php foreach ($latestAnnouncements as $a): ?>
                    <div class="list-row">
                        <span class="list-icon"><i class="bi bi-megaphone"></i></span>
                        <span class="list-body">
                            <strong><?= e($a['title']) ?></strong>
                            <p><?= e(excerpt((string) $a['content'], 90)) ?></p>
                            <span class="list-meta"><span><?= e($a['category']) ?></span><span>·</span><span><?= e(format_date($a['published_at'])) ?></span></span>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-xl-3">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-calendar-event"></i> Upcoming</h2>
                </div>
            </div>
            <div class="card-body-ui py-2">
                <?php if (!$upcomingPrograms): ?>
                    <div class="table-empty"><i class="bi bi-calendar"></i><strong>No upcoming programs</strong><span>Plan a new community project.</span></div>
                <?php endif; ?>
                <?php foreach ($upcomingPrograms as $p): ?>
                    <div class="list-row">
                        <span class="list-icon" style="background:#e8f0fe;color:#2f6fed"><i class="bi bi-calendar2-week"></i></span>
                        <span class="list-body">
                            <strong><?= e($p['title']) ?></strong>
                            <p><?= e($p['location'] ?: 'Barangay-wide') ?></p>
                            <span class="list-meta"><span><?= e(format_date($p['start_date'], 'To be scheduled')) ?></span><span>·</span><span><?= e($p['status']) ?></span></span>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="card-ui mt-4">
    <div class="card-head">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-clock-history"></i> Recent system activity</h2>
            <p class="card-subtitle">A transparent record of staff actions</p>
        </div>
        <?php if (is_admin()): ?>
            <a class="btn btn-soft btn-sm" href="<?= url('admin/activity_logs.php') ?>">Open activity logs</a>
        <?php endif; ?>
    </div>
    <div class="card-body-ui py-2">
        <?php if (!$recentActivity): ?>
            <div class="table-empty"><i class="bi bi-clock-history"></i><strong>No activity recorded yet</strong><span>Actions across the system will be listed here.</span></div>
        <?php endif; ?>
        <?php foreach ($recentActivity as $log): ?>
            <div class="activity-item">
                <span class="activity-dot"><i class="bi bi-activity"></i></span>
                <div class="flex-grow-1">
                    <div class="activity-text"><strong><?= e($log['user_name'] ?: 'System') ?></strong> — <?= e($log['description'] ?: $log['action']) ?></div>
                    <div class="activity-time"><?= e(format_datetime($log['created_at'])) ?> · <?= e($log['action']) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
