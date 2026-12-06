<?php
/**
 * Public programs & projects listing.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$status = trim((string) ($_GET['status'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 9;

$where = "p.status IN ('Planned','Ongoing','Completed')";
$params = [];
if (in_array($status, ['Planned', 'Ongoing', 'Completed'], true)) {
    $where .= ' AND p.status = ?';
    $params[] = $status;
}
if ($category !== '') {
    $where .= ' AND p.category = ?';
    $params[] = $category;
}

$stmt = db()->prepare("SELECT COUNT(*) FROM programs p WHERE $where");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare("SELECT p.*, (SELECT COUNT(*) FROM beneficiaries b WHERE b.program_id = p.id) AS beneficiary_count
                       FROM programs p WHERE $where ORDER BY p.start_date DESC
                       LIMIT {$meta['perPage']} OFFSET {$meta['offset']}");
$stmt->execute($params);
$programs = $stmt->fetchAll();
$categories = db()->query("SELECT DISTINCT category FROM programs ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

$publicPageTitle = 'Programs & Projects';
$activePublic = 'programs';
require __DIR__ . '/includes/public_header.php';
?>
<section class="section tight" style="padding-bottom:40px">
    <div class="section-head" style="max-width:720px">
        <span class="section-eyebrow">Community Development</span>
        <h2>Programs &amp; projects</h2>
        <p>Follow the projects and programs implemented by the barangay for the benefit of our residents.</p>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:28px">
        <a class="chip <?= $status === '' ? '' : 'chip-neutral' ?>" href="<?= url('programs.php') ?>">All</a>
        <?php foreach (['Ongoing', 'Completed', 'Planned'] as $s): ?>
            <a class="chip <?= $status === $s ? '' : 'chip-neutral' ?>" href="<?= url('programs.php?status=' . urlencode($s)) ?>"><?= e($s) ?></a>
        <?php endforeach; ?>
        <?php if ($categories): ?>
            <span style="width:1px;height:22px;background:var(--border);margin:2px 4px"></span>
            <?php foreach ($categories as $cat): ?>
                <a class="chip <?= $category === $cat ? '' : 'chip-neutral' ?>" href="<?= url('programs.php?category=' . urlencode($cat)) ?>"><?= e($cat) ?></a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="program-grid">
        <?php if (!$programs): ?>
            <div class="empty-state" style="grid-column:1/-1">
                <div class="empty-icon"><i class="bi bi-diagram-3"></i></div>
                <strong>No programs found</strong>
                <p>Try a different filter or check back soon.</p>
            </div>
        <?php endif; ?>
        <?php foreach ($programs as $p): ?>
            <?php
            $icon = match ($p['category']) {
                'Health' => 'bi-heart-pulse',
                'Environment' => 'bi-tree',
                'Infrastructure' => 'bi-cone-striped',
                'Livelihood' => 'bi-briefcase',
                'Nutrition' => 'bi-egg-fried',
                default => 'bi-people',
            };
            ?>
            <div class="program-card">
                <div class="program-media">
                    <?php if (!empty($p['image'])): ?>
                        <img src="<?= e(url($p['image'])) ?>" alt="<?= e($p['title']) ?>">
                    <?php else: ?>
                        <i class="bi <?= $icon ?>"></i>
                    <?php endif; ?>
                </div>
                <div class="program-body">
                    <div style="margin-bottom:8px"><?= status_badge($p['status']) ?></div>
                    <h3><?= e($p['title']) ?></h3>
                    <p><?= e(excerpt((string) $p['description'], 130)) ?></p>
                    <div class="program-meta">
                        <span><i class="bi bi-geo-alt"></i> <?= e($p['location'] ?: 'Barangay-wide') ?></span>
                        <span><i class="bi bi-people"></i> <?= (int) $p['beneficiary_count'] ?> beneficiaries</span>
                        <?php if ((float) $p['budget'] > 0): ?>
                            <span><i class="bi bi-cash-stack"></i> <?= format_money((float) $p['budget']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (($meta['pages'] ?? 1) > 1): ?>
        <div style="margin-top:28px"><?= pagination_html($meta, array_filter(['status' => $status, 'category' => $category]), 'programs.php') ?></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/public_footer.php'; ?>
