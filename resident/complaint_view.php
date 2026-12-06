<?php
/**
 * Resident: track a single complaint and its resolution.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_resident();

$user = current_user();
$residentId = (int) ($user['resident_id'] ?? 0);
$id = input_int('id');

$stmt = db()->prepare('SELECT c.*, CONCAT(hu.first_name, " ", hu.last_name) AS handler_name
                       FROM complaints c LEFT JOIN users hu ON hu.id = c.handled_by
                       WHERE c.id = ? AND c.resident_id = ? LIMIT 1');
$stmt->execute([$id, $residentId]);
$complaint = $stmt->fetch();
if (!$complaint) {
    flash('error', 'Complaint not found.');
    redirect('resident/complaints.php');
}

$stmt = db()->prepare('SELECT id, reference_no, subject, status, created_at FROM complaints
                       WHERE resident_id = ? AND id <> ? ORDER BY created_at DESC LIMIT 4');
$stmt->execute([$residentId, $id]);
$related = $stmt->fetchAll();

$pageTitle = 'Complaint ' . $complaint['reference_no'];
$pageSubtitle = $complaint['category'] . ' · Filed ' . format_date($complaint['created_at']);
$activeNav = 'complaints';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => url('resident/index.php')],
    ['label' => 'Complaints', 'url' => url('resident/complaints.php')],
    ['label' => $complaint['reference_no']],
];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('resident/complaints.php') . '"><i class="bi bi-arrow-left"></i> Back to complaints</a>'
    . '<a class="btn btn-navy btn-sm" href="' . url('resident/complaints.php?new=1') . '"><i class="bi bi-plus-lg"></i> New complaint</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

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
            <?php if ($complaint['handler_name']): ?>
                <span class="chip chip-neutral"><i class="bi bi-person-check"></i> Handled by <?= e($complaint['handler_name']) ?></span>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (in_array($complaint['status'], ['Resolved', 'Dismissed'], true)): ?>
    <div class="alert-ui <?= $complaint['status'] === 'Resolved' ? 'alert-success' : 'alert-info' ?> mb-3">
        <i class="bi <?= $complaint['status'] === 'Resolved' ? 'bi-check2-circle' : 'bi-info-circle' ?>"></i>
        <div>
            <strong>This complaint has been <?= e(strtolower($complaint['status'])) ?>.</strong>
            <?= $complaint['status'] === 'Resolved' ? 'The barangay has recorded a resolution below.' : 'Review the barangay remarks below for details.' ?>
        </div>
    </div>
<?php endif; ?>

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

                <div class="form-section-title"><i class="bi bi-chat-left-quote"></i> Barangay remarks</div>
                <?php if (!empty($complaint['remarks'])): ?>
                    <div class="alert-ui alert-info"><i class="bi bi-check2-circle"></i><div><?= nl2br(e($complaint['remarks'])) ?></div></div>
                <?php else: ?>
                    <p class="text-muted-2" style="font-size:12.5px">No remarks have been recorded yet. The barangay will add notes as the case progresses.</p>
                <?php endif; ?>

                <div class="form-section-title"><i class="bi bi-clock-history"></i> Case timeline</div>
                <div class="timeline">
                    <div class="timeline-item is-done">
                        <span class="timeline-dot"></span>
                        <div class="timeline-head">
                            <strong>Complaint filed</strong>
                            <span class="timeline-time"><?= e(format_datetime($complaint['created_at'])) ?></span>
                        </div>
                        <div class="timeline-body">Submitted through the resident portal.</div>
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
                    <h2 class="card-title"><i class="bi bi-info-circle"></i> Case summary</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <dl class="detail-list">
                    <div class="detail-row"><dt>Reference no.</dt><dd><?= e($complaint['reference_no']) ?></dd></div>
                    <div class="detail-row"><dt>Status</dt><dd><?= status_badge($complaint['status']) ?></dd></div>
                    <div class="detail-row"><dt>Category</dt><dd><?= e($complaint['category']) ?></dd></div>
                    <div class="detail-row"><dt>Filed on</dt><dd><?= e(format_datetime($complaint['created_at'])) ?></dd></div>
                    <div class="detail-row"><dt>Last update</dt><dd><?= e(format_datetime($complaint['updated_at'])) ?></dd></div>
                    <div class="detail-row"><dt>Handled by</dt><dd><?= e($complaint['handler_name'] ?: 'Not yet assigned') ?></dd></div>
                </dl>
                <div class="alert-ui alert-info mt-3" style="margin-bottom:0">
                    <i class="bi bi-bell"></i>
                    <div>You will receive a notification whenever the barangay updates this complaint.</div>
                </div>
            </div>
        </div>

        <?php if ($related): ?>
            <div class="card-ui">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-collection"></i> My other complaints</h2>
                    </div>
                </div>
                <div class="card-body-ui py-2">
                    <?php foreach ($related as $r): ?>
                        <a class="list-row" href="<?= url('resident/complaint_view.php?id=' . (int) $r['id']) ?>">
                            <span class="list-icon" style="background:#fdecec;color:#c0392b"><i class="bi bi-chat-left-text"></i></span>
                            <span class="list-body">
                                <strong><?= e(excerpt($r['subject'], 54)) ?></strong>
                                <span class="list-meta"><?= status_badge($r['status']) ?><span><?= e(format_date($r['created_at'])) ?></span></span>
                            </span>
                            <i class="bi bi-chevron-right" style="color:#b8c4d3"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-headset"></i> Need assistance?</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <p class="text-muted-2" style="font-size:12.5px;line-height:1.65;margin:0 0 12px">
                    If you have new information about this case, visit the barangay hall or contact the office and mention your reference number.
                </p>
                <dl class="detail-list">
                    <div class="detail-row"><dt>Barangay office</dt><dd style="max-width:58%;text-align:left"><?= e(setting('barangay_hall_address', setting('barangay_name', 'Barangay San Isidro'))) ?></dd></div>
                    <div class="detail-row"><dt>Contact</dt><dd><?= e(setting('contact_number', '—')) ?></dd></div>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
