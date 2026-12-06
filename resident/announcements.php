<?php
/**
 * Resident portal: published barangay announcements.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_resident();

$q = trim((string) input('q'));
$category = trim((string) input('category'));

$where = ['is_published = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(title LIKE ? OR content LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like);
}
if ($category !== '') {
    $where[] = 'category = ?';
    $params[] = $category;
}
$whereSql = ' WHERE ' . implode(' AND ', $where);

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 9;
$stmt = db()->prepare('SELECT COUNT(*) FROM announcements' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT * FROM announcements' . $whereSql . '
    ORDER BY COALESCE(published_at, created_at) DESC
    LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$announcements = $stmt->fetchAll();

$categories = db()->query('SELECT DISTINCT category FROM announcements WHERE is_published = 1 ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
$query = ['q' => $q, 'category' => $category];
$query = array_filter($query, static fn ($v) => $v !== '');

$pageTitle = 'Announcements';
$pageSubtitle = 'Official news, advisories and community updates from your barangay.';
$activeNav = 'announcements';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => url('resident/index.php')],
    ['label' => 'Announcements'],
];
$pageActions = '<a class="btn btn-soft btn-sm" href="' . url('notifications.php') . '"><i class="bi bi-bell"></i> Notifications</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-newspaper"></i> Community bulletin</h2>
            <p class="card-subtitle"><?= number_format($total) ?> published announcement<?= $total === 1 ? '' : 's' ?></p>
        </div>
        <form method="get" action="<?= url('resident/announcements.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search announcements">
            </div>
            <div class="filter-item">
                <select class="form-select" name="category" aria-label="Filter by category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>" <?= selected($category, $c) ?>><?= e($c) ?></option><?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('resident/announcements.php') ?>" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <div class="card-body-ui">
        <?php if ($categories): ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px">
                <a class="chip <?= $category === '' ? '' : 'chip-neutral' ?>" href="<?= url('resident/announcements.php' . ($q !== '' ? '?q=' . urlencode($q) : '')) ?>">All</a>
                <?php foreach ($categories as $cat): ?>
                    <a class="chip <?= $category === $cat ? '' : 'chip-neutral' ?>" href="<?= url('resident/announcements.php?category=' . urlencode($cat) . ($q !== '' ? '&q=' . urlencode($q) : '')) ?>"><?= e($cat) ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!$announcements): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="bi bi-megaphone"></i></div>
                <strong>No announcements found</strong>
                <p>Try a different search or category, or check back soon for community updates.</p>
                <a class="btn btn-soft" href="<?= url('resident/announcements.php') ?>"><i class="bi bi-arrow-counterclockwise"></i> Clear filters</a>
            </div>
        <?php else: ?>
            <div class="announcement-grid">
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

            <?php if ($meta['pages'] > 1): ?>
                <div class="mt-4"><?= pagination_html($meta, $query, 'resident/announcements.php') ?></div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
