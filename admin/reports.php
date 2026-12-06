<?php
/**
 * Reports and analytics with date filters, charts and CSV exports.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$defaultFrom = date('Y-m-01', strtotime('-5 months'));
$from = (string) input('from', $defaultFrom);
$to = (string) input('to', date('Y-m-d'));
if (!valid_date($from)) $from = $defaultFrom;
if (!valid_date($to)) $to = date('Y-m-d');
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$serviceId = input_int('service_type_id');
$services = db()->query('SELECT id, name FROM service_types ORDER BY name')->fetchAll();

$serviceWhere = $serviceId > 0 ? ' AND r.service_type_id = ?' : '';
$rangeWhere = 'DATE(r.submitted_at) BETWEEN ? AND ?' . $serviceWhere;
$rangeParams = [$from, $to];
if ($serviceId > 0) $rangeParams[] = $serviceId;

$requestFrom = ' FROM service_requests r JOIN service_types s ON s.id = r.service_type_id';
$summary = db()->prepare("SELECT COUNT(*) AS total_count,
        SUM(r.status = 'Released') AS released_count,
        SUM(r.status IN ('Approved','Ready for Pickup','Released')) AS approved_count,
        SUM(r.status = 'Rejected') AS rejected_count,
        SUM(r.status IN ('Pending','Under Review','For Compliance')) AS open_count,
        COALESCE(SUM(s.fee),0) AS assessed_fees,
        AVG(CASE WHEN r.processed_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, r.submitted_at, r.processed_at) END) AS avg_hours
        $requestFrom WHERE $rangeWhere");
$summary->execute($rangeParams);
$summary = $summary->fetch() ?: [];

$statusRows = db()->prepare("SELECT r.status, COUNT(*) AS total $requestFrom WHERE $rangeWhere GROUP BY r.status");
$statusRows->execute($rangeParams);
$requestStatusCounts = [];
foreach ($statusRows->fetchAll() as $row) {
    $requestStatusCounts[$row['status']] = (int) $row['total'];
}

$serviceRows = db()->prepare("SELECT s.id, s.name, s.code,
        COUNT(r.id) AS total_count,
        SUM(r.status IN ('Approved','Ready for Pickup','Released')) AS approved_count,
        SUM(r.status = 'Released') AS released_count,
        SUM(r.status = 'Rejected') AS rejected_count,
        COALESCE(SUM(s.fee),0) AS fees
        $requestFrom WHERE $rangeWhere GROUP BY s.id, s.name, s.code ORDER BY total_count DESC, s.name");
$serviceRows->execute($rangeParams);
$serviceReport = $serviceRows->fetchAll();

$complaintSummary = db()->prepare("SELECT COUNT(*) AS total_count,
        SUM(status = 'Resolved') AS resolved_count,
        SUM(status IN ('Pending','In Progress')) AS open_count
        FROM complaints WHERE DATE(created_at) BETWEEN ? AND ?");
$complaintSummary->execute([$from, $to]);
$complaints = $complaintSummary->fetch() ?: [];

$residentSummary = db()->prepare("SELECT COUNT(*) AS total_count,
        SUM(gender = 'Male') AS male_count, SUM(gender = 'Female') AS female_count
        FROM residents WHERE status = 'active' AND DATE(registered_at) BETWEEN ? AND ?");
$residentSummary->execute([$from, $to]);
$newResidents = $residentSummary->fetch() ?: [];

$programSummary = db()->query("SELECT COUNT(*) AS total_count, SUM(status = 'Ongoing') AS ongoing_count,
        SUM(status = 'Completed') AS completed_count, COALESCE(SUM(budget),0) AS total_budget FROM programs")->fetch() ?: [];
$beneficiaryTotal = (int) db()->query('SELECT COUNT(*) FROM beneficiaries')->fetchColumn();
$activeResidents = (int) db()->query("SELECT COUNT(*) FROM residents WHERE status = 'active'")->fetchColumn();

// Monthly trend within the selected range (capped at 12 chart points).
$start = new DateTime($from);
$end = new DateTime($to);
$months = [];
$cursor = (clone $start)->modify('first day of this month');
while ($cursor <= $end && count($months) < 12) {
    $months[] = $cursor->format('Y-m');
    $cursor->modify('+1 month');
}
$monthLabels = [];
$monthCounts = [];
$monthMap = [];
$stmt = db()->prepare("SELECT DATE_FORMAT(r.submitted_at, '%Y-%m') AS ym, COUNT(*) AS total
        $requestFrom WHERE $rangeWhere GROUP BY ym");
$stmt->execute($rangeParams);
foreach ($stmt->fetchAll() as $row) {
    $monthMap[$row['ym']] = (int) $row['total'];
}
foreach ($months as $ym) {
    $monthLabels[] = date('M Y', strtotime($ym . '-01'));
    $monthCounts[] = $monthMap[$ym] ?? 0;
}

// Population snapshots for demographic charts.
$purokLabels = [];
$purokCounts = [];
foreach (db()->query("SELECT purok, COUNT(*) AS total FROM residents WHERE status = 'active'
                      GROUP BY purok ORDER BY total DESC LIMIT 8")->fetchAll() as $row) {
    $purokLabels[] = $row['purok'];
    $purokCounts[] = (int) $row['total'];
}

$ageLabels = ['0–17', '18–24', '25–34', '35–44', '45–54', '55–64', '65+'];
$ageCounts = array_fill(0, 7, 0);
$ageRows = db()->query("SELECT CASE
        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) < 18 THEN 0
        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 18 AND 24 THEN 1
        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 25 AND 34 THEN 2
        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 35 AND 44 THEN 3
        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 45 AND 54 THEN 4
        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 55 AND 64 THEN 5
        ELSE 6 END AS bucket, COUNT(*) AS total
        FROM residents WHERE status = 'active' GROUP BY bucket")->fetchAll();
foreach ($ageRows as $row) {
    if (isset($ageCounts[(int) $row['bucket']])) {
        $ageCounts[(int) $row['bucket']] = (int) $row['total'];
    }
}

$requestStatusLabels = array_keys($requestStatusCounts);
$requestStatusValues = array_values($requestStatusCounts);
$serviceLabels = array_column($serviceReport, 'name');
$serviceValues = array_map('intval', array_column($serviceReport, 'total_count'));

// ------------------------------------------------------------------
// CSV exports
// ------------------------------------------------------------------
$export = (string) input('export');
if ($export !== '' && !headers_sent()) {
    $filename = 'barangay360-report-' . $from . '-to-' . $to . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    if ($export === 'requests') {
        fputcsv($out, ['Reference', 'Resident', 'Resident Code', 'Service', 'Status', 'Purpose', 'Submitted', 'Processed', 'Released']);
        $stmt = db()->prepare("SELECT r.reference_no, CONCAT(res.first_name, ' ', res.last_name) AS resident,
                                      res.resident_code, s.name AS service_name, r.status, r.purpose,
                                      r.submitted_at, r.processed_at, r.released_at
                               FROM service_requests r
                               JOIN residents res ON res.id = r.resident_id
                               JOIN service_types s ON s.id = r.service_type_id
                               WHERE $rangeWhere
                               ORDER BY r.submitted_at DESC");
        $stmt->execute($rangeParams);
        foreach ($stmt->fetchAll() as $row) {
            fputcsv($out, [$row['reference_no'], $row['resident'], $row['resident_code'], $row['service_name'],
                $row['status'], $row['purpose'], $row['submitted_at'], $row['processed_at'], $row['released_at']]);
        }
    } else {
        fputcsv($out, ['Service', 'Code', 'Requests', 'Approved', 'Released', 'Rejected', 'Fees Assessed']);
        foreach ($serviceReport as $row) {
            fputcsv($out, [$row['name'], $row['code'], $row['total_count'], $row['approved_count'],
                $row['released_count'], $row['rejected_count'], number_format((float) $row['fees'], 2, '.', '')]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Summary', 'Value']);
        fputcsv($out, ['Date range', $from . ' to ' . $to]);
        fputcsv($out, ['Total requests', $summary['total_count'] ?? 0]);
        fputcsv($out, ['Released', $summary['released_count'] ?? 0]);
        fputcsv($out, ['Open', $summary['open_count'] ?? 0]);
        fputcsv($out, ['Avg. processing hours', round((float) ($summary['avg_hours'] ?? 0), 1)]);
        fputcsv($out, ['Complaints filed', $complaints['total_count'] ?? 0]);
        fputcsv($out, ['Complaints resolved', $complaints['resolved_count'] ?? 0]);
    }
    fclose($out);
    exit;
}

// ------------------------------------------------------------------
// Presentation
// ------------------------------------------------------------------
$totalRequests = (int) ($summary['total_count'] ?? 0);
$approvedRequests = (int) ($summary['approved_count'] ?? 0);
$releasedRequests = (int) ($summary['released_count'] ?? 0);
$approvalRate = $totalRequests > 0 ? round($approvedRequests / $totalRequests * 100) : 0;
$avgDays = round(((float) ($summary['avg_hours'] ?? 0)) / 24, 1);
$complaintTotal = (int) ($complaints['total_count'] ?? 0);
$complaintResolved = (int) ($complaints['resolved_count'] ?? 0);
$resolutionRate = $complaintTotal > 0 ? round($complaintResolved / $complaintTotal * 100) : 0;

$query = ['from' => $from, 'to' => $to, 'service_type_id' => $serviceId ?: ''];
$query = array_filter($query, static fn ($v) => $v !== '');

$requestStatusJson = json_encode($requestStatusLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$requestValuesJson = json_encode($requestStatusValues);
$serviceLabelsJson = json_encode($serviceLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$serviceValuesJson = json_encode($serviceValues);
$monthLabelsJson = json_encode($monthLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$monthCountsJson = json_encode($monthCounts);
$ageLabelsJson = json_encode($ageLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$ageCountsJson = json_encode($ageCounts);
$purokLabelsJson = json_encode($purokLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$purokCountsJson = json_encode($purokCounts);

$pageTitle = 'Reports & Analytics';
$pageSubtitle = 'Service performance, population profile and community case data.';
$activeNav = 'reports';
$breadcrumbs = [['label' => 'Reports & Analytics']];
$pageActions = '<button type="button" class="btn btn-soft btn-sm" data-print><i class="bi bi-printer"></i> Print</button>'
    . '<div class="dropdown d-inline-block">'
    . '<button class="btn btn-navy btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="bi bi-download"></i> Export</button>'
    . '<div class="dropdown-menu dropdown-menu-end">'
    . '<a class="dropdown-item" href="' . e(url('admin/reports.php?' . http_build_query($query + ['export' => 'csv']))) . '"><i class="bi bi-file-earmark-spreadsheet"></i> Service summary (CSV)</a>'
    . '<a class="dropdown-item" href="' . e(url('admin/reports.php?' . http_build_query($query + ['export' => 'requests']))) . '"><i class="bi bi-file-earmark-text"></i> Request register (CSV)</a>'
    . '</div></div>';

$pageScripts = '<script src="' . asset('vendor/chartjs/chart.umd.min.js') . '"></script>' . <<<HTML
<script>
(function () {
    Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
    Chart.defaults.font.size = 11;
    Chart.defaults.color = '#5b6b80';

    const monthly = document.getElementById('reportMonthlyChart');
    if (monthly) {
        new Chart(monthly, {
            type: 'bar',
            data: {
                labels: {$monthLabelsJson},
                datasets: [{
                    label: 'Requests',
                    data: {$monthCountsJson},
                    backgroundColor: 'rgba(47,111,237,.78)',
                    borderRadius: 6,
                    maxBarThickness: 32
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f7' } }, x: { grid: { display: false } } }
            }
        });
    }

    const status = document.getElementById('reportStatusChart');
    if (status) {
        new Chart(status, {
            type: 'doughnut',
            data: {
                labels: {$requestStatusJson},
                datasets: [{
                    data: {$requestValuesJson},
                    backgroundColor: ['#d9a441','#2f6fed','#8b6bd9','#12805c','#c0392b','#0f8b8d','#64748b'],
                    borderWidth: 2, borderColor: '#fff'
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false, cutout: '62%',
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 9, boxHeight: 9, usePointStyle: true, pointStyle: 'circle', padding: 10 } } }
            }
        });
    }

    const service = document.getElementById('reportServiceChart');
    if (service) {
        new Chart(service, {
            type: 'bar',
            data: {
                labels: {$serviceLabelsJson},
                datasets: [{
                    label: 'Requests',
                    data: {$serviceValuesJson},
                    backgroundColor: 'rgba(20,64,107,.82)',
                    borderRadius: 6,
                    maxBarThickness: 26
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f7' } }, y: { grid: { display: false } } }
            }
        });
    }

    const age = document.getElementById('reportAgeChart');
    if (age) {
        new Chart(age, {
            type: 'bar',
            data: {
                labels: {$ageLabelsJson},
                datasets: [{
                    label: 'Residents',
                    data: {$ageCountsJson},
                    backgroundColor: 'rgba(15,139,141,.78)',
                    borderRadius: 6,
                    maxBarThickness: 30
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f7' } }, x: { grid: { display: false } } }
            }
        });
    }

    const purok = document.getElementById('reportPurokChart');
    if (purok) {
        new Chart(purok, {
            type: 'bar',
            data: {
                labels: {$purokLabelsJson},
                datasets: [{
                    label: 'Residents',
                    data: {$purokCountsJson},
                    backgroundColor: 'rgba(20,64,107,.82)',
                    borderRadius: 6,
                    maxBarThickness: 30
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f7' } }, x: { grid: { display: false } } }
            }
        });
    }
})();
</script>
HTML;

require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<div class="card-ui no-print">
    <div class="card-body-ui">
        <form method="get" action="<?= url('admin/reports.php') ?>" class="filter-bar" style="justify-content:flex-start">
            <div class="filter-item">
                <label class="form-label" for="from" style="font-size:11px">Date from</label>
                <input type="date" class="form-control" id="from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="filter-item">
                <label class="form-label" for="to" style="font-size:11px">Date to</label>
                <input type="date" class="form-control" id="to" name="to" value="<?= e($to) ?>">
            </div>
            <div class="filter-item">
                <label class="form-label" for="service_type_id" style="font-size:11px">Service</label>
                <select class="form-select" id="service_type_id" name="service_type_id">
                    <option value="">All services</option>
                    <?php foreach ($services as $svc): ?>
                        <option value="<?= (int) $svc['id'] ?>" <?= selected($serviceId, $svc['id']) ?>><?= e($svc['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item" style="align-self:flex-end">
                <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Apply filters</button>
            </div>
            <div class="filter-item" style="align-self:flex-end">
                <a class="btn btn-soft btn-sm" href="<?= url('admin/reports.php') ?>"><i class="bi bi-arrow-counterclockwise"></i> Reset</a>
            </div>
        </form>
        <div class="form-hint mt-2">
            <i class="bi bi-calendar-range"></i> Showing data from <?= e(format_date($from)) ?> to <?= e(format_date($to)) ?><?= $serviceId > 0 ? ' for the selected service' : '' ?>.
        </div>
    </div>
</div>

<div class="stat-grid cols-6 mt-3">
    <div class="stat-card">
        <span class="stat-icon tone-navy"><i class="bi bi-inbox"></i></span>
        <div class="stat-meta"><span class="stat-label">Total Requests</span><span class="stat-value"><?= number_format($totalRequests) ?></span><span class="stat-foot"><?= number_format((int) ($summary['open_count'] ?? 0)) ?> still open</span></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-green"><i class="bi bi-check2-circle"></i></span>
        <div class="stat-meta"><span class="stat-label">Approved / Released</span><span class="stat-value"><?= number_format($approvedRequests) ?></span><span class="stat-foot"><?= number_format($releasedRequests) ?> released</span></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-teal"><i class="bi bi-speedometer2"></i></span>
        <div class="stat-meta"><span class="stat-label">Approval Rate</span><span class="stat-value"><?= $approvalRate ?>%</span><span class="stat-foot">of requests in range</span></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-blue"><i class="bi bi-clock-history"></i></span>
        <div class="stat-meta"><span class="stat-label">Avg. Processing</span><span class="stat-value"><?= $avgDays > 0 ? $avgDays : '—' ?><?= $avgDays > 0 ? '<small style="font-size:12px"> days</small>' : '' ?></span><span class="stat-foot">submission to first action</span></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-amber"><i class="bi bi-chat-left-text"></i></span>
        <div class="stat-meta"><span class="stat-label">Complaints Filed</span><span class="stat-value"><?= number_format($complaintTotal) ?></span><span class="stat-foot"><?= $resolutionRate ?>% resolved</span></div>
    </div>
    <div class="stat-card">
        <span class="stat-icon tone-purple"><i class="bi bi-cash-stack"></i></span>
        <div class="stat-meta"><span class="stat-label">Fees Assessed</span><span class="stat-value" style="font-size:20px"><?= format_money((float) ($summary['assessed_fees'] ?? 0)) ?></span><span class="stat-foot"><?= number_format((int) ($newResidents['total_count'] ?? 0)) ?> new residents</span></div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-8">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-graph-up"></i> Request volume</h2>
                    <p class="card-subtitle">Monthly submissions in the selected period</p>
                </div>
                <span class="chip chip-neutral"><?= number_format($totalRequests) ?> requests</span>
            </div>
            <div class="card-body-ui"><div class="chart-box"><canvas id="reportMonthlyChart"></canvas></div></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-pie-chart"></i> Status breakdown</h2>
                    <p class="card-subtitle">Pipeline position of requests</p>
                </div>
            </div>
            <div class="card-body-ui"><div class="chart-box"><canvas id="reportStatusChart"></canvas></div></div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-6">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-bar-chart"></i> Requests by service</h2>
                    <p class="card-subtitle">Most requested barangay services</p>
                </div>
            </div>
            <div class="card-body-ui"><div class="chart-box"><canvas id="reportServiceChart"></canvas></div></div>
        </div>
    </div>
    <div class="col-xl-6">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-people"></i> Population by age</h2>
                    <p class="card-subtitle">Active residents across age groups</p>
                </div>
                <span class="chip chip-neutral"><?= number_format($activeResidents) ?> residents</span>
            </div>
            <div class="card-body-ui"><div class="chart-box"><canvas id="reportAgeChart"></canvas></div></div>
        </div>
    </div>
</div>

<div class="card-ui mt-4">
    <div class="card-head">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-clipboard-data"></i> Service performance</h2>
            <p class="card-subtitle">Requests handled per service in the selected period</p>
        </div>
        <a class="btn btn-soft btn-sm no-print" href="<?= e(url('admin/reports.php?' . http_build_query($query + ['export' => 'csv']))) ?>"><i class="bi bi-download"></i> Export CSV</a>
    </div>
    <div class="table-responsive">
        <table class="table-ui">
            <thead><tr><th>Service</th><th class="num">Requests</th><th class="num">Approved</th><th class="num">Released</th><th class="num">Rejected</th><th class="num">Fees assessed</th><th>Completion</th></tr></thead>
            <tbody>
                <?php if (!$serviceReport): ?>
                    <tr><td colspan="7"><div class="table-empty"><i class="bi bi-bar-chart"></i><strong>No service data in this period</strong><span>Adjust the date range or submit new requests.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($serviceReport as $row): ?>
                    <?php
                    $rowTotal = (int) $row['total_count'];
                    $rowReleased = (int) $row['released_count'];
                    $rowPct = $rowTotal > 0 ? (int) round($rowReleased / $rowTotal * 100) : 0;
                    ?>
                    <tr>
                        <td><span class="cell-main"><?= e($row['name']) ?></span><div class="cell-sub"><?= e($row['code']) ?></div></td>
                        <td class="num"><?= number_format($rowTotal) ?></td>
                        <td class="num"><?= number_format((int) $row['approved_count']) ?></td>
                        <td class="num"><?= number_format($rowReleased) ?></td>
                        <td class="num"><?= number_format((int) $row['rejected_count']) ?></td>
                        <td class="num"><?= format_money((float) $row['fees']) ?></td>
                        <td style="min-width:130px">
                            <div class="progress-label"><span><?= $rowPct ?>%</span><span><?= number_format($rowReleased) ?>/<?= number_format($rowTotal) ?></span></div>
                            <div class="progress-ui <?= $rowPct >= 100 ? 'green' : '' ?>"><span style="width:<?= $rowPct ?>%"></span></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-geo-alt"></i> Population by purok</h2>
                    <p class="card-subtitle">Top puroks by active resident count</p>
                </div>
            </div>
            <div class="card-body-ui"><div class="chart-box sm"><canvas id="reportPurokChart"></canvas></div></div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card-ui h-100 mb-0">
            <div class="card-head">
                <div class="card-head-left">
                    <h2 class="card-title"><i class="bi bi-clipboard-check"></i> Program &amp; case summary</h2>
                    <p class="card-subtitle">Barangay-wide counts, not date-filtered</p>
                </div>
            </div>
            <div class="card-body-ui">
                <dl class="detail-list">
                    <div class="detail-row"><dt>Total programs</dt><dd><?= number_format((int) ($programSummary['total_count'] ?? 0)) ?></dd></div>
                    <div class="detail-row"><dt>Ongoing programs</dt><dd><?= number_format((int) ($programSummary['ongoing_count'] ?? 0)) ?></dd></div>
                    <div class="detail-row"><dt>Completed programs</dt><dd><?= number_format((int) ($programSummary['completed_count'] ?? 0)) ?></dd></div>
                    <div class="detail-row"><dt>Total beneficiaries</dt><dd><?= number_format($beneficiaryTotal) ?></dd></div>
                    <div class="detail-row"><dt>Program budget</dt><dd><?= format_money((float) ($programSummary['total_budget'] ?? 0)) ?></dd></div>
                    <div class="detail-row"><dt>Complaints resolved</dt><dd><?= number_format($complaintResolved) ?> of <?= number_format($complaintTotal) ?></dd></div>
                </dl>
                <div class="progress-label"><span>Complaint resolution</span><span><?= $resolutionRate ?>%</span></div>
                <div class="progress-ui <?= $resolutionRate >= 100 ? 'green' : '' ?>"><span style="width:<?= $resolutionRate ?>%"></span></div>
            </div>
        </div>
    </div>
</div>

<div class="card-ui mt-4 no-print">
    <div class="card-body-ui d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="text-muted-2" style="font-size:12px">
            <i class="bi bi-info-circle"></i> Report generated <?= e(format_datetime(date('Y-m-d H:i:s'))) ?> by <?= e(current_user()['first_name'] . ' ' . current_user()['last_name']) ?>.
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-soft btn-sm" href="<?= e(url('admin/reports.php?' . http_build_query($query + ['export' => 'requests']))) ?>"><i class="bi bi-file-earmark-text"></i> Request register CSV</a>
            <button class="btn btn-navy btn-sm" type="button" data-print><i class="bi bi-printer"></i> Print report</button>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
