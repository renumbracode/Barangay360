<?php
/**
 * Public landing page.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$barangayName = setting('barangay_name', 'Barangay San Isidro');
$user = current_user();

try {
    $totalResidents = (int) db()->query("SELECT COUNT(*) FROM residents WHERE status = 'active'")->fetchColumn();
    $totalRequests = (int) db()->query('SELECT COUNT(*) FROM service_requests')->fetchColumn();
    $releasedRequests = (int) db()->query("SELECT COUNT(*) FROM service_requests WHERE status = 'Released'")->fetchColumn();
    $activePrograms = (int) db()->query("SELECT COUNT(*) FROM programs WHERE status IN ('Ongoing','Completed')")->fetchColumn();
    $activeOfficials = (int) db()->query('SELECT COUNT(*) FROM barangay_officials WHERE is_active = 1')->fetchColumn();
    $services = db()->query('SELECT * FROM service_types WHERE is_active = 1 ORDER BY name LIMIT 6')->fetchAll();
    $announcements = db()->query("SELECT * FROM announcements WHERE is_published = 1 ORDER BY published_at DESC LIMIT 3")->fetchAll();
    $programs = db()->query("SELECT * FROM programs WHERE status IN ('Ongoing','Completed') ORDER BY start_date DESC LIMIT 3")->fetchAll();
    $officials = db()->query('SELECT * FROM barangay_officials WHERE is_active = 1 ORDER BY sort_order LIMIT 4')->fetchAll();
} catch (Throwable $e) {
    $totalResidents = $totalRequests = $releasedRequests = $activePrograms = $activeOfficials = 0;
    $services = $announcements = $programs = $officials = [];
}

$publicPageTitle = 'Home';
$activePublic = 'home';
$metaDescription = 'Official online portal of ' . $barangayName . '. Request barangay certificates, view announcements, and follow community programs online.';
require __DIR__ . '/includes/public_header.php';
?>
<section class="hero">
    <div class="hero-inner">
        <div>
            <span class="hero-eyebrow"><i class="bi bi-shield-check"></i> Official Barangay Service Portal</span>
            <h1>Your barangay,<br><span class="accent-text">now within reach.</span></h1>
            <p class="lead">Request certificates, follow up on services, and stay informed about community programs — all in one secure online portal for the residents of <?= e($barangayName) ?>.</p>
            <div class="hero-actions">
                <?php if ($user): ?>
                    <a class="btn btn-accent btn-lg" href="<?= dashboard_url($user) ?>"><i class="bi bi-speedometer2"></i> Go to dashboard</a>
                <?php else: ?>
                    <a class="btn btn-accent btn-lg" href="<?= url('auth/register.php') ?>"><i class="bi bi-person-plus"></i> Create an account</a>
                    <a class="btn btn-light-navy btn-lg" href="<?= url('auth/login.php') ?>"><i class="bi bi-box-arrow-in-right"></i> Sign in</a>
                <?php endif; ?>
            </div>
            <div class="hero-trust">
                <span class="trust-item"><i class="bi bi-check-circle-fill"></i> Secure &amp; private</span>
                <span class="trust-item"><i class="bi bi-check-circle-fill"></i> Real-time status tracking</span>
                <span class="trust-item"><i class="bi bi-check-circle-fill"></i> Accessible on any device</span>
            </div>
        </div>

        <div class="hero-panel">
            <div class="hero-panel-inner">
                <h3>Request a certificate</h3>
                <p class="panel-sub">Select a service to get started online.</p>
                <?php foreach (array_slice($services, 0, 3) as $svc): ?>
                    <a class="quick-service" href="<?= $user ? url('resident/request_new.php?service=' . (int) $svc['id']) : url('auth/login.php') ?>">
                        <span class="qs-icon"><i class="bi <?= e($svc['icon'] ?: 'bi-file-earmark-text') ?>"></i></span>
                        <span class="qs-body">
                            <strong><?= e($svc['name']) ?></strong>
                            <span><?= ((float) $svc['fee'] > 0) ? format_money((float) $svc['fee']) . ' · ' : 'Free · ' ?><?= (int) $svc['processing_days'] ?> working days</span>
                        </span>
                        <i class="bi bi-chevron-right qs-arrow"></i>
                    </a>
                <?php endforeach; ?>
                <?php if (!$services): ?>
                    <div class="quick-service"><span class="qs-icon"><i class="bi bi-info-circle"></i></span><span class="qs-body"><strong>Services coming soon</strong><span>Please visit the barangay hall</span></span></div>
                <?php endif; ?>
                <div class="hero-panel-footer">
                    <i class="bi bi-lock"></i> Protected by secure authentication
                </div>
            </div>
        </div>
    </div>
</section>

<section class="stats-band">
    <div class="stats-band-inner">
        <div class="stats-band-item">
            <span class="num"><?= number_format($totalResidents) ?></span>
            <span class="lbl">Registered Residents</span>
        </div>
        <div class="stats-band-item">
            <span class="num"><?= number_format($totalRequests) ?></span>
            <span class="lbl">Service Requests</span>
        </div>
        <div class="stats-band-item">
            <span class="num"><?= number_format($releasedRequests) ?></span>
            <span class="lbl">Certificates Released</span>
        </div>
        <div class="stats-band-item">
            <span class="num"><?= number_format($activePrograms) ?></span>
            <span class="lbl">Community Programs</span>
        </div>
    </div>
</section>

<section class="section" id="services">
    <div class="section-head">
        <span class="section-eyebrow">Barangay Services</span>
        <h2>Certificates and clearances, made simple</h2>
        <p>Submit your request online and track its progress from review to release. Fees and processing times are set by the barangay.</p>
    </div>
    <div class="service-grid">
        <?php foreach ($services as $svc): ?>
            <div class="service-card">
                <div class="sc-icon"><i class="bi <?= e($svc['icon'] ?: 'bi-file-earmark-text') ?>"></i></div>
                <h3><?= e($svc['name']) ?></h3>
                <p><?= e(excerpt((string) $svc['description'], 120)) ?></p>
                <div class="sc-foot">
                    <span class="sc-fee">Fee: <strong><?= ((float) $svc['fee'] > 0) ? format_money((float) $svc['fee']) : 'Free' ?></strong></span>
                    <a class="sc-link" href="<?= $user ? url('resident/request_new.php?service=' . (int) $svc['id']) : url('auth/login.php') ?>">Request <i class="bi bi-arrow-right"></i></a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="section section-alt" id="about">
    <div class="section-head center">
        <span class="section-eyebrow">How it works</span>
        <h2>From request to release in three steps</h2>
        <p>A transparent process designed to save you a trip to the barangay hall.</p>
    </div>
    <div class="how-grid">
        <div class="how-card">
            <div class="how-num">1</div>
            <h3>Create your account</h3>
            <p>Register with your basic information to access the resident portal securely.</p>
        </div>
        <div class="how-card">
            <div class="how-num">2</div>
            <h3>Submit your request</h3>
            <p>Choose a certificate, state your purpose, and attach any supporting documents.</p>
        </div>
        <div class="how-card">
            <div class="how-num">3</div>
            <h3>Track and receive</h3>
            <p>Follow your request status online and pick up your certificate once released.</p>
        </div>
    </div>
</section>

<section class="section">
    <div class="section-head" style="display:flex;align-items:flex-end;justify-content:space-between;gap:20px;max-width:none;flex-wrap:wrap">
        <div style="max-width:600px">
            <span class="section-eyebrow">Announcements</span>
            <h2>Latest from your barangay</h2>
            <p>Advisories, activities and important community updates.</p>
        </div>
        <a class="btn btn-soft" href="<?= url('announcements.php') ?>">View all announcements <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="announcement-grid">
        <?php if (!$announcements): ?>
            <div class="empty-state" style="grid-column:1/-1">
                <div class="empty-icon"><i class="bi bi-megaphone"></i></div>
                <strong>No announcements yet</strong>
                <p>Check back soon for community updates.</p>
            </div>
        <?php endif; ?>
        <?php foreach ($announcements as $a): ?>
            <a class="announcement-card" href="<?= url('announcement.php?id=' . (int) $a['id']) ?>" style="color:inherit">
                <div class="ac-top">
                    <span class="chip"><?= e($a['category']) ?></span>
                    <span class="ac-date"><i class="bi bi-calendar3"></i> <?= e(format_date($a['published_at'] ?: $a['created_at'])) ?></span>
                </div>
                <h3><?= e($a['title']) ?></h3>
                <p><?= e(excerpt((string) $a['content'], 150)) ?></p>
                <span class="sc-link">Read more <i class="bi bi-arrow-right"></i></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<section class="section section-alt">
    <div class="section-head" style="display:flex;align-items:flex-end;justify-content:space-between;gap:20px;max-width:none;flex-wrap:wrap">
        <div style="max-width:600px">
            <span class="section-eyebrow">Programs &amp; Projects</span>
            <h2>Building a better community</h2>
            <p>Track the programs and projects currently serving our residents.</p>
        </div>
        <a class="btn btn-soft" href="<?= url('programs.php') ?>">View all programs <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="program-grid">
        <?php foreach ($programs as $p): ?>
            <?php
            $icon = match ($p['category']) {
                'Health' => 'bi-heart-pulse',
                'Environment' => 'bi-tree',
                'Infrastructure' => 'bi-cone-striped',
                'Livelihood' => 'bi-briefcase',
                'Nutrition' => 'bi-egg-fried',
                default => 'bi-people',
            };
            ?>
            <div class="program-card">
                <div class="program-media">
                    <?php if (!empty($p['image'])): ?>
                        <img src="<?= e(url($p['image'])) ?>" alt="<?= e($p['title']) ?>">
                    <?php else: ?>
                        <i class="bi <?= $icon ?>"></i>
                    <?php endif; ?>
                </div>
                <div class="program-body">
                    <div style="margin-bottom:8px"><?= status_badge($p['status']) ?></div>
                    <h3><?= e($p['title']) ?></h3>
                    <p><?= e(excerpt((string) $p['description'], 110)) ?></p>
                    <div class="program-meta">
                        <span><i class="bi bi-geo-alt"></i> <?= e($p['location'] ?: 'Barangay-wide') ?></span>
                        <span><i class="bi bi-people"></i> <?= number_format((int) $p['target_beneficiaries']) ?> target</span>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="section" id="contact">
    <div class="cta-band">
        <div>
            <h2>Ready to avail a barangay service?</h2>
            <p>Create your resident account and submit your first request online in minutes.</p>
        </div>
        <div class="cta-actions">
            <?php if ($user): ?>
                <a class="btn btn-accent btn-lg" href="<?= dashboard_url($user) ?>"><i class="bi bi-speedometer2"></i> Open dashboard</a>
            <?php else: ?>
                <a class="btn btn-accent btn-lg" href="<?= url('auth/register.php') ?>"><i class="bi bi-person-plus"></i> Register now</a>
                <a class="btn btn-light-navy btn-lg" href="<?= url('auth/login.php') ?>">Sign in</a>
            <?php endif; ?>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:18px;margin-top:18px">
        <div class="card-ui"><div class="card-body-ui">
            <div class="stat-icon tone-blue" style="margin-bottom:12px"><i class="bi bi-geo-alt"></i></div>
            <h3 style="font-size:14px;margin:0 0 4px">Visit the barangay hall</h3>
            <p class="text-sm" style="color:var(--muted);margin:0"><?= e(setting('address', '')) ?><br><?= e(setting('municipality', '')) ?>, <?= e(setting('province', '')) ?></p>
        </div></div>
        <div class="card-ui"><div class="card-body-ui">
            <div class="stat-icon tone-green" style="margin-bottom:12px"><i class="bi bi-telephone"></i></div>
            <h3 style="font-size:14px;margin:0 0 4px">Call or email us</h3>
            <p class="text-sm" style="color:var(--muted);margin:0"><?= e(setting('contact_number', '—')) ?><br><?= e(setting('email', '—')) ?></p>
        </div></div>
        <div class="card-ui"><div class="card-body-ui">
            <div class="stat-icon tone-amber" style="margin-bottom:12px"><i class="bi bi-clock"></i></div>
            <h3 style="font-size:14px;margin:0 0 4px">Office hours</h3>
            <p class="text-sm" style="color:var(--muted);margin:0"><?= e(setting('office_hours', 'Monday to Friday, 8:00 AM – 5:00 PM')) ?></p>
        </div></div>
        <?php if ($officials): ?>
        <div class="card-ui"><div class="card-body-ui">
            <div class="stat-icon tone-navy" style="margin-bottom:12px"><i class="bi bi-person-badge"></i></div>
            <h3 style="font-size:14px;margin:0 0 4px">Barangay officials</h3>
            <p class="text-sm" style="color:var(--muted);margin:0"><?= (int) $activeOfficials ?> active officials serving our community.</p>
        </div></div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/public_footer.php'; ?>
