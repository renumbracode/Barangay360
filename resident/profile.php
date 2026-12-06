<?php
/**
 * Resident profile: personal information used on certificates and service requests.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_resident();

$user = current_user();
$residentId = (int) ($user['resident_id'] ?? 0);

if ($residentId <= 0) {
    flash('error', 'Your account is not linked to a resident record. Please contact the barangay office.');
    redirect('resident/index.php');
}

$stmt = db()->prepare('SELECT r.*, h.household_number, h.head_name, h.purok AS household_purok
                       FROM residents r LEFT JOIN households h ON h.id = r.household_id
                       WHERE r.id = ? LIMIT 1');
$stmt->execute([$residentId]);
$resident = $stmt->fetch();
if (!$resident) {
    flash('error', 'Your resident record could not be found. Please contact the barangay office.');
    redirect('resident/index.php');
}

$requestStats = ['total' => 0, 'released' => 0, 'open' => 0];
$stmt = db()->prepare("SELECT COUNT(*) AS total,
                              COALESCE(SUM(status = 'Released'), 0) AS released,
                              COALESCE(SUM(status IN ('Pending','Under Review','For Compliance')), 0) AS open
                       FROM service_requests WHERE resident_id = ?");
$stmt->execute([$residentId]);
$requestStats = array_map('intval', $stmt->fetch() ?: $requestStats);

$stmt = db()->prepare('SELECT COUNT(*) FROM complaints WHERE resident_id = ?');
$stmt->execute([$residentId]);
$complaintCount = (int) $stmt->fetchColumn();

$val = static function (string $key, string $fallback = '') use ($resident): string {
    $old = old($key, '__b360_missing__');
    if ($old !== '__b360_missing__') {
        return (string) $old;
    }
    if (array_key_exists($key, $resident)) {
        return (string) $resident[$key];
    }
    return $fallback;
};

$pageTitle = 'My Profile';
$pageSubtitle = 'Keep your resident information accurate for certificates and barangay records.';
$activeNav = 'profile';
$breadcrumbs = [['label' => 'My Profile']];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('resident/index.php') . '"><i class="bi bi-arrow-left"></i> Dashboard</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<div class="card-ui">
    <div class="card-body-ui">
        <div class="profile-hero">
            <?php if (!empty($resident['photo'])): ?>
                <span class="avatar avatar-xl" style="display:flex"><img src="<?= e(url($resident['photo'])) ?>" alt=""></span>
            <?php else: ?>
                <span class="avatar avatar-xl" style="display:flex"><?= e(initials_from_name(full_name($resident))) ?></span>
            <?php endif; ?>
            <div class="profile-info">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h2><?= e(full_name($resident)) ?></h2>
                    <?= (int) $resident['verified'] === 1
                        ? '<span class="badge-status is-approved">Verified resident</span>'
                        : '<span class="badge-status is-pending">Pending verification</span>' ?>
                </div>
                <div class="profile-meta-line">
                    <span><i class="bi bi-person-vcard"></i> <?= e($resident['resident_code']) ?></span>
                    <span class="dot"></span>
                    <span><i class="bi bi-gender-ambiguous"></i> <?= e($resident['gender']) ?></span>
                    <span class="dot"></span>
                    <span><i class="bi bi-calendar3"></i> <?= e(age_from_dob($resident['birth_date'])) ?> years old</span>
                    <span class="dot"></span>
                    <span><i class="bi bi-geo-alt"></i> <?= e($resident['purok']) ?></span>
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a class="btn btn-soft btn-sm" href="<?= url('account.php') ?>"><i class="bi bi-shield-lock"></i> Account &amp; security</a>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-person-lines-fill"></i> Contact &amp; personal details</h2>
                    <p class="card-subtitle">These details appear on certificates and service requests.</p>
                </div>
            </div>
            <div class="card-body-ui">
                <form method="post" action="<?= url('actions/profile.php?action=update_resident') ?>" enctype="multipart/form-data" data-loading>
                    <?= csrf_field() ?>

                    <div class="form-section-title" style="margin-top:0">Contact information</div>
                    <div class="row g-3">
                        <div class="col-sm-7">
                            <label class="form-label" for="email">Email address</label>
                            <input type="email" class="form-control <?= field_error('email') ?>" id="email" name="email"
                                   value="<?= e($val('email', $user['email'])) ?>" maxlength="150" placeholder="you@example.com">
                            <?= error_message('email') ?>
                            <div class="form-hint">Changing this also updates your sign-in email.</div>
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label" for="contact_number">Mobile number</label>
                            <input type="text" class="form-control" id="contact_number" name="contact_number"
                                   value="<?= e($val('contact_number')) ?>" maxlength="30" placeholder="09XX XXX XXXX">
                        </div>
                        <div class="col-sm-8">
                            <label class="form-label" for="address">Complete address <span class="req">*</span></label>
                            <input type="text" class="form-control <?= field_error('address') ?>" id="address" name="address"
                                   value="<?= e($val('address')) ?>" maxlength="255" required placeholder="House no., street, area">
                            <?= error_message('address') ?>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label" for="purok">Purok / Sitio <span class="req">*</span></label>
                            <input type="text" class="form-control <?= field_error('purok') ?>" id="purok" name="purok"
                                   value="<?= e($val('purok')) ?>" maxlength="80" required placeholder="e.g. Purok 3">
                            <?= error_message('purok') ?>
                        </div>
                    </div>

                    <div class="form-section-title">Other information</div>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="civil_status">Civil status</label>
                            <select class="form-select" id="civil_status" name="civil_status">
                                <?php foreach (['Single', 'Married', 'Widowed', 'Separated', 'Annulled'] as $status): ?>
                                    <option value="<?= e($status) ?>" <?= selected($val('civil_status', 'Single'), $status) ?>><?= e($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="household_number">Household number</label>
                            <input type="text" class="form-control" id="household_number" name="household_number"
                                   value="<?= e($val('household_number')) ?>" maxlength="30" placeholder="e.g. HH-2026-0012">
                            <div class="form-hint">Leave blank if you do not know your household number.</div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="occupation">Occupation</label>
                            <input type="text" class="form-control" id="occupation" name="occupation"
                                   value="<?= e($val('occupation')) ?>" maxlength="120" placeholder="e.g. Teacher, Farmer, Vendor">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="education">Educational attainment</label>
                            <input type="text" class="form-control" id="education" name="education"
                                   value="<?= e($val('education')) ?>" maxlength="120" placeholder="e.g. College graduate">
                        </div>
                    </div>

                    <div class="form-section-title">Profile photo</div>
                    <div class="row g-3 align-items-center">
                        <div class="col-sm-7">
                            <label class="upload-drop" for="photo">
                                <i class="bi bi-camera"></i>
                                <strong>Upload a new photo</strong>
                                <span>JPG, PNG or WEBP · max 2 MB</span>
                                <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp" data-file-input="#photoName">
                            </label>
                            <div class="form-hint text-center mt-2" id="photoName" data-empty="No file selected">No file selected</div>
                        </div>
                        <div class="col-sm-5">
                            <div class="form-hint">
                                A clear photo helps barangay staff identify you when releasing documents.
                                Leave blank to keep your current photo.
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a class="btn btn-soft" href="<?= url('resident/index.php') ?>">Cancel</a>
                        <button class="btn btn-navy" type="submit"><i class="bi bi-check2"></i> Save profile</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-info-circle"></i> Record summary</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <dl class="detail-list">
                    <div class="detail-row"><dt>Resident ID</dt><dd><?= e($resident['resident_code']) ?></dd></div>
                    <div class="detail-row"><dt>Full name</dt><dd><?= e(full_name($resident)) ?></dd></div>
                    <div class="detail-row"><dt>Gender</dt><dd><?= e($resident['gender']) ?></dd></div>
                    <div class="detail-row"><dt>Date of birth</dt><dd><?= e(format_date($resident['birth_date'])) ?></dd></div>
                    <div class="detail-row"><dt>Nationality</dt><dd><?= e($resident['nationality'] ?: 'Filipino') ?></dd></div>
                    <div class="detail-row"><dt>Voter status</dt><dd><?= e($resident['voter_status']) ?></dd></div>
                    <div class="detail-row"><dt>Household</dt><dd><?= e($resident['household_number'] ?: 'Not set') ?></dd></div>
                    <div class="detail-row"><dt>Registered</dt><dd><?= e(format_date($resident['registered_at'] ?: $resident['created_at'])) ?></dd></div>
                </dl>
                <div class="alert-ui alert-info mt-3" style="margin-bottom:0">
                    <i class="bi bi-lock"></i>
                    <div>Your name, birth date and gender are official record fields. Contact barangay staff if any of these need correction.</div>
                </div>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-activity"></i> My activity</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <div class="row g-3 text-center">
                    <div class="col-4">
                        <div class="stat-value" style="font-size:22px"><?= number_format($requestStats['total']) ?></div>
                        <div class="stat-label">Requests</div>
                    </div>
                    <div class="col-4">
                        <div class="stat-value" style="font-size:22px"><?= number_format($requestStats['released']) ?></div>
                        <div class="stat-label">Released</div>
                    </div>
                    <div class="col-4">
                        <div class="stat-value" style="font-size:22px"><?= number_format($complaintCount) ?></div>
                        <div class="stat-label">Complaints</div>
                    </div>
                </div>
                <hr class="divider">
                <a class="btn btn-soft btn-sm w-100" href="<?= url('resident/requests.php') ?>"><i class="bi bi-files"></i> View my requests</a>
                <a class="btn btn-soft btn-sm w-100 mt-2" href="<?= url('resident/complaints.php') ?>"><i class="bi bi-chat-left-text"></i> View my complaints</a>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
