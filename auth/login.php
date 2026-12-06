<?php
/**
 * Sign-in page.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
guest_only();

$barangayName = setting('barangay_name', 'Barangay San Isidro');
$demoMode = setting('demo_data', '0') === '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · <?= e(APP_NAME) ?></title>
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
            <h1>Good governance,<br>one click away.</h1>
            <p>A secure digital gateway for residents and barangay officials to manage records, requests and community services of <?= e($barangayName) ?>.</p>

            <div class="auth-feature">
                <div class="af-icon"><i class="bi bi-file-earmark-check"></i></div>
                <div><strong>Request certificates online</strong><span>Submit and track clearances without lining up.</span></div>
            </div>
            <div class="auth-feature">
                <div class="af-icon"><i class="bi bi-bell"></i></div>
                <div><strong>Real-time status updates</strong><span>Get notified as your request moves forward.</span></div>
            </div>
            <div class="auth-feature">
                <div class="af-icon"><i class="bi bi-shield-lock"></i></div>
                <div><strong>Protected resident data</strong><span>Role-based access and secure sessions.</span></div>
            </div>
        </div>

        <div class="auth-aside-foot">&copy; <?= date('Y') ?> <?= e($barangayName) ?> · Official portal</div>
    </aside>

    <main class="auth-main">
        <div class="auth-form-box">
            <a href="<?= url('index.php') ?>" class="auth-brand auth-mobile-brand">
                <div class="brand-mark"><i class="bi bi-buildings"></i></div>
                <div>
                    <strong style="color:var(--navy-900)"><?= e(APP_NAME) ?></strong>
                    <span style="color:var(--muted)">Barangay Information System</span>
                </div>
            </a>

            <h1 class="auth-title">Welcome back</h1>
            <p class="auth-sub">Sign in to your account to continue.</p>

            <?= render_flashes() ?>

            <form method="post" action="<?= url('actions/auth.php?action=login') ?>" data-loading>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label" for="login">Email or username <span class="req">*</span></label>
                    <input type="text" class="form-control" id="login" name="login" value="<?= e(old('login')) ?>" placeholder="you@example.com" autocomplete="username" required autofocus>
                </div>
                <div class="mb-2">
                    <label class="form-label" for="password">Password <span class="req">*</span></label>
                    <div class="password-wrap">
                        <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                        <button type="button" class="password-toggle" data-toggle-password="#password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                </div>
                <div class="d-flex justify-content-end mb-4">
                    <span class="text-xs text-muted-2">Forgot your password? Contact the barangay office.</span>
                </div>
                <button type="submit" class="btn btn-navy btn-lg w-100">Sign in <i class="bi bi-arrow-right"></i></button>
            </form>

            <div class="auth-alt">
                New resident? <a href="<?= url('auth/register.php') ?>">Create an account</a>
            </div>

            <?php if ($demoMode): ?>
                <div class="demo-accounts">
                    <strong><i class="bi bi-info-circle"></i> Demo accounts (local development)</strong>
                    Administrator: <code>admin@barangay360.test</code> / <code>Admin@12345</code><br>
                    Staff: <code>staff@barangay360.test</code> / <code>Staff@12345</code><br>
                    Captain: <code>captain@barangay360.test</code> / <code>Captain@12345</code><br>
                    Resident: <code>resident@barangay360.test</code> / <code>Resident@12345</code>
                </div>
            <?php endif; ?>

            <p class="auth-note"><i class="bi bi-shield-check"></i> This is a government service portal. Unauthorized access is prohibited and activity may be logged.</p>
            <div style="text-align:center;margin-top:16px">
                <a href="<?= url('index.php') ?>" class="text-sm text-muted-2"><i class="bi bi-arrow-left"></i> Back to public website</a>
            </div>
        </div>
    </main>
</div>
<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
<?php clear_form_state(); ?>
</body>
</html>
