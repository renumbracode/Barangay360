<?php
/**
 * Profile and account actions for all signed-in users.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_login();
verify_csrf();

$action = $_GET['action'] ?? '';
$user = current_user();

if ($action === 'update_resident') {
    require_resident();

    $residentId = (int) ($user['resident_id'] ?? 0);
    if ($residentId <= 0) {
        flash('error', 'Your account is not linked to a resident record.');
        redirect('resident/profile.php');
    }

    $data = [
        'contact_number' => trim((string) input('contact_number')),
        'email'          => strtolower(trim((string) input('email'))),
        'address'        => trim((string) input('address')),
        'purok'          => trim((string) input('purok')),
        'occupation'     => trim((string) input('occupation')),
        'education'      => trim((string) input('education')),
        'civil_status'   => (string) input('civil_status', 'Single'),
        'household_number' => trim((string) input('household_number')),
    ];
    $errors = [];
    if ($data['email'] !== '' && !valid_email($data['email'])) $errors['email'] = 'Enter a valid email address.';
    if ($data['address'] === '') $errors['address'] = 'Complete address is required.';
    if ($data['purok'] === '') $errors['purok'] = 'Purok/Sitio is required.';
    if (!in_array($data['civil_status'], ['Single', 'Married', 'Widowed', 'Separated', 'Annulled'], true)) {
        $data['civil_status'] = 'Single';
    }

    if ($data['email'] !== '') {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$data['email'], (int) $user['id']]);
        if ((int) $stmt->fetchColumn() > 0) $errors['email'] = 'That email address is already in use.';
    }

    if ($errors) {
        set_form_state($data, $errors);
        flash('error', 'Please correct the highlighted fields.');
        redirect('resident/profile.php');
    }

    try {
        $householdId = null;
        if ($data['household_number'] !== '') {
            $stmt = db()->prepare('SELECT id FROM households WHERE household_number = ? LIMIT 1');
            $stmt->execute([$data['household_number']]);
            $householdId = $stmt->fetchColumn() ?: null;
            if (!$householdId) {
                $stmt = db()->prepare('INSERT INTO households (household_number, purok, address, head_name) VALUES (?, ?, ?, ?)');
                $stmt->execute([$data['household_number'], $data['purok'], $data['address'], $user['first_name'] . ' ' . $user['last_name']]);
                $householdId = (int) db()->lastInsertId();
            }
        }

        $photoPath = null;
        if (!empty($_FILES['photo']['name'])) {
            $upload = store_upload($_FILES['photo'], 'residents', ['jpg', 'jpeg', 'png', 'webp'], 2 * 1024 * 1024);
            if (!$upload['ok']) {
                flash('error', $upload['error']);
                redirect('resident/profile.php');
            }
            $photoPath = $upload['path'];
        }

        if ($photoPath) {
            $stmt = db()->prepare('SELECT photo FROM residents WHERE id = ?');
            $stmt->execute([$residentId]);
            $old = $stmt->fetchColumn();
            if ($old) delete_upload_file($old);
        }

        $sql = 'UPDATE residents SET household_id = ?, contact_number = ?, email = ?, address = ?, purok = ?, occupation = ?,
                education = ?, civil_status = ?' . ($photoPath ? ', photo = ?' : '') . ' WHERE id = ?';
        $params = [
            $householdId, $data['contact_number'] ?: null, $data['email'] ?: null, $data['address'], $data['purok'],
            $data['occupation'] ?: null, $data['education'] ?: null, $data['civil_status'],
        ];
        if ($photoPath) $params[] = $photoPath;
        $params[] = $residentId;
        db()->prepare($sql)->execute($params);

        if ($data['email'] !== '' && $data['email'] !== $user['email']) {
            db()->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$data['email'], (int) $user['id']]);
        }
        db()->prepare('UPDATE users SET phone = ? WHERE id = ?')->execute([$data['contact_number'] ?: null, (int) $user['id']]);

        log_activity('resident.profile_update', 'resident', $residentId, 'Resident updated their profile information.');
        flash('success', 'Your profile has been updated.');
    } catch (Throwable $e) {
        error_log('[Barangay360] Profile update failed: ' . $e->getMessage());
        flash('error', 'Your profile could not be updated. Please try again.');
    }
    redirect('resident/profile.php');
}

if ($action === 'update_account') {
    $data = [
        'first_name' => trim((string) input('first_name')),
        'last_name'  => trim((string) input('last_name')),
        'email'      => strtolower(trim((string) input('email'))),
        'phone'      => trim((string) input('phone')),
    ];
    $errors = [];
    if ($data['first_name'] === '') $errors['first_name'] = 'First name is required.';
    if ($data['last_name'] === '') $errors['last_name'] = 'Last name is required.';
    if (!valid_email($data['email'])) $errors['email'] = 'A valid email address is required.';

    if (!$errors) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$data['email'], (int) $user['id']]);
        if ((int) $stmt->fetchColumn() > 0) $errors['email'] = 'That email address is already in use.';
    }

    if ($errors) {
        set_form_state($data, $errors);
        flash('error', 'Please correct the highlighted fields.');
        redirect('account.php');
    }

    try {
        db()->prepare('UPDATE users SET first_name = ?, last_name = ?, email = ?, phone = ? WHERE id = ?')
            ->execute([$data['first_name'], $data['last_name'], $data['email'], $data['phone'] ?: null, (int) $user['id']]);
        if (!empty($user['resident_id'])) {
            db()->prepare('UPDATE residents SET first_name = ?, last_name = ?, email = ?, contact_number = ? WHERE id = ?')
                ->execute([$data['first_name'], $data['last_name'], $data['email'], $data['phone'] ?: null, (int) $user['resident_id']]);
        }
        log_activity('account.update', 'user', (int) $user['id'], 'Updated personal account details.');
        flash('success', 'Your account details have been updated.');
    } catch (Throwable $e) {
        error_log('[Barangay360] Account update failed: ' . $e->getMessage());
        flash('error', 'Your account could not be updated.');
    }
    redirect('account.php');
}

if ($action === 'change_password') {
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (!password_verify($current, $user['password_hash'])) {
        flash('error', 'Your current password is incorrect.');
        redirect('account.php');
    }
    if (!password_is_strong($new)) {
        flash('error', 'The new password must be at least 8 characters and contain a letter and a number.');
        redirect('account.php');
    }
    if ($new !== $confirm) {
        flash('error', 'The new passwords do not match.');
        redirect('account.php');
    }

    try {
        db()->prepare('UPDATE users SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $user['id']]);
        session_regenerate_id(true);
        log_activity('account.password', 'user', (int) $user['id'], 'Changed account password.');
        flash('success', 'Your password has been changed successfully.');
    } catch (Throwable $e) {
        error_log('[Barangay360] Password change failed: ' . $e->getMessage());
        flash('error', 'Your password could not be changed.');
    }
    redirect('account.php');
}

flash('error', 'Unknown profile action.');
redirect(dashboard_url());
