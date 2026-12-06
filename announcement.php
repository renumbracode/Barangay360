<?php
/**
 * Public announcement detail.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT a.*, u.first_name, u.last_name FROM announcements a
                       LEFT JOIN users u ON u.id = a.created_by
                       WHERE a.id = ? AND a.is_published = 1 LIMIT 1');
$stmt->execute([$id]);
$announcement = $stmt->fetch();

if (!$announcement) {
    http_response_code(404);
    $publicPageTitle = 'Announcement not found';
    $activePublic = 'announcements';
    require __DIR__ . '/includes/public_header.php';
    echo '<section class="section"><div class="empty-state"><div class="empty-icon"><i class="bi bi-file-earmark-x"></i></div><strong>Announcement not found</strong><p>This announcement may have been unpublished or removed.</p><a class="btn btn-navy" href="' . url('announcements.php') . '">Back to announcements</a></div></section>';
    require __DIR__ . '/includes/public_footer.php';
    exit;
}

$recent = db()->query("SELECT id, title, category, published_at FROM announcements WHERE is_published = 1 AND id <> " . (int) $id . " ORDER BY published_at DESC LIMIT 4")->fetchAll();

$publicPageTitle = $announcement['title'];
$activePublic = 'announcements';
require __DIR__ . '/includes/public_header.php';
?>
<section class="section tight" style="padding-bottom:56px">
    <div style="display:grid;grid-template-columns:minmax(0,1.7fr) minmax(0,1fr);gap:36px;align-items:start" class="announcement-detail-grid">
        <article>
            <a href="<?= url('announcements.php') ?>" class="text-sm" style="color:var(--muted);display:inline-flex;align-items:center;gap:6px;margin-bottom:18px"><i class="bi bi-arrow-left"></i> All announcements</a>
            <div style="display:flex;gap:10px;align-items:center;margin-bottom:14px;flex-wrap:wrap">
                <span class="chip"><?= e($announcement['category']) ?></span>
                <span class="text-sm" style="color:var(--muted)"><i class="bi bi-calendar3"></i> <?= e(format_date($announcement['published_at'] ?: $announcement['created_at'])) ?></span>
                <?php if ($announcement['first_name']): ?>
                    <span class="text-sm" style="color:var(--muted)"><i class="bi bi-person"></i> <?= e($announcement['first_name'] . ' ' . $announcement['last_name']) ?></span>
                <?php endif; ?>
            </div>
            <h1 style="font-size:clamp(26px,3.5vw,38px);line-height:1.2;margin:0 0 20px;letter-spacing:-.03em"><?= e($announcement['title']) ?></h1>
            <div style="font-size:15px;line-height:1.85;color:var(--text-2);border-top:1px solid var(--border);padding-top:24px">
                <?= nl2br(e($announcement['content'])) ?>
            </div>
        </article>

        <aside>
            <div class="card-ui">
                <div class="card-head"><h2 class="card-title"><i class="bi bi-megaphone"></i> Recent announcements</h2></div>
                <div class="card-body-ui" style="padding-top:8px;padding-bottom:8px">
                    <?php foreach ($recent as $r): ?>
                        <a class="list-row" href="<?= url('announcement.php?id=' . (int) $r['id']) ?>" style="color:inherit">
                            <span class="list-icon"><i class="bi bi-newspaper"></i></span>
                            <span class="list-body">
                                <strong><?= e($r['title']) ?></strong>
                                <span class="list-meta"><i class="bi bi-calendar3"></i> <?= e(format_date($r['published_at'])) ?> · <?= e($r['category']) ?></span>
                            </span>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$recent): ?>
                        <p class="text-sm" style="color:var(--muted);padding:10px 0">No other announcements.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-ui" style="background:linear-gradient(135deg,#14406b,#1c5288);border:0">
                <div class="card-body-ui" style="color:#fff">
                    <h3 style="color:#fff;font-size:16px;margin:0 0 6px">Need a barangay certificate?</h3>
                    <p style="color:rgba(255,255,255,.72);font-size:12.5px;line-height:1.6;margin:0 0 16px">Create an account and submit your request online — no need to fall in line.</p>
                    <a class="btn btn-light-navy w-100" href="<?= url('auth/register.php') ?>">Get started</a>
                </div>
            </div>
        </aside>
    </div>
</section>
<?php require __DIR__ . '/includes/public_footer.php'; ?>
