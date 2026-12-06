<?php
/**
 * Complaint queue with search, filters and status counters.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$q = trim((string) input('q'));
$status = (string) input('status');
$category = trim((string) input('category'));
$from = (string) input('from');
$to = (string) input('to');

$statuses = ['Pending', 'In Progress', 'Resolved', 'Dismissed'];
if (!in_array($status, $statuses, true)) $status = '';
if (!valid_date($from)) $from = '';
if (!valid_date($to)) $to = '';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(c.reference_no LIKE ? OR c.subject LIKE ? OR c.description LIKE ? OR res.first_name LIKE ? OR res.last_name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($status !== '') {
    $where[] = 'c.status = ?';
    $params[] = $status;
}
if ($category !== '') {
    $where[] = 'c.category = ?';
    $params[] = $category;
}
if ($from !== '') {
    $where[] = 'DATE(c.created_at) >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[] = 'DATE(c.created_at) <= ?';
    $params[] = $to;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$fromSql = ' FROM complaints c
             JOIN residents res ON res.id = c.resident_id
             LEFT JOIN users hu ON hu.id = c.handled_by';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;
$stmt = db()->prepare('SELECT COUNT(*)' . $fromSql . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT c.*, res.first_name, res.middle_name, res.last_name, res.suffix,
                              res.resident_code, res.purok,
                              CONCAT(hu.first_name, " ", hu.last_name) AS handler_name'
    . $fromSql . $whereSql . '
    ORDER BY FIELD(c.status, "Pending","In Progress","Resolved","Dismissed"), c.created_at DESC
    LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

$statusCounts = [];
foreach (db()->query('SELECT status, COUNT(*) AS total FROM complaints GROUP BY status')->fetchAll() as $row) {
    $statusCounts[$row['status']] = (int) $row['total'];
}
$totalAll = array_sum($statusCounts);
$categories = db()->query('SELECT DISTINCT category FROM complaints ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);

$query = ['q' => $q, 'status' => $status, 'category' => $category, 'from' => $from, 'to' => $to];
$query = array_filter($query, static fn ($v) => $v !== '');

$pageTitle = 'Complaints';
$pageSubtitle = 'Receive, investigate and resolve community concerns.';
$activeNav = 'complaints';
$breadcrumbs = [['label' => 'Complaints']];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('admin/reports.php') . '"><i class="bi bi-bar-chart-line"></i> Reports</a>'
    . '<a class="btn btn-navy btn-sm" href="' . url('admin/complaints.php?status=Pending') . '"><i class="bi bi-inbox"></i> Pending queue</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="row g-3 mb-1">
    <?php
    $cards = [
        ['Pending', 'Pending', 'tone-amber', 'bi-hourglass-split'],
        ['In Progress', 'In progress', 'tone-blue', 'bi-search'],
        ['Resolved', 'Resolved', 'tone-green', 'bi-check2-circle'],
        ['Dismissed', 'Dismissed', 'tone-slate', 'bi-slash-circle'],
    ];
    foreach ($cards as [$key, $label, $tone, $icon]):
        $count = $statusCounts[$key] ?? 0;
        ?>
        <div class="col-6 col-xl-3">
            <a class="mini-stat text-decoration-none" href="<?= url('admin/complaints.php?status=' . urlencode($key)) ?>">
                <span class="mini-icon <?= $tone ?>"><i class="bi <?= $icon ?>"></i></span>
                <div><strong><?= number_format($count) ?></strong><span><?= e($label) ?></span></div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-chat-left-text"></i> Complaint register</h2>
            <p class="card-subtitle"><?= number_format($total) ?> of <?= number_format($totalAll) ?> complaints</p>
        </div>
        <form method="get" action="<?= url('admin/complaints.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search reference, subject or resident">
            </div>
            <div class="filter-item">
                <select class="form-select" name="status" aria-label="Filter by status">
                    <option value="">Any status</option>
                    <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= selected($status, $s) ?>><?= e($s) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="category" aria-label="Filter by category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>" <?= selected($category, $c) ?>><?= e($c) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item"><input type="date" class="form-control" name="from" value="<?= e($from) ?>" title="Filed from"></div>
            <div class="filter-item"><input type="date" class="form-control" name="to" value="<?= e($to) ?>" title="Filed to"></div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('admin/complaints.php') ?>" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table-ui">
            <thead><tr><th>Reference</th><th>Resident</th><th>Subject</th><th>Filed</th><th>Handled by</th><th>Status</th><th class="cell-actions">Actions</th></tr></thead>
            <tbody>
                <?php if (!$complaints): ?>
                    <tr><td colspan="7"><div class="table-empty"><i class="bi bi-chat-square"></i><strong>No complaints found</strong><span>Try adjusting the filters or check back later.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($complaints as $c): ?>
                    <tr>
                        <td>
                            <span class="cell-main"><?= e($c['reference_no']) ?></span>
                            <div class="cell-sub"><span class="chip chip-neutral" style="font-size:10px"><?= e($c['category']) ?></span></div>
                        </td>
                        <td>
                            <div class="cell-person">
                                <span class="avatar avatar-sm"><?= e(initials_from_name(full_name($c))) ?></span>
                                <div>
                                    <div class="cell-main"><?= e(full_name($c)) ?></div>
                                    <div class="cell-sub"><?= e($c['resident_code']) ?> · <?= e($c['purok']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td style="max-width:320px"><span class="cell-main"><?= e(excerpt($c['subject'], 64)) ?></span><div class="cell-sub"><?= e(excerpt($c['description'], 78)) ?></div></td>
                        <td><?= e(format_date($c['created_at'])) ?><div class="cell-sub"><?= e(time_ago($c['created_at'])) ?></div></td>
                        <td><?= e($c['handler_name'] ?: '—') ?></td>
                        <td><?= status_badge($c['status']) ?></td>
                        <td class="cell-actions">
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/complaint_view.php?id=' . (int) $c['id']) ?>" title="Open complaint"><i class="bi bi-eye"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($meta['pages'] > 1): ?>
        <div class="table-footer"><?= pagination_html($meta, $query, 'admin/complaints.php') ?></div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
