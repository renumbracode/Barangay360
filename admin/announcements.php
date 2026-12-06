<?php
/**
 * Announcement management: list, create, edit, publish and preview.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles(['admin', 'staff']);

$editId = input_int('edit');
$viewId = input_int('view');
$isNew = isset($_GET['new']);
$editAnnouncement = null;
$viewAnnouncement = null;

if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM announcements WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editAnnouncement = $stmt->fetch();
    if (!$editAnnouncement) {
        flash('error', 'Announcement not found.');
        redirect('admin/announcements.php');
    }
    $isNew = false;
} elseif ($viewId > 0) {
    $stmt = db()->prepare('SELECT a.*, CONCAT(u.first_name, " ", u.last_name) AS author
                           FROM announcements a LEFT JOIN users u ON u.id = a.created_by
                           WHERE a.id = ? LIMIT 1');
    $stmt->execute([$viewId]);
    $viewAnnouncement = $stmt->fetch();
    if (!$viewAnnouncement) {
        flash('error', 'Announcement not found.');
        redirect('admin/announcements.php');
    }
}

$q = trim((string) input('q'));
$category = trim((string) input('category'));
$status = (string) input('status');
if (!in_array($status, ['published', 'draft'], true)) {
    $status = '';
}

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(a.title LIKE ? OR a.content LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like);
}
if ($category !== '') {
    $where[] = 'a.category = ?';
    $params[] = $category;
}
if ($status === 'published') {
    $where[] = 'a.is_published = 1';
} elseif ($status === 'draft') {
    $where[] = 'a.is_published = 0';
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$stmt = db()->prepare('SELECT COUNT(*) FROM announcements a' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT a.*, CONCAT(u.first_name, " ", u.last_name) AS author
                       FROM announcements a LEFT JOIN users u ON u.id = a.created_by'
    . $whereSql . ' ORDER BY a.is_published ASC, COALESCE(a.published_at, a.created_at) DESC
    LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$announcements = $stmt->fetchAll();

$categories = db()->query('SELECT DISTINCT category FROM announcements ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
$stats = db()->query("SELECT COUNT(*) AS total_count,
                             SUM(is_published = 1) AS published_count,
                             SUM(is_published = 0) AS draft_count
                      FROM announcements")->fetch();

$val = static function (string $key, string $fallback = '') use ($editAnnouncement): string {
    $old = old($key, '__b360_missing__');
    if ($old !== '__b360_missing__') return (string) $old;
    if ($editAnnouncement && array_key_exists($key, $editAnnouncement)) return (string) $editAnnouncement[$key];
    return $fallback;
};

$query = ['q' => $q, 'category' => $category, 'status' => $status];
$query = array_filter($query, static fn ($v) => $v !== '');

$pageTitle = $editAnnouncement ? 'Edit announcement' : ($isNew ? 'New announcement' : 'Announcements');
$pageSubtitle = 'Publish official news, advisories and community updates.';
$activeNav = 'announcements';
$breadcrumbs = [['label' => 'Announcements']];
if ($editAnnouncement || $isNew) {
    $breadcrumbs[] = ['label' => $editAnnouncement ? 'Edit announcement' : 'New announcement'];
} elseif ($viewAnnouncement) {
    $breadcrumbs[] = ['label' => excerpt($viewAnnouncement['title'], 44)];
}
$pageActions = ($editAnnouncement || $isNew || $viewAnnouncement)
    ? '<a class="btn btn-soft btn-sm" href="' . url('admin/announcements.php') . '"><i class="bi bi-arrow-left"></i> Back to announcements</a>'
    : '<a class="btn btn-navy btn-sm" href="' . url('admin/announcements.php?new=1') . '"><i class="bi bi-plus-lg"></i> New announcement</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<?php if ($viewAnnouncement): ?>
    <?php $isPublished = (int) $viewAnnouncement['is_published'] === 1; ?>
    <div class="card-ui">
        <div class="card-head">
            <div class="card-head-left">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="chip"><?= e($viewAnnouncement['category']) ?></span>
                    <?= $isPublished ? '<span class="badge-status is-approved">Published</span>' : '<span class="badge-status is-pending">Draft</span>' ?>
                </div>
                <h2 class="card-title" style="margin-top:10px;font-size:21px"><?= e($viewAnnouncement['title']) ?></h2>
                <p class="card-subtitle">
                    <?= $isPublished
                        ? 'Published ' . e(format_datetime($viewAnnouncement['published_at']))
                        : 'Last saved ' . e(format_datetime($viewAnnouncement['updated_at'])) ?>
                    · by <?= e($viewAnnouncement['author'] ?: 'System') ?>
                </p>
            </div>
            <div class="card-tools">
                <a class="btn btn-soft btn-sm" href="<?= url('admin/announcements.php?edit=' . (int) $viewAnnouncement['id']) ?>"><i class="bi bi-pencil"></i> Edit</a>
                <?php if ($isPublished): ?>
                    <a class="btn btn-soft btn-sm" href="<?= url('announcement.php?id=' . (int) $viewAnnouncement['id']) ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i> View public</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body-ui">
            <div style="max-width:820px;font-size:14px;line-height:1.85;color:#1d2b3a"><?= nl2br(e($viewAnnouncement['content'])) ?></div>
            <hr class="divider">
            <div class="d-flex gap-2 flex-wrap">
                <form method="post" action="<?= url('actions/announcements.php?action=' . ($isPublished ? 'unpublish' : 'publish')) ?>" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $viewAnnouncement['id'] ?>">
                    <button class="btn <?= $isPublished ? 'btn-warning-soft' : 'btn-success-soft' ?>" type="submit">
                        <i class="bi <?= $isPublished ? 'bi-eye-slash' : 'bi-send' ?>"></i>
                        <?= $isPublished ? 'Move to drafts' : 'Publish now' ?>
                    </button>
                </form>
                <?php if (is_admin()): ?>
                    <form method="post" action="<?= url('actions/announcements.php?action=delete') ?>" data-confirm="Delete this announcement permanently? This cannot be undone." data-loading>
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $viewAnnouncement['id'] ?>">
                        <button class="btn btn-danger-soft" type="submit"><i class="bi bi-trash3"></i> Delete</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($editAnnouncement || $isNew): ?>
    <div class="card-ui">
        <div class="card-head">
            <div class="card-head-left">
                <h2 class="card-title"><i class="bi bi-megaphone"></i> <?= $editAnnouncement ? 'Edit announcement' : 'Compose an announcement' ?></h2>
                <p class="card-subtitle">Residents receive a notification when an announcement is published.</p>
            </div>
        </div>
        <div class="card-body-ui">
            <form method="post" action="<?= url('actions/announcements.php?action=save') ?>" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) ($editAnnouncement['id'] ?? 0) ?>">
                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="mb-3">
                            <label class="form-label" for="title">Announcement title <span class="req">*</span></label>
                            <input type="text" class="form-control" id="title" name="title" value="<?= e($val('title')) ?>" maxlength="200" required placeholder="e.g. Barangay assembly this Saturday">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="content">Content <span class="req">*</span></label>
                            <textarea class="form-control" id="content" name="content" rows="12" maxlength="20000" required placeholder="Write the complete announcement here. Use blank lines to separate paragraphs…"><?= e($val('content')) ?></textarea>
                            <div class="form-hint">At least 20 characters. Line breaks are preserved on the public page.</div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="mb-3">
                            <label class="form-label" for="category">Category</label>
                            <input type="text" class="form-control" id="category" name="category" value="<?= e($val('category', 'Announcement')) ?>" list="announcementCategories" maxlength="60">
                            <datalist id="announcementCategories">
                                <?php foreach (['Announcement', 'Advisory', 'Health', 'Peace and Order', 'Assembly', 'Program', 'Emergency'] as $c): ?>
                                    <option value="<?= e($c) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="card-ui mb-0" style="box-shadow:none;background:#f7f9fc">
                            <div class="card-body-ui">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="is_published" name="is_published" value="1" <?= checked((bool) ((int) $val('is_published', $editAnnouncement ? (string) $editAnnouncement['is_published'] : '1'))) ?>>
                                    <label class="form-check-label" for="is_published">
                                        <strong>Publish immediately</strong>
                                        <span class="d-block form-hint" style="margin-top:2px">Uncheck to keep this announcement as a draft.</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="alert-ui alert-info mt-3" style="margin-bottom:0">
                            <i class="bi bi-info-circle"></i>
                            <div>Published announcements appear on the public website and in every resident's portal.</div>
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a class="btn btn-soft" href="<?= url('admin/announcements.php') ?>">Cancel</a>
                    <button class="btn btn-navy" type="submit"><i class="bi bi-check2"></i> <?= $editAnnouncement ? 'Save changes' : 'Save announcement' ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-1">
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-navy"><i class="bi bi-megaphone"></i></span><div><strong><?= number_format((int) $stats['total_count']) ?></strong><span>Total announcements</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-green"><i class="bi bi-broadcast"></i></span><div><strong><?= number_format((int) $stats['published_count']) ?></strong><span>Published</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-amber"><i class="bi bi-pencil-square"></i></span><div><strong><?= number_format((int) $stats['draft_count']) ?></strong><span>Drafts</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-blue"><i class="bi bi-tags"></i></span><div><strong><?= number_format(count($categories)) ?></strong><span>Categories</span></div></div></div>
</div>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-newspaper"></i> Announcement library</h2>
            <p class="card-subtitle"><?= number_format($total) ?> announcement<?= $total === 1 ? '' : 's' ?> found</p>
        </div>
        <form method="get" action="<?= url('admin/announcements.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search title or content">
            </div>
            <div class="filter-item">
                <select class="form-select" name="category" aria-label="Filter by category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>" <?= selected($category, $c) ?>><?= e($c) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="status" aria-label="Filter by status">
                    <option value="">Any status</option>
                    <option value="published" <?= selected($status, 'published') ?>>Published</option>
                    <option value="draft" <?= selected($status, 'draft') ?>>Drafts</option>
                </select>
            </div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('admin/announcements.php') ?>" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table-ui">
            <thead><tr><th>Announcement</th><th>Category</th><th>Author</th><th>Date</th><th>Status</th><th class="cell-actions">Actions</th></tr></thead>
            <tbody>
                <?php if (!$announcements): ?>
                    <tr><td colspan="6"><div class="table-empty"><i class="bi bi-megaphone"></i><strong>No announcements found</strong><span>Create a new announcement or adjust your filters.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($announcements as $a): ?>
                    <?php $published = (int) $a['is_published'] === 1; ?>
                    <tr>
                        <td style="max-width:360px">
                            <span class="cell-main"><?= e(excerpt($a['title'], 76)) ?></span>
                            <div class="cell-sub"><?= e(excerpt(strip_tags($a['content']), 90)) ?></div>
                        </td>
                        <td><span class="chip chip-neutral"><?= e($a['category']) ?></span></td>
                        <td><?= e($a['author'] ?: '—') ?></td>
                        <td><?= e(format_date($published ? $a['published_at'] : $a['updated_at'])) ?><div class="cell-sub"><?= $published ? 'Published' : 'Last saved' ?></div></td>
                        <td><?= $published ? '<span class="badge-status is-approved">Published</span>' : '<span class="badge-status is-pending">Draft</span>' ?></td>
                        <td class="cell-actions">
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/announcements.php?view=' . (int) $a['id']) ?>" title="Preview"><i class="bi bi-eye"></i></a>
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/announcements.php?edit=' . (int) $a['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                            <form method="post" action="<?= url('actions/announcements.php?action=' . ($published ? 'unpublish' : 'publish')) ?>" class="d-inline" data-loading>
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <button class="btn btn-soft btn-sm" type="submit" title="<?= $published ? 'Unpublish' : 'Publish' ?>"><i class="bi <?= $published ? 'bi-eye-slash' : 'bi-send' ?>"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($meta['pages'] > 1): ?>
        <div class="table-footer"><?= pagination_html($meta, $query, 'admin/announcements.php') ?></div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
