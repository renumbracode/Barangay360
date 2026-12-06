<?php
/**
 * Announcement actions: create, update, publish, unpublish, delete.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_roles(['admin', 'staff']);
verify_csrf();

$action = $_GET['action'] ?? '';
$id = input_int('id');

if ($action === 'save') {
    $data = [
        'id'           => $id,
        'title'        => trim((string) input('title')),
        'content'      => trim((string) input('content')),
        'category'     => trim((string) input('category')) ?: 'Announcement',
        'is_published' => isset($_POST['is_published']) ? 1 : 0,
    ];
    $errors = [];
    if ($data['title'] === '') $errors[] = 'Announcement title is required.';
    if (mb_strlen($data['content']) < 20) $errors[] = 'Announcement content should be at least 20 characters.';

    if ($errors) {
        flash('error', implode(' ', $errors));
        set_form_state($data);
        redirect('admin/announcements.php' . ($id ? '?edit=' . $id : '?new=1'));
    }

    try {
        if ($id > 0) {
            $stmt = db()->prepare('SELECT * FROM announcements WHERE id = ?');
            $stmt->execute([$id]);
            $announcement = $stmt->fetch();
            if (!$announcement) {
                flash('error', 'Announcement not found.');
                redirect('admin/announcements.php');
            }
            $publishedAt = $data['is_published'] ? ($announcement['published_at'] ?: date('Y-m-d H:i:s')) : null;
            db()->prepare('UPDATE announcements SET title = ?, content = ?, category = ?, is_published = ?, published_at = ? WHERE id = ?')
                ->execute([$data['title'], $data['content'], $data['category'], $data['is_published'], $publishedAt, $id]);
            log_activity('announcement.update', 'announcement', $id, 'Updated announcement "' . $data['title'] . '".');
            flash('success', 'Announcement updated.');
        } else {
            db()->prepare('INSERT INTO announcements (title, content, category, is_published, published_at, created_by)
                           VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([
                    $data['title'], $data['content'], $data['category'], $data['is_published'],
                    $data['is_published'] ? date('Y-m-d H:i:s') : null, (int) current_user()['id'],
                ]);
            $id = (int) db()->lastInsertId();
            log_activity('announcement.create', 'announcement', $id, 'Created announcement "' . $data['title'] . '".');
            flash('success', $data['is_published'] ? 'Announcement published.' : 'Announcement saved as draft.');
        }

        if ($data['is_published']) {
            notify_roles(['resident'], 'New barangay announcement', $data['title'], 'resident/announcements.php');
        }
        redirect('admin/announcements.php?view=' . $id);
    } catch (Throwable $e) {
        error_log('[Barangay360] Announcement save failed: ' . $e->getMessage());
        flash('error', 'The announcement could not be saved. Please try again.');
        redirect('admin/announcements.php');
    }
}

if ($action === 'publish' || $action === 'unpublish') {
    $stmt = db()->prepare('SELECT * FROM announcements WHERE id = ?');
    $stmt->execute([$id]);
    $announcement = $stmt->fetch();
    if (!$announcement) {
        flash('error', 'Announcement not found.');
        redirect('admin/announcements.php');
    }
    $publish = $action === 'publish';
    db()->prepare('UPDATE announcements SET is_published = ?, published_at = ? WHERE id = ?')
        ->execute([$publish ? 1 : 0, $publish ? ($announcement['published_at'] ?: date('Y-m-d H:i:s')) : null, $id]);
    log_activity('announcement.' . $action, 'announcement', $id,
        ($publish ? 'Published' : 'Unpublished') . ' announcement "' . $announcement['title'] . '".');
    if ($publish) {
        notify_roles(['resident'], 'New barangay announcement', $announcement['title'], 'resident/announcements.php');
    }
    flash('success', $publish ? 'Announcement published.' : 'Announcement moved back to drafts.');
    redirect('admin/announcements.php?view=' . $id);
}

if ($action === 'delete') {
    require_admin();
    $stmt = db()->prepare('SELECT title FROM announcements WHERE id = ?');
    $stmt->execute([$id]);
    $announcement = $stmt->fetch();
    if (!$announcement) {
        flash('error', 'Announcement not found.');
        redirect('admin/announcements.php');
    }
    db()->prepare('DELETE FROM announcements WHERE id = ?')->execute([$id]);
    log_activity('announcement.delete', 'announcement', $id, 'Deleted announcement "' . $announcement['title'] . '".');
    flash('success', 'Announcement deleted.');
    redirect('admin/announcements.php');
}

flash('error', 'Unknown announcement action.');
redirect('admin/announcements.php');
