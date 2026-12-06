<?php
/**
 * Programs & projects actions plus beneficiary management.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_roles(['admin', 'staff']);
verify_csrf();

$action = $_GET['action'] ?? '';
$id = input_int('id');
$statuses = ['Planned', 'Ongoing', 'Completed', 'Cancelled'];

if ($action === 'save') {
    $data = [
        'id'                    => $id,
        'title'                 => trim((string) input('title')),
        'description'           => trim((string) input('description')),
        'category'              => trim((string) input('category')) ?: 'Community',
        'start_date'            => (string) input('start_date'),
        'end_date'              => (string) input('end_date'),
        'budget'                => (float) input('budget', 0),
        'location'              => trim((string) input('location')),
        'target_beneficiaries'  => max(0, input_int('target_beneficiaries')),
        'responsible_official'  => trim((string) input('responsible_official')),
        'status'                => (string) input('status', 'Planned'),
    ];

    $errors = [];
    if ($data['title'] === '') $errors[] = 'Project title is required.';
    if (!in_array($data['status'], $statuses, true)) $errors[] = 'Invalid project status.';
    if ($data['start_date'] !== '' && !valid_date($data['start_date'])) $errors[] = 'Invalid start date.';
    if ($data['end_date'] !== '' && !valid_date($data['end_date'])) $errors[] = 'Invalid end date.';
    if ($data['start_date'] !== '' && $data['end_date'] !== '' && $data['end_date'] < $data['start_date']) {
        $errors[] = 'The end date cannot be earlier than the start date.';
    }
    if ($data['budget'] < 0) $errors[] = 'Budget cannot be negative.';

    if ($errors) {
        flash('error', implode(' ', $errors));
        set_form_state($data);
        redirect('admin/programs.php' . ($id ? '?edit=' . $id : '?new=1'));
    }

    try {
        if ($id > 0) {
            $stmt = db()->prepare('SELECT * FROM programs WHERE id = ?');
            $stmt->execute([$id]);
            $program = $stmt->fetch();
            if (!$program) {
                flash('error', 'Program not found.');
                redirect('admin/programs.php');
            }
        }

        $imagePath = $program['image'] ?? null;
        if (!empty($_FILES['image']['name'])) {
            $upload = store_upload($_FILES['image'], 'programs', ['jpg', 'jpeg', 'png', 'webp'], 3 * 1024 * 1024);
            if (!$upload['ok']) {
                flash('error', $upload['error']);
                set_form_state($data);
                redirect('admin/programs.php' . ($id ? '?edit=' . $id : '?new=1'));
            }
            if ($imagePath) delete_upload_file($imagePath);
            $imagePath = $upload['path'];
        }

        if ($id > 0) {
            db()->prepare('UPDATE programs SET title = ?, description = ?, category = ?, start_date = ?, end_date = ?,
                           budget = ?, location = ?, target_beneficiaries = ?, responsible_official = ?, status = ?, image = ?
                           WHERE id = ?')
                ->execute([
                    $data['title'], $data['description'] ?: null, $data['category'], $data['start_date'] ?: null,
                    $data['end_date'] ?: null, $data['budget'], $data['location'] ?: null, $data['target_beneficiaries'],
                    $data['responsible_official'] ?: null, $data['status'], $imagePath, $id,
                ]);
            log_activity('program.update', 'program', $id, 'Updated program "' . $data['title'] . '".');
            flash('success', 'Program details updated.');
        } else {
            db()->prepare('INSERT INTO programs
                (title, description, category, start_date, end_date, budget, location, target_beneficiaries,
                 responsible_official, status, image, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    $data['title'], $data['description'] ?: null, $data['category'], $data['start_date'] ?: null,
                    $data['end_date'] ?: null, $data['budget'], $data['location'] ?: null, $data['target_beneficiaries'],
                    $data['responsible_official'] ?: null, $data['status'], $imagePath, (int) current_user()['id'],
                ]);
            $id = (int) db()->lastInsertId();
            log_activity('program.create', 'program', $id, 'Created program "' . $data['title'] . '".');
            if ($data['status'] !== 'Planned') {
                notify_roles(['resident'], 'New barangay program',
                    $data['title'] . ' is now ' . strtolower($data['status']) . '. View the details in the programs section.',
                    'resident/announcements.php');
            }
            flash('success', 'Program created successfully.');
        }
        redirect('admin/program_view.php?id=' . $id);
    } catch (Throwable $e) {
        error_log('[Barangay360] Program save failed: ' . $e->getMessage());
        flash('error', 'The program could not be saved. Please try again.');
        redirect('admin/programs.php');
    }
}

if ($action === 'status') {
    $status = (string) input('status');
    if (!in_array($status, $statuses, true)) {
        flash('error', 'Invalid status.');
        redirect('admin/programs.php');
    }
    $stmt = db()->prepare('SELECT title FROM programs WHERE id = ?');
    $stmt->execute([$id]);
    $program = $stmt->fetch();
    if (!$program) {
        flash('error', 'Program not found.');
        redirect('admin/programs.php');
    }
    db()->prepare('UPDATE programs SET status = ? WHERE id = ?')->execute([$status, $id]);
    log_activity('program.status', 'program', $id, 'Changed program "' . $program['title'] . '" to ' . $status . '.');
    notify_roles(['resident'], 'Program update', $program['title'] . ' is now ' . strtolower($status) . '.', 'resident/announcements.php');
    flash('success', 'Program status updated to ' . $status . '.');
    redirect('admin/program_view.php?id=' . $id);
}

if ($action === 'beneficiary_add') {
    $programId = input_int('program_id');
    $residentId = input_int('resident_id');
    $manualName = trim((string) input('name'));
    $notes = trim((string) input('notes'));

    $stmt = db()->prepare('SELECT id, title FROM programs WHERE id = ?');
    $stmt->execute([$programId]);
    $program = $stmt->fetch();
    if (!$program) {
        flash('error', 'Program not found.');
        redirect('admin/programs.php');
    }

    $name = $manualName;
    if ($residentId > 0) {
        $stmt = db()->prepare('SELECT id, first_name, middle_name, last_name, suffix FROM residents WHERE id = ?');
        $stmt->execute([$residentId]);
        $resident = $stmt->fetch();
        if (!$resident) {
            flash('error', 'Resident not found.');
            redirect('admin/program_view.php?id=' . $programId);
        }
        $name = full_name($resident);
        $stmt = db()->prepare('SELECT COUNT(*) FROM beneficiaries WHERE program_id = ? AND resident_id = ?');
        $stmt->execute([$programId, $residentId]);
        if ((int) $stmt->fetchColumn() > 0) {
            flash('info', 'This resident is already listed as a beneficiary.');
            redirect('admin/program_view.php?id=' . $programId);
        }
    }
    if ($name === '') {
        flash('error', 'Please select a resident or enter a beneficiary name.');
        redirect('admin/program_view.php?id=' . $programId);
    }

    db()->prepare('INSERT INTO beneficiaries (program_id, resident_id, name, notes) VALUES (?, ?, ?, ?)')
        ->execute([$programId, $residentId ?: null, $name, $notes ?: null]);
    log_activity('program.beneficiary', 'program', $programId, 'Added beneficiary ' . $name . '.');
    flash('success', 'Beneficiary added.');
    redirect('admin/program_view.php?id=' . $programId);
}

if ($action === 'beneficiary_remove') {
    $beneficiaryId = input_int('beneficiary_id');
    $stmt = db()->prepare('SELECT b.*, p.title FROM beneficiaries b JOIN programs p ON p.id = b.program_id WHERE b.id = ?');
    $stmt->execute([$beneficiaryId]);
    $beneficiary = $stmt->fetch();
    if (!$beneficiary) {
        flash('error', 'Beneficiary not found.');
        redirect('admin/programs.php');
    }
    db()->prepare('DELETE FROM beneficiaries WHERE id = ?')->execute([$beneficiaryId]);
    log_activity('program.beneficiary_remove', 'program', (int) $beneficiary['program_id'], 'Removed beneficiary ' . $beneficiary['name'] . '.');
    flash('success', 'Beneficiary removed.');
    redirect('admin/program_view.php?id=' . (int) $beneficiary['program_id']);
}

flash('error', 'Unknown program action.');
redirect('admin/programs.php');
