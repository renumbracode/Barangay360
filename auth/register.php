<?php
/**
 * Resident registration.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
guest_only();

$barangayName = setting('barangay_name', 'Barangay San Isidro');
try {
    $puroks = db()->query('SELECT DISTINCT purok FROM residents ORDER BY purok')->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $puroks = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create an account · <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('css/app.css') ?>" rel="stylesheet">
</head>
<body>
<div class="auth-page">
    <aside class="auth-aside">
        <a href="<?= url('index.php') ?>" class="auth-brand">
            <div class="brand-mark"><i class="bi bi-buildings"></i></div>
            <div>
                <strong><?= e(APP_NAME) ?></strong>
                <span>Barangay Information System</span>
            </div>
        </a>

        <div class="auth-aside-content">
            <h1>Join your barangay online.</h1>
            <p>Create your resident account to access barangay services, submit requests and receive important community updates.</p>

            <div class="auth-feature">
                <div class="af-icon"><i class="bi bi-person-check"></i></div>
                <div><strong>One account, all services</strong><span>Certificates, clearances and complaints in one place.</span></div>
            </div>
            <div class="auth-feature">
                <div class="af-icon"><i class="bi bi-clock-history"></i></div>
                <div><strong>Track every request</strong><span>See the status and history of each submission.</span></div>
            </div>
            <div class="auth-feature">
                <div class="af-icon"><i class="bi bi-megaphone"></i></div>
                <div><strong>Stay informed</strong><span>Announcements and programs delivered to you.</span></div>
            </div>
        </div>

        <div class="auth-aside-foot">&copy; <?= date('Y') ?> <?= e($barangayName) ?> · Official portal</div>
    </aside>

    <main class="auth-main">
        <div class="auth-form-box wide">
            <a href="<?= url('index.php') ?>" class="auth-brand auth-mobile-brand">
                <div class="brand-mark"><i class="bi bi-buildings"></i></div>
                <div>
                    <strong style="color:var(--navy-900)"><?= e(APP_NAME) ?></strong>
                    <span style="color:var(--muted)">Barangay Information System</span>
                </div>
            </a>

            <h1 class="auth-title">Create your account</h1>
            <p class="auth-sub">Resident registration for <?= e($barangayName) ?>.</p>

            <?= render_flashes() ?>

            <form method="post" action="<?= url('actions/auth.php?action=register') ?>" data-loading>
                <?= csrf_field() ?>

                <div class="form-section-title">Personal information</div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">First name <span class="req">*</span></label>
                        <input type="text" class="form-control <?= field_error('first_name') ?>" name="first_name" value="<?= e(old('first_name')) ?>" required>
                        <?= error_message('first_name') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Middle name</label>
                        <input type="text" class="form-control" name="middle_name" value="<?= e(old('middle_name')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Last name <span class="req">*</span></label>
                        <input type="text" class="form-control <?= field_error('last_name') ?>" name="last_name" value="<?= e(old('last_name')) ?>" required>
                        <?= error_message('last_name') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Suffix</label>
                        <input type="text" class="form-control" name="suffix" value="<?= e(old('suffix')) ?>" placeholder="Jr., Sr., III">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Gender <span class="req">*</span></label>
                        <select class="form-select <?= field_error('gender') ?>" name="gender" required>
                            <option value="">Select</option>
                            <option value="Male" <?= selected(old('gender'), 'Male') ?>>Male</option>
                            <option value="Female" <?= selected(old('gender'), 'Female') ?>>Female</option>
                        </select>
                        <?= error_message('gender') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date of birth <span class="req">*</span></label>
                        <input type="date" class="form-control <?= field_error('birth_date') ?>" name="birth_date" value="<?= e(old('birth_date')) ?>" max="<?= date('Y-m-d') ?>" required>
                        <?= error_message('birth_date') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Civil status</label>
                        <select class="form-select" name="civil_status">
                            <?php foreach (['Single', 'Married', 'Widowed', 'Separated', 'Annulled'] as $cs): ?>
                                <option value="<?= e($cs) ?>" <?= selected(old('civil_status', 'Single'), $cs) ?>><?= e($cs) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Contact number</label>
                        <input type="text" class="form-control" name="contact_number" value="<?= e(old('contact_number')) ?>" placeholder="09XX XXX XXXX">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Occupation</label>
                        <input type="text" class="form-control" name="occupation" value="<?= e(old('occupation')) ?>">
                    </div>
                </div>

                <div class="form-section-title" style="margin-top:22px">Address</div>
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label">Purok / Sitio <span class="req">*</span></label>
                        <input type="text" class="form-control <?= field_error('purok') ?>" name="purok" list="purok-list" value="<?= e(old('purok')) ?>" placeholder="e.g. Purok 1" required>
                        <datalist id="purok-list">
                            <?php foreach ($puroks as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?>
                        </datalist>
                        <?= error_message('purok') ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Household no.</label>
                        <input type="text" class="form-control" name="household_number" value="<?= e(old('household_number')) ?>" placeholder="HH-001">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Complete address <span class="req">*</span></label>
                        <input type="text" class="form-control <?= field_error('address') ?>" name="address" value="<?= e(old('address')) ?>" placeholder="House no., street" required>
                        <?= error_message('address') ?>
                    </div>
                </div>

                <div class="form-section-title" style="margin-top:22px">Account security</div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Email address <span class="req">*</span></label>
                        <input type="email" class="form-control <?= field_error('email') ?>" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required>
                        <?= error_message('email') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Password <span class="req">*</span></label>
                        <div class="password-wrap">
                            <input type="password" class="form-control <?= field_error('password') ?>" id="reg-password" name="password" autocomplete="new-password" required>
                            <button type="button" class="password-toggle" data-toggle-password="#reg-password"><i class="bi bi-eye"></i></button>
                        </div>
                        <?= error_message('password') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Confirm password <span class="req">*</span></label>
                        <div class="password-wrap">
                            <input type="password" class="form-control <?= field_error('password_confirm') ?>" id="reg-password-2" name="password_confirm" autocomplete="new-password" required>
                            <button type="button" class="password-toggle" data-toggle-password="#reg-password-2"><i class="bi bi-eye"></i></button>
                        </div>
                        <?= error_message('password_confirm') ?>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <p class="form-hint" style="margin:0 0 10px"><i class="bi bi-info-circle"></i> At least 8 characters with a letter and a number.</p>
                    </div>
                </div>

                <div class="form-check" style="margin:18px 0 20px">
                    <input class="form-check-input" type="checkbox" id="agree" required>
                    <label class="form-check-label" for="agree">I confirm that the information provided is true and correct.</label>
                </div>

                <button type="submit" class="btn btn-navy btn-lg w-100">Create account <i class="bi bi-arrow-right"></i></button>
            </form>

            <div class="auth-alt">
                Already have an account? <a href="<?= url('auth/login.php') ?>">Sign in</a>
            </div>
            <p class="auth-note"><i class="bi bi-shield-lock"></i> Your personal data is collected only for barangay service delivery and is protected under the Data Privacy Act.</p>
        </div>
    </main>
</div>
<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
<?php clear_form_state(); ?>
</body>
</html>
