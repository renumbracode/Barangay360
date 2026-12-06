<?php
/**
 * Printable barangay certificate.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT r.*, s.name AS service_name, s.code AS service_code,
                              res.first_name, res.middle_name, res.last_name, res.suffix,
                              res.address, res.purok, res.civil_status, res.birth_date, res.resident_code,
                              c.id AS certificate_id, c.certificate_no, c.issued_date, c.content,
                              CONCAT(u.first_name, " ", u.last_name) AS issuer
                       FROM service_requests r
                       JOIN service_types s ON s.id = r.service_type_id
                       JOIN residents res ON res.id = r.resident_id
                       LEFT JOIN certificates c ON c.request_id = r.id
                       LEFT JOIN users u ON u.id = c.issued_by
                       WHERE r.id = ? LIMIT 1');
$stmt->execute([$id]);
$record = $stmt->fetch();
if (!$record) {
    flash('error', 'Service request not found.');
    redirect('admin/requests.php');
}
if (empty($record['certificate_id'])) {
    flash('error', 'No certificate has been generated for this request yet.');
    redirect('admin/request_view.php?id=' . $id);
}

$barangayName = setting('barangay_name', 'Barangay San Isidro');
$municipality = setting('municipality', '');
$province = setting('province', '');
$captain = setting('captain_name', 'Barangay Captain');
$secretary = setting('secretary_name', 'Barangay Secretary');
$intro = setting('certificate_intro', 'Republic of the Philippines');

$content = trim((string) $record['content']);
$paragraphs = $content !== '' ? preg_split('/\R{2,}/', $content) : [];

$pageTitle = 'Certificate ' . $record['certificate_no'];
$pageSubtitle = 'Printable certificate for request ' . $record['reference_no'];
$activeNav = 'requests';
$breadcrumbs = [
    ['label' => 'Service Requests', 'url' => url('admin/requests.php')],
    ['label' => $record['reference_no'], 'url' => url('admin/request_view.php?id=' . $id)],
    ['label' => 'Certificate'],
];
$pageActions = '<div class="print-toolbar no-print" style="margin:0">'
    . '<a class="btn btn-soft btn-sm" href="' . url('admin/request_view.php?id=' . $id) . '"><i class="bi bi-arrow-left"></i> Back to request</a>'
    . '<button type="button" class="btn btn-navy btn-sm" data-print><i class="bi bi-printer"></i> Print certificate</button>'
    . '</div>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<div class="alert-ui alert-info mb-3 no-print">
    <i class="bi bi-info-circle"></i>
    <div>Use the print button or press <strong>Ctrl + P</strong>. Choose A4 paper and enable background graphics for the best result.</div>
</div>

<div class="certificate-wrap">
    <div class="certificate-sheet">
        <div class="cert-border">
            <div class="cert-watermark">BARANGAY</div>

            <div class="cert-header">
                <div class="cert-seal"><i class="bi bi-buildings"></i></div>
                <p class="cert-republic"><?= e($intro) ?></p>
                <p class="cert-province"><?= e(trim(($province ? $province . ', ' : '') . $municipality, ', ')) ?></p>
                <p class="cert-barangay"><?= e($barangayName) ?></p>
                <p class="cert-office">Office of the Punong Barangay</p>
            </div>

            <div class="cert-title"><?= e($record['service_name']) ?></div>
            <div class="cert-title-line"></div>

            <div class="cert-body">
                <?php foreach ($paragraphs as $paragraph): ?>
                    <p><?= nl2br(e(trim($paragraph))) ?></p>
                <?php endforeach; ?>
            </div>

            <div class="cert-signature-zone">
                <div class="cert-signature">
                    <div class="cert-sig-name"><?= e($captain ?: 'Barangay Captain') ?></div>
                    <div class="cert-sig-role">Punong Barangay</div>
                </div>
            </div>

            <div class="cert-footer-note">
                <span>Certificate No.: <strong><?= e($record['certificate_no']) ?></strong></span>
                <span>Issued: <?= e(format_date($record['issued_date'])) ?></span>
                <span>Reference: <?= e($record['reference_no']) ?></span>
            </div>
        </div>
    </div>
</div>

<div class="card-ui mt-4 no-print">
    <div class="card-head">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-info-circle"></i> Certificate record</h2>
        </div>
    </div>
    <div class="card-body-ui">
        <div class="row g-3">
            <div class="col-md-3"><div class="stat-label">Certificate No.</div><div class="cell-strong"><?= e($record['certificate_no']) ?></div></div>
            <div class="col-md-3"><div class="stat-label">Issued Date</div><div class="cell-strong"><?= e(format_date($record['issued_date'])) ?></div></div>
            <div class="col-md-3"><div class="stat-label">Issued By</div><div class="cell-strong"><?= e($record['issuer'] ?: '—') ?></div></div>
            <div class="col-md-3"><div class="stat-label">Prepared By</div><div class="cell-strong"><?= e($secretary) ?></div></div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
