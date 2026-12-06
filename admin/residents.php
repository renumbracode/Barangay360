<?php
/**
 * Resident records list with search, filters and pagination.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles(['admin', 'staff']);

$q = trim((string) input('q'));
$purok = trim((string) input('purok'));
$gender = (string) input('gender');
$voter = (string) input('voter');
$verified = (string) input('verified');
$status = (string) input('status', 'active');
if (!in_array($status, ['active', 'archived', 'all'], true)) {
    $status = 'active';
}

$where = [];
$params = [];
if ($status !== 'all') {
    $where[] = 'r.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(r.first_name LIKE ? OR r.middle_name LIKE ? OR r.last_name LIKE ? OR r.resident_code LIKE ? OR r.email LIKE ? OR r.contact_number LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($purok !== '') {
    $where[] = 'r.purok = ?';
    $params[] = $purok;
}
if (in_array($gender, ['Male', 'Female'], true)) {
    $where[] = 'r.gender = ?';
    $params[] = $gender;
}
if (in_array($voter, ['Registered', 'Not Registered'], true)) {
    $where[] = 'r.voter_status = ?';
    $params[] = $voter;
}
if ($verified === '1' || $verified === '0') {
    $where[] = 'r.verified = ?';
    $params[] = (int) $verified;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$stmt = db()->prepare('SELECT COUNT(*) FROM residents r' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT r.*, h.household_number FROM residents r
                       LEFT JOIN households h ON h.id = r.household_id' . $whereSql . '
                       ORDER BY r.last_name, r.first_name
                       LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$puroks = db()->query('SELECT DISTINCT purok FROM residents ORDER BY purok')->fetchAll(PDO::FETCH_COLUMN);

$stats = db()->query("SELECT
    SUM(status = 'active') AS active_count,
    SUM(status = 'archived') AS archived_count,
    SUM(status = 'active' AND verified = 0) AS unverified_count,
    SUM(status = 'active' AND household_id IS NULL) AS no_household
    FROM residents")->fetch();

$query = ['q' => $q, 'purok' => $purok, 'gender' => $gender, 'voter' => $voter, 'verified' => $verified, 'status' => $status];
$query = array_filter($query, static fn ($v) => $v !== '');

$pageTitle = 'Residents';
$pageSubtitle = 'Manage the barangay resident registry and household records.';
$activeNav = 'residents';
$breadcrumbs = [['label' => 'Residents']];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('admin/residents.php?status=archived') . '"><i class="bi bi-archive"></i> Archived</a>'
    . '<a class="btn btn-navy btn-sm" href="' . url('admin/resident_form.php') . '"><i class="bi bi-person-plus"></i> Add resident</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="row g-3 mb-1">
    <div class="col-6 col-xl-3">
        <div class="mini-stat">
            <span class="mini-icon tone-green"><i class="bi bi-people"></i></span>
            <div><strong><?= number_format((int) ($stats['active_count'] ?? 0)) ?></strong><span>Active residents</span></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="mini-stat">
            <span class="mini-icon tone-amber"><i class="bi bi-person-exclamation"></i></span>
            <div><strong><?= number_format((int) ($stats['unverified_count'] ?? 0)) ?></strong><span>Awaiting verification</span></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="mini-stat">
            <span class="mini-icon tone-slate"><i class="bi bi-house-door"></i></span>
            <div><strong><?= number_format((int) ($stats['no_household'] ?? 0)) ?></strong><span>No household linked</span></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="mini-stat">
            <span class="mini-icon tone-red"><i class="bi bi-archive"></i></span>
            <div><strong><?= number_format((int) ($stats['archived_count'] ?? 0)) ?></strong><span>Archived records</span></div>
        </div>
    </div>
</div>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-person-lines-fill"></i> Resident registry</h2>
            <p class="card-subtitle"><?= number_format($total) ?> record<?= $total === 1 ? '' : 's' ?> found</p>
        </div>
        <form method="get" action="<?= url('admin/residents.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search name, ID, email or contact">
            </div>
            <div class="filter-item">
                <select class="form-select" name="purok" aria-label="Filter by purok">
                    <option value="">All puroks</option>
                    <?php foreach ($puroks as $p): ?>
                        <option value="<?= e($p) ?>" <?= selected($purok, $p) ?>><?= e($p) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="gender" aria-label="Filter by gender">
                    <option value="">Any gender</option>
                    <option value="Male" <?= selected($gender, 'Male') ?>>Male</option>
                    <option value="Female" <?= selected($gender, 'Female') ?>>Female</option>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="verified" aria-label="Filter by verification">
                    <option value="">Any verification</option>
                    <option value="1" <?= selected($verified, '1') ?>>Verified</option>
                    <option value="0" <?= selected($verified, '0') ?>>Unverified</option>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="status" aria-label="Filter by record status">
                    <option value="active" <?= selected($status, 'active') ?>>Active</option>
                    <option value="archived" <?= selected($status, 'archived') ?>>Archived</option>
                    <option value="all" <?= selected($status, 'all') ?>>All records</option>
                </select>
            </div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('admin/residents.php') ?>"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table-ui">
            <thead>
                <tr>
                    <th>Resident</th>
                    <th>Resident ID</th>
                    <th>Purok / Household</th>
                    <th>Contact</th>
                    <th>Voter</th>
                    <th>Status</th>
                    <th class="cell-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$residents): ?>
                    <tr><td colspan="7"><div class="table-empty"><i class="bi bi-people"></i><strong>No residents found</strong><span>Try adjusting your filters or add a new resident record.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($residents as $r): ?>
                    <tr>
                        <td>
                            <div class="cell-person">
                                <?php if (!empty($r['photo'])): ?>
                                    <span class="avatar"><img src="<?= e(url($r['photo'])) ?>" alt=""></span>
                                <?php else: ?>
                                    <span class="avatar"><?= e(initials_from_name(full_name($r))) ?></span>
                                <?php endif; ?>
                                <div>
                                    <div class="cell-main"><?= e(full_name($r)) ?></div>
                                    <div class="cell-sub"><?= e($r['gender']) ?> · <?= e(age_from_dob($r['birth_date'])) ?> yrs · <?= e($r['civil_status']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="num"><?= e($r['resident_code']) ?></td>
                        <td><span class="cell-main"><?= e($r['purok']) ?></span><div class="cell-sub"><?= e($r['household_number'] ?: 'No household') ?></div></td>
                        <td><span class="cell-main" style="font-weight:500"><?= e($r['contact_number'] ?: '—') ?></span><div class="cell-sub"><?= e($r['email'] ?: 'No email') ?></div></td>
                        <td><span class="badge-status <?= $r['voter_status'] === 'Registered' ? 'is-approved' : 'is-neutral' ?>"><?= e($r['voter_status']) ?></span></td>
                        <td>
                            <?php if ($r['status'] === 'archived'): ?>
                                <span class="badge-status is-cancelled">Archived</span>
                            <?php elseif ((int) $r['verified'] === 1): ?>
                                <span class="badge-status is-approved">Verified</span>
                            <?php else: ?>
                                <span class="badge-status is-pending">Unverified</span>
                            <?php endif; ?>
                        </td>
                        <td class="cell-actions">
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/resident_view.php?id=' . (int) $r['id']) ?>" title="View profile"><i class="bi bi-eye"></i></a>
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/resident_form.php?id=' . (int) $r['id']) ?>" title="Edit record"><i class="bi bi-pencil"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($meta['pages'] > 1): ?>
        <div class="table-footer"><?= pagination_html($meta, $query, 'admin/residents.php') ?></div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
