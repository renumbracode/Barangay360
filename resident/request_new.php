<?php
/**
 * Resident: submit a new barangay certificate / service request.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_resident();

$user = current_user();
$residentId = (int) ($user['resident_id'] ?? 0);

$stmt = db()->query('SELECT * FROM service_types WHERE is_active = 1 ORDER BY name');
$services = $stmt->fetchAll();

$selectedService = (string) old('service_type_id', (string) input_int('service'));
$purpose = old('purpose');

$stmt = db()->prepare('SELECT first_name, last_name, middle_name, suffix, resident_code, purok, verified
                       FROM residents WHERE id = ? LIMIT 1');
$stmt->execute([$residentId]);
$resident = $stmt->fetch() ?: null;

$pageTitle = 'Request a Certificate';
$pageSubtitle = 'Choose a service, tell us its purpose and attach any supporting documents.';
$activeNav = 'request-new';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => url('resident/index.php')],
    ['label' => 'Request a Certificate'],
];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('resident/requests.php') . '"><i class="bi bi-files"></i> My requests</a>';
$pageScripts = '<script>
document.querySelectorAll(".choice-card input[type=radio]").forEach(function (input) {
    input.addEventListener("change", function () {
        document.querySelectorAll(".choice-card").forEach(function (card) { card.classList.remove("is-selected"); });
        if (input.checked) input.closest(".choice-card").classList.add("is-selected");
    });
});
</script>';
require __DIR__ . '/../includes/header.php';
?>

<?php if ($residentId <= 0 || !$resident): ?>
    <div class="card-ui">
        <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-person-exclamation"></i></div>
            <strong>Resident record required</strong>
            <p>Your account is not linked to a resident record, so requests cannot be submitted yet. Please contact the barangay office.</p>
            <a class="btn btn-soft" href="<?= url('resident/index.php') ?>"><i class="bi bi-arrow-left"></i> Back to dashboard</a>
        </div>
    </div>
<?php else: ?>
    <div class="card-ui">
        <div class="card-body-ui">
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <span class="stat-icon tone-blue" style="width:48px;height:48px;font-size:20px"><i class="bi bi-person-check"></i></span>
                <div class="flex-grow-1">
                    <strong style="display:block;font-size:14.5px;color:#0b1f33">Requesting as <?= e(full_name($resident)) ?></strong>
                    <span class="text-muted-2" style="font-size:12px">
                        <?= e($resident['resident_code']) ?> · <?= e($resident['purok']) ?> ·
                        <?= (int) $resident['verified'] === 1 ? 'Verified resident' : 'Verification pending' ?>
                    </span>
                </div>
                <?php if ((int) $resident['verified'] === 0): ?>
                    <span class="chip" style="background:#fef4d8;color:#a16207"><i class="bi bi-exclamation-triangle"></i> Some services may require verification</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <form method="post" action="<?= url('actions/requests.php?action=create') ?>" enctype="multipart/form-data" data-loading>
        <?= csrf_field() ?>
        <div class="row g-4 mt-1">
            <div class="col-xl-8">
                <div class="card-ui mb-0">
                    <div class="card-head">
                        <div class="card-head-left">
                            <h2 class="card-title"><i class="bi bi-ui-checks-grid"></i> Select a service</h2>
                            <p class="card-subtitle">Pick the certificate or service you need from the barangay.</p>
                        </div>
                        <div class="card-tools">
                            <span class="chip chip-neutral"><i class="bi bi-shield-check"></i> Official barangay service</span>
                        </div>
                    </div>
                    <div class="card-body-ui">
                        <?php if (!$services): ?>
                            <div class="empty-state" style="padding:24px 10px">
                                <div class="empty-icon"><i class="bi bi-inboxes"></i></div>
                                <strong>No services are available</strong>
                                <p>Please check back later or contact the barangay office for assistance.</p>
                            </div>
                        <?php else: ?>
                            <div class="choice-grid">
                                <?php foreach ($services as $service): ?>
                                    <label class="choice-card <?= $selectedService === (string) $service['id'] ? 'is-selected' : '' ?>">
                                        <input type="radio" name="service_type_id" value="<?= (int) $service['id'] ?>" <?= checked($selectedService === (string) $service['id']) ?> required>
                                        <span class="choice-icon"><i class="bi <?= e($service['icon'] ?: 'bi-file-earmark-text') ?>"></i></span>
                                        <span class="choice-body">
                                            <strong><?= e($service['name']) ?></strong>
                                            <span class="choice-desc"><?= e(excerpt((string) $service['description'], 110)) ?></span>
                                            <span class="choice-meta">
                                                <span><i class="bi bi-tag"></i> <?= (float) $service['fee'] > 0 ? format_money((float) $service['fee']) : 'Free' ?></span>
                                                <span><i class="bi bi-clock"></i> <?= (int) $service['processing_days'] ?> working day<?= (int) $service['processing_days'] === 1 ? '' : 's' ?></span>
                                            </span>
                                        </span>
                                        <span class="choice-check"><i class="bi bi-check-lg"></i></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card-ui">
                    <div class="card-head">
                        <div class="card-head-left">
                            <h2 class="card-title"><i class="bi bi-pencil-square"></i> Purpose of request</h2>
                            <p class="card-subtitle">Tell the barangay why you need this document.</p>
                        </div>
                    </div>
                    <div class="card-body-ui">
                        <div class="mb-3">
                            <label class="form-label" for="purpose">Purpose <span class="req">*</span></label>
                            <textarea class="form-control <?= field_error('purpose') ?>" id="purpose" name="purpose" rows="5"
                                      maxlength="1500" required placeholder="e.g. For scholarship application, employment requirement, financial assistance, school enrollment…"><?= e($purpose) ?></textarea>
                            <?= error_message('purpose') ?>
                            <div class="form-hint">At least 10 characters. Be specific so staff can prepare the correct document.</div>
                        </div>

                        <div class="form-section-title"><i class="bi bi-paperclip"></i> Supporting documents (optional)</div>
                        <label class="upload-drop" for="attachments">
                            <i class="bi bi-cloud-arrow-up"></i>
                            <strong>Attach supporting documents</strong>
                            <span>PDF, JPG, PNG, WEBP, DOC or DOCX · up to 5 MB each</span>
                            <input type="file" id="attachments" name="attachments[]" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" multiple data-file-input="#attachmentNames">
                        </label>
                        <div class="form-hint text-center mt-2" id="attachmentNames" data-empty="No files selected">No files selected</div>
                        <div class="form-hint mt-2"><i class="bi bi-info-circle"></i> Attachments are optional but help speed up verification.</div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card-ui mb-0">
                    <div class="card-head">
                        <div class="card-head-left">
                            <h2 class="card-title"><i class="bi bi-list-check"></i> Before you submit</h2>
                        </div>
                    </div>
                    <div class="card-body-ui">
                        <div class="list-row">
                            <span class="list-icon"><i class="bi bi-1-circle"></i></span>
                            <span class="list-body"><strong>Choose the right service</strong><p>Each certificate serves a specific purpose. Pick the one that matches your need.</p></span>
                        </div>
                        <div class="list-row">
                            <span class="list-icon"><i class="bi bi-2-circle"></i></span>
                            <span class="list-body"><strong>State a clear purpose</strong><p>Staff use this to prepare and verify your document.</p></span>
                        </div>
                        <div class="list-row">
                            <span class="list-icon"><i class="bi bi-3-circle"></i></span>
                            <span class="list-body"><strong>Wait for approval</strong><p>You will receive a notification when your request is approved or ready for pickup.</p></span>
                        </div>
                        <div class="alert-ui alert-info mt-2" style="margin-bottom:0">
                            <i class="bi bi-cash-coin"></i>
                            <div>Some services may require a fee payable at the barangay hall upon release. Your request summary will show the amount.</div>
                        </div>
                    </div>
                </div>

                <div class="card-ui">
                    <div class="card-head">
                        <div class="card-head-left">
                            <h2 class="card-title"><i class="bi bi-headset"></i> Need help?</h2>
                        </div>
                    </div>
                    <div class="card-body-ui">
                        <p class="text-muted-2" style="font-size:12.5px;line-height:1.65;margin:0 0 12px">
                            Visit the barangay hall during office hours or contact the number below for assistance with your request.
                        </p>
                        <dl class="detail-list">
                            <div class="detail-row"><dt>Barangay office</dt><dd style="max-width:58%;text-align:left"><?= e(setting('barangay_hall_address', setting('barangay_name', 'Barangay San Isidro'))) ?></dd></div>
                            <div class="detail-row"><dt>Contact</dt><dd><?= e(setting('contact_number', '—')) ?></dd></div>
                            <div class="detail-row"><dt>Office hours</dt><dd><?= e(setting('office_hours', 'Mon–Fri, 8:00 AM – 5:00 PM')) ?></dd></div>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-body-ui">
                <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
                    <div class="form-hint" style="margin:0">
                        <i class="bi bi-shield-check"></i> Your request is submitted securely and tracked with a reference number.
                    </div>
                    <div class="d-flex gap-2">
                        <a class="btn btn-soft" href="<?= url('resident/index.php') ?>">Cancel</a>
                        <button class="btn btn-navy" type="submit" <?= !$services ? 'disabled' : '' ?>><i class="bi bi-send"></i> Submit request</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
