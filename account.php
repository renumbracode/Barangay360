<?php
/**
 * Personal account and security settings for all signed-in users.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$user = current_user();
$resident = null;
$household = null;
if (!empty($user['resident_id'])) {
    $stmt = db()->prepare('SELECT r.*, h.household_number, h.purok AS household_purok
                           FROM residents r LEFT JOIN households h ON h.id = r.household_id
                           WHERE r.id = ? LIMIT 1');
    $stmt->execute([(int) $user['resident_id']]);
    $resident = $stmt->fetch() ?: null;
    $household = $resident['household_number'] ?? null;
}

$roleSlug = $user['role_slug'];
$layout = $roleSlug === 'resident' ? 'resident' : 'admin';
$pageTitle = 'Account & security';
$pageSubtitle = 'Manage your personal details and sign-in credentials.';
$activeNav = '';
$breadcrumbs = [['label' => 'Account & security']];
$pageScripts = '';
require __DIR__ . '/includes/header.php';
?>

<?= render_flashes() ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-person-vcard"></i> Account details</h2>
                    <p class="card-subtitle">This information identifies you across the portal.</p>
                </div>
            </div>
            <div class="card-body-ui">
                <form method="post" action="<?= url('actions/profile.php?action=update_account') ?>" data-loading>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="first_name">First name <span class="req">*</span></label>
                            <input type="text" class="form-control <?= field_error('first_name') ?>" id="first_name" name="first_name"
                                   value="<?= e(old('first_name', $user['first_name'])) ?>" maxlength="80" required>
                            <?= error_message('first_name') ?>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="last_name">Last name <span class="req">*</span></label>
                            <input type="text" class="form-control <?= field_error('last_name') ?>" id="last_name" name="last_name"
                                   value="<?= e(old('last_name', $user['last_name'])) ?>" maxlength="80" required>
                            <?= error_message('last_name') ?>
                        </div>
                        <div class="col-sm-7">
                            <label class="form-label" for="email">Email address <span class="req">*</span></label>
                            <input type="email" class="form-control <?= field_error('email') ?>" id="email" name="email"
                                   value="<?= e(old('email', $user['email'])) ?>" maxlength="150" required>
                            <?= error_message('email') ?>
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label" for="phone">Mobile number</label>
                            <input type="text" class="form-control" id="phone" name="phone"
                                   value="<?= e(old('phone', $user['phone'])) ?>" maxlength="30" placeholder="09XX XXX XXXX">
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-4">
                        <button type="submit" class="btn btn-navy"><i class="bi bi-check2"></i> Save account details</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-shield-lock"></i> Change password</h2>
                    <p class="card-subtitle">Use at least 8 characters with a letter and a number.</p>
                </div>
            </div>
            <div class="card-body-ui">
                <form method="post" action="<?= url('actions/profile.php?action=change_password') ?>" data-loading>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="current_password">Current password <span class="req">*</span></label>
                            <div class="password-wrap">
                                <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password" required>
                                <button type="button" class="password-toggle" data-toggle-password="#current_password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="new_password">New password <span class="req">*</span></label>
                            <div class="password-wrap">
                                <input type="password" class="form-control" id="new_password" name="new_password" autocomplete="new-password" minlength="8" required>
                                <button type="button" class="password-toggle" data-toggle-password="#new_password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="confirm_password">Confirm new password <span class="req">*</span></label>
                            <div class="password-wrap">
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="8" required>
                                <button type="button" class="password-toggle" data-toggle-password="#confirm_password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-4">
                        <button type="submit" class="btn btn-soft-blue"><i class="bi bi-key"></i> Update password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card-ui">
            <div class="card-body-ui text-center">
                <span class="avatar avatar-xl mx-auto mb-3" style="display:flex"><?= e(initials_from_name($user['first_name'] . ' ' . $user['last_name'])) ?></span>
                <h2 style="font-size:18px;margin:0 0 3px"><?= e($user['first_name'] . ' ' . $user['last_name']) ?></h2>
                <p class="text-muted-2 mb-2" style="font-size:12.5px"><?= e($user['email']) ?></p>
                <span class="chip" style="background:#e8f0fe;color:#2f6fed"><i class="bi bi-shield-check"></i> <?= e(role_label($roleSlug)) ?></span>
                <span class="chip <?= $user['status'] === 'active' ? 'chip-neutral' : '' ?>" style="<?= $user['status'] === 'active' ? 'background:#e2f6ee;color:#12805c' : 'background:#fdecec;color:#c0392b' ?>">
                    <?= e(ucfirst($user['status'])) ?>
                </span>
            </div>
            <div class="card-body-ui pt-0">
                <dl class="detail-list">
                    <div class="detail-row"><dt>Username</dt><dd><code><?= e($user['username']) ?></code></dd></div>
                    <div class="detail-row"><dt>Member since</dt><dd><?= e(format_date($user['created_at'])) ?></dd></div>
                    <div class="detail-row"><dt>Last sign-in</dt><dd><?= e(format_datetime($user['last_login_at'])) ?></dd></div>
                    <?php if ($resident): ?>
                        <div class="detail-row"><dt>Resident ID</dt><dd><?= e($resident['resident_code']) ?></dd></div>
                        <div class="detail-row"><dt>Household</dt><dd><?= e($household ?: 'Not set') ?></dd></div>
                        <div class="detail-row"><dt>Verification</dt><dd><?= ((int) $resident['verified'] === 1) ? status_badge('Active') : '<span class="badge-status is-pending">Pending</span>' ?></dd></div>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <h2 class="card-title"><i class="bi bi-info-circle"></i> Security tips</h2>
            </div>
            <div class="card-body-ui">
                <div class="list-row">
                    <span class="list-icon"><i class="bi bi-key"></i></span>
                    <span class="list-body"><strong>Use a unique password</strong><p>Never reuse your barangay account password on other websites.</p></span>
                </div>
                <div class="list-row">
                    <span class="list-icon"><i class="bi bi-clock-history"></i></span>
                    <span class="list-body"><strong>Sessions time out</strong><p>For your safety, inactive sessions expire after 45 minutes.</p></span>
                </div>
                <div class="list-row">
                    <span class="list-icon"><i class="bi bi-person-check"></i></span>
                    <span class="list-body"><strong>Keep details current</strong><p>Updated contact information helps staff reach you about your requests.</p></span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
