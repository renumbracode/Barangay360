<?php
/**
 * Resident: list and filter my service requests.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_resident();

$user = current_user();
$residentId = (int) ($user['resident_id'] ?? 0);

if ($residentId <= 0) {
    flash('error', 'Your account is not linked to a resident record. Please contact the barangay office.');
    redirect('resident/index.php');
}

$q = trim((string) input('q'));
$status = (string) input('status');
$serviceId = input_int('service_type_id');
$from = (string) input('from');
$to = (string) input('to');

$validStatuses = ['Pending', 'Under Review', 'For Compliance', 'Approved', 'Rejected', 'Ready for Pickup', 'Released'];
if ($status !== 'active' && !in_array($status, $validStatuses, true)) {
    $status = '';
}
if (!valid_date($from)) $from = '';
if (!valid_date($to)) $to = '';

$where = ['r.resident_id = ?'];
$params = [$residentId];

if ($q !== '') {
    $where[] = '(r.reference_no LIKE ? OR s.name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like);
}
if ($status === 'active') {
    $where[] = "r.status IN ('Pending','Under Review','For Compliance')";
} elseif ($status !== '') {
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

$whereSql = ' WHERE ' . implode(' AND ', $where);
$fromSql = ' FROM service_requests r JOIN service_types s ON s.id = r.service_type_id';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$stmt = db()->prepare('SELECT COUNT(*)' . $fromSql . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT r.*, s.name AS service_name, s.icon AS service_icon
    ' . $fromSql . $whereSql . '
    ORDER BY r.submitted_at DESC
    LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$requests = $stmt->fetchAll();

$stmt = db()->prepare("SELECT COUNT(*) AS total,
                              COALESCE(SUM(status = 'Pending'), 0) AS pending,
                              COALESCE(SUM(status = 'Under Review'), 0) AS review,
                              COALESCE(SUM(status = 'Ready for Pickup'), 0) AS ready,
                              COALESCE(SUM(status = 'Released'), 0) AS released,
                              COALESCE(SUM(status IN ('Pending','Under Review','For Compliance')), 0) AS active
                       FROM service_requests WHERE resident_id = ?");
$stmt->execute([$residentId]);
$counts = array_map('intval', $stmt->fetch() ?: []);

$services = db()->query('SELECT id, name FROM service_types ORDER BY name')->fetchAll();

$query = ['q' => $q, 'status' => $status, 'service_type_id' => $serviceId ?: '', 'from' => $from, 'to' => $to];
$query = array_filter($query, static fn ($v) => $v !== '' && $v !== 0);

$pageTitle = 'My Requests';
$pageSubtitle = 'Follow every request from submission to release.';
$activeNav = 'requests';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => url('resident/index.php')],
    ['label' => 'My Requests'],
];
$pageActions = '<a class="btn btn-navy btn-sm" href="' . url('resident/request_new.php') . '"><i class="bi bi-file-earmark-plus"></i> New request</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-1">
    <?php
    $cards = [
        ['active', 'Active', (int) ($counts['active'] ?? 0), 'tone-amber', 'bi-hourglass-split'],
        ['Under Review', 'Under review', (int) ($counts['review'] ?? 0), 'tone-blue', 'bi-search'],
        ['Ready for Pickup', 'Ready for pickup', (int) ($counts['ready'] ?? 0), 'tone-teal', 'bi-bag-check'],
        ['Released', 'Released', (int) ($counts['released'] ?? 0), 'tone-green', 'bi-award'],
    ];
    foreach ($cards as [$key, $label, $count, $tone, $icon]):
        ?>
        <div class="col-6 col-xl-3">
            <a class="mini-stat text-decoration-none" href="<?= url('resident/requests.php?status=' . urlencode($key)) ?>">
                <span class="mini-icon <?= $tone ?>"><i class="bi <?= $icon ?>"></i></span>
                <div><strong><?= number_format($count) ?></strong><span><?= e($label) ?></span></div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-files"></i> Request history</h2>
            <p class="card-subtitle"><?= number_format($total) ?> of <?= number_format((int) ($counts['total'] ?? 0)) ?> requests</p>
        </div>
        <form method="get" action="<?= url('resident/requests.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search reference or service">
            </div>
            <div class="filter-item">
                <select class="form-select" name="status" aria-label="Filter by status">
                    <option value="">Any status</option>
                    <option value="active" <?= selected($status, 'active') ?>>Active requests</option>
                    <?php foreach ($validStatuses as $s): ?><option value="<?= e($s) ?>" <?= selected($status, $s) ?>><?= e($s) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="service_type_id" aria-label="Filter by service">
                    <option value="">All services</option>
                    <?php foreach ($services as $svc): ?><option value="<?= (int) $svc['id'] ?>" <?= selected($serviceId, $svc['id']) ?>><?= e($svc['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item"><input type="date" class="form-control" name="from" value="<?= e($from) ?>" title="Submitted from"></div>
            <div class="filter-item"><input type="date" class="form-control" name="to" value="<?= e($to) ?>" title="Submitted to"></div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('resident/requests.php') ?>" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table-ui">
            <thead>
                <tr><th>Reference</th><th>Service</th><th>Purpose</th><th>Submitted</th><th>Status</th><th class="cell-actions">Actions</th></tr>
            </thead>
            <tbody>
                <?php if (!$requests): ?>
                    <tr><td colspan="6"><div class="table-empty"><i class="bi bi-file-earmark-text"></i><strong>No requests found</strong><span>Adjust your filters or submit a new request to get started.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($r['reference_no']) ?></span>
                            <div class="cell-sub"><?= e(time_ago($r['submitted_at'])) ?></div>
                        </td>
                        <td><i class="bi <?= e($r['service_icon'] ?: 'bi-file-earmark-text') ?>" style="color:#2f6fed"></i> <?= e($r['service_name']) ?></td>
                        <td style="max-width:280px"><span class="cell-sub" style="font-size:12.5px"><?= e(excerpt((string) $r['purpose'], 90)) ?></span></td>
                        <td><?= e(format_date($r['submitted_at'])) ?></td>
                        <td><?= status_badge($r['status']) ?></td>
                        <td class="cell-actions">
                            <a class="btn btn-soft btn-sm" href="<?= url('resident/request_view.php?id=' . (int) $r['id']) ?>" title="View request"><i class="bi bi-eye"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($meta['pages'] > 1): ?>
        <div class="table-footer"><?= pagination_html($meta, $query, 'resident/requests.php') ?></div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
