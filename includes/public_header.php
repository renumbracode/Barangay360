<?php
/**
 * Public site header.
 * Expects: $publicPageTitle, $activePublic, $metaDescription (optional)
 */
if (!defined('B360_APP')) {
    http_response_code(403);
    exit('Forbidden');
}
$publicPageTitle = $publicPageTitle ?? 'Home';
$activePublic = $activePublic ?? 'home';
$metaDescription = $metaDescription ?? 'Official online portal of ' . setting('barangay_name', 'Barangay San Isidro') . '. Request certificates, view announcements and barangay programs.';
$barangayName = setting('barangay_name', 'Barangay San Isidro');
$user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($publicPageTitle) ?> · <?= e($barangayName) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('css/app.css') ?>" rel="stylesheet">
</head>
<body class="public-body">
<header class="site-header">
    <div class="site-header-inner">
        <a class="site-brand" href="<?= url('index.php') ?>">
            <div class="brand-mark"><i class="bi bi-buildings"></i></div>
            <div>
                <strong><?= e(APP_NAME) ?></strong>
                <span><?= e($barangayName) ?></span>
            </div>
        </a>

        <nav class="site-nav">
            <a class="<?= $activePublic === 'home' ? 'active' : '' ?>" href="<?= url('index.php') ?>">Home</a>
            <a href="<?= url('index.php#services') ?>">Services</a>
            <a class="<?= $activePublic === 'announcements' ? 'active' : '' ?>" href="<?= url('announcements.php') ?>">Announcements</a>
            <a class="<?= $activePublic === 'programs' ? 'active' : '' ?>" href="<?= url('programs.php') ?>">Programs</a>
            <a href="<?= url('index.php#about') ?>">About</a>
            <a href="<?= url('index.php#contact') ?>">Contact</a>
        </nav>

        <div class="site-head-actions">
            <?php if ($user): ?>
                <a class="btn btn-navy" href="<?= dashboard_url($user) ?>"><i class="bi bi-speedometer2"></i> My dashboard</a>
            <?php else: ?>
                <a class="btn btn-soft d-none d-sm-inline-flex" href="<?= url('auth/login.php') ?>">Sign in</a>
                <a class="btn btn-navy" href="<?= url('auth/register.php') ?>">Register</a>
            <?php endif; ?>
            <button class="icon-btn site-menu-toggle" id="siteMenuToggle" aria-label="Open menu"><i class="bi bi-list"></i></button>
        </div>
    </div>

    <div class="mobile-nav" id="mobileNav">
        <a href="<?= url('index.php') ?>">Home</a>
        <a href="<?= url('index.php#services') ?>">Services</a>
        <a href="<?= url('announcements.php') ?>">Announcements</a>
        <a href="<?= url('programs.php') ?>">Programs</a>
        <a href="<?= url('index.php#about') ?>">About</a>
        <a href="<?= url('index.php#contact') ?>">Contact</a>
        <div class="mobile-actions">
            <?php if ($user): ?>
                <a class="btn btn-navy w-100" href="<?= dashboard_url($user) ?>">My dashboard</a>
            <?php else: ?>
                <a class="btn btn-soft w-100" href="<?= url('auth/login.php') ?>">Sign in</a>
                <a class="btn btn-navy w-100" href="<?= url('auth/register.php') ?>">Register</a>
            <?php endif; ?>
        </div>
    </div>
</header>
