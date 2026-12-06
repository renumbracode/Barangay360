<?php
/**
 * Program detail, status and beneficiary management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles(['admin', 'staff']);

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT p.*, CONCAT(u.first_name, " ", u.last_name) AS creator
                       FROM programs p LEFT JOIN users u ON u.id = p.created_by WHERE p.id = ? LIMIT 1');
$stmt->execute([$id]);
$program = $stmt->fetch();
if (!$program) {
    flash('error', 'Program not found.');
    redirect('admin/programs.php');
}

$stmt = db()->prepare('SELECT b.*, r.resident_code, r.purok FROM beneficiaries b
                       LEFT JOIN residents r ON r.id = b.resident_id
                       WHERE b.program_id = ? ORDER BY b.created_at DESC');
$stmt->execute([$id]);
$beneficiaries = $stmt->fetchAll();

$residents = db()->query("SELECT id, resident_code, first_name, middle_name, last_name, suffix, purok
                          FROM residents WHERE status = 'active' ORDER BY last_name, first_name")->fetchAll();

$beneficiaryCount = count($beneficiaries);
$target = (int) $program['target_beneficiaries'];
$progress = $target > 0 ? min(100, (int) round($beneficiaryCount / $target * 100)) : ($beneficiaryCount > 0 ? 100 : 0);
$statuses = ['Planned', 'Ongoing', 'Completed', 'Cancelled'];

$pageTitle = $program['title'];
$pageSubtitle = $program['category'] . ' · ' . $program['status'];
$activeNav = 'programs';
$breadcrumbs = [
    ['label' => 'Programs & Projects', 'url' => url('admin/programs.php')],
    ['label' => excerpt($program['title'], 40)],
];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('admin/programs.php') . '"><i class="bi bi-arrow-left"></i> Back</a>'
    . '<a class="btn btn-navy btn-sm" href="' . url('admin/programs.php?edit=' . $id) . '"><i class="bi bi-pencil"></i> Edit program</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="card-ui">
    <div class="card-body-ui">
        <div class="d-flex align-items-start gap-4 flex-wrap">
            <?php if (!empty($program['image'])): ?>
                <img src="<?= e(url($program['image'])) ?>" alt="" style="width:190px;height:130px;object-fit:cover;border-radius:12px">
            <?php else: ?>
                <div class="d-flex align-items-center justify-content-center" style="width:190px;height:130px;border-radius:12px;background:linear-gradient(135deg,#14406b,#2f6fed);color:rgba(255,255,255,.85)"><i class="bi bi-diagram-3" style="font-size:44px"></i></div>
            <?php endif; ?>
            <div class="flex-grow-1" style="min-width:240px">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h2 style="font-size:22px;margin:0"><?= e($program['title']) ?></h2>
                    <?= status_badge($program['status']) ?>
                </div>
                <div class="profile-meta-line">
                    <span><i class="bi bi-tag"></i> <?= e($program['category']) ?></span>
                    <span class="dot"></span>
                    <span><i class="bi bi-geo-alt"></i> <?= e($program['location'] ?: 'Barangay-wide') ?></span>
                    <span class="dot"></span>
                    <span><i class="bi bi-calendar3"></i> <?= e(format_date($program['start_date'], 'Not scheduled')) ?> – <?= e(format_date($program['end_date'], 'Ongoing')) ?></span>
                </div>
                <p style="font-size:13px;color:#5b6b80;line-height:1.7;margin:12px 0 0;max-width:780px"><?= nl2br(e($program['description'] ?: 'No description provided.')) ?></p>
            </div>
            <div style="min-width:190px">
                <div class="progress-label"><span>Beneficiaries</span><span><?= number_format($beneficiaryCount) ?> / <?= $target > 0 ? number_format($target) : '∞' ?></span></div>
                <div class="progress-ui <?= $progress >= 100 ? 'green' : '' ?>"><span style="width:<?= $progress ?>%"></span></div>
                <div class="form-hint mt-2"><?= $target > 0 ? $progress . '% of target reached' : 'No target set' ?></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-clipboard-data"></i> Project information</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <div class="info-grid">
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Category</dt><dd><?= e($program['category']) ?></dd></div>
                        <div class="detail-row"><dt>Status</dt><dd><?= e($program['status']) ?></dd></div>
                        <div class="detail-row"><dt>Start date</dt><dd><?= e(format_date($program['start_date'], 'Not set')) ?></dd></div>
                        <div class="detail-row"><dt>End date</dt><dd><?= e(format_date($program['end_date'], 'Not set')) ?></dd></div>
                    </dl>
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Budget</dt><dd><?= format_money((float) $program['budget']) ?></dd></div>
                        <div class="detail-row"><dt>Target beneficiaries</dt><dd><?= $target > 0 ? number_format($target) : 'Not set' ?></dd></div>
                        <div class="detail-row"><dt>Responsible official</dt><dd><?= e($program['responsible_official'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Created by</dt><dd><?= e($program['creator'] ?: '—') ?></dd></div>
                    </dl>
                </div>
                <div class="detail-row" style="border-bottom:0;margin-top:6px"><dt><i class="bi bi-geo-alt"></i> Location</dt><dd style="text-align:left;max-width:65%;font-weight:500"><?= e($program['location'] ?: 'Barangay-wide') ?></dd></div>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-people"></i> Beneficiaries</h2>
                    <p class="card-subtitle"><?= number_format($beneficiaryCount) ?> listed beneficiary<?= $beneficiaryCount === 1 ? '' : 'ies' ?></p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-ui">
                    <thead><tr><th>Beneficiary</th><th>Resident ID</th><th>Purok</th><th>Notes</th><th class="cell-actions"></th></tr></thead>
                    <tbody>
                        <?php if (!$beneficiaries): ?>
                            <tr><td colspan="5"><div class="table-empty"><i class="bi bi-people"></i><strong>No beneficiaries yet</strong><span>Add residents or manually list beneficiaries using the form.</span></div></td></tr>
                        <?php endif; ?>
                        <?php foreach ($beneficiaries as $b): ?>
                            <tr>
                                <td><div class="cell-person"><span class="avatar avatar-sm"><?= e(initials_from_name($b['name'])) ?></span><div class="cell-main"><?= e($b['name']) ?></div></div></td>
                                <td class="num"><?= e($b['resident_code'] ?: 'Manual entry') ?></td>
                                <td><?= e($b['purok'] ?: '—') ?></td>
                                <td><span class="cell-sub" style="margin:0"><?= e($b['notes'] ?: '—') ?></span></td>
                                <td class="cell-actions">
                                    <form method="post" action="<?= url('actions/programs.php?action=beneficiary_remove') ?>" data-confirm="Remove this beneficiary from the program?" data-loading>
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="beneficiary_id" value="<?= (int) $b['id'] ?>">
                                        <button class="btn btn-danger-soft btn-sm" type="submit" title="Remove"><i class="bi bi-x-lg"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-plus-circle"></i> Add beneficiary</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <form method="post" action="<?= url('actions/programs.php?action=beneficiary_add') ?>" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="program_id" value="<?= $id ?>">
                    <div class="mb-3">
                        <label class="form-label" for="resident_id">Choose a resident</label>
                        <select class="form-select" id="resident_id" name="resident_id">
                            <option value="">Manual entry below</option>
                            <?php foreach ($residents as $r): ?>
                                <option value="<?= (int) $r['id'] ?>"><?= e(full_name($r)) ?> · <?= e($r['resident_code']) ?> · <?= e($r['purok']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="name">Or enter a beneficiary name</label>
                        <input type="text" class="form-control" id="name" name="name" maxlength="150" placeholder="For non-resident beneficiaries">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="notes">Notes</label>
                        <input type="text" class="form-control" id="notes" name="notes" maxlength="255" placeholder="Optional note">
                    </div>
                    <button class="btn btn-navy w-100" type="submit"><i class="bi bi-person-plus"></i> Add beneficiary</button>
                </form>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-arrow-repeat"></i> Update status</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <form method="post" action="<?= url('actions/programs.php?action=status') ?>" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <label class="form-label" for="status">Implementation status</label>
                    <div class="d-flex gap-2">
                        <select class="form-select" id="status" name="status" required>
                            <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= selected($program['status'], $s) ?>><?= e($s) ?></option><?php endforeach; ?>
                        </select>
                        <button class="btn btn-soft" type="submit" title="Save status"><i class="bi bi-check2"></i></button>
                    </div>
                </form>
                <div class="form-hint mt-2">Residents are notified when a program status changes.</div>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <h2 class="card-title"><i class="bi bi-info-circle"></i> Record metadata</h2>
            </div>
            <div class="card-body-ui">
                <dl class="detail-list">
                    <div class="detail-row"><dt>Program ID</dt><dd>#<?= $id ?></dd></div>
                    <div class="detail-row"><dt>Created</dt><dd><?= e(format_datetime($program['created_at'])) ?></dd></div>
                    <div class="detail-row"><dt>Last updated</dt><dd><?= e(format_datetime($program['updated_at'])) ?></dd></div>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
