<?php
/**
 * Service types and certificate template management (administrator only).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$editId = input_int('edit');
$isNew = isset($_GET['new']);
$editService = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM service_types WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editService = $stmt->fetch();
    if (!$editService) {
        flash('error', 'Service type not found.');
        redirect('admin/service_types.php');
    }
    $isNew = false;
} elseif (has_form_errors()) {
    $isNew = true;
}

$services = db()->query('SELECT s.*, (SELECT COUNT(*) FROM service_requests r WHERE r.service_type_id = s.id) AS request_count
                         FROM service_types s ORDER BY s.is_active DESC, s.name')->fetchAll();
$stats = db()->query('SELECT COUNT(*) AS total_count, SUM(is_active = 1) AS active_count,
                             SUM(requires_approval = 1) AS approval_count,
                             COALESCE(AVG(processing_days),0) AS avg_days,
                             COALESCE(SUM(fee),0) AS total_fees
                      FROM service_types')->fetch();

$val = static function (string $key, string $fallback = '') use ($editService): string {
    $old = old($key, '__b360_missing__');
    if ($old !== '__b360_missing__') return (string) $old;
    if ($editService && array_key_exists($key, $editService)) return (string) $editService[$key];
    return $fallback;
};

$pageTitle = $editService ? 'Edit service type' : ($isNew ? 'New service type' : 'Service Types');
$pageSubtitle = 'Define the certificates residents can request and their printable templates.';
$activeNav = 'settings';
$breadcrumbs = [
    ['label' => 'Settings', 'url' => url('admin/settings.php')],
    ['label' => 'Service Types'],
];
if ($editService || $isNew) $breadcrumbs[] = ['label' => $editService ? 'Edit service' : 'New service'];
$pageActions = ($editService || $isNew)
    ? '<a class="btn btn-soft btn-sm" href="' . url('admin/service_types.php') . '"><i class="bi bi-arrow-left"></i> Back to services</a>'
    : '<a class="btn btn-navy btn-sm" href="' . url('admin/service_types.php?new=1') . '"><i class="bi bi-plus-lg"></i> New service type</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<?php if ($editService || $isNew): ?>
    <div class="card-ui">
        <div class="card-head">
            <div class="card-head-left">
                <h2 class="card-title"><i class="bi bi-file-earmark-medical"></i> <?= $editService ? 'Edit service type' : 'Create a service type' ?></h2>
                <p class="card-subtitle">Fees, processing time and the certificate template are shown to residents before they submit.</p>
            </div>
        </div>
        <div class="card-body-ui">
            <form method="post" action="<?= url('actions/service_types.php?action=save') ?>" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) ($editService['id'] ?? 0) ?>">
                <div class="row g-4">
                    <div class="col-lg-7">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="name">Service name <span class="req">*</span></label>
                                <input type="text" class="form-control <?= field_error('name') ?>" id="name" name="name" value="<?= e($val('name')) ?>" maxlength="120" required placeholder="e.g. Barangay Clearance">
                                <?= error_message('name') ?>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="code">Service code <span class="req">*</span></label>
                                <input type="text" class="form-control <?= field_error('code') ?>" id="code" name="code" value="<?= e($val('code')) ?>" maxlength="40" required placeholder="CLEARANCE">
                                <?= error_message('code') ?>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="fee">Fee (₱)</label>
                                <input type="number" class="form-control <?= field_error('fee') ?>" id="fee" name="fee" value="<?= e($val('fee', '0')) ?>" min="0" step="0.01">
                                <?= error_message('fee') ?>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="processing_days">Processing days</label>
                                <input type="number" class="form-control" id="processing_days" name="processing_days" value="<?= e($val('processing_days', '3')) ?>" min="0" max="365">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="icon">Bootstrap icon class</label>
                                <input type="text" class="form-control" id="icon" name="icon" value="<?= e($val('icon', 'bi-file-earmark-text')) ?>" maxlength="60" list="iconChoices">
                                <datalist id="iconChoices">
                                    <?php foreach (['bi-file-earmark-text', 'bi-file-earmark-check', 'bi-house-check', 'bi-briefcase', 'bi-shop', 'bi-heart-pulse', 'bi-basket', 'bi-truck', 'bi-person-badge', 'bi-building', 'bi-tree'] as $icon): ?><option value="<?= e($icon) ?>"><?php endforeach; ?>
                                </datalist>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="description">Description shown to residents</label>
                                <textarea class="form-control" id="description" name="description" rows="3" maxlength="2000" placeholder="What this certificate is for and who can request it…"><?= e($val('description')) ?></textarea>
                            </div>
                            <div class="col-12">
                                <div class="d-flex gap-4 flex-wrap">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="requires_approval" name="requires_approval" value="1" <?= checked((bool) ((int) $val('requires_approval', $editService ? (string) $editService['requires_approval'] : '1'))) ?>>
                                        <label class="form-check-label" for="requires_approval">Requires Captain/Admin approval</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= checked((bool) ((int) $val('is_active', $editService ? (string) $editService['is_active'] : '1'))) ?>>
                                        <label class="form-check-label" for="is_active">Visible and requestable online</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <label class="form-label" for="template_content">Certificate template</label>
                        <textarea class="form-control" id="template_content" name="template_content" rows="13" placeholder="Leave blank to use the standard certificate wording."><?= e($val('template_content')) ?></textarea>
                        <div class="form-hint mt-2" style="line-height:1.8">
                            Placeholders replaced automatically:
                            <div class="d-flex flex-wrap gap-1 mt-1">
                                <?php foreach (['{{resident_name}}', '{{age}}', '{{civil_status}}', '{{address}}', '{{purok}}', '{{barangay}}', '{{municipality}}', '{{province}}', '{{purpose}}', '{{date}}', '{{reference}}', '{{certificate_no}}', '{{captain}}', '{{secretary}}'] as $tag): ?>
                                    <code style="font-size:10px;background:#eef3f9;color:#14406b;padding:2px 5px;border-radius:4px"><?= e($tag) ?></code>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a class="btn btn-soft" href="<?= url('admin/service_types.php') ?>">Cancel</a>
                    <button class="btn btn-navy" type="submit"><i class="bi bi-check2"></i> <?= $editService ? 'Save changes' : 'Create service type' ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-1">
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-navy"><i class="bi bi-file-earmark-medical"></i></span><div><strong><?= number_format((int) $stats['total_count']) ?></strong><span>Service types</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-green"><i class="bi bi-toggle-on"></i></span><div><strong><?= number_format((int) $stats['active_count']) ?></strong><span>Active online</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-blue"><i class="bi bi-clock"></i></span><div><strong><?= number_format((int) round((float) $stats['avg_days'])) ?></strong><span>Avg. processing days</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-amber"><i class="bi bi-cash-coin"></i></span><div><strong><?= format_money((float) $stats['total_fees']) ?></strong><span>Combined fees</span></div></div></div>
</div>

<div class="card-ui">
    <div class="card-head">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-list-check"></i> Configured services</h2>
            <p class="card-subtitle"><?= number_format(count($services)) ?> service<?= count($services) === 1 ? '' : 's' ?> configured</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table-ui">
            <thead><tr><th>Service</th><th>Code</th><th class="num">Fee</th><th class="num">Processing</th><th class="num">Requests</th><th>Approval</th><th>Status</th><th class="cell-actions">Actions</th></tr></thead>
            <tbody>
                <?php if (!$services): ?>
                    <tr><td colspan="8"><div class="table-empty"><i class="bi bi-file-earmark-medical"></i><strong>No service types yet</strong><span>Create the first certificate service residents can request.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($services as $svc): ?>
                    <tr>
                        <td style="max-width:340px">
                            <div class="cell-person">
                                <span class="stat-icon tone-blue" style="width:36px;height:36px;font-size:16px;border-radius:9px"><i class="bi <?= e($svc['icon'] ?: 'bi-file-earmark-text') ?>"></i></span>
                                <div>
                                    <div class="cell-main"><?= e($svc['name']) ?></div>
                                    <div class="cell-sub"><?= e(excerpt((string) $svc['description'], 72)) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><span class="chip chip-neutral" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:10.5px"><?= e($svc['code']) ?></span></td>
                        <td class="num"><?= (float) $svc['fee'] > 0 ? format_money((float) $svc['fee']) : 'Free' ?></td>
                        <td class="num"><?= (int) $svc['processing_days'] ?> day<?= (int) $svc['processing_days'] === 1 ? '' : 's' ?></td>
                        <td class="num"><?= number_format((int) $svc['request_count']) ?></td>
                        <td><?= (int) $svc['requires_approval'] === 1 ? '<span class="badge-status is-review">Required</span>' : '<span class="badge-status is-neutral">Auto</span>' ?></td>
                        <td><?= (int) $svc['is_active'] === 1 ? '<span class="badge-status is-approved">Active</span>' : '<span class="badge-status is-cancelled">Hidden</span>' ?></td>
                        <td class="cell-actions">
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/service_types.php?edit=' . (int) $svc['id']) ?>" title="Edit service"><i class="bi bi-pencil"></i></a>
                            <form method="post" action="<?= url('actions/service_types.php?action=toggle') ?>" class="d-inline" data-loading>
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $svc['id'] ?>">
                                <button class="btn btn-soft btn-sm" type="submit" title="<?= (int) $svc['is_active'] === 1 ? 'Hide from portal' : 'Show on portal' ?>"><i class="bi <?= (int) $svc['is_active'] === 1 ? 'bi-eye-slash' : 'bi-eye' ?>"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
