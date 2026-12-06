<?php
/**
 * Create / edit a resident record.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles(['admin', 'staff']);

$id = (int) ($_GET['id'] ?? 0);
$resident = [
    'id' => 0,
    'first_name' => '', 'middle_name' => '', 'last_name' => '', 'suffix' => '',
    'gender' => '', 'birth_date' => '', 'civil_status' => 'Single', 'nationality' => 'Filipino',
    'contact_number' => '', 'email' => '', 'address' => '', 'purok' => '',
    'occupation' => '', 'education' => '', 'voter_status' => 'Not Registered',
    'household_number' => '', 'verified' => 0, 'photo' => null,
];
if ($id > 0) {
    $stmt = db()->prepare('SELECT r.*, h.household_number FROM residents r
                           LEFT JOIN households h ON h.id = r.household_id WHERE r.id = ? LIMIT 1');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) {
        flash('error', 'Resident record not found.');
        redirect('admin/residents.php');
    }
    $resident = $found;
}

$puroks = db()->query('SELECT DISTINCT purok FROM residents ORDER BY purok')->fetchAll(PDO::FETCH_COLUMN);
$households = db()->query('SELECT household_number FROM households ORDER BY household_number')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = $id > 0 ? 'Edit resident' : 'Add resident';
$pageSubtitle = $id > 0 ? 'Update the details for ' . full_name($resident) . '.' : 'Register a new resident in the barangay registry.';
$activeNav = 'residents';
$breadcrumbs = [
    ['label' => 'Residents', 'url' => url('admin/residents.php')],
    ['label' => $id > 0 ? 'Edit resident' : 'Add resident'],
];
$pageActions = $id > 0
    ? '<a class="btn btn-soft btn-sm" href="' . url('admin/resident_view.php?id=' . $id) . '"><i class="bi bi-arrow-left"></i> Back to profile</a>'
    : '<a class="btn btn-soft btn-sm" href="' . url('admin/residents.php') . '"><i class="bi bi-arrow-left"></i> Back to residents</a>';
$pageScripts = '';

$val = static function (string $key, string $fallback = '') use ($resident): string {
    $old = old($key, '__b360_missing__');
    if ($old !== '__b360_missing__') {
        return (string) $old;
    }
    return (string) ($resident[$key] ?? $fallback);
};

require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<form method="post" action="<?= url('actions/residents.php?action=save') ?>" enctype="multipart/form-data" data-loading>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $id ?>">

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-ui">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-person-vcard"></i> Personal information</h2>
                        <p class="card-subtitle">Core identity details for the resident record.</p>
                    </div>
                </div>
                <div class="card-body-ui">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="first_name">First name <span class="req">*</span></label>
                            <input type="text" class="form-control <?= field_error('first_name') ?>" id="first_name" name="first_name" value="<?= e($val('first_name')) ?>" maxlength="80" required>
                            <?= error_message('first_name') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="middle_name">Middle name</label>
                            <input type="text" class="form-control" id="middle_name" name="middle_name" value="<?= e($val('middle_name')) ?>" maxlength="80">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="last_name">Last name <span class="req">*</span></label>
                            <input type="text" class="form-control <?= field_error('last_name') ?>" id="last_name" name="last_name" value="<?= e($val('last_name')) ?>" maxlength="80" required>
                            <?= error_message('last_name') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="suffix">Suffix</label>
                            <input type="text" class="form-control" id="suffix" name="suffix" value="<?= e($val('suffix')) ?>" maxlength="20" placeholder="Jr., Sr., III">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="gender">Gender <span class="req">*</span></label>
                            <select class="form-select <?= field_error('gender') ?>" id="gender" name="gender" required>
                                <option value="">Select gender</option>
                                <option value="Male" <?= selected($val('gender'), 'Male') ?>>Male</option>
                                <option value="Female" <?= selected($val('gender'), 'Female') ?>>Female</option>
                            </select>
                            <?= error_message('gender') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="birth_date">Date of birth <span class="req">*</span></label>
                            <input type="date" class="form-control <?= field_error('birth_date') ?>" id="birth_date" name="birth_date" value="<?= e($val('birth_date')) ?>" max="<?= date('Y-m-d') ?>" required>
                            <?= error_message('birth_date') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="civil_status">Civil status</label>
                            <select class="form-select" id="civil_status" name="civil_status">
                                <?php foreach (['Single', 'Married', 'Widowed', 'Separated', 'Annulled'] as $cs): ?>
                                    <option value="<?= e($cs) ?>" <?= selected($val('civil_status'), $cs) ?>><?= e($cs) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="nationality">Nationality</label>
                            <input type="text" class="form-control" id="nationality" name="nationality" value="<?= e($val('nationality', 'Filipino')) ?>" maxlength="60">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="voter_status">Voter status</label>
                            <select class="form-select" id="voter_status" name="voter_status">
                                <option value="Registered" <?= selected($val('voter_status'), 'Registered') ?>>Registered voter</option>
                                <option value="Not Registered" <?= selected($val('voter_status'), 'Not Registered') ?>>Not registered</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-section-title"><i class="bi bi-telephone"></i> Contact details</div>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label" for="contact_number">Contact number</label>
                            <input type="text" class="form-control" id="contact_number" name="contact_number" value="<?= e($val('contact_number')) ?>" maxlength="30" placeholder="09XX XXX XXXX">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="email">Email address</label>
                            <input type="email" class="form-control <?= field_error('email') ?>" id="email" name="email" value="<?= e($val('email')) ?>" maxlength="150">
                            <?= error_message('email') ?>
                        </div>
                    </div>

                    <div class="form-section-title"><i class="bi bi-geo-alt"></i> Address &amp; household</div>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label" for="purok">Purok / Sitio <span class="req">*</span></label>
                            <input type="text" class="form-control <?= field_error('purok') ?>" id="purok" name="purok" value="<?= e($val('purok')) ?>" list="purokOptions" maxlength="80" required>
                            <datalist id="purokOptions">
                                <?php foreach ($puroks as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?>
                            </datalist>
                            <?= error_message('purok') ?>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="household_number">Household number</label>
                            <input type="text" class="form-control" id="household_number" name="household_number" value="<?= e($val('household_number')) ?>" list="householdOptions" maxlength="30" placeholder="e.g. HH-2026-001">
                            <datalist id="householdOptions">
                                <?php foreach ($households as $h): ?><option value="<?= e($h) ?>"><?php endforeach; ?>
                            </datalist>
                            <div class="form-hint">A new household is created automatically if the number does not exist yet.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="address">Complete address <span class="req">*</span></label>
                            <input type="text" class="form-control <?= field_error('address') ?>" id="address" name="address" value="<?= e($val('address')) ?>" maxlength="255" placeholder="House no., street, purok, barangay" required>
                            <?= error_message('address') ?>
                        </div>
                    </div>

                    <div class="form-section-title"><i class="bi bi-briefcase"></i> Additional information</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="occupation">Occupation</label>
                            <input type="text" class="form-control" id="occupation" name="occupation" value="<?= e($val('occupation')) ?>" maxlength="120">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="education">Educational attainment</label>
                            <input type="text" class="form-control" id="education" name="education" value="<?= e($val('education')) ?>" maxlength="120" placeholder="e.g. College graduate">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card-ui">
                <div class="card-head">
                    <h2 class="card-title"><i class="bi bi-camera"></i> Profile photo</h2>
                </div>
                <div class="card-body-ui">
                    <div class="text-center mb-3">
                        <?php if (!empty($resident['photo'])): ?>
                            <span class="avatar avatar-xl mx-auto" style="display:flex"><img src="<?= e(url($resident['photo'])) ?>" alt="<?= e(full_name($resident)) ?>"></span>
                        <?php else: ?>
                            <span class="avatar avatar-xl mx-auto" style="display:flex"><?= e(initials_from_name(full_name($resident))) ?></span>
                        <?php endif; ?>
                    </div>
                    <label class="upload-drop" for="photo">
                        <i class="bi bi-cloud-arrow-up"></i>
                        <strong>Upload a photo</strong>
                        <span>JPG, PNG or WebP · max 2 MB</span>
                        <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp" data-file-input="#photoName">
                    </label>
                    <div class="form-hint text-center mt-2" id="photoName" data-empty="No file selected">No file selected</div>
                    <?= error_message('photo') ?>
                </div>
            </div>

            <div class="card-ui">
                <div class="card-head">
                    <h2 class="card-title"><i class="bi bi-patch-check"></i> Record status</h2>
                </div>
                <div class="card-body-ui">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="verified" name="verified" <?= checked($val('verified') === '1' || (string) $val('verified') === '1') ?>>
                        <label class="form-check-label" for="verified">Mark this resident record as verified</label>
                    </div>
                    <div class="form-hint">Verification confirms that staff reviewed the resident's identity documents.</div>
                    <?php if ($id > 0): ?>
                        <hr class="divider">
                        <dl class="detail-list">
                            <div class="detail-row"><dt>Resident ID</dt><dd><?= e($resident['resident_code']) ?></dd></div>
                            <div class="detail-row"><dt>Registered</dt><dd><?= e(format_date($resident['registered_at'])) ?></dd></div>
                            <div class="detail-row"><dt>Last updated</dt><dd><?= e(format_date($resident['updated_at'])) ?></dd></div>
                        </dl>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-ui">
                <div class="card-body-ui">
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-navy"><i class="bi bi-check2"></i> <?= $id > 0 ? 'Save changes' : 'Create resident record' ?></button>
                        <a class="btn btn-soft" href="<?= $id > 0 ? url('admin/resident_view.php?id=' . $id) : url('admin/residents.php') ?>">Cancel</a>
                    </div>
                    <p class="form-hint text-center mt-3 mb-0"><i class="bi bi-lock"></i> Resident data is private and only accessible to authorized staff.</p>
                </div>
            </div>
        </div>
    </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
