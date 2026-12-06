<?php
/**
 * Barangay records and document management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_roles(['admin', 'staff']);

$categories = db()->query('SELECT * FROM document_categories ORDER BY name')->fetchAll();

$viewId = input_int('view');
$editId = input_int('edit');
$isNew = isset($_GET['upload']) || isset($_GET['new']);
$editDoc = null;
$viewDoc = null;

if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM barangay_documents WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editDoc = $stmt->fetch();
    if (!$editDoc) {
        flash('error', 'Document not found.');
        redirect('admin/documents.php');
    }
    $isNew = false;
} elseif ($viewId > 0) {
    $stmt = db()->prepare('SELECT d.*, c.name AS category_name, CONCAT(u.first_name, " ", u.last_name) AS uploader
                           FROM barangay_documents d
                           JOIN document_categories c ON c.id = d.category_id
                           LEFT JOIN users u ON u.id = d.uploaded_by
                           WHERE d.id = ? LIMIT 1');
    $stmt->execute([$viewId]);
    $viewDoc = $stmt->fetch();
    if (!$viewDoc) {
        flash('error', 'Document not found.');
        redirect('admin/documents.php');
    }
}

$q = trim((string) input('q'));
$categoryId = input_int('category_id');
$status = (string) input('status', 'active');
if (!in_array($status, ['active', 'archived', 'all'], true)) {
    $status = 'active';
}

$where = [];
$params = [];
if ($status !== 'all') {
    $where[] = 'd.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(d.title LIKE ? OR d.description LIKE ? OR d.reference_no LIKE ? OR d.file_name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($categoryId > 0) {
    $where[] = 'd.category_id = ?';
    $params[] = $categoryId;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$stmt = db()->prepare('SELECT COUNT(*) FROM barangay_documents d' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$meta = paginate($total, $perPage, $page);

$stmt = db()->prepare('SELECT d.*, c.name AS category_name FROM barangay_documents d
                       JOIN document_categories c ON c.id = d.category_id'
    . $whereSql . ' ORDER BY d.status ASC, d.created_at DESC
    LIMIT ' . $perPage . ' OFFSET ' . (int) $meta['offset']);
$stmt->execute($params);
$documents = $stmt->fetchAll();

$counts = db()->query("SELECT SUM(status = 'active') AS active_count, SUM(status = 'archived') AS archived_count,
                              COUNT(*) AS total_count, COALESCE(SUM(file_size),0) AS total_size
                       FROM barangay_documents")->fetch();

$val = static function (string $key, string $fallback = '') use ($editDoc): string {
    $old = old($key, '__b360_missing__');
    if ($old !== '__b360_missing__') return (string) $old;
    if ($editDoc && array_key_exists($key, $editDoc)) return (string) $editDoc[$key];
    return $fallback;
};

$query = ['q' => $q, 'category_id' => $categoryId ?: '', 'status' => $status];
$query = array_filter($query, static fn ($v) => $v !== '');

$pageTitle = $editDoc ? 'Edit document' : ($isNew ? 'Upload document' : 'Barangay Records');
$pageSubtitle = 'Secure repository for ordinances, resolutions, administrative records and certificates.';
$activeNav = 'documents';
$breadcrumbs = [['label' => 'Barangay Records']];
if ($editDoc || $isNew) {
    $breadcrumbs[] = ['label' => $editDoc ? 'Edit document' : 'Upload document'];
}
$pageActions = ($editDoc || $isNew || $viewDoc)
    ? '<a class="btn btn-soft btn-sm" href="' . url('admin/documents.php') . '"><i class="bi bi-arrow-left"></i> Back to records</a>'
    : '<a class="btn btn-navy btn-sm" href="' . url('admin/documents.php?upload=1') . '"><i class="bi bi-cloud-arrow-up"></i> Upload document</a>';
$pageScripts = '';
require __DIR__ . '/../includes/header.php';
?>

<?= render_flashes() ?>

<?php if ($viewDoc): ?>
    <div class="card-ui">
        <div class="card-body-ui">
            <div class="d-flex align-items-start gap-3 flex-wrap">
                <span class="stat-icon tone-blue" style="width:58px;height:58px;font-size:25px"><i class="bi <?= e(document_icon(pathinfo((string) $viewDoc['file_name'], PATHINFO_EXTENSION))) ?>"></i></span>
                <div class="flex-grow-1">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h2 style="font-size:20px;margin:0"><?= e($viewDoc['title']) ?></h2>
                        <?= $viewDoc['status'] === 'active' ? '<span class="badge-status is-approved">Active</span>' : '<span class="badge-status is-cancelled">Archived</span>' ?>
                    </div>
                    <div class="profile-meta-line">
                        <span><?= e($viewDoc['category_name']) ?></span>
                        <span class="dot"></span>
                        <span><?= e($viewDoc['reference_no'] ?: 'No reference') ?></span>
                        <span class="dot"></span>
                        <span><?= e(human_filesize((int) $viewDoc['file_size'])) ?></span>
                        <span class="dot"></span>
                        <span>Uploaded <?= e(format_datetime($viewDoc['created_at'])) ?></span>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a class="btn btn-navy btn-sm" href="<?= url('download.php?type=document&id=' . (int) $viewDoc['id']) ?>"><i class="bi bi-download"></i> Download</a>
                    <a class="btn btn-soft btn-sm" href="<?= url('admin/documents.php?edit=' . (int) $viewDoc['id']) ?>"><i class="bi bi-pencil"></i> Edit</a>
                </div>
            </div>

            <hr class="divider">

            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="form-section-title" style="margin-top:0">Description</div>
                    <p style="font-size:13px;line-height:1.75;color:#5b6b80"><?= nl2br(e($viewDoc['description'] ?: 'No description was provided for this document.')) ?></p>
                </div>
                <div class="col-lg-4">
                    <dl class="detail-list">
                        <div class="detail-row"><dt>Category</dt><dd><?= e($viewDoc['category_name']) ?></dd></div>
                        <div class="detail-row"><dt>Document date</dt><dd><?= e(format_date($viewDoc['document_date'])) ?></dd></div>
                        <div class="detail-row"><dt>Reference no.</dt><dd><?= e($viewDoc['reference_no'] ?: '—') ?></dd></div>
                        <div class="detail-row"><dt>File name</dt><dd style="max-width:60%;text-align:left"><?= e($viewDoc['file_name']) ?></dd></div>
                        <div class="detail-row"><dt>Uploaded by</dt><dd><?= e($viewDoc['uploader'] ?: '—') ?></dd></div>
                    </dl>
                    <?php if ($viewDoc['status'] === 'active'): ?>
                        <form method="post" action="<?= url('actions/documents.php?action=archive&id=' . (int) $viewDoc['id']) ?>" data-confirm="Archive this document? It can be restored later." data-loading>
                            <?= csrf_field() ?>
                            <button class="btn btn-danger-soft btn-sm w-100" type="submit"><i class="bi bi-archive"></i> Archive document</button>
                        </form>
                    <?php else: ?>
                        <form method="post" action="<?= url('actions/documents.php?action=restore&id=' . (int) $viewDoc['id']) ?>" data-loading>
                            <?= csrf_field() ?>
                            <button class="btn btn-success-soft btn-sm w-100" type="submit"><i class="bi bi-arrow-counterclockwise"></i> Restore document</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($editDoc || $isNew): ?>
    <div class="card-ui">
        <div class="card-head">
            <div class="card-head-left">
                <h2 class="card-title"><i class="bi bi-<?= $editDoc ? 'pencil-square' : 'cloud-arrow-up' ?>"></i> <?= $editDoc ? 'Edit document details' : 'Upload a new document' ?></h2>
                <p class="card-subtitle"><?= $editDoc ? 'Update metadata or replace the stored file.' : 'Allowed: PDF, Word, Excel, images, text and ZIP files up to 10 MB.' ?></p>
            </div>
        </div>
        <div class="card-body-ui">
            <form method="post" action="<?= url('actions/documents.php?action=save') ?>" enctype="multipart/form-data" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) ($editDoc['id'] ?? 0) ?>">
                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="row g-3">
                            <div class="col-md-7">
                                <label class="form-label" for="title">Document title <span class="req">*</span></label>
                                <input type="text" class="form-control" id="title" name="title" value="<?= e($val('title')) ?>" maxlength="200" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="category_id">Category <span class="req">*</span></label>
                                <select class="form-select" id="category_id" name="category_id" required>
                                    <option value="">Select category…</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= (int) $cat['id'] ?>" <?= selected($val('category_id'), $cat['id']) ?>><?= e($cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="reference_no">Reference number</label>
                                <input type="text" class="form-control" id="reference_no" name="reference_no" value="<?= e($val('reference_no')) ?>" maxlength="80" placeholder="e.g. ORD-2026-014">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="document_date">Document date</label>
                                <input type="date" class="form-control" id="document_date" name="document_date" value="<?= e($val('document_date')) ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="description">Description</label>
                                <textarea class="form-control" id="description" name="description" rows="4" maxlength="5000" placeholder="Brief summary of the document contents…"><?= e($val('description')) ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?= $editDoc ? 'Replace file (optional)' : 'Document file <span class="req">*</span>' ?></label>
                        <label class="upload-drop" for="file">
                            <i class="bi bi-cloud-arrow-up"></i>
                            <strong><?= $editDoc ? 'Upload replacement file' : 'Choose a file to upload' ?></strong>
                            <span>PDF, DOC, XLS, JPG, PNG, TXT or ZIP · max 10 MB</span>
                            <input type="file" id="file" name="file" <?= $editDoc ? '' : 'required' ?> data-file-input="#fileName" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.txt,.zip">
                        </label>
                        <div class="form-hint text-center mt-2" id="fileName" data-empty="<?= $editDoc && $editDoc['file_name'] ? e($editDoc['file_name']) : 'No file selected' ?>">
                            <?= $editDoc && $editDoc['file_name'] ? e($editDoc['file_name']) : 'No file selected' ?>
                        </div>
                        <?php if ($editDoc): ?>
                            <div class="form-hint">Current file: <?= e($editDoc['file_name']) ?> (<?= e(human_filesize((int) $editDoc['file_size'])) ?>)</div>
                        <?php endif; ?>
                        <?= error_message('general') ?>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a class="btn btn-soft" href="<?= url('admin/documents.php') ?>">Cancel</a>
                    <button class="btn btn-navy" type="submit"><i class="bi bi-check2"></i> <?= $editDoc ? 'Save changes' : 'Upload document' ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-1">
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-green"><i class="bi bi-folder-check"></i></span><div><strong><?= number_format((int) $counts['active_count']) ?></strong><span>Active documents</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-slate"><i class="bi bi-archive"></i></span><div><strong><?= number_format((int) $counts['archived_count']) ?></strong><span>Archived</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-blue"><i class="bi bi-folder2-open"></i></span><div><strong><?= number_format(count($categories)) ?></strong><span>Categories</span></div></div></div>
    <div class="col-6 col-xl-3"><div class="mini-stat"><span class="mini-icon tone-navy"><i class="bi bi-hdd"></i></span><div><strong><?= e(human_filesize((int) $counts['total_size'])) ?></strong><span>Storage used</span></div></div></div>
</div>

<div class="card-ui">
    <div class="card-head" style="gap:14px;flex-wrap:wrap">
        <div class="card-head-left">
            <h2 class="card-title"><i class="bi bi-folder2-open"></i> Document library</h2>
            <p class="card-subtitle"><?= number_format($total) ?> document<?= $total === 1 ? '' : 's' ?> found</p>
        </div>
        <form method="get" action="<?= url('admin/documents.php') ?>" class="filter-bar" style="flex:1;justify-content:flex-end">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control filter-search" name="q" value="<?= e($q) ?>" placeholder="Search title, reference or file">
            </div>
            <div class="filter-item">
                <select class="form-select" name="category_id" aria-label="Filter by category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $cat): ?><option value="<?= (int) $cat['id'] ?>" <?= selected($categoryId, $cat['id']) ?>><?= e($cat['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <select class="form-select" name="status" aria-label="Filter by status">
                    <option value="active" <?= selected($status, 'active') ?>>Active</option>
                    <option value="archived" <?= selected($status, 'archived') ?>>Archived</option>
                    <option value="all" <?= selected($status, 'all') ?>>All</option>
                </select>
            </div>
            <button class="btn btn-navy btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            <a class="btn btn-soft btn-sm" href="<?= url('admin/documents.php') ?>"><i class="bi bi-arrow-counterclockwise"></i></a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table-ui">
            <thead><tr><th>Document</th><th>Category</th><th>Date</th><th>Size</th><th>Status</th><th class="cell-actions">Actions</th></tr></thead>
            <tbody>
                <?php if (!$documents): ?>
                    <tr><td colspan="6"><div class="table-empty"><i class="bi bi-folder"></i><strong>No documents found</strong><span>Upload records or adjust your filters to see results.</span></div></td></tr>
                <?php endif; ?>
                <?php foreach ($documents as $d): ?>
                    <tr>
                        <td>
                            <div class="cell-person">
                                <span class="stat-icon tone-blue" style="width:36px;height:36px;font-size:16px;border-radius:9px"><i class="bi <?= e(document_icon(pathinfo((string) $d['file_name'], PATHINFO_EXTENSION))) ?>"></i></span>
                                <div>
                                    <div class="cell-main"><?= e($d['title']) ?></div>
                                    <div class="cell-sub"><?= e($d['reference_no'] ?: $d['file_name']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?= e($d['category_name']) ?></td>
                        <td><?= e(format_date($d['document_date'] ?: $d['created_at'])) ?></td>
                        <td class="num"><?= e(human_filesize((int) $d['file_size'])) ?></td>
                        <td><?= $d['status'] === 'active' ? '<span class="badge-status is-approved">Active</span>' : '<span class="badge-status is-cancelled">Archived</span>' ?></td>
                        <td class="cell-actions">
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/documents.php?view=' . (int) $d['id']) ?>" title="View details"><i class="bi bi-eye"></i></a>
                            <a class="btn btn-soft btn-sm" href="<?= url('download.php?type=document&id=' . (int) $d['id']) ?>" title="Download"><i class="bi bi-download"></i></a>
                            <a class="btn btn-soft btn-sm" href="<?= url('admin/documents.php?edit=' . (int) $d['id']) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($meta['pages'] > 1): ?>
        <div class="table-footer"><?= pagination_html($meta, $query, 'admin/documents.php') ?></div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
