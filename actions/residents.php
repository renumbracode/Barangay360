<?php
/**
 * Resident record actions: create, update, archive, restore, verify.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_roles(['admin', 'staff']);
verify_csrf();

$action = $_GET['action'] ?? '';
$id = input_int('id');
$back = $id > 0 ? 'admin/resident_form.php?id=' . $id : 'admin/resident_form.php';

if ($action === 'save') {
    $data = [
        'id'              => $id,
        'first_name'      => trim((string) input('first_name')),
        'middle_name'     => trim((string) input('middle_name')),
        'last_name'       => trim((string) input('last_name')),
        'suffix'          => trim((string) input('suffix')),
        'gender'          => (string) input('gender'),
        'birth_date'      => (string) input('birth_date'),
        'civil_status'    => (string) input('civil_status', 'Single'),
        'nationality'     => trim((string) input('nationality', 'Filipino')) ?: 'Filipino',
        'contact_number'  => trim((string) input('contact_number')),
        'email'           => strtolower(trim((string) input('email'))),
        'address'         => trim((string) input('address')),
        'purok'           => trim((string) input('purok')),
        'occupation'      => trim((string) input('occupation')),
        'education'       => trim((string) input('education')),
        'voter_status'    => (string) input('voter_status', 'Not Registered'),
        'household_number'=> trim((string) input('household_number')),
        'verified'        => (int) ($_POST['verified'] ?? 0),
    ];

    $errors = [];
    if ($data['first_name'] === '') $errors['first_name'] = 'First name is required.';
    if ($data['last_name'] === '') $errors['last_name'] = 'Last name is required.';
    if (!in_array($data['gender'], ['Male', 'Female'], true)) $errors['gender'] = 'Select a gender.';
    if (!valid_date($data['birth_date']) || strtotime($data['birth_date']) > time()) $errors['birth_date'] = 'Enter a valid date of birth.';
    if (!in_array($data['civil_status'], ['Single', 'Married', 'Widowed', 'Separated', 'Annulled'], true)) $data['civil_status'] = 'Single';
    if (!in_array($data['voter_status'], ['Registered', 'Not Registered'], true)) $data['voter_status'] = 'Not Registered';
    if ($data['purok'] === '') $errors['purok'] = 'Purok/Sitio is required.';
    if ($data['address'] === '') $errors['address'] = 'Complete address is required.';
    if ($data['email'] !== '' && !valid_email($data['email'])) $errors['email'] = 'Enter a valid email address or leave it blank.';

    if ($errors) {
        set_form_state($data, $errors);
        flash('error', 'Please correct the highlighted fields.');
        redirect($back);
    }

    if ($id > 0) {
        $existing = db()->prepare('SELECT * FROM residents WHERE id = ?');
        $existing->execute([$id]);
        $resident = $existing->fetch();
        if (!$resident) {
            flash('error', 'Resident record not found.');
            redirect('admin/residents.php');
        }
    }

    try {
        db()->beginTransaction();

        $householdId = null;
        if ($data['household_number'] !== '') {
            $stmt = db()->prepare('SELECT id FROM households WHERE household_number = ? LIMIT 1');
            $stmt->execute([$data['household_number']]);
            $householdId = $stmt->fetchColumn() ?: null;
            if (!$householdId) {
                $stmt = db()->prepare('INSERT INTO households (household_number, purok, address, head_name) VALUES (?, ?, ?, ?)');
                $stmt->execute([
                    $data['household_number'], $data['purok'], $data['address'],
                    full_name($data),
                ]);
                $householdId = (int) db()->lastInsertId();
            }
        }

        $photoPath = $resident['photo'] ?? null;
        if (!empty($_FILES['photo']['name'])) {
            $upload = store_upload($_FILES['photo'], 'residents', ['jpg', 'jpeg', 'png', 'webp'], 2 * 1024 * 1024);
            if (!$upload['ok']) {
                db()->rollBack();
                set_form_state($data, ['photo' => $upload['error']]);
                flash('error', $upload['error']);
                redirect($back);
            }
            if ($photoPath) {
                delete_upload_file($photoPath);
            }
            $photoPath = $upload['path'];
        }

        if ($id > 0) {
            $stmt = db()->prepare('UPDATE residents SET
                household_id = ?, first_name = ?, middle_name = ?, last_name = ?, suffix = ?, gender = ?, birth_date = ?,
                civil_status = ?, nationality = ?, contact_number = ?, email = ?, address = ?, purok = ?, occupation = ?,
                education = ?, voter_status = ?, verified = ?, photo = ?
                WHERE id = ?');
            $stmt->execute([
                $householdId, $data['first_name'], $data['middle_name'] ?: null, $data['last_name'], $data['suffix'] ?: null,
                $data['gender'], $data['birth_date'], $data['civil_status'], $data['nationality'],
                $data['contact_number'] ?: null, $data['email'] ?: null, $data['address'], $data['purok'],
                $data['occupation'] ?: null, $data['education'] ?: null, $data['voter_status'], $data['verified'], $photoPath, $id,
            ]);
            $residentId = $id;
            $logAction = 'resident.update';
            $logDesc = 'Updated resident record ' . $resident['resident_code'] . '.';
        } else {
            $nextId = (int) db()->query('SELECT COALESCE(MAX(id), 0) + 1 FROM residents')->fetchColumn();
            $residentCode = 'RES-' . date('Y') . '-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
            while (true) {
                $check = db()->prepare('SELECT COUNT(*) FROM residents WHERE resident_code = ?');
                $check->execute([$residentCode]);
                if ((int) $check->fetchColumn() === 0) break;
                $residentCode = 'RES-' . date('Y') . '-' . str_pad((string) (++$nextId), 4, '0', STR_PAD_LEFT);
            }
            $stmt = db()->prepare('INSERT INTO residents
                (resident_code, household_id, first_name, middle_name, last_name, suffix, gender, birth_date, civil_status,
                 nationality, contact_number, email, address, purok, occupation, education, voter_status, verified, photo, registered_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
            $stmt->execute([
                $residentCode, $householdId, $data['first_name'], $data['middle_name'] ?: null, $data['last_name'],
                $data['suffix'] ?: null, $data['gender'], $data['birth_date'], $data['civil_status'], $data['nationality'],
                $data['contact_number'] ?: null, $data['email'] ?: null, $data['address'], $data['purok'],
                $data['occupation'] ?: null, $data['education'] ?: null, $data['voter_status'], $data['verified'], $photoPath,
            ]);
            $residentId = (int) db()->lastInsertId();
            $logAction = 'resident.create';
            $logDesc = 'Added resident ' . $residentCode . ' - ' . full_name($data) . '.';
        }

        db()->commit();

        log_activity($logAction, 'resident', $residentId, $logDesc);
        flash('success', $id > 0 ? 'Resident record updated successfully.' : 'Resident record added successfully.');
        redirect('admin/resident_view.php?id=' . $residentId);
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('[Barangay360] Resident save failed: ' . $e->getMessage());
        set_form_state($data, []);
        flash('error', 'The resident record could not be saved. Please try again.');
        redirect($back);
    }
}

if ($action === 'archive' || $action === 'restore') {
    $stmt = db()->prepare('SELECT id, resident_code, first_name, last_name, status FROM residents WHERE id = ?');
    $stmt->execute([$id]);
    $resident = $stmt->fetch();
    if (!$resident) {
        flash('error', 'Resident record not found.');
        redirect('admin/residents.php');
    }
    $newStatus = $action === 'archive' ? 'archived' : 'active';
    db()->prepare('UPDATE residents SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
    log_activity('resident.' . $action, 'resident', $id,
        ucfirst($action) . ' resident ' . $resident['resident_code'] . ' - ' . $resident['first_name'] . ' ' . $resident['last_name'] . '.');
    flash('success', $action === 'archive' ? 'Resident record archived. It can be restored anytime.' : 'Resident record restored successfully.');
    redirect($resident['status'] === 'archived' && $action === 'archive' ? 'admin/residents.php' : 'admin/resident_view.php?id=' . $id);
}

if ($action === 'verify') {
    $stmt = db()->prepare('SELECT r.*, u.id AS user_id FROM residents r LEFT JOIN users u ON u.resident_id = r.id WHERE r.id = ?');
    $stmt->execute([$id]);
    $resident = $stmt->fetch();
    if (!$resident) {
        flash('error', 'Resident record not found.');
        redirect('admin/residents.php');
    }
    db()->prepare('UPDATE residents SET verified = 1 WHERE id = ?')->execute([$id]);
    if ($resident['user_id']) {
        notify((int) $resident['user_id'], 'Profile verified',
            'Your resident profile has been verified by barangay staff. You can now submit service requests.',
            'resident/profile.php');
    }
    log_activity('resident.verify', 'resident', $id, 'Verified resident record ' . $resident['resident_code'] . '.');
    flash('success', 'Resident record verified.');
    redirect('admin/resident_view.php?id=' . $id);
}

flash('error', 'Unknown resident action.');
redirect('admin/residents.php');
