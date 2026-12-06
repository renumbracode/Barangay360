<?php
/**
 * User management actions (administrator only).
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
verify_csrf();

$action = $_GET['action'] ?? '';
$id = input_int('id');
$me = current_user();

if ($action === 'save') {
    $data = [
        'id'         => $id,
        'first_name' => trim((string) input('first_name')),
        'last_name'  => trim((string) input('last_name')),
        'email'      => strtolower(trim((string) input('email'))),
        'username'   => strtolower(trim((string) input('username'))),
        'phone'      => trim((string) input('phone')),
        'role_id'    => input_int('role_id'),
        'resident_id'=> input_int('resident_id') ?: null,
        'status'     => (string) input('status', 'active'),
        'password'   => (string) ($_POST['password'] ?? ''),
        'password_confirm' => (string) ($_POST['password_confirm'] ?? ''),
    ];

    $errors = [];
    if ($data['first_name'] === '') $errors['first_name'] = 'First name is required.';
    if ($data['last_name'] === '') $errors['last_name'] = 'Last name is required.';
    if (!valid_email($data['email'])) $errors['email'] = 'A valid email address is required.';
    if ($data['username'] === '' || !preg_match('/^[a-z0-9._-]{3,60}$/', $data['username'])) {
        $errors['username'] = 'Username must be 3–60 characters (letters, numbers, dots, dashes, underscores).';
    }
    if (!in_array($data['status'], ['active', 'inactive'], true)) $data['status'] = 'active';

    $stmt = db()->prepare('SELECT * FROM roles WHERE id = ?');
    $stmt->execute([$data['role_id']]);
    $role = $stmt->fetch();
    if (!$role) $errors['role_id'] = 'Please choose a valid role.';

    if ($data['role_id'] === 0) $errors['role_id'] = 'Please choose a role.';

    if (!empty($role) && $role['slug'] === 'resident' && !$data['resident_id']) {
        $errors['resident_id'] = 'Resident accounts must be linked to a resident record.';
    }
    if (!empty($role) && $role['slug'] !== 'resident') {
        $data['resident_id'] = null;
    }

    if (!$id) {
        if (!password_is_strong($data['password'])) {
            $errors['password'] = 'Password must be at least 8 characters and contain a letter and a number.';
        }
        if ($data['password'] !== $data['password_confirm']) {
            $errors['password_confirm'] = 'Passwords do not match.';
        }
    } elseif ($data['password'] !== '' || $data['password_confirm'] !== '') {
        if (!password_is_strong($data['password'])) {
            $errors['password'] = 'New password must be at least 8 characters and contain a letter and a number.';
        }
        if ($data['password'] !== $data['password_confirm']) {
            $errors['password_confirm'] = 'Passwords do not match.';
        }
    }

    if ($id && (int) $id === (int) $me['id']) {
        if (!empty($role) && $role['slug'] !== 'admin') {
            $errors['role_id'] = 'You cannot change your own administrator role.';
        }
        if ($data['status'] !== 'active') {
            $errors['status'] = 'You cannot deactivate your own account.';
        }
    }

    if (!$errors) {
        $stmt = db()->prepare('SELECT id FROM users WHERE (email = ? OR username = ?) AND id <> ?');
        $stmt->execute([$data['email'], $data['username'], $id]);
        if ($stmt->fetch()) {
            $errors['email'] = 'That email or username is already in use.';
        }
        if ($data['resident_id']) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE resident_id = ? AND id <> ?');
            $stmt->execute([$data['resident_id'], $id]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors['resident_id'] = 'That resident already has a linked user account.';
            }
        }
    }

    if ($errors) {
        set_form_state($data, $errors);
        flash('error', 'Please correct the highlighted fields.');
        redirect('admin/users.php' . ($id ? '?edit=' . $id : '?new=1'));
    }

    try {
        if ($id) {
            $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
            $stmt->execute([$id]);
            $user = $stmt->fetch();
            if (!$user) {
                flash('error', 'User not found.');
                redirect('admin/users.php');
            }
            if ($data['password'] !== '') {
                db()->prepare('UPDATE users SET role_id = ?, resident_id = ?, username = ?, email = ?, first_name = ?, last_name = ?,
                               phone = ?, status = ?, password_hash = ? WHERE id = ?')
                    ->execute([
                        $data['role_id'], $data['resident_id'], $data['username'], $data['email'], $data['first_name'],
                        $data['last_name'], $data['phone'] ?: null, $data['status'],
                        password_hash($data['password'], PASSWORD_DEFAULT), $id,
                    ]);
            } else {
                db()->prepare('UPDATE users SET role_id = ?, resident_id = ?, username = ?, email = ?, first_name = ?, last_name = ?,
                               phone = ?, status = ? WHERE id = ?')
                    ->execute([
                        $data['role_id'], $data['resident_id'], $data['username'], $data['email'], $data['first_name'],
                        $data['last_name'], $data['phone'] ?: null, $data['status'], $id,
                    ]);
            }
            log_activity('user.update', 'user', $id, 'Updated user account ' . $data['username'] . '.');
            flash('success', 'User account updated.');
        } else {
            db()->prepare('INSERT INTO users (role_id, resident_id, username, email, password_hash, first_name, last_name, phone, status)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    $data['role_id'], $data['resident_id'], $data['username'], $data['email'],
                    password_hash($data['password'], PASSWORD_DEFAULT), $data['first_name'], $data['last_name'],
                    $data['phone'] ?: null, $data['status'],
                ]);
            $id = (int) db()->lastInsertId();
            log_activity('user.create', 'user', $id, 'Created user account ' . $data['username'] . ' (' . $role['name'] . ').');
            flash('success', 'User account created.');
        }
        redirect('admin/users.php');
    } catch (Throwable $e) {
        error_log('[Barangay360] User save failed: ' . $e->getMessage());
        set_form_state($data);
        flash('error', 'The user account could not be saved.');
        redirect('admin/users.php' . ($id ? '?edit=' . $id : '?new=1'));
    }
}

if ($action === 'toggle_status') {
    if ((int) $id === (int) $me['id']) {
        flash('error', 'You cannot deactivate your own account.');
        redirect('admin/users.php');
    }
    $stmt = db()->prepare('SELECT username, status FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!$user) {
        flash('error', 'User not found.');
        redirect('admin/users.php');
    }
    $newStatus = $user['status'] === 'active' ? 'inactive' : 'active';
    db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
    log_activity('user.status', 'user', $id, ucfirst($newStatus) . ' user account ' . $user['username'] . '.');
    flash('success', 'User account ' . ($newStatus === 'active' ? 'activated' : 'deactivated') . '.');
    redirect('admin/users.php');
}

if ($action === 'reset_password') {
    $data = [
        'password' => (string) ($_POST['password'] ?? ''),
        'password_confirm' => (string) ($_POST['password_confirm'] ?? ''),
    ];
    $errors = [];
    if (!password_is_strong($data['password'])) $errors['password'] = 'Password must be at least 8 characters and contain a letter and a number.';
    if ($data['password'] !== $data['password_confirm']) $errors['password_confirm'] = 'Passwords do not match.';

    if ($errors) {
        set_form_state([], $errors);
        flash('error', 'Please correct the password fields.');
        redirect('admin/users.php?edit=' . $id . '&reset=1');
    }

    $stmt = db()->prepare('SELECT username FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!$user) {
        flash('error', 'User not found.');
        redirect('admin/users.php');
    }
    db()->prepare('UPDATE users SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?')
        ->execute([password_hash($data['password'], PASSWORD_DEFAULT), $id]);
    log_activity('user.password_reset', 'user', $id, 'Reset password for user ' . $user['username'] . '.');
    flash('success', 'Password has been reset for ' . $user['username'] . '.');
    redirect('admin/users.php?edit=' . $id);
}

flash('error', 'Unknown user action.');
redirect('admin/users.php');
