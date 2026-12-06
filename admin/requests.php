<?php
/**
 * Service request queue with search and filtering.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$q = trim((string) input('q'));
$status = (string) input('status');
$serviceId = input_int('service_type_id');
$from = (string) input('from');
$to = (string) input('to');
$assigned = (string) input('assigned');

$validStatuses = ['Pending', 'Under Review', 'For Compliance', 'Approved', 'Rejected', 'Ready for Pickup', 'Released'];
if (!in_array($status, $validStatuses, true)) {
    $status = '';
}
if (!valid_date($from)) $from = '';
if (!valid_date($to)) $to = '';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(r.reference_no LIKE ? OR res.first_name LIKE ? OR res.last_name LIKE ? OR res.resident_code LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '') {
    $where[] = 'r.status = ?';
    $params[] = $status;
}
if ($serviceId > 0) {
    $where[] = 'r.service_type_id = ?';
    $params[] = $serviceId;
}
if ($from !== '') {
    $where[] = 'DATE(r.submitted_at) >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[] = 'DATE(r.submitted_at) <= ?';
    $params[] = $to;
}
if ($assigned === 'me') {
    $where[] = 'r.assigned_to = ?';
    $params[] = (int) current_user()['id'];
} elseif ($assigned === 'unassigned') {
    $where[] = 'r.assigned_to IS NULL';
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$fromSql = ' FROM service_requests r
             JOIN residents res ON res.id = r.resident_id
             JOIN service_types s ON s.id = r.service_type_id
             LEFT JOIN users au ON au.id = r.assigned_to';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;
$stmt = db()->prepare('SELECT COUNT(*)' . $fromSql . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT r.*, res.first_name, res.middle_name, res.last_name, res.suffix, res.resident_code,
                              res.purok, s.name AS service_name, s.icon AS service_icon,
                              CONCAT(au.first_name, " ", au.last_name) AS assigned_name'
    . $fromSql . $whereSql . '
    ORDER BY FIELD(r.status, "Pending","Under Review","For Compliance","Approved","Ready for Pickup","Released","Rejected"),
             r.submitted_at DESC
    LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$requests = $stmt->fetchAll();

$services = db()->query('SELECT id, name FROM service_types ORDER BY name')->fetchAll();
$statusCounts = [];
foreach (db()->query('SELECT status, COUNT(*) AS total FROM service_requests GROUP BY status')->fetchAll() as $row) {
    $statusCounts[$row['status']] = (int) $row['total'];
}
$totalAll = array_sum($statusCounts);

$query = ['q' => $q, 'status' => $status, 'service_type_id' => $serviceId ?: '', 'from' => $from, 'to' => $to, 'assigned' => $assigned];
$query = array_filter($query, static fn ($v) => $v !== '' && $v !== 0);

$pageTitle = 'Service Requests';
$pageSubtitle = 'Review, process and release resident certificate requests.';
$activeNav = 'requests';
$breadcrumbs = [['label' => 'Service Requests']];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('admin/reports.php') . '"><i class="bi bi-bar-chart-line"></i> Reports</a>'
    . '<a class="btn btn-navy btn-sm" href="' . url('admin/requests.php?status=Pending') . '"><i class="bi bi-inbox"></i> Pending queue</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="row g-3 mb-1">
    <?php
    $queueCards = [
        ['Pending', 'Pending', 'tone-amber', 'bi-hourglass-split'],
        ['Under Review', 'Under review', 'tone-blue', 'bi-search'],
        ['Approved', 'Approved', 'tone-green', 'bi-check2-circle'],
        ['Ready for Pickup', 'Ready for pickup', 'tone-teal', 'bi-bag-check'],
    ];
    foreach ($queueCards as [$key, $label, $tone, $icon]):
        $count = $statusCounts[$key] ?? 0;
        ?>
        <div class="col-6 col-xl-3">
            <a class="mini-stat text-decoration-none" href="<?= url('admin/requests.php?status=' . urlencode($key)) ?>">
                <span class="mini-icon <?= $tone ?>"><i class="bi <?= $icon ?>"></i></span>
                <div><strong><?= number_format($count) ?></strong><span><?= e($label) ?></span></div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-inbox"></i> Request queue</h2>
            <p class="card-subtitle"><?= number_format($total) ?> of <?= number_format($totalAll) ?> requests</p>
        </div>
        <form method="get" action="<?= url('admin/requests.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search reference or resident">
            </div>
            <div class="filter-item">
                <select class="form-select" name="status" aria-label="Filter by status">
                    <option value="">Any status</option>
                    <?php foreach ($validStatuses as $s): ?><option value="<?= e($s) ?>" <?= selected($status, $s) ?>><?= e($s) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="service_type_id" aria-label="Filter by service">
                    <option value="">All services</option>
                    <?php foreach ($services as $svc): ?><option value="<?= (int) $svc['id'] ?>" <?= selected($serviceId, $svc['id']) ?>><?= e($svc['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="assigned" aria-label="Filter by assignment">
                    <option value="">Any assignment</option>
                    <option value="me" <?= selected($assigned, 'me') ?>>Assigned to me</option>
                    <option value="unassigned" <?= selected($assigned, 'unassigned') ?>>Unassigned</option>
                </select>
            </div>
            <div class="filter-item"><input type="date" class="form-control" name="from" value="<?= e($from) ?>" title="Submitted from"></div>
            <div class="filter-item"><input type="date" class="form-control" name="to" value="<?= e($to) ?>" title="Submitted to"></div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('admin/requests.php') ?>" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table-ui">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Resident</th>
                    <th>Service</th>
                    <th>Submitted</th>
                    <th>Assigned to</th>
                    <th>Status</th>
                    <th class="cell-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$requests): ?>
                    <tr><td colspan="7"><div class="table-empty"><i class="bi bi-inbox"></i><strong>No requests found</strong><span>Try adjusting your filters to see more results.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($r['reference_no']) ?></span>
                            <div class="cell-sub"><a href="<?= url('admin/requests.php?status=' . urlencode($r['status'])) ?>"><?= e($r['status']) ?></a></div>
                        </td>
                        <td>
                            <div class="cell-person">
                                <span class="avatar avatar-sm"><?= e(initials_from_name(full_name($r))) ?></span>
                                <div>
                                    <div class="cell-main"><?= e(full_name($r)) ?></div>
                                    <div class="cell-sub"><?= e($r['resident_code']) ?> · <?= e($r['purok']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><i class="bi <?= e($r['service_icon'] ?: 'bi-file-earmark-text') ?>" style="color:#2f6fed"></i> <?= e($r['service_name']) ?></td>
                        <td><?= e(format_date($r['submitted_at'])) ?><div class="cell-sub"><?= e(time_ago($r['submitted_at'])) ?></div></td>
                        <td><?= e($r['assigned_name'] ?: '—') ?></td>
                        <td><?= status_badge($r['status']) ?></td>
                        <td class="cell-actions">
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/request_view.php?id=' . (int) $r['id']) ?>" title="Open request"><i class="bi bi-eye"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($meta['pages'] > 1): ?>
        <div class="table-footer"><?= pagination_html($meta, $query, 'admin/requests.php') ?></div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
