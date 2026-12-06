        </main>

        <footer class="app-footer">
            <div>&copy; <?= date('Y') ?> <?= e(setting('barangay_name', 'Barangay San Isidro')) ?>. All rights reserved.</div>
            <div><?= e(APP_NAME) ?><span class="footer-dot">·</span>v<?= e(APP_VERSION) ?><span class="footer-dot">·</span>Barangay Information System</div>
        </footer>
    </div>
</div>

<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
<?= $pageScripts ?? '' ?>
<?php clear_form_state(); ?>
</body>
</html>
