<?php
/**
 * Barangay identity and system settings (administrator only).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$settings = all_settings();
$value = static fn (string $key, string $fallback = ''): string => (string) ($settings[$key] ?? $fallback);

$systemInfo = [
    'Application' => APP_NAME . ' v' . APP_VERSION,
    'PHP version' => PHP_VERSION,
    'Database' => 'MySQL / MariaDB via PDO',
    'Server time' => date('F j, Y g:i A'),
    'Session timeout' => SESSION_TIMEOUT_MINUTES . ' minutes',
    'Timezone' => date_default_timezone_get(),
];

$pageTitle = 'System Settings';
$pageSubtitle = 'Configure the barangay profile, certificate defaults and contact details.';
$activeNav = 'settings';
$breadcrumbs = [['label' => 'System Settings']];
$pageActions = '';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="alert-ui alert-info mb-3">
    <i class="bi bi-info-circle"></i>
    <div>These settings are used across the public website, certificates, printable reports and notification emails. Changes take effect immediately.</div>
</div>

<form method="post" action="<?= url('actions/settings.php?action=save') ?>" data-loading>
    <?= csrf_field() ?>
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-ui">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-buildings"></i> Barangay identity</h2>
                        <p class="card-subtitle">Official name and location shown on the portal and certificates.</p>
                    </div>
                </div>
                <div class="card-body-ui">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label" for="barangay_name">Barangay name <span class="req">*</span></label>
                            <input type="text" class="form-control" id="barangay_name" name="barangay_name" value="<?= e($value('barangay_name', 'Barangay San Isidro')) ?>" maxlength="150" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="system_tagline">Portal tagline</label>
                            <input type="text" class="form-control" id="system_tagline" name="system_tagline" value="<?= e($value('system_tagline')) ?>" maxlength="180" placeholder="Service portal tagline">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="municipality">City / Municipality</label>
                            <input type="text" class="form-control" id="municipality" name="municipality" value="<?= e($value('municipality')) ?>" maxlength="120">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="province">Province</label>
                            <input type="text" class="form-control" id="province" name="province" value="<?= e($value('province')) ?>" maxlength="120">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="address">Office address</label>
                            <input type="text" class="form-control" id="address" name="address" value="<?= e($value('address')) ?>" maxlength="255" placeholder="Barangay hall address">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-ui">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-telephone"></i> Contact &amp; office hours</h2>
                        <p class="card-subtitle">Details displayed on the public contact section.</p>
                    </div>
                </div>
                <div class="card-body-ui">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="contact_number">Contact number</label>
                            <input type="text" class="form-control" id="contact_number" name="contact_number" value="<?= e($value('contact_number')) ?>" maxlength="60" placeholder="(02) 8XXX XXXX">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="email">Office email</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= e($value('email')) ?>" maxlength="150" placeholder="barangay@example.gov.ph">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="office_hours">Office hours</label>
                            <input type="text" class="form-control" id="office_hours" name="office_hours" value="<?= e($value('office_hours')) ?>" maxlength="180" placeholder="Monday to Friday, 8:00 AM – 5:00 PM">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-ui">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-person-badge"></i> Signatories</h2>
                        <p class="card-subtitle">Names printed on generated certificates and official documents.</p>
                    </div>
                </div>
                <div class="card-body-ui">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="captain_name">Punong Barangay</label>
                            <input type="text" class="form-control" id="captain_name" name="captain_name" value="<?= e($value('captain_name')) ?>" maxlength="150">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="secretary_name">Barangay Secretary</label>
                            <input type="text" class="form-control" id="secretary_name" name="secretary_name" value="<?= e($value('secretary_name')) ?>" maxlength="150">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="treasurer_name">Barangay Treasurer</label>
                            <input type="text" class="form-control" id="treasurer_name" name="treasurer_name" value="<?= e($value('treasurer_name')) ?>" maxlength="150">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-ui">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-award"></i> Certificate defaults</h2>
                        <p class="card-subtitle">Used on the certificate header and when a service has no custom template.</p>
                    </div>
                </div>
                <div class="card-body-ui">
                    <div class="mb-3">
                        <label class="form-label" for="certificate_intro">Certificate republic line</label>
                        <input type="text" class="form-control" id="certificate_intro" name="certificate_intro" value="<?= e($value('certificate_intro', 'Republic of the Philippines')) ?>" maxlength="150">
                    </div>
                    <div class="form-hint"><i class="bi bi-info-circle"></i> Individual certificate wording is configured per service under <a href="<?= url('admin/service_types.php') ?>">Service Types</a>.</div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card-ui">
                <div class="card-head"><h2 class="card-title"><i class="bi bi-eye"></i> Live preview</h2></div>
                <div class="card-body-ui">
                    <div style="background:linear-gradient(135deg,#14406b,#1c5288);border-radius:12px;padding:20px;color:#fff">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <span class="brand-mark" style="background:rgba(255,255,255,.14);color:#fff"><i class="bi bi-buildings"></i></span>
                            <div>
                                <strong style="display:block;font-size:14px"><?= e($value('barangay_name', 'Barangay San Isidro')) ?></strong>
                                <span style="font-size:11px;color:rgba(255,255,255,.65)">Official Service Portal</span>
                            </div>
                        </div>
                        <p style="font-size:12px;line-height:1.65;color:rgba(255,255,255,.78);margin:0 0 12px">
                            <?= e($value('system_tagline', 'Barangay services, made simple and accessible for every resident.')) ?>
                        </p>
                        <div style="font-size:11px;color:rgba(255,255,255,.7);line-height:1.9">
                            <?php if ($value('address')): ?><div><i class="bi bi-geo-alt"></i> <?= e($value('address')) ?></div><?php endif; ?>
                            <?php if ($value('municipality') || $value('province')): ?><div><i class="bi bi-map"></i> <?= e(trim($value('municipality') . ', ' . $value('province'), ', ')) ?></div><?php endif; ?>
                            <?php if ($value('contact_number')): ?><div><i class="bi bi-telephone"></i> <?= e($value('contact_number')) ?></div><?php endif; ?>
                            <?php if ($value('email')): ?><div><i class="bi bi-envelope"></i> <?= e($value('email')) ?></div><?php endif; ?>
                            <?php if ($value('office_hours')): ?><div><i class="bi bi-clock"></i> <?= e($value('office_hours')) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="form-hint mt-3">The preview updates after saving. Refresh the public site to review the result.</div>
                </div>
            </div>

            <div class="card-ui">
                <div class="card-head"><h2 class="card-title"><i class="bi bi-info-circle"></i> System information</h2></div>
                <div class="card-body-ui">
                    <dl class="detail-list">
                        <?php foreach ($systemInfo as $label => $info): ?>
                            <div class="detail-row"><dt><?= e($label) ?></dt><dd style="max-width:62%;text-align:left"><?= e($info) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>

            <div class="card-ui">
                <div class="card-head"><h2 class="card-title"><i class="bi bi-shield-check"></i> Security</h2></div>
                <div class="card-body-ui">
                    <p style="font-size:12.5px;line-height:1.7;color:#5b6b80;margin:0 0 12px">Passwords are stored using PHP's secure hashing algorithm. All forms are CSRF protected and uploads are validated before storage.</p>
                    <a class="btn btn-soft btn-sm w-100" href="<?= url('admin/activity_logs.php') ?>"><i class="bi bi-clock-history"></i> Review activity logs</a>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2 mt-4">
        <a class="btn btn-soft" href="<?= url('admin/settings.php') ?>">Discard changes</a>
        <button class="btn btn-navy" type="submit"><i class="bi bi-check2"></i> Save settings</button>
    </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
