<?php
$barangayName = setting('barangay_name', 'Barangay San Isidro');
$barangayAddress = setting('address', 'Barangay Hall');
$barangayContact = setting('contact_number', '');
$barangayEmail = setting('email', '');
$officeHours = setting('office_hours', '');
$servicesFooter = [];
try {
    $servicesFooter = db()->query('SELECT name, code FROM service_types WHERE is_active = 1 ORDER BY name LIMIT 6')->fetchAll();
} catch (Throwable $e) {
    $servicesFooter = [];
}
?>
<footer class="site-footer" id="contact">
    <div class="site-footer-inner">
        <div class="footer-grid">
            <div>
                <div class="footer-brand">
                    <div class="brand-mark"><i class="bi bi-buildings"></i></div>
                    <strong><?= e(APP_NAME) ?></strong>
                </div>
                <p>The official barangay information and service portal of <?= e($barangayName) ?>. We are committed to transparent, efficient and accessible public service for every resident.</p>
                <p style="color:rgba(255,255,255,.4);font-size:11.5px;margin-top:14px"><?= e(setting('system_tagline', 'Serving our community with transparency and care.')) ?></p>
            </div>
            <div>
                <h4>Quick Links</h4>
                <a href="<?= url('index.php') ?>">Home</a>
                <a href="<?= url('index.php#services') ?>">Barangay services</a>
                <a href="<?= url('announcements.php') ?>">Announcements</a>
                <a href="<?= url('programs.php') ?>">Programs &amp; projects</a>
                <a href="<?= url('auth/login.php') ?>">Sign in</a>
                <a href="<?= url('auth/register.php') ?>">Create an account</a>
            </div>
            <div>
                <h4>Services</h4>
                <?php foreach ($servicesFooter as $svc): ?>
                    <a href="<?= url('auth/login.php') ?>"><?= e($svc['name']) ?></a>
                <?php endforeach; ?>
                <?php if (!$servicesFooter): ?>
                    <a href="<?= url('index.php#services') ?>">View all services</a>
                <?php endif; ?>
            </div>
            <div>
                <h4>Contact Us</h4>
                <div class="footer-contact"><i class="bi bi-geo-alt"></i><span><?= e($barangayAddress) ?><br><?= e(setting('municipality', '')) ?>, <?= e(setting('province', '')) ?></span></div>
                <?php if ($barangayContact): ?>
                    <div class="footer-contact"><i class="bi bi-telephone"></i><span><?= e($barangayContact) ?></span></div>
                <?php endif; ?>
                <?php if ($barangayEmail): ?>
                    <div class="footer-contact"><i class="bi bi-envelope"></i><span><?= e($barangayEmail) ?></span></div>
                <?php endif; ?>
                <?php if ($officeHours): ?>
                    <div class="footer-contact"><i class="bi bi-clock"></i><span><?= e($officeHours) ?></span></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> <?= e($barangayName) ?>. All rights reserved.</span>
            <span>Powered by <?= e(APP_NAME) ?> · Barangay Information System</span>
        </div>
    </div>
</footer>

<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
