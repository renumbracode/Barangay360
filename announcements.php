<?php
/**
 * Public announcements listing.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$category = trim((string) ($_GET['category'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 9;

$where = 'is_published = 1';
$params = [];
if ($category !== '') {
    $where .= ' AND category = ?';
    $params[] = $category;
}

$stmt = db()->prepare("SELECT COUNT(*) FROM announcements WHERE $where");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare("SELECT * FROM announcements WHERE $where ORDER BY published_at DESC LIMIT {$meta['perPage']} OFFSET {$meta['offset']}");
$stmt->execute($params);
$announcements = $stmt->fetchAll();

$categories = db()->query("SELECT DISTINCT category FROM announcements WHERE is_published = 1 ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

$publicPageTitle = 'Announcements';
$activePublic = 'announcements';
require __DIR__ . '/includes/public_header.php';
?>
<section class="section tight" style="padding-bottom:40px">
    <div class="section-head" style="max-width:720px">
        <span class="section-eyebrow">Community Updates</span>
        <h2>Barangay announcements</h2>
        <p>Official news, advisories and activities from the barangay government of <?= e(setting('barangay_name', 'Barangay San Isidro')) ?>.</p>
    </div>

    <?php if ($categories): ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:28px">
            <a class="chip <?= $category === '' ? '' : 'chip-neutral' ?>" href="<?= url('announcements.php') ?>">All</a>
            <?php foreach ($categories as $cat): ?>
                <a class="chip <?= $category === $cat ? '' : 'chip-neutral' ?>" href="<?= url('announcements.php?category=' . urlencode($cat)) ?>"><?= e($cat) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="announcement-grid">
        <?php if (!$announcements): ?>
            <div class="empty-state" style="grid-column:1/-1">
                <div class="empty-icon"><i class="bi bi-megaphone"></i></div>
                <strong>No announcements found</strong>
                <p>Try a different category or check back soon.</p>
            </div>
        <?php endif; ?>
        <?php foreach ($announcements as $a): ?>
            <a class="announcement-card" href="<?= url('announcement.php?id=' . (int) $a['id']) ?>" style="color:inherit">
                <div class="ac-top">
                    <span class="chip"><?= e($a['category']) ?></span>
                    <span class="ac-date"><i class="bi bi-calendar3"></i> <?= e(format_date($a['published_at'] ?: $a['created_at'])) ?></span>
                </div>
                <h3><?= e($a['title']) ?></h3>
                <p><?= e(excerpt((string) $a['content'], 170)) ?></p>
                <span class="sc-link">Read announcement <i class="bi bi-arrow-right"></i></span>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (($meta['pages'] ?? 1) > 1): ?>
        <div style="margin-top:28px"><?= pagination_html($meta, $category !== '' ? ['category' => $category] : [], 'announcements.php') ?></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/public_footer.php'; ?>
