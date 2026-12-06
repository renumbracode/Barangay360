<?php
/**
 * Resident: file and track community complaints.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_resident();

$user = current_user();
$residentId = (int) ($user['resident_id'] ?? 0);

if ($residentId <= 0) {
    flash('error', 'Your account is not linked to a resident record. Please contact the barangay office.');
    redirect('resident/index.php');
}

$isNew = isset($_GET['new']);
$q = trim((string) input('q'));
$status = (string) input('status');
$from = (string) input('from');
$to = (string) input('to');

$validStatuses = ['Pending', 'In Progress', 'Resolved', 'Dismissed'];
if (!in_array($status, $validStatuses, true)) $status = '';
if (!valid_date($from)) $from = '';
if (!valid_date($to)) $to = '';

$where = ['c.resident_id = ?'];
$params = [$residentId];
if ($q !== '') {
    $where[] = '(c.reference_no LIKE ? OR c.subject LIKE ? OR c.description LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($status !== '') {
    $where[] = 'c.status = ?';
    $params[] = $status;
}
if ($from !== '') {
    $where[] = 'DATE(c.created_at) >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[] = 'DATE(c.created_at) <= ?';
    $params[] = $to;
}
$whereSql = ' WHERE ' . implode(' AND ', $where);

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$stmt = db()->prepare('SELECT COUNT(*) FROM complaints c' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT c.*, CONCAT(hu.first_name, " ", hu.last_name) AS handler_name
                       FROM complaints c LEFT JOIN users hu ON hu.id = c.handled_by'
    . $whereSql . ' ORDER BY c.created_at DESC LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

$stmt = db()->prepare("SELECT COUNT(*) AS total,
                              COALESCE(SUM(status = 'Pending'), 0) AS pending,
                              COALESCE(SUM(status = 'In Progress'), 0) AS progress,
                              COALESCE(SUM(status = 'Resolved'), 0) AS resolved,
                              COALESCE(SUM(status = 'Dismissed'), 0) AS dismissed
                       FROM complaints WHERE resident_id = ?");
$stmt->execute([$residentId]);
$counts = array_map('intval', $stmt->fetch() ?: []);

$categories = ['Complaint', 'Noise', 'Sanitation', 'Peace and Order', 'Infrastructure', 'Others'];
$query = ['q' => $q, 'status' => $status, 'from' => $from, 'to' => $to];
$query = array_filter($query, static fn ($v) => $v !== '');

$pageTitle = $isNew ? 'File a Complaint' : 'Complaints';
$pageSubtitle = 'Report community concerns and follow up on their resolution.';
$activeNav = 'complaints';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => url('resident/index.php')],
    ['label' => 'Complaints', 'url' => url('resident/complaints.php')],
];
if ($isNew) {
    $breadcrumbs[] = ['label' => 'File a complaint'];
}
$pageActions = $isNew
    ? '<a class="btn btn-soft btn-sm" href="' . url('resident/complaints.php') . '"><i class="bi bi-arrow-left"></i> Back to complaints</a>'
    : '<a class="btn btn-navy btn-sm" href="' . url('resident/complaints.php?new=1') . '"><i class="bi bi-plus-lg"></i> File a complaint</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?php if ($isNew): ?>
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-ui mb-0">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-chat-left-text"></i> Tell us about your concern</h2>
                        <p class="card-subtitle">Provide as much detail as possible so the barangay can act on it quickly.</p>
                    </div>
                </div>
                <div class="card-body-ui">
                    <form method="post" action="<?= url('actions/complaints.php?action=create') ?>" data-loading>
                        <?= csrf_field() ?>
                        <div class="row g-3">
                            <div class="col-sm-8">
                                <label class="form-label" for="subject">Subject <span class="req">*</span></label>
                                <input type="text" class="form-control <?= field_error('subject') ?>" id="subject" name="subject"
                                       value="<?= e(old('subject')) ?>" maxlength="200" required placeholder="e.g. Uncollected garbage along Purok 2">
                                <?= error_message('subject') ?>
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label" for="category">Category</label>
                                <select class="form-select" id="category" name="category">
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= e($cat) ?>" <?= selected(old('category', 'Complaint'), $cat) ?>><?= e($cat) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="description">Description <span class="req">*</span></label>
                                <textarea class="form-control <?= field_error('description') ?>" id="description" name="description" rows="8" maxlength="3000" required
                                          placeholder="Describe what happened, where it happened, when, and who was involved. Include any details that can help the barangay investigate."><?= e(old('description')) ?></textarea>
                                <?= error_message('description') ?>
                                <div class="form-hint">At least 20 characters. Do not include sensitive personal information about other people.</div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-4">
                            <a class="btn btn-soft" href="<?= url('resident/complaints.php') ?>">Cancel</a>
                            <button class="btn btn-navy" type="submit"><i class="bi bi-send"></i> Submit complaint</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card-ui mb-0">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-shield-check"></i> How complaints work</h2>
                    </div>
                </div>
                <div class="card-body-ui">
                    <div class="list-row">
                        <span class="list-icon"><i class="bi bi-1-circle"></i></span>
                        <span class="list-body"><strong>Submit your concern</strong><p>Your complaint is recorded with a unique reference number.</p></span>
                    </div>
                    <div class="list-row">
                        <span class="list-icon"><i class="bi bi-2-circle"></i></span>
                        <span class="list-body"><strong>Barangay review</strong><p>Staff review the case and may contact you for more information.</p></span>
                    </div>
                    <div class="list-row">
                        <span class="list-icon"><i class="bi bi-3-circle"></i></span>
                        <span class="list-body"><strong>Resolution</strong><p>You are notified when the case is resolved or dismissed, with remarks.</p></span>
                    </div>
                    <div class="alert-ui alert-warning mt-2" style="margin-bottom:0">
                        <i class="bi bi-exclamation-triangle"></i>
                        <div>For emergencies, call local emergency hotlines or visit the barangay hall immediately instead of using this form.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3 mb-1">
        <?php
        $cards = [
            ['Pending', 'Pending', (int) ($counts['pending'] ?? 0), 'tone-amber', 'bi-hourglass-split'],
            ['In Progress', 'In progress', (int) ($counts['progress'] ?? 0), 'tone-blue', 'bi-search'],
            ['Resolved', 'Resolved', (int) ($counts['resolved'] ?? 0), 'tone-green', 'bi-check2-circle'],
            ['Dismissed', 'Dismissed', (int) ($counts['dismissed'] ?? 0), 'tone-slate', 'bi-slash-circle'],
        ];
        foreach ($cards as [$key, $label, $count, $tone, $icon]):
            ?>
            <div class="col-6 col-xl-3">
                <a class="mini-stat text-decoration-none" href="<?= url('resident/complaints.php?status=' . urlencode($key)) ?>">
                    <span class="mini-icon <?= $tone ?>"><i class="bi <?= $icon ?>"></i></span>
                    <div><strong><?= number_format($count) ?></strong><span><?= e($label) ?></span></div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card-ui">
        <div class="card-head" style="gap:14px;flex-wrap:wrap">
            <div class="card-head-left">
                <h2 class="card-title"><i class="bi bi-chat-left-text"></i> My complaints</h2>
                <p class="card-subtitle"><?= number_format($total) ?> of <?= number_format((int) ($counts['total'] ?? 0)) ?> complaint<?= (int) ($counts['total'] ?? 0) === 1 ? '' : 's' ?></p>
            </div>
            <form method="get" action="<?= url('resident/complaints.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
                <div class="search-box">
                    <i class="bi bi-search"></i>
                    <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search subject or reference">
                </div>
                <div class="filter-item">
                    <select class="form-select" name="status" aria-label="Filter by status">
                        <option value="">Any status</option>
                        <?php foreach ($validStatuses as $s): ?><option value="<?= e($s) ?>" <?= selected($status, $s) ?>><?= e($s) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-item"><input type="date" class="form-control" name="from" value="<?= e($from) ?>" title="Filed from"></div>
                <div class="filter-item"><input type="date" class="form-control" name="to" value="<?= e($to) ?>" title="Filed to"></div>
                <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
                <a class="btn btn-soft btn-sm" href="<?= url('resident/complaints.php') ?>" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table-ui">
                <thead><tr><th>Reference</th><th>Subject</th><th>Category</th><th>Filed</th><th>Status</th><th class="cell-actions">Action</th></tr></thead>
                <tbody>
                    <?php if (!$complaints): ?>
                        <tr><td colspan="6"><div class="table-empty"><i class="bi bi-chat-square"></i><strong>No complaints found</strong><span>File a complaint if you have a community concern to report.</span></div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($complaints as $c): ?>
                        <tr>
                            <td><span class="cell-main"><?= e($c['reference_no']) ?></span><div class="cell-sub"><?= e(time_ago($c['created_at'])) ?></div></td>
                            <td style="max-width:320px"><span class="cell-main"><?= e(excerpt($c['subject'], 70)) ?></span><div class="cell-sub"><?= e(excerpt($c['description'], 80)) ?></div></td>
                            <td><span class="chip chip-neutral"><?= e($c['category']) ?></span></td>
                            <td><?= e(format_date($c['created_at'])) ?></td>
                            <td><?= status_badge($c['status']) ?></td>
                            <td class="cell-actions"><a class="btn btn-soft btn-sm" href="<?= url('resident/complaint_view.php?id=' . (int) $c['id']) ?>" title="View complaint"><i class="bi bi-eye"></i></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($meta['pages'] > 1): ?>
            <div class="table-footer"><?= pagination_html($meta, $query, 'resident/complaints.php') ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
