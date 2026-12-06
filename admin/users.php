<?php
/**
 * User account management (administrator only).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$roles = db()->query('SELECT * FROM roles ORDER BY id')->fetchAll();
$residentRoleId = 0;
foreach ($roles as $role) {
    if ($role['slug'] === 'resident') $residentRoleId = (int) $role['id'];
}

$editId = input_int('edit');
$isNew = isset($_GET['new']);
$isReset = isset($_GET['reset']) && $editId > 0;
$editUser = null;
$prefillResident = input_int('resident_id');

if ($editId > 0) {
    $stmt = db()->prepare('SELECT u.*, r.name AS role_name, r.slug AS role_slug FROM users u
                           JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editUser = $stmt->fetch();
    if (!$editUser) {
        flash('error', 'User account not found.');
        redirect('admin/users.php');
    }
    $isNew = false;
}

$q = trim((string) input('q'));
$roleFilter = input_int('role_id');
$statusFilter = (string) input('status');
if (!in_array($statusFilter, ['active', 'inactive'], true)) $statusFilter = '';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.username LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($roleFilter > 0) {
    $where[] = 'u.role_id = ?';
    $params[] = $roleFilter;
}
if ($statusFilter !== '') {
    $where[] = 'u.status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;
$stmt = db()->prepare('SELECT COUNT(*) FROM users u' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT u.*, r.name AS role_name, r.slug AS role_slug,
                              CONCAT(res.first_name, " ", res.last_name) AS resident_name, res.resident_code
                       FROM users u
                       JOIN roles r ON r.id = u.role_id
                       LEFT JOIN residents res ON res.id = u.resident_id'
    . $whereSql . ' ORDER BY u.status ASC, u.created_at DESC
    LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$users = $stmt->fetchAll();

$residentStmt = db()->prepare("SELECT r.id, r.resident_code, r.first_name, r.middle_name, r.last_name, r.suffix, r.purok,
                                     u.id AS linked_user_id
                              FROM residents r
                              LEFT JOIN users u ON u.resident_id = r.id
                              WHERE r.status = 'active' AND (u.id IS NULL OR u.id = ?)
                              ORDER BY r.last_name, r.first_name");
$residentStmt->execute([$editId]);
$residents = $residentStmt->fetchAll();

$stats = db()->query("SELECT COUNT(*) AS total_count,
                             SUM(status = 'active') AS active_count,
                             SUM(role_id = (SELECT id FROM roles WHERE slug = 'admin' LIMIT 1)) AS admin_count,
                             SUM(role_id = (SELECT id FROM roles WHERE slug = 'resident' LIMIT 1)) AS resident_count
                      FROM users")->fetch();

$val = static function (string $key, string $fallback = '') use ($editUser, $prefillResident, $residentRoleId): string {
    $old = old($key, '__b360_missing__');
    if ($old !== '__b360_missing__') return (string) $old;
    if ($editUser && array_key_exists($key, $editUser)) return (string) $editUser[$key];
    if ($key === 'resident_id') return $prefillResident > 0 ? (string) $prefillResident : '';
    if ($key === 'role_id' && $prefillResident > 0) return (string) $residentRoleId;
    if ($key === 'status') return 'active';
    return $fallback;
};

$query = ['q' => $q, 'role_id' => $roleFilter ?: '', 'status' => $statusFilter];
$query = array_filter($query, static fn ($v) => $v !== '');

$pageTitle = $isReset ? 'Reset password' : ($editUser ? 'Edit user account' : ($isNew ? 'New user account' : 'User Management'));
$pageSubtitle = 'Manage portal access, roles and account security.';
$activeNav = 'users';
$breadcrumbs = [['label' => 'User Management']];
if ($editUser || $isNew) {
    $breadcrumbs[] = ['label' => $isReset ? 'Reset password' : ($editUser ? 'Edit account' : 'New account')];
}
$pageActions = ($editUser || $isNew)
    ? '<a class="btn btn-soft btn-sm" href="' . url('admin/users.php') . '"><i class="bi bi-arrow-left"></i> Back to users</a>'
    : '<a class="btn btn-navy btn-sm" href="' . url('admin/users.php?new=1') . '"><i class="bi bi-person-plus"></i> New user account</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<?php if ($isReset && $editUser): ?>
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card-ui">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-key"></i> Reset password</h2>
                        <p class="card-subtitle">Set a temporary password for <?= e($editUser['first_name'] . ' ' . $editUser['last_name']) ?>.</p>
                    </div>
                </div>
                <div class="card-body-ui">
                    <div class="alert-ui alert-warning mb-3"><i class="bi bi-shield-exclamation"></i><div>Share the new password with the user through a secure channel and ask them to change it after signing in.</div></div>
                    <form method="post" action="<?= url('actions/users.php?action=reset_password') ?>" data-loading>
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $editUser['id'] ?>">
                        <div class="mb-3">
                            <label class="form-label" for="password">New password <span class="req">*</span></label>
                            <div class="password-wrap">
                                <input type="password" class="form-control <?= field_error('password') ?>" id="reset-password" name="password" autocomplete="new-password" required>
                                <button type="button" class="password-toggle" data-toggle-password="#reset-password"><i class="bi bi-eye"></i></button>
                            </div>
                            <?= error_message('password') ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="password_confirm">Confirm new password <span class="req">*</span></label>
                            <div class="password-wrap">
                                <input type="password" class="form-control <?= field_error('password_confirm') ?>" id="reset-password-2" name="password_confirm" autocomplete="new-password" required>
                                <button type="button" class="password-toggle" data-toggle-password="#reset-password-2"><i class="bi bi-eye"></i></button>
                            </div>
                            <?= error_message('password_confirm') ?>
                        </div>
                        <div class="form-hint mb-3"><i class="bi bi-info-circle"></i> At least 8 characters with a letter and a number. This also clears failed login locks.</div>
                        <div class="d-flex gap-2">
                            <a class="btn btn-soft" href="<?= url('admin/users.php?edit=' . (int) $editUser['id']) ?>">Cancel</a>
                            <button class="btn btn-navy" type="submit"><i class="bi bi-key"></i> Reset password</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card-ui">
                <div class="card-head"><h2 class="card-title"><i class="bi bi-person-badge"></i> Account summary</h2></div>
                <div class="card-body-ui">
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Name</dt><dd><?= e($editUser['first_name'] . ' ' . $editUser['last_name']) ?></dd></div>
                        <div class="detail-row"><dt>Username</dt><dd><?= e($editUser['username']) ?></dd></div>
                        <div class="detail-row"><dt>Email</dt><dd><?= e($editUser['email']) ?></dd></div>
                        <div class="detail-row"><dt>Role</dt><dd><?= e($editUser['role_name']) ?></dd></div>
                        <div class="detail-row"><dt>Status</dt><dd><?= status_badge(ucfirst($editUser['status'])) ?></dd></div>
                        <div class="detail-row"><dt>Last sign-in</dt><dd><?= e(format_datetime($editUser['last_login_at'])) ?></dd></div>
                        <div class="detail-row"><dt>Failed attempts</dt><dd><?= (int) $editUser['failed_attempts'] ?></dd></div>
                    </dl>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (($editUser || $isNew) && !$isReset): ?>
    <div class="card-ui">
        <div class="card-head">
            <div class="card-head-left">
                <h2 class="card-title"><i class="bi bi-person-gear"></i> <?= $editUser ? 'Edit account details' : 'Create a portal account' ?></h2>
                <p class="card-subtitle"><?= $editUser ? 'Leave the password fields blank to keep the current password.' : 'Resident accounts must be linked to an existing resident record.' ?></p>
            </div>
        </div>
        <div class="card-body-ui">
            <form method="post" action="<?= url('actions/users.php?action=save') ?>" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) ($editUser['id'] ?? 0) ?>">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="first_name">First name <span class="req">*</span></label>
                        <input type="text" class="form-control <?= field_error('first_name') ?>" id="first_name" name="first_name" value="<?= e($val('first_name')) ?>" maxlength="80" required>
                        <?= error_message('first_name') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="last_name">Last name <span class="req">*</span></label>
                        <input type="text" class="form-control <?= field_error('last_name') ?>" id="last_name" name="last_name" value="<?= e($val('last_name')) ?>" maxlength="80" required>
                        <?= error_message('last_name') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="phone">Phone number</label>
                        <input type="text" class="form-control" id="phone" name="phone" value="<?= e($val('phone')) ?>" maxlength="30" placeholder="09XX XXX XXXX">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">Email address <span class="req">*</span></label>
                        <input type="email" class="form-control <?= field_error('email') ?>" id="email" name="email" value="<?= e($val('email')) ?>" maxlength="150" autocomplete="email" required>
                        <?= error_message('email') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="username">Username <span class="req">*</span></label>
                        <input type="text" class="form-control <?= field_error('username') ?>" id="username" name="username" value="<?= e($val('username')) ?>" maxlength="60" autocomplete="off" required>
                        <div class="form-hint">3–60 characters: letters, numbers, dots, dashes or underscores.</div>
                        <?= error_message('username') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="role_id">Role <span class="req">*</span></label>
                        <select class="form-select <?= field_error('role_id') ?>" id="role_id" name="role_id" required>
                            <option value="">Choose a role…</option>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= (int) $role['id'] ?>" <?= selected($val('role_id'), $role['id']) ?>><?= e($role['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= error_message('role_id') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="status">Account status</label>
                        <select class="form-select" id="status" name="status">
                            <option value="active" <?= selected($val('status', 'active'), 'active') ?>>Active</option>
                            <option value="inactive" <?= selected($val('status'), 'inactive') ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="resident_id">Linked resident</label>
                        <select class="form-select <?= field_error('resident_id') ?>" id="resident_id" name="resident_id">
                            <option value="">Not applicable</option>
                            <?php foreach ($residents as $resident): ?>
                                <option value="<?= (int) $resident['id'] ?>" <?= selected($val('resident_id'), $resident['id']) ?>>
                                    <?= e(full_name($resident)) ?> · <?= e($resident['resident_code']) ?> · <?= e($resident['purok']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-hint">Required for resident accounts.</div>
                        <?= error_message('resident_id') ?>
                    </div>

                    <div class="col-12"><hr class="divider" style="margin:10px 0"></div>
                    <div class="col-md-6">
                        <label class="form-label" for="password"><?= $editUser ? 'New password (optional)' : 'Password' ?> <?= $editUser ? '' : '<span class="req">*</span>' ?></label>
                        <div class="password-wrap">
                            <input type="password" class="form-control <?= field_error('password') ?>" id="user-password" name="password" autocomplete="new-password" <?= $editUser ? '' : 'required' ?>>
                            <button type="button" class="password-toggle" data-toggle-password="#user-password"><i class="bi bi-eye"></i></button>
                        </div>
                        <div class="form-hint">At least 8 characters with a letter and a number.</div>
                        <?= error_message('password') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password_confirm">Confirm password <?= $editUser ? '' : '<span class="req">*</span>' ?></label>
                        <div class="password-wrap">
                            <input type="password" class="form-control <?= field_error('password_confirm') ?>" id="user-password-2" name="password_confirm" autocomplete="new-password" <?= $editUser ? '' : 'required' ?>>
                            <button type="button" class="password-toggle" data-toggle-password="#user-password-2"><i class="bi bi-eye"></i></button>
                        </div>
                        <?= error_message('password_confirm') ?>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a class="btn btn-soft" href="<?= url('admin/users.php') ?>">Cancel</a>
                    <button class="btn btn-navy" type="submit"><i class="bi bi-check2"></i> <?= $editUser ? 'Save changes' : 'Create account' ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-1">
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-navy"><i class="bi bi-people"></i></span><div><strong><?= number_format((int) $stats['total_count']) ?></strong><span>Total accounts</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-green"><i class="bi bi-person-check"></i></span><div><strong><?= number_format((int) $stats['active_count']) ?></strong><span>Active accounts</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-blue"><i class="bi bi-shield-lock"></i></span><div><strong><?= number_format((int) $stats['admin_count']) ?></strong><span>Administrators</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-teal"><i class="bi bi-person-rolodex"></i></span><div><strong><?= number_format((int) $stats['resident_count']) ?></strong><span>Resident accounts</span></div></div></div>
</div>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-person-gear"></i> Portal accounts</h2>
            <p class="card-subtitle"><?= number_format($total) ?> account<?= $total === 1 ? '' : 's' ?> found</p>
        </div>
        <form method="get" action="<?= url('admin/users.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search name, email or username">
            </div>
            <div class="filter-item">
                <select class="form-select" name="role_id" aria-label="Filter by role">
                    <option value="">All roles</option>
                    <?php foreach ($roles as $role): ?><option value="<?= (int) $role['id'] ?>" <?= selected($roleFilter, $role['id']) ?>><?= e($role['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="status" aria-label="Filter by status">
                    <option value="">Any status</option>
                    <option value="active" <?= selected($statusFilter, 'active') ?>>Active</option>
                    <option value="inactive" <?= selected($statusFilter, 'inactive') ?>>Inactive</option>
                </select>
            </div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('admin/users.php') ?>" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table-ui">
            <thead><tr><th>User</th><th>Username</th><th>Role</th><th>Linked resident</th><th>Last sign-in</th><th>Status</th><th class="cell-actions">Actions</th></tr></thead>
            <tbody>
                <?php if (!$users): ?>
                    <tr><td colspan="7"><div class="table-empty"><i class="bi bi-person-x"></i><strong>No user accounts found</strong><span>Create an account or adjust your filters.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div class="cell-person">
                                <span class="avatar avatar-sm"><?= e(initials_from_name($u['first_name'] . ' ' . $u['last_name'])) ?></span>
                                <div>
                                    <div class="cell-main"><?= e($u['first_name'] . ' ' . $u['last_name']) ?></div>
                                    <div class="cell-sub"><?= e($u['email']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><span class="cell-main"><?= e($u['username']) ?></span></td>
                        <td><span class="chip chip-neutral"><?= e($u['role_name']) ?></span></td>
                        <td><?= e($u['resident_name'] ?: '—') ?><?php if ($u['resident_code']): ?><div class="cell-sub"><?= e($u['resident_code']) ?></div><?php endif; ?></td>
                        <td><?= e(format_datetime($u['last_login_at'], 'Never')) ?></td>
                        <td><?= status_badge(ucfirst($u['status'])) ?></td>
                        <td class="cell-actions">
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/users.php?edit=' . (int) $u['id']) ?>" title="Edit account"><i class="bi bi-pencil"></i></a>
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/users.php?edit=' . (int) $u['id'] . '&reset=1') ?>" title="Reset password"><i class="bi bi-key"></i></a>
                            <?php if ((int) $u['id'] !== (int) current_user()['id']): ?>
                                <form method="post" action="<?= url('actions/users.php?action=toggle_status') ?>" class="d-inline" data-confirm="<?= $u['status'] === 'active' ? 'Deactivate this account? The user will no longer be able to sign in.' : 'Activate this account?' ?>" data-loading>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                    <button class="btn btn-soft btn-sm" type="submit" title="<?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?>"><i class="bi <?= $u['status'] === 'active' ? 'bi-person-slash' : 'bi-person-check' ?>"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($meta['pages'] > 1): ?>
        <div class="table-footer"><?= pagination_html($meta, $query, 'admin/users.php') ?></div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
