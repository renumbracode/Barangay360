<?php
/**
 * Complaint detail and resolution screen.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT c.*, res.id AS resident_id, res.resident_code, res.first_name, res.middle_name,
                              res.last_name, res.suffix, res.purok, res.address, res.contact_number, res.email,
                              res.photo, res.verified,
                              CONCAT(hu.first_name, " ", hu.last_name) AS handler_name,
                              u.id AS resident_user_id
                       FROM complaints c
                       JOIN residents res ON res.id = c.resident_id
                       LEFT JOIN users hu ON hu.id = c.handled_by
                       LEFT JOIN users u ON u.resident_id = res.id
                       WHERE c.id = ? LIMIT 1');
$stmt->execute([$id]);
$complaint = $stmt->fetch();
if (!$complaint) {
    flash('error', 'Complaint not found.');
    redirect('admin/complaints.php');
}

$stmt = db()->prepare('SELECT id, reference_no, subject, status, created_at FROM complaints
                       WHERE resident_id = ? AND id <> ? ORDER BY created_at DESC LIMIT 5');
$stmt->execute([(int) $complaint['resident_id'], $id]);
$related = $stmt->fetchAll();

$statuses = ['Pending', 'In Progress', 'Resolved', 'Dismissed'];

$pageTitle = 'Complaint ' . $complaint['reference_no'];
$pageSubtitle = $complaint['category'] . ' · Filed ' . format_date($complaint['created_at']);
$activeNav = 'complaints';
$breadcrumbs = [
    ['label' => 'Complaints', 'url' => url('admin/complaints.php')],
    ['label' => $complaint['reference_no']],
];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('admin/complaints.php') . '"><i class="bi bi-arrow-left"></i> Back to register</a>'
    . '<a class="btn btn-navy btn-sm" href="' . url('admin/resident_view.php?id=' . (int) $complaint['resident_id']) . '"><i class="bi bi-person"></i> Resident profile</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="card-ui">
    <div class="card-body-ui">
        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
            <div class="d-flex align-items-start gap-3">
                <span class="stat-icon tone-red" style="width:52px;height:52px;font-size:22px"><i class="bi bi-chat-left-text"></i></span>
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h2 style="font-size:20px;margin:0"><?= e($complaint['subject']) ?></h2>
                        <?= status_badge($complaint['status']) ?>
                    </div>
                    <div class="profile-meta-line">
                        <span><i class="bi bi-hash"></i> <?= e($complaint['reference_no']) ?></span>
                        <span class="dot"></span>
                        <span><i class="bi bi-tag"></i> <?= e($complaint['category']) ?></span>
                        <span class="dot"></span>
                        <span>Filed <?= e(format_datetime($complaint['created_at'])) ?></span>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <?php if ($complaint['handler_name']): ?>
                    <span class="chip chip-neutral"><i class="bi bi-person-check"></i> <?= e($complaint['handler_name']) ?></span>
                <?php endif; ?>
                <?php if ((int) $complaint['verified'] === 0): ?>
                    <span class="chip" style="background:#fef4d8;color:#a16207"><i class="bi bi-exclamation-triangle"></i> Resident unverified</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-file-text"></i> Complaint details</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <div class="form-section-title" style="margin-top:0">Description</div>
                <p style="font-size:13.5px;line-height:1.8;color:#1d2b3a;background:#f7f9fc;border:1px solid #e8eef6;border-radius:10px;padding:15px 17px;margin-bottom:18px"><?= nl2br(e($complaint['description'])) ?></p>

                <div class="info-grid">
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Reference</dt><dd><?= e($complaint['reference_no']) ?></dd></div>
                        <div class="detail-row"><dt>Category</dt><dd><?= e($complaint['category']) ?></dd></div>
                        <div class="detail-row"><dt>Status</dt><dd><?= status_badge($complaint['status']) ?></dd></div>
                    </dl>
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Filed on</dt><dd><?= e(format_datetime($complaint['created_at'])) ?></dd></div>
                        <div class="detail-row"><dt>Last updated</dt><dd><?= e(format_datetime($complaint['updated_at'])) ?></dd></div>
                        <div class="detail-row"><dt>Resolved on</dt><dd><?= e(format_datetime($complaint['resolved_at'])) ?></dd></div>
                    </dl>
                </div>

                <div class="form-section-title"><i class="bi bi-chat-left-quote"></i> Resolution remarks</div>
                <?php if (!empty($complaint['remarks'])): ?>
                    <div class="alert-ui alert-info"><i class="bi bi-check2-circle"></i><div><?= nl2br(e($complaint['remarks'])) ?></div></div>
                <?php else: ?>
                    <p class="text-muted-2" style="font-size:12.5px">No remarks have been recorded yet. Add remarks when updating the status.</p>
                <?php endif; ?>

                <div class="form-section-title"><i class="bi bi-clock-history"></i> Case timeline</div>
                <div class="timeline">
                    <div class="timeline-item is-done">
                        <span class="timeline-dot"></span>
                        <div class="timeline-head">
                            <strong>Complaint filed</strong>
                            <span class="timeline-time"><?= e(format_datetime($complaint['created_at'])) ?></span>
                        </div>
                        <div class="timeline-body">Submitted online by <?= e(full_name($complaint)) ?>.</div>
                    </div>
                    <?php if ($complaint['status'] !== 'Pending'): ?>
                        <div class="timeline-item <?= in_array($complaint['status'], ['Resolved', 'Dismissed'], true) ? 'is-done' : 'is-active' ?>">
                            <span class="timeline-dot"></span>
                            <div class="timeline-head">
                                <strong>Under handling</strong>
                                <span class="timeline-time"><?= e(format_datetime($complaint['updated_at'])) ?></span>
                                <?php if ($complaint['handler_name']): ?><span class="chip chip-neutral"><?= e($complaint['handler_name']) ?></span><?php endif; ?>
                            </div>
                            <div class="timeline-body">Status set to <?= e($complaint['status']) ?>.</div>
                        </div>
                    <?php endif; ?>
                    <?php if (in_array($complaint['status'], ['Resolved', 'Dismissed'], true)): ?>
                        <div class="timeline-item is-active">
                            <span class="timeline-dot"></span>
                            <div class="timeline-head">
                                <strong><?= e($complaint['status']) ?></strong>
                                <span class="timeline-time"><?= e(format_datetime($complaint['resolved_at'] ?: $complaint['updated_at'])) ?></span>
                            </div>
                            <div class="timeline-body"><?= e($complaint['remarks'] ?: 'Case closed.') ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-person"></i> Complainant</h2>
                </div>
                <a class="btn btn-soft btn-sm" href="<?= url('admin/resident_view.php?id=' . (int) $complaint['resident_id']) ?>">Open profile</a>
            </div>
            <div class="card-body-ui">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <?php if (!empty($complaint['photo'])): ?>
                        <span class="avatar avatar-lg" style="display:flex"><img src="<?= e(url($complaint['photo'])) ?>" alt=""></span>
                    <?php else: ?>
                        <span class="avatar avatar-lg" style="display:flex"><?= e(initials_from_name(full_name($complaint))) ?></span>
                    <?php endif; ?>
                    <div>
                        <strong style="display:block;font-size:15px;color:#0b1f33"><?= e(full_name($complaint)) ?></strong>
                        <span class="text-muted-2" style="font-size:12px"><?= e($complaint['resident_code']) ?></span>
                        <div class="mt-1"><?= (int) $complaint['verified'] === 1 ? '<span class="badge-status is-approved">Verified</span>' : '<span class="badge-status is-pending">Unverified</span>' ?></div>
                    </div>
                </div>
                <dl class="detail-list">
                    <div class="detail-row"><dt>Purok</dt><dd><?= e($complaint['purok']) ?></dd></div>
                    <div class="detail-row"><dt>Address</dt><dd style="max-width:60%;text-align:left"><?= e($complaint['address'] ?: '—') ?></dd></div>
                    <div class="detail-row"><dt>Contact</dt><dd><?= e($complaint['contact_number'] ?: '—') ?></dd></div>
                    <div class="detail-row"><dt>Email</dt><dd><?= e($complaint['email'] ?: '—') ?></dd></div>
                </dl>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-arrow-repeat"></i> Update case</h2>
                    <p class="card-subtitle">The resident is notified of every status change.</p>
                </div>
            </div>
            <div class="card-body-ui">
                <form method="post" action="<?= url('actions/complaints.php?action=update') ?>" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <div class="mb-3">
                        <label class="form-label" for="status">New status <span class="req">*</span></label>
                        <select class="form-select" id="status" name="status" required>
                            <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= selected($complaint['status'], $s) ?>><?= e($s) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="remarks">Remarks</label>
                        <textarea class="form-control" id="remarks" name="remarks" rows="4" maxlength="3000" placeholder="Investigation notes, action taken, or reason for dismissal…"><?= e($complaint['remarks']) ?></textarea>
                        <div class="form-hint">Remarks are required when resolving or dismissing a complaint.</div>
                    </div>
                    <button class="btn btn-navy w-100" type="submit"><i class="bi bi-check2-circle"></i> Save case update</button>
                </form>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-clock-history"></i> Other complaints</h2>
                </div>
            </div>
            <div class="card-body-ui py-2">
                <?php if (!$related): ?>
                    <div class="table-empty"><i class="bi bi-chat-square"></i><strong>No other complaints</strong><span>This is the resident's only complaint on record.</span></div>
                <?php endif; ?>
                <?php foreach ($related as $r): ?>
                    <div class="list-row">
                        <span class="list-icon" style="background:#fdecec;color:#c0392b"><i class="bi bi-chat-left-text"></i></span>
                        <span class="list-body">
                            <strong><?= e(excerpt($r['subject'], 52)) ?></strong>
                            <span class="list-meta"><?= status_badge($r['status']) ?><span><?= e(format_date($r['created_at'])) ?></span></span>
                        </span>
                        <a class="btn btn-soft btn-sm" href="<?= url('admin/complaint_view.php?id=' . (int) $r['id']) ?>"><i class="bi bi-chevron-right"></i></a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
