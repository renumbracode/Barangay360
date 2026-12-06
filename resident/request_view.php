<?php
/**
 * Resident: track a single service request, download attachments and leave feedback.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_resident();

$user = current_user();
$residentId = (int) ($user['resident_id'] ?? 0);
$id = input_int('id');

$stmt = db()->prepare('SELECT r.*, s.name AS service_name, s.code AS service_code, s.description AS service_description,
                              s.fee, s.processing_days, s.icon AS service_icon,
                              res.first_name, res.middle_name, res.last_name, res.suffix, res.address, res.purok,
                              CONCAT(au.first_name, " ", au.last_name) AS assigned_name,
                              CONCAT(ap.first_name, " ", ap.last_name) AS approved_name
                       FROM service_requests r
                       JOIN service_types s ON s.id = r.service_type_id
                       JOIN residents res ON res.id = r.resident_id
                       LEFT JOIN users au ON au.id = r.assigned_to
                       LEFT JOIN users ap ON ap.id = r.approved_by
                       WHERE r.id = ? AND r.resident_id = ? LIMIT 1');
$stmt->execute([$id, $residentId]);
$request = $stmt->fetch();
if (!$request) {
    flash('error', 'Request not found.');
    redirect('resident/requests.php');
}

$stmt = db()->prepare('SELECT a.* FROM request_attachments a WHERE a.request_id = ? ORDER BY a.created_at ASC');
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

$canFeedback = $request['status'] === 'Released' && !$feedback;
$awaitingApproval = in_array($request['status'], ['Pending', 'Under Review', 'For Compliance'], true);

$pageTitle = 'Request ' . $request['reference_no'];
$pageSubtitle = $request['service_name'] . ' · Submitted ' . format_date($request['submitted_at']);
$activeNav = 'requests';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => url('resident/index.php')],
    ['label' => 'My Requests', 'url' => url('resident/requests.php')],
    ['label' => $request['reference_no']],
];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('resident/requests.php') . '"><i class="bi bi-arrow-left"></i> Back to requests</a>';
if ($certificate) {
    $pageActions .= '<a class="btn btn-navy btn-sm" href="' . url('resident/certificate.php?id=' . $id) . '" target="_blank"><i class="bi bi-printer"></i> Print certificate</a>';
}
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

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
                <?php if ($request['assigned_name']): ?>
                    <span class="chip chip-neutral"><i class="bi bi-person-check"></i> Handled by <?= e($request['assigned_name']) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($request['status'] === 'Ready for Pickup'): ?>
    <div class="alert-ui alert-success mb-3">
        <i class="bi bi-bag-check"></i>
        <div><strong>Your certificate is ready for pickup.</strong> Visit the barangay hall during office hours and bring a valid ID. You may also print a copy from this page.</div>
    </div>
<?php elseif ($request['status'] === 'For Compliance'): ?>
    <div class="alert-ui alert-warning mb-3">
        <i class="bi bi-exclamation-triangle"></i>
        <div><strong>Additional information is needed.</strong> Please review the remarks below and contact the barangay office or submit the required documents.</div>
    </div>
<?php elseif ($request['status'] === 'Rejected'): ?>
    <div class="alert-ui alert-danger mb-3">
        <i class="bi bi-x-octagon"></i>
        <div><strong>This request was not approved.</strong> Review the remarks below or contact the barangay office for clarification.</div>
    </div>
<?php endif; ?>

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
                    </dl>
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Fee</dt><dd><?= (float) $request['fee'] > 0 ? format_money((float) $request['fee']) : 'Free' ?></dd></div>
                        <div class="detail-row"><dt>Approved on</dt><dd><?= e(format_datetime($request['approved_at'])) ?></dd></div>
                        <div class="detail-row"><dt>Released on</dt><dd><?= e(format_datetime($request['released_at'])) ?></dd></div>
                    </dl>
                </div>

                <?php if (!empty($request['remarks'])): ?>
                    <div class="alert-ui alert-info mt-3"><i class="bi bi-chat-left-quote"></i><div><strong>Remarks from the barangay:</strong><br><?= nl2br(e($request['remarks'])) ?></div></div>
                <?php endif; ?>

                <div class="form-section-title"><i class="bi bi-paperclip"></i> My attachments</div>
                <?php if (!$attachments): ?>
                    <p class="text-muted-2" style="font-size:12.5px">You did not attach any supporting documents to this request.</p>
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
                        <h2 class="card-title"><i class="bi bi-star"></i> My feedback</h2>
                        <p class="card-subtitle">Thank you for helping improve barangay services.</p>
                    </div>
                    <span class="chip" style="background:#fef4d8;color:#a16207"><?= (int) $feedback['rating'] ?>/5 rating</span>
                </div>
                <div class="card-body-ui">
                    <p style="font-size:13px;line-height:1.65;margin:0;color:#5b6b80"><?= nl2br(e($feedback['comments'] ?: 'No written comments were provided.')) ?></p>
                    <div class="form-hint mt-2">Submitted <?= e(format_datetime($feedback['created_at'])) ?></div>
                </div>
            </div>
        <?php elseif ($canFeedback): ?>
            <div class="card-ui">
                <div class="card-head">
                    <div class="card-head-left">
                        <h2 class="card-title"><i class="bi bi-star"></i> Rate this service</h2>
                        <p class="card-subtitle">Your feedback helps the barangay improve.</p>
                    </div>
                </div>
                <div class="card-body-ui">
                    <form method="post" action="<?= url('actions/requests.php?action=feedback') ?>" data-loading>
                        <?= csrf_field() ?>
                        <input type="hidden" name="request_id" value="<?= $id ?>">
                        <div class="row g-3">
                            <div class="col-sm-4">
                                <label class="form-label" for="rating">Rating <span class="req">*</span></label>
                                <select class="form-select" id="rating" name="rating" required>
                                    <option value="5">5 — Excellent</option>
                                    <option value="4">4 — Very good</option>
                                    <option value="3">3 — Satisfactory</option>
                                    <option value="2">2 — Needs improvement</option>
                                    <option value="1">1 — Poor</option>
                                </select>
                            </div>
                            <div class="col-sm-8">
                                <label class="form-label" for="comments">Comments</label>
                                <input type="text" class="form-control" id="comments" name="comments" maxlength="1000" placeholder="Optional: tell us about your experience">
                            </div>
                        </div>
                        <div class="d-flex justify-content-end mt-3">
                            <button class="btn btn-navy" type="submit"><i class="bi bi-send"></i> Submit feedback</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="col-xl-5">
        <div class="card-ui mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-info-circle"></i> Request summary</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <dl class="detail-list">
                    <div class="detail-row"><dt>Reference no.</dt><dd><?= e($request['reference_no']) ?></dd></div>
                    <div class="detail-row"><dt>Status</dt><dd><?= status_badge($request['status']) ?></dd></div>
                    <div class="detail-row"><dt>Submitted</dt><dd><?= e(format_datetime($request['submitted_at'])) ?></dd></div>
                    <div class="detail-row"><dt>Last update</dt><dd><?= e(format_datetime($request['updated_at'])) ?></dd></div>
                    <div class="detail-row"><dt>Assigned staff</dt><dd><?= e($request['assigned_name'] ?: 'Unassigned') ?></dd></div>
                    <div class="detail-row"><dt>Approved by</dt><dd><?= e($request['approved_name'] ?: '—') ?></dd></div>
                </dl>
                <?php if ($awaitingApproval): ?>
                    <div class="alert-ui alert-info mt-3" style="margin-bottom:0">
                        <i class="bi bi-hourglass-split"></i>
                        <div>Your request is in the queue. You will receive a notification as soon as its status changes.</div>
                    </div>
                <?php endif; ?>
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
                    </dl>
                    <div class="d-grid mt-3">
                        <a class="btn btn-navy" href="<?= url('resident/certificate.php?id=' . $id) ?>" target="_blank"><i class="bi bi-printer"></i> View &amp; print certificate</a>
                    </div>
                    <div class="form-hint mt-2"><i class="bi bi-info-circle"></i> Printing your own copy does not replace the official signed copy released by the barangay.</div>
                <?php elseif (in_array($request['status'], ['Approved', 'Ready for Pickup', 'Released'], true)): ?>
                    <div class="empty-state" style="padding:10px 4px 0">
                        <div class="empty-icon" style="width:52px;height:52px;font-size:22px"><i class="bi bi-file-earmark-check"></i></div>
                        <strong>Certificate is being prepared</strong>
                        <p>Barangay staff will make your certificate available shortly. You will be notified once it is ready.</p>
                    </div>
                <?php else: ?>
                    <div class="empty-state" style="padding:10px 4px 0">
                        <div class="empty-icon" style="width:52px;height:52px;font-size:22px"><i class="bi bi-file-earmark-lock"></i></div>
                        <strong>Not yet available</strong>
                        <p>A certificate becomes available once your request is approved by the barangay.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card-ui">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-person-lines-fill"></i> Requesting resident</h2>
                </div>
            </div>
            <div class="card-body-ui">
                <dl class="detail-list">
                    <div class="detail-row"><dt>Name</dt><dd><?= e(full_name($request)) ?></dd></div>
                    <div class="detail-row"><dt>Address</dt><dd style="max-width:62%;text-align:left"><?= e($request['address'] ?: '—') ?></dd></div>
                    <div class="detail-row"><dt>Purok</dt><dd><?= e($request['purok']) ?></dd></div>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
