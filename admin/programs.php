<?php
/**
 * Programs and projects management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles(['admin', 'staff']);

$statuses = ['Planned', 'Ongoing', 'Completed', 'Cancelled'];
$editId = input_int('edit');
$isNew = isset($_GET['new']);
$editProgram = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM programs WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editProgram = $stmt->fetch();
    if (!$editProgram) {
        flash('error', 'Program not found.');
        redirect('admin/programs.php');
    }
    $isNew = false;
}

$q = trim((string) input('q'));
$status = (string) input('status');
if (!in_array($status, $statuses, true)) $status = '';
$category = trim((string) input('category'));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(p.title LIKE ? OR p.description LIKE ? OR p.location LIKE ? OR p.responsible_official LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '') {
    $where[] = 'p.status = ?';
    $params[] = $status;
}
if ($category !== '') {
    $where[] = 'p.category = ?';
    $params[] = $category;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 9;
$stmt = db()->prepare('SELECT COUNT(*) FROM programs p' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT p.*, (SELECT COUNT(*) FROM beneficiaries b WHERE b.program_id = p.id) AS beneficiary_count
                       FROM programs p' . $whereSql . ' ORDER BY p.status ASC, COALESCE(p.start_date, p.created_at) DESC
                       LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$programs = $stmt->fetchAll();

$categories = db()->query('SELECT DISTINCT category FROM programs ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
$stats = db()->query("SELECT COUNT(*) AS total_count,
                             SUM(status = 'Ongoing') AS ongoing_count,
                             SUM(status = 'Completed') AS completed_count,
                             COALESCE(SUM(budget),0) AS total_budget
                      FROM programs")->fetch();
$beneficiaryTotal = (int) db()->query('SELECT COUNT(*) FROM beneficiaries')->fetchColumn();

$val = static function (string $key, string $fallback = '') use ($editProgram): string {
    $old = old($key, '__b360_missing__');
    if ($old !== '__b360_missing__') return (string) $old;
    if ($editProgram && array_key_exists($key, $editProgram)) return (string) $editProgram[$key];
    return $fallback;
};

$query = ['q' => $q, 'status' => $status, 'category' => $category];
$query = array_filter($query, static fn ($v) => $v !== '');

$pageTitle = $editProgram ? 'Edit program' : ($isNew ? 'New program' : 'Programs & Projects');
$pageSubtitle = 'Plan, track and report on barangay programs and community projects.';
$activeNav = 'programs';
$breadcrumbs = [['label' => 'Programs & Projects']];
if ($editProgram || $isNew) $breadcrumbs[] = ['label' => $editProgram ? 'Edit program' : 'New program'];
$pageActions = ($editProgram || $isNew)
    ? '<a class="btn btn-soft btn-sm" href="' . url('admin/programs.php') . '"><i class="bi bi-arrow-left"></i> Back to programs</a>'
    : '<a class="btn btn-navy btn-sm" href="' . url('admin/programs.php?new=1') . '"><i class="bi bi-plus-lg"></i> New program</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<?php if ($editProgram || $isNew): ?>
    <div class="card-ui">
        <div class="card-head">
            <div class="card-head-left">
                <h2 class="card-title"><i class="bi bi-diagram-3"></i> <?= $editProgram ? 'Edit program details' : 'Create a new program' ?></h2>
                <p class="card-subtitle">Fields marked with an asterisk are required.</p>
            </div>
        </div>
        <div class="card-body-ui">
            <form method="post" action="<?= url('actions/programs.php?action=save') ?>" enctype="multipart/form-data" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) ($editProgram['id'] ?? 0) ?>">
                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="title">Project title <span class="req">*</span></label>
                                <input type="text" class="form-control" id="title" name="title" value="<?= e($val('title')) ?>" maxlength="200" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="category">Category</label>
                                <input type="text" class="form-control" id="category" name="category" value="<?= e($val('category', 'Community')) ?>" list="programCategories" maxlength="80">
                                <datalist id="programCategories">
                                    <?php foreach (['Community', 'Health', 'Education', 'Infrastructure', 'Livelihood', 'Environment', 'Sports', 'Social Services'] as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?>
                                </datalist>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="status">Status <span class="req">*</span></label>
                                <select class="form-select" id="status" name="status" required>
                                    <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= selected($val('status', 'Planned'), $s) ?>><?= e($s) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="start_date">Start date</label>
                                <input type="date" class="form-control" id="start_date" name="start_date" value="<?= e($val('start_date')) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="end_date">End date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" value="<?= e($val('end_date')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="budget">Budget (₱)</label>
                                <input type="number" class="form-control" id="budget" name="budget" value="<?= e($val('budget', '0')) ?>" min="0" step="0.01">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="target_beneficiaries">Target beneficiaries</label>
                                <input type="number" class="form-control" id="target_beneficiaries" name="target_beneficiaries" value="<?= e($val('target_beneficiaries', '0')) ?>" min="0">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="location">Location</label>
                                <input type="text" class="form-control" id="location" name="location" value="<?= e($val('location')) ?>" maxlength="180" placeholder="e.g. Barangay Covered Court">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="responsible_official">Responsible official</label>
                                <input type="text" class="form-control" id="responsible_official" name="responsible_official" value="<?= e($val('responsible_official')) ?>" maxlength="150">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="description">Description</label>
                                <textarea class="form-control" id="description" name="description" rows="4" maxlength="5000" placeholder="Objectives, scope and expected outcomes…"><?= e($val('description')) ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label">Supporting image</label>
                        <?php if (!empty($editProgram['image'])): ?>
                            <img src="<?= e(url($editProgram['image'])) ?>" alt="" style="width:100%;height:150px;object-fit:cover;border-radius:10px;margin-bottom:10px">
                        <?php endif; ?>
                        <label class="upload-drop" for="image">
                            <i class="bi bi-image"></i>
                            <strong>Upload an image</strong>
                            <span>JPG, PNG or WebP · max 3 MB</span>
                            <input type="file" id="image" name="image" accept=".jpg,.jpeg,.png,.webp" data-file-input="#imageName">
                        </label>
                        <div class="form-hint text-center mt-2" id="imageName" data-empty="No file selected">No file selected</div>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a class="btn btn-soft" href="<?= url('admin/programs.php') ?>">Cancel</a>
                    <button class="btn btn-navy" type="submit"><i class="bi bi-check2"></i> <?= $editProgram ? 'Save changes' : 'Create program' ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-1">
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-navy"><i class="bi bi-diagram-3"></i></span><div><strong><?= number_format((int) $stats['total_count']) ?></strong><span>Total programs</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-blue"><i class="bi bi-play-circle"></i></span><div><strong><?= number_format((int) $stats['ongoing_count']) ?></strong><span>Ongoing</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-green"><i class="bi bi-flag"></i></span><div><strong><?= number_format((int) $stats['completed_count']) ?></strong><span>Completed</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-amber"><i class="bi bi-cash-stack"></i></span><div><strong><?= format_money((float) $stats['total_budget']) ?></strong><span>Total budget</span></div></div></div>
</div>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-grid-3x3-gap"></i> Program portfolio</h2>
            <p class="card-subtitle"><?= number_format($total) ?> program<?= $total === 1 ? '' : 's' ?> · <?= number_format($beneficiaryTotal) ?> beneficiaries served</p>
        </div>
        <form method="get" action="<?= url('admin/programs.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search program or location">
            </div>
            <div class="filter-item">
                <select class="form-select" name="status" aria-label="Filter by status">
                    <option value="">Any status</option>
                    <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= selected($status, $s) ?>><?= e($s) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="category" aria-label="Filter by category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>" <?= selected($category, $c) ?>><?= e($c) ?></option><?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('admin/programs.php') ?>"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <?php if (!$programs): ?>
        <div class="empty-state"><div class="empty-icon"><i class="bi bi-diagram-3"></i></div><strong>No programs found</strong><p>Create a community program or adjust your filters.</p><a class="btn btn-navy btn-sm" href="<?= url('admin/programs.php?new=1') ?>"><i class="bi bi-plus-lg"></i> New program</a></div>
    <?php else: ?>
        <div class="card-body-ui">
            <div class="program-grid">
                <?php foreach ($programs as $p): ?>
                    <div class="program-card">
                        <div class="program-media">
                            <?php if (!empty($p['image'])): ?>
                                <img src="<?= e(url($p['image'])) ?>" alt="">
                            <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center h-100" style="background:linear-gradient(135deg,#14406b,#2f6fed);color:rgba(255,255,255,.85)"><i class="bi bi-diagram-3" style="font-size:36px"></i></div>
                            <?php endif; ?>
                            <span class="position-absolute" style="top:10px;left:10px"><?= status_badge($p['status']) ?></span>
                        </div>
                        <div class="program-body">
                            <div class="d-flex align-items-center gap-2 mb-1"><span class="chip chip-neutral" style="font-size:10px"><?= e($p['category']) ?></span></div>
                            <h3><?= e($p['title']) ?></h3>
                            <p><?= e(excerpt((string) $p['description'], 110)) ?></p>
                            <div class="program-meta mb-3">
                                <span><i class="bi bi-calendar3"></i> <?= e(format_date($p['start_date'], 'Not scheduled')) ?></span>
                                <span><i class="bi bi-people"></i> <?= number_format((int) $p['beneficiary_count']) ?><?= (int) $p['target_beneficiaries'] > 0 ? ' / ' . number_format((int) $p['target_beneficiaries']) : '' ?></span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between pt-2" style="border-top:1px solid #eef2f7">
                                <span style="font-size:12px;color:#5b6b80"><i class="bi bi-cash"></i> <?= format_money((float) $p['budget']) ?></span>
                                <div class="d-flex gap-1">
                                    <a class="btn btn-soft btn-sm" href="<?= url('admin/program_view.php?id=' . (int) $p['id']) ?>" title="View"><i class="bi bi-eye"></i></a>
                                    <a class="btn btn-soft btn-sm" href="<?= url('admin/programs.php?edit=' . (int) $p['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($meta['pages'] > 1): ?>
            <div class="table-footer"><?= pagination_html($meta, $query, 'admin/programs.php') ?></div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
