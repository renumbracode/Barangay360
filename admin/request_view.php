<?php
/**
 * Service request detail and processing screen.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT r.*, s.name AS service_name, s.code AS service_code, s.description AS service_description,
                              s.fee, s.processing_days, s.icon AS service_icon,
                              res.id AS resident_id, res.resident_code, res.first_name, res.middle_name, res.last_name,
                              res.suffix, res.gender, res.birth_date, res.civil_status, res.contact_number, res.email,
                              res.address, res.purok, res.photo, res.verified,
                              CONCAT(au.first_name, " ", au.last_name) AS assigned_name,
                              CONCAT(ap.first_name, " ", ap.last_name) AS approved_name,
                              ru.id AS resident_user_id, ru.email AS resident_user_email
                       FROM service_requests r
                       JOIN service_types s ON s.id = r.service_type_id
                       JOIN residents res ON res.id = r.resident_id
                       LEFT JOIN users au ON au.id = r.assigned_to
                       LEFT JOIN users ap ON ap.id = r.approved_by
                       LEFT JOIN users ru ON ru.resident_id = res.id
                       WHERE r.id = ? LIMIT 1');
$stmt->execute([$id]);
$request = $stmt->fetch();
if (!$request) {
    flash('error', 'Service request not found.');
    redirect('admin/requests.php');
}

$stmt = db()->prepare('SELECT a.*, CONCAT(u.first_name, " ", u.last_name) AS uploader
                       FROM request_attachments a LEFT JOIN users u ON u.id = a.uploaded_by
                       WHERE a.request_id = ? ORDER BY a.created_at ASC');
$stmt->execute([$id]);
$attachments = $stmt->fetchAll();

$stmt = db()->prepare('SELECT h.*, CONCAT(u.first_name, " ", u.last_name) AS changed_name
                       FROM request_status_history h LEFT JOIN users u ON u.id = h.changed_by
                       WHERE h.request_id = ? ORDER BY h.created_at ASC, h.id ASC');
$stmt->execute([$id]);
$history = $stmt->fetchAll();

$stmt = db()->prepare('SELECT c.*, CONCAT(u.first_name, " ", u.last_name) AS issuer
                       FROM certificates c LEFT JOIN users u ON u.id = c.issued_by
                       WHERE c.request_id = ? LIMIT 1');
$stmt->execute([$id]);
$certificate = $stmt->fetch() ?: null;

$stmt = db()->prepare('SELECT * FROM feedback WHERE request_id = ? LIMIT 1');
$stmt->execute([$id]);
$feedback = $stmt->fetch() ?: null;

$staff = db()->query("SELECT u.id, u.first_name, u.last_name, r.name AS role_name
                      FROM users u JOIN roles r ON r.id = u.role_id
                      WHERE u.status = 'active' AND r.slug IN ('admin','staff','captain')
                      ORDER BY u.first_name, u.last_name")->fetchAll();

$canApprove = user_has_role(['admin', 'captain']);
$statusChoices = ['Pending', 'Under Review', 'For Compliance', 'Approved', 'Rejected', 'Ready for Pickup', 'Released'];
if (!$canApprove) {
    $statusChoices = array_values(array_diff($statusChoices, ['Approved']));
}
$approvedStatuses = ['Approved', 'Ready for Pickup', 'Released'];

$pageTitle = 'Request ' . $request['reference_no'];
$pageSubtitle = $request['service_name'] . ' · Submitted ' . format_date($request['submitted_at']);
$activeNav = 'requests';
$breadcrumbs = [
    ['label' => 'Service Requests', 'url' => url('admin/requests.php')],
    ['label' => $request['reference_no']],
];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('admin/requests.php') . '"><i class="bi bi-arrow-left"></i> Back to queue</a>';
if ($certificate) {
    $pageActions .= '<a class="btn btn-navy btn-sm" href="' . url('admin/certificate.php?id=' . $id) . '" target="_blank"><i class="bi bi-printer"></i> Print certificate</a>';
}
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="card-ui">
    <div class="card-body-ui">
        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
            <div class="d-flex align-items-start gap-3">
                <span class="stat-icon tone-blue" style="width:50px;height:50px;font-size:21px"><i class="bi <?= e($request['service_icon'] ?: 'bi-file-earmark-text') ?>"></i></span>
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h2 style="font-size:20px;margin:0"><?= e($request['service_name']) ?></h2>
                        <?= status_badge($request['status']) ?>
                    </div>
                    <div class="profile-meta-line">
                        <span><i class="bi bi-hash"></i> <?= e($request['reference_no']) ?></span>
                        <span class="dot"></span>
                        <span>Submitted <?= e(format_datetime($request['submitted_at'])) ?></span>
                        <span class="dot"></span>
                        <span>Fee: <?= (float) $request['fee'] > 0 ? format_money((float) $request['fee']) : 'Free' ?></span>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <?php if ((int) $request['verified'] === 0): ?>
                    <span class="chip" style="background:#fef4d8;color:#a16207"><i class="bi bi-exclamation-triangle"></i> Resident unverified</span>
                <?php endif; ?>
                <?php if ($request['assigned_name']): ?>
                    <span class="chip chip-neutral"><i class="bi bi-person-check"></i> <?= e($request['assigned_name']) ?></span>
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
                    <h2 class="card-title"><i class="bi bi-file-text"></i> Request details</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <div class="form-section-title" style="margin-top:0">Purpose of request</div>
                <p style="font-size:13.5px;line-height:1.7;color:#1d2b3a;background:#f7f9fc;border:1px solid #e8eef6;border-radius:10px;padding:14px 16px;margin-bottom:18px"><?= nl2br(e($request['purpose'])) ?></p>

                <div class="info-grid">
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Service</dt><dd><?= e($request['service_name']) ?></dd></div>
                        <div class="detail-row"><dt>Service code</dt><dd><?= e($request['service_code']) ?></dd></div>
                        <div class="detail-row"><dt>Processing time</dt><dd><?= (int) $request['processing_days'] ?> working days</dd></div>
                        <div class="detail-row"><dt>Fee</dt><dd><?= (float) $request['fee'] > 0 ? format_money((float) $request['fee']) : 'Free' ?></dd></div>
                    </dl>
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Assigned staff</dt><dd><?= e($request['assigned_name'] ?: 'Unassigned') ?></dd></div>
                        <div class="detail-row"><dt>Approved by</dt><dd><?= e($request['approved_name'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Approved on</dt><dd><?= e(format_datetime($request['approved_at'])) ?></dd></div>
                        <div class="detail-row"><dt>Released on</dt><dd><?= e(format_datetime($request['released_at'])) ?></dd></div>
                    </dl>
                </div>

                <?php if (!empty($request['remarks'])): ?>
                    <div class="alert-ui alert-info mt-3"><i class="bi bi-chat-left-quote"></i><div><strong>Latest remarks:</strong><br><?= nl2br(e($request['remarks'])) ?></div></div>
                <?php endif; ?>

                <div class="form-section-title"><i class="bi bi-paperclip"></i> Attachments</div>
                <?php if (!$attachments): ?>
                    <p class="text-muted-2" style="font-size:12.5px">No supporting documents were attached to this request.</p>
                <?php else: ?>
                    <div class="attachment-list">
                        <?php foreach ($attachments as $a): ?>
                            <div class="attachment-item">
                                <i class="bi <?= e(document_icon(pathinfo((string) $a['file_name'], PATHINFO_EXTENSION))) ?> file-ico"></i>
                                <span class="att-name"><?= e($a['file_name']) ?></span>
                                <span class="att-size"><?= e(human_filesize((int) $a['file_size'])) ?></span>
                                <a class="btn btn-soft btn-sm" href="<?= url('download.php?type=attachment&id=' . (int) $a['id']) ?>"><i class="bi bi-download"></i> Download</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="form-section-title"><i class="bi bi-clock-history"></i> Status history</div>
                <?php if (!$history): ?>
                    <p class="text-muted-2" style="font-size:12.5px">No status updates recorded yet.</p>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($history as $i => $h): ?>
                            <div class="timeline-item <?= $i === count($history) - 1 ? 'is-active' : 'is-done' ?>">
                                <span class="timeline-dot"></span>
                                <div class="timeline-head">
                                    <strong><?= e($h['status']) ?></strong>
                                    <span class="timeline-time"><?= e(format_datetime($h['created_at'])) ?></span>
                                    <?php if ($h['changed_name']): ?><span class="chip chip-neutral"><?= e($h['changed_name']) ?></span><?php endif; ?>
                                </div>
                                <?php if (!empty($h['remarks'])): ?><div class="timeline-body"><?= nl2br(e($h['remarks'])) ?></div><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($feedback): ?>
            <div class="card-ui">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-star"></i> Resident feedback</h2>
                    </div>
                    <span class="chip" style="background:#fef4d8;color:#a16207"><?= (int) $feedback['rating'] ?>/5 rating</span>
                </div>
                <div class="card-body-ui">
                    <p style="font-size:13px;line-height:1.65;margin:0;color:#5b6b80"><?= nl2br(e($feedback['comments'] ?: 'No written comments were provided.')) ?></p>
                    <div class="form-hint mt-2">Submitted <?= e(format_datetime($feedback['created_at'])) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="col-xl-5">
        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-person"></i> Requesting resident</h2>
                </div>
                <a class="btn btn-soft btn-sm" href="<?= url('admin/resident_view.php?id=' . (int) $request['resident_id']) ?>">Open profile</a>
            </div>
            <div class="card-body-ui">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <?php if (!empty($request['photo'])): ?>
                        <span class="avatar avatar-lg" style="display:flex"><img src="<?= e(url($request['photo'])) ?>" alt=""></span>
                    <?php else: ?>
                        <span class="avatar avatar-lg" style="display:flex"><?= e(initials_from_name(full_name($request))) ?></span>
                    <?php endif; ?>
                    <div>
                        <strong style="display:block;font-size:15px;color:#0b1f33"><?= e(full_name($request)) ?></strong>
                        <span class="text-muted-2" style="font-size:12px"><?= e($request['resident_code']) ?></span>
                        <div class="mt-1"><?= (int) $request['verified'] === 1 ? '<span class="badge-status is-approved">Verified</span>' : '<span class="badge-status is-pending">Unverified</span>' ?></div>
                    </div>
                </div>
                <dl class="detail-list">
                    <div class="detail-row"><dt>Address</dt><dd style="max-width:60%;text-align:left"><?= e($request['address'] ?: '—') ?></dd></div>
                    <div class="detail-row"><dt>Purok</dt><dd><?= e($request['purok']) ?></dd></div>
                    <div class="detail-row"><dt>Contact</dt><dd><?= e($request['contact_number'] ?: '—') ?></dd></div>
                    <div class="detail-row"><dt>Email</dt><dd><?= e($request['email'] ?: '—') ?></dd></div>
                </dl>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-arrow-repeat"></i> Update status</h2>
                    <p class="card-subtitle">Record the next step in the workflow.</p>
                </div>
            </div>
            <div class="card-body-ui">
                <?php if (!$canApprove): ?>
                    <div class="alert-ui alert-info mb-3"><i class="bi bi-info-circle"></i><div>Only the Barangay Captain or an Administrator can approve requests. Other statuses can be processed by staff.</div></div>
                <?php endif; ?>
                <form method="post" action="<?= url('actions/requests.php?action=update_status') ?>" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="request_id" value="<?= $id ?>">
                    <div class="mb-3">
                        <label class="form-label" for="status">New status <span class="req">*</span></label>
                        <select class="form-select" id="status" name="status" required>
                            <?php foreach ($statusChoices as $s): ?>
                                <option value="<?= e($s) ?>" <?= selected($request['status'], $s) ?>><?= e($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-hint">Remarks are required for Rejected and For Compliance.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="remarks">Remarks</label>
                        <textarea class="form-control" id="remarks" name="remarks" rows="3" maxlength="2000" placeholder="Reason, instructions or release notes…"><?= e($request['remarks']) ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-navy w-100"><i class="bi bi-check2-circle"></i> Save status update</button>
                </form>

                <hr class="divider">

                <form method="post" action="<?= url('actions/requests.php?action=assign') ?>" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="request_id" value="<?= $id ?>">
                    <label class="form-label" for="assigned_to">Assigned staff</label>
                    <div class="d-flex gap-2">
                        <select class="form-select" id="assigned_to" name="assigned_to" required>
                            <option value="">Choose staff…</option>
                            <?php foreach ($staff as $s): ?>
                                <option value="<?= (int) $s['id'] ?>" <?= selected($request['assigned_to'], $s['id']) ?>><?= e($s['first_name'] . ' ' . $s['last_name'] . ' · ' . $s['role_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-soft" title="Assign"><i class="bi bi-person-check"></i></button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-award"></i> Certificate</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <?php if ($certificate): ?>
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Certificate no.</dt><dd><?= e($certificate['certificate_no']) ?></dd></div>
                        <div class="detail-row"><dt>Issued on</dt><dd><?= e(format_date($certificate['issued_date'])) ?></dd></div>
                        <div class="detail-row"><dt>Issued by</dt><dd><?= e($certificate['issuer'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>Status</dt><dd><?= status_badge(ucfirst($certificate['status'])) ?></dd></div>
                    </dl>
                    <div class="d-grid gap-2 mt-3">
                        <a class="btn btn-navy" href="<?= url('admin/certificate.php?id=' . $id) ?>" target="_blank"><i class="bi bi-printer"></i> View &amp; print certificate</a>
                    </div>
                <?php elseif (in_array($request['status'], $approvedStatuses, true)): ?>
                    <p class="text-muted-2" style="font-size:12.5px">This request is approved but no certificate has been generated yet.</p>
                    <form method="post" action="<?= url('actions/requests.php?action=generate_certificate') ?>" data-loading>
                        <?= csrf_field() ?>
                        <input type="hidden" name="request_id" value="<?= $id ?>">
                        <button type="submit" class="btn btn-navy w-100"><i class="bi bi-file-earmark-plus"></i> Generate certificate</button>
                    </form>
                <?php else: ?>
                    <div class="empty-state" style="padding:10px 4px 0">
                        <div class="empty-icon" style="width:52px;height:52px;font-size:22px"><i class="bi bi-file-earmark-lock"></i></div>
                        <strong>Not yet available</strong>
                        <p>A certificate is generated automatically once the request is approved.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
