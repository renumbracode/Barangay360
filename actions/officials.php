<?php
/**
 * Barangay officials management.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_roles(['admin', 'staff']);
verify_csrf();

$action = $_GET['action'] ?? '';
$id = input_int('id');

if ($action === 'save') {
    $data = [
        'id'             => $id,
        'resident_id'    => input_int('resident_id') ?: null,
        'full_name'      => trim((string) input('full_name')),
        'position'       => trim((string) input('position')),
        'committee'      => trim((string) input('committee')),
        'term_start'     => (string) input('term_start'),
        'term_end'       => (string) input('term_end'),
        'contact_number' => trim((string) input('contact_number')),
        'is_active'      => isset($_POST['is_active']) ? 1 : 0,
    ];
    $errors = [];
    if ($data['full_name'] === '') $errors['full_name'] = 'Full name is required.';
    if ($data['position'] === '') $errors['position'] = 'Position is required.';
    if ($data['term_start'] !== '' && !valid_date($data['term_start'])) $errors['term_start'] = 'Invalid term start date.';
    if ($data['term_end'] !== '' && !valid_date($data['term_end'])) $errors['term_end'] = 'Invalid term end date.';

    if ($errors) {
        set_form_state($data, $errors);
        flash('error', 'Please correct the highlighted fields.');
        redirect('admin/officials.php');
    }

    try {
        if ($id > 0) {
            db()->prepare('UPDATE barangay_officials SET resident_id = ?, full_name = ?, position = ?, committee = ?,
                           term_start = ?, term_end = ?, contact_number = ?, is_active = ? WHERE id = ?')
                ->execute([
                    $data['resident_id'], $data['full_name'], $data['position'], $data['committee'] ?: null,
                    $data['term_start'] ?: null, $data['term_end'] ?: null, $data['contact_number'] ?: null,
                    $data['is_active'], $id,
                ]);
            log_activity('official.update', 'official', $id, 'Updated official "' . $data['full_name'] . '".');
            flash('success', 'Official updated.');
        } else {
            $next = (int) db()->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM barangay_officials')->fetchColumn();
            db()->prepare('INSERT INTO barangay_officials
                (resident_id, full_name, position, committee, term_start, term_end, contact_number, is_active, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    $data['resident_id'], $data['full_name'], $data['position'], $data['committee'] ?: null,
                    $data['term_start'] ?: null, $data['term_end'] ?: null, $data['contact_number'] ?: null,
                    $data['is_active'], $next,
                ]);
            log_activity('official.create', 'official', (int) db()->lastInsertId(), 'Added official "' . $data['full_name'] . '".');
            flash('success', 'Official added.');
        }
        redirect('admin/officials.php');
    } catch (Throwable $e) {
        error_log('[Barangay360] Official save failed: ' . $e->getMessage());
        flash('error', 'The official could not be saved.');
        redirect('admin/officials.php');
    }
}

if ($action === 'toggle') {
    $stmt = db()->prepare('SELECT * FROM barangay_officials WHERE id = ?');
    $stmt->execute([$id]);
    $official = $stmt->fetch();
    if (!$official) {
        flash('error', 'Official not found.');
        redirect('admin/officials.php');
    }
    $newState = (int) $official['is_active'] === 1 ? 0 : 1;
    db()->prepare('UPDATE barangay_officials SET is_active = ? WHERE id = ?')->execute([$newState, $id]);
    log_activity('official.toggle', 'official', $id,
        ($newState ? 'Activated' : 'Deactivated') . ' official "' . $official['full_name'] . '".');
    flash('success', 'Official status updated.');
    redirect('admin/officials.php');
}

flash('error', 'Unknown official action.');
redirect('admin/officials.php');
