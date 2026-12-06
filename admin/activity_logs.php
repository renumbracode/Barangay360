<?php
/**
 * System activity log viewer (administrator only).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$q = trim((string) input('q'));
$userId = input_int('user_id');
$actionFilter = trim((string) input('action'));
$from = (string) input('from');
$to = (string) input('to');
if (!valid_date($from)) $from = '';
if (!valid_date($to)) $to = '';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(l.description LIKE ? OR l.action LIKE ? OR l.ip_address LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($userId > 0) {
    $where[] = 'l.user_id = ?';
    $params[] = $userId;
}
if ($actionFilter !== '') {
    $where[] = 'l.action = ?';
    $params[] = $actionFilter;
}
if ($from !== '') {
    $where[] = 'DATE(l.created_at) >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[] = 'DATE(l.created_at) <= ?';
    $params[] = $to;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$fromSql = ' FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id';

// CSV export of the filtered log.
if ((string) input('export') === 'csv' && !headers_sent()) {
    $filename = 'barangay360-activity-logs-' . date('Ymd-His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Timestamp', 'User', 'Role', 'Action', 'Entity', 'Entity ID', 'Description', 'IP Address']);
    $stmt = db()->prepare("SELECT l.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name, r.name AS role_name
                           $fromSql LEFT JOIN roles r ON r.id = u.role_id
                           $whereSql ORDER BY l.created_at DESC LIMIT 10000");
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $log) {
        fputcsv($out, [$log['created_at'], $log['user_name'] ?: 'System', $log['role_name'] ?: '',
            $log['action'], $log['entity_type'] ?: '', $log['entity_id'] ?: '',
            $log['description'] ?: '', $log['ip_address'] ?: '']);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;
$stmt = db()->prepare('SELECT COUNT(*)' . $fromSql . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare("SELECT l.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name, r.name AS role_name
                       $fromSql LEFT JOIN roles r ON r.id = u.role_id
                       $whereSql ORDER BY l.created_at DESC, l.id DESC
                       LIMIT $perPage OFFSET " . (int) $meta['offset']);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$logUsers = db()->query("SELECT DISTINCT u.id, u.first_name, u.last_name FROM users u
                         JOIN activity_logs l ON l.user_id = u.id ORDER BY u.first_name, u.last_name")->fetchAll();
$actions = db()->query('SELECT DISTINCT action FROM activity_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$stats = db()->query("SELECT COUNT(*) AS total_count,
                             SUM(DATE(created_at) = CURDATE()) AS today_count,
                             SUM(created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS week_count,
                             COUNT(DISTINCT user_id) AS user_count
                      FROM activity_logs")->fetch();
$failedLogins = (int) db()->query("SELECT COUNT(*) FROM login_attempts
                                   WHERE success = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();

$query = ['q' => $q, 'user_id' => $userId ?: '', 'action' => $actionFilter, 'from' => $from, 'to' => $to];
$query = array_filter($query, static fn ($v) => $v !== '');

$pageTitle = 'Activity Logs';
$pageSubtitle = 'Auditable trail of sign-ins, records changes and administrative actions.';
$activeNav = 'logs';
$breadcrumbs = [['label' => 'Activity Logs']];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . e(url('admin/activity_logs.php?' . http_build_query($query + ['export' => 'csv']))) . '"><i class="bi bi-download"></i> Export CSV</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="row g-3 mb-1">
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-navy"><i class="bi bi-list-check"></i></span><div><strong><?= number_format((int) $stats['total_count']) ?></strong><span>Total events</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-blue"><i class="bi bi-calendar-day"></i></span><div><strong><?= number_format((int) $stats['today_count']) ?></strong><span>Today</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-teal"><i class="bi bi-calendar-week"></i></span><div><strong><?= number_format((int) $stats['week_count']) ?></strong><span>Last 7 days</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-red"><i class="bi bi-shield-exclamation"></i></span><div><strong><?= number_format($failedLogins) ?></strong><span>Failed sign-ins (7d)</span></div></div></div>
</div>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-clock-history"></i> Activity trail</h2>
            <p class="card-subtitle"><?= number_format($total) ?> matching event<?= $total === 1 ? '' : 's' ?> · <?= number_format((int) $stats['user_count']) ?> users on record</p>
        </div>
        <form method="get" action="<?= url('admin/activity_logs.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search description, action or IP">
            </div>
            <div class="filter-item">
                <select class="form-select" name="user_id" aria-label="Filter by user">
                    <option value="">All users</option>
                    <?php foreach ($logUsers as $u): ?><option value="<?= (int) $u['id'] ?>" <?= selected($userId, $u['id']) ?>><?= e($u['first_name'] . ' ' . $u['last_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="action" aria-label="Filter by action">
                    <option value="">All actions</option>
                    <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= selected($actionFilter, $a) ?>><?= e($a) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item"><input type="date" class="form-control" name="from" value="<?= e($from) ?>" title="From date"></div>
            <div class="filter-item"><input type="date" class="form-control" name="to" value="<?= e($to) ?>" title="To date"></div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('admin/activity_logs.php') ?>" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table-ui">
            <thead><tr><th>Timestamp</th><th>User</th><th>Action</th><th>Description</th><th>Entity</th><th>IP address</th></tr></thead>
            <tbody>
                <?php if (!$logs): ?>
                    <tr><td colspan="6"><div class="table-empty"><i class="bi bi-clock-history"></i><strong>No activity found</strong><span>Try a wider date range or clear the filters.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td style="white-space:nowrap"><span class="cell-main"><?= e(format_datetime($log['created_at'])) ?></span><div class="cell-sub"><?= e(time_ago($log['created_at'])) ?></div></td>
                        <td>
                            <div class="cell-main"><?= e($log['user_name'] ?: 'System') ?></div>
                            <div class="cell-sub"><?= e($log['role_name'] ?: 'Automated') ?></div>
                        </td>
                        <td><span class="chip chip-neutral" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:10.5px"><?= e($log['action']) ?></span></td>
                        <td style="max-width:380px"><span style="font-size:12.5px;color:#1d2b3a"><?= e($log['description'] ?: '—') ?></span></td>
                        <td><?= e($log['entity_type'] ?: '—') ?><?php if ($log['entity_id']): ?><div class="cell-sub">#<?= (int) $log['entity_id'] ?></div><?php endif; ?></td>
                        <td><span class="cell-sub" style="margin:0;font-family:ui-monospace,SFMono-Regular,Menlo,monospace"><?= e($log['ip_address'] ?: '—') ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($meta['pages'] > 1): ?>
        <div class="table-footer"><?= pagination_html($meta, $query, 'admin/activity_logs.php') ?></div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
