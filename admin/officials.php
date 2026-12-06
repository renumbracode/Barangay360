<?php
/**
 * Barangay officials directory management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles(['admin', 'staff']);

$editId = input_int('edit');
$isNew = isset($_GET['new']);
$editOfficial = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM barangay_officials WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editOfficial = $stmt->fetch();
    if (!$editOfficial) {
        flash('error', 'Official not found.');
        redirect('admin/officials.php');
    }
    $isNew = false;
} elseif (has_form_errors()) {
    $isNew = true;
}

$officials = db()->query('SELECT o.*, r.resident_code
                          FROM barangay_officials o
                          LEFT JOIN residents r ON r.id = o.resident_id
                          ORDER BY o.is_active DESC, o.sort_order ASC, o.full_name')->fetchAll();
$residents = db()->query("SELECT id, resident_code, first_name, middle_name, last_name, suffix, purok
                          FROM residents WHERE status = 'active' ORDER BY last_name, first_name")->fetchAll();
$stats = db()->query("SELECT COUNT(*) AS total_count, SUM(is_active = 1) AS active_count,
                             COUNT(DISTINCT position) AS position_count
                      FROM barangay_officials")->fetch();

$val = static function (string $key, string $fallback = '') use ($editOfficial): string {
    $old = old($key, '__b360_missing__');
    if ($old !== '__b360_missing__') return (string) $old;
    if ($editOfficial && array_key_exists($key, $editOfficial)) return (string) $editOfficial[$key];
    return $fallback;
};

$positions = ['Punong Barangay', 'Barangay Kagawad', 'Barangay Secretary', 'Barangay Treasurer', 'SK Chairperson', 'SK Kagawad', 'Barangay Tanod', 'Barangay Health Worker', 'Lupon Member'];

$pageTitle = $editOfficial ? 'Edit official' : ($isNew ? 'Add official' : 'Barangay Officials');
$pageSubtitle = 'Maintain the roster of elected and appointed barangay officials.';
$activeNav = 'officials';
$breadcrumbs = [['label' => 'Barangay Officials']];
if ($editOfficial || $isNew) $breadcrumbs[] = ['label' => $editOfficial ? 'Edit official' : 'Add official'];
$pageActions = ($editOfficial || $isNew)
    ? '<a class="btn btn-soft btn-sm" href="' . url('admin/officials.php') . '"><i class="bi bi-arrow-left"></i> Back to officials</a>'
    : '<a class="btn btn-navy btn-sm" href="' . url('admin/officials.php?new=1') . '"><i class="bi bi-person-plus"></i> Add official</a>';
$pageScripts = <<<HTML
<script>
(function () {
    const select = document.getElementById('resident_id');
    const name = document.getElementById('full_name');
    if (!select || !name) return;
    select.addEventListener('change', function () {
        const option = select.options[select.selectedIndex];
        if (!option || !option.value || name.value.trim() !== '') return;
        name.value = option.getAttribute('data-name') || '';
    });
})();
</script>
HTML;
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<?php if ($editOfficial || $isNew): ?>
    <div class="card-ui">
        <div class="card-head">
            <div class="card-head-left">
                <h2 class="card-title"><i class="bi bi-person-badge"></i> <?= $editOfficial ? 'Edit official details' : 'Add a barangay official' ?></h2>
                <p class="card-subtitle">Link the official to a resident record when available for easier record keeping.</p>
            </div>
        </div>
        <div class="card-body-ui">
            <form method="post" action="<?= url('actions/officials.php?action=save') ?>" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) ($editOfficial['id'] ?? 0) ?>">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="resident_id">Linked resident (optional)</label>
                        <select class="form-select" id="resident_id" name="resident_id">
                            <option value="">Manual entry / not linked</option>
                            <?php foreach ($residents as $resident): ?>
                                <option value="<?= (int) $resident['id'] ?>" data-name="<?= e(full_name($resident)) ?>" <?= selected($val('resident_id'), $resident['id']) ?>>
                                    <?= e(full_name($resident)) ?> · <?= e($resident['resident_code']) ?> · <?= e($resident['purok']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="full_name">Full name <span class="req">*</span></label>
                        <input type="text" class="form-control <?= field_error('full_name') ?>" id="full_name" name="full_name" value="<?= e($val('full_name')) ?>" maxlength="150" required>
                        <?= error_message('full_name') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="position">Position <span class="req">*</span></label>
                        <input type="text" class="form-control <?= field_error('position') ?>" id="position" name="position" value="<?= e($val('position')) ?>" maxlength="100" list="positionList" required>
                        <datalist id="positionList">
                            <?php foreach ($positions as $position): ?><option value="<?= e($position) ?>"><?php endforeach; ?>
                        </datalist>
                        <?= error_message('position') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="committee">Committee / assignment</label>
                        <input type="text" class="form-control" id="committee" name="committee" value="<?= e($val('committee')) ?>" maxlength="120" placeholder="e.g. Committee on Health">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="term_start">Term start</label>
                        <input type="date" class="form-control <?= field_error('term_start') ?>" id="term_start" name="term_start" value="<?= e($val('term_start')) ?>">
                        <?= error_message('term_start') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="term_end">Term end</label>
                        <input type="date" class="form-control <?= field_error('term_end') ?>" id="term_end" name="term_end" value="<?= e($val('term_end')) ?>">
                        <?= error_message('term_end') ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="contact_number">Contact number</label>
                        <input type="text" class="form-control" id="contact_number" name="contact_number" value="<?= e($val('contact_number')) ?>" maxlength="30">
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= checked((bool) ((int) $val('is_active', $editOfficial ? (string) $editOfficial['is_active'] : '1'))) ?>>
                            <label class="form-check-label" for="is_active">Currently serving (shown on the public website)</label>
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a class="btn btn-soft" href="<?= url('admin/officials.php') ?>">Cancel</a>
                    <button class="btn btn-navy" type="submit"><i class="bi bi-check2"></i> <?= $editOfficial ? 'Save changes' : 'Add official' ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-1">
    <div class="col-6 col-xl-4"><div class="mini-stat"><span class="mini-icon tone-navy"><i class="bi bi-people"></i></span><div><strong><?= number_format((int) $stats['total_count']) ?></strong><span>Officials on record</span></div></div></div>
    <div class="col-6 col-xl-4"><div class="mini-stat"><span class="mini-icon tone-green"><i class="bi bi-person-check"></i></span><div><strong><?= number_format((int) $stats['active_count']) ?></strong><span>Currently serving</span></div></div></div>
    <div class="col-6 col-xl-4"><div class="mini-stat"><span class="mini-icon tone-blue"><i class="bi bi-diagram-2"></i></span><div><strong><?= number_format((int) $stats['position_count']) ?></strong><span>Distinct positions</span></div></div></div>
</div>

<div class="card-ui">
    <div class="card-head">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-person-badge"></i> Official roster</h2>
            <p class="card-subtitle">Ordered by service status and roster sequence</p>
        </div>
        <span class="chip chip-neutral"><i class="bi bi-broadcast"></i> <?= number_format((int) $stats['active_count']) ?> visible publicly</span>
    </div>
    <div class="table-responsive">
        <table class="table-ui">
            <thead><tr><th>Official</th><th>Position</th><th>Committee</th><th>Term</th><th>Contact</th><th>Status</th><th class="cell-actions">Actions</th></tr></thead>
            <tbody>
                <?php if (!$officials): ?>
                    <tr><td colspan="7"><div class="table-empty"><i class="bi bi-person-badge"></i><strong>No officials recorded</strong><span>Add the Punong Barangay and council members to build the roster.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($officials as $official): ?>
                    <tr>
                        <td>
                            <div class="cell-person">
                                <span class="avatar avatar-sm"><?= e(initials_from_name($official['full_name'])) ?></span>
                                <div>
                                    <div class="cell-main"><?= e($official['full_name']) ?></div>
                                    <div class="cell-sub"><?= e($official['resident_code'] ?: 'Not linked to resident record') ?></div>
                                </div>
                            </div>
                        </td>
                        <td><span class="cell-main"><?= e($official['position']) ?></span></td>
                        <td><?= e($official['committee'] ?: '—') ?></td>
                        <td style="white-space:nowrap;font-size:12px"><?= e(format_date($official['term_start'], '—')) ?> – <?= e(format_date($official['term_end'], 'Present')) ?></td>
                        <td><?= e($official['contact_number'] ?: '—') ?></td>
                        <td><?= (int) $official['is_active'] === 1 ? '<span class="badge-status is-approved">Serving</span>' : '<span class="badge-status is-cancelled">Inactive</span>' ?></td>
                        <td class="cell-actions">
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/officials.php?edit=' . (int) $official['id']) ?>" title="Edit official"><i class="bi bi-pencil"></i></a>
                            <form method="post" action="<?= url('actions/officials.php?action=toggle') ?>" class="d-inline" data-loading>
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $official['id'] ?>">
                                <button class="btn btn-soft btn-sm" type="submit" title="<?= (int) $official['is_active'] === 1 ? 'Mark inactive' : 'Mark active' ?>"><i class="bi <?= (int) $official['is_active'] === 1 ? 'bi-person-dash' : 'bi-person-check' ?>"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
