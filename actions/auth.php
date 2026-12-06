<?php
/**
 * Authentication actions: login, logout, resident registration.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$action = $_GET['action'] ?? '';

if ($action === 'logout') {
    if (!is_post()) {
        redirect('index.php');
    }
    verify_csrf();
    logout_user();
    session_start();
    flash('success', 'You have been signed out successfully.');
    redirect('auth/login.php');
}

if ($action === 'login') {
    if (!is_post()) {
        redirect('auth/login.php');
    }
    verify_csrf();
    guest_only();

    $login = trim((string) input('login'));
    $password = (string) ($_POST['password'] ?? '');

    if ($login === '' || $password === '') {
        flash('error', 'Please enter your email/username and password.');
        set_form_state(['login' => $login]);
        redirect('auth/login.php');
    }

    $result = attempt_login($login, $password);
    if (!$result['ok']) {
        flash('error', $result['error'] ?? 'Unable to sign in.');
        set_form_state(['login' => $login]);
        redirect('auth/login.php');
    }

    login_user($result['user']);
    flash('success', 'Welcome back, ' . $result['user']['first_name'] . '!');
    redirect(dashboard_url($result['user']));
}

if ($action === 'register') {
    if (!is_post()) {
        redirect('auth/register.php');
    }
    verify_csrf();
    guest_only();

    $data = [
        'first_name'      => trim((string) input('first_name')),
        'middle_name'     => trim((string) input('middle_name')),
        'last_name'       => trim((string) input('last_name')),
        'suffix'          => trim((string) input('suffix')),
        'gender'          => (string) input('gender'),
        'birth_date'      => (string) input('birth_date'),
        'civil_status'    => (string) input('civil_status', 'Single'),
        'contact_number'  => trim((string) input('contact_number')),
        'email'           => strtolower(trim((string) input('email'))),
        'address'         => trim((string) input('address')),
        'purok'           => trim((string) input('purok')),
        'household_number'=> trim((string) input('household_number')),
        'occupation'      => trim((string) input('occupation')),
        'password'        => (string) ($_POST['password'] ?? ''),
        'password_confirm'=> (string) ($_POST['password_confirm'] ?? ''),
    ];

    $errors = [];
    if ($data['first_name'] === '' || mb_strlen($data['first_name']) > 80) {
        $errors['first_name'] = 'First name is required.';
    }
    if ($data['last_name'] === '' || mb_strlen($data['last_name']) > 80) {
        $errors['last_name'] = 'Last name is required.';
    }
    if (!$data['email'] || !valid_email($data['email'])) {
        $errors['email'] = 'A valid email address is required.';
    }
    if (!in_array($data['gender'], ['Male', 'Female'], true)) {
        $errors['gender'] = 'Please select your gender.';
    }
    if (!valid_date($data['birth_date']) || strtotime($data['birth_date']) > time()) {
        $errors['birth_date'] = 'Please enter a valid date of birth.';
    }
    if (!in_array($data['civil_status'], ['Single', 'Married', 'Widowed', 'Separated', 'Annulled'], true)) {
        $data['civil_status'] = 'Single';
    }
    if ($data['purok'] === '') {
        $errors['purok'] = 'Please select or enter your purok/sitio.';
    }
    if ($data['address'] === '') {
        $errors['address'] = 'Please enter your complete address.';
    }
    if (!password_is_strong($data['password'])) {
        $errors['password'] = 'Password must be at least 8 characters and contain a letter and a number.';
    }
    if ($data['password'] !== $data['password_confirm']) {
        $errors['password_confirm'] = 'Passwords do not match.';
    }

    if (!$errors) {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$data['email']]);
        if ($stmt->fetch()) {
            $errors['email'] = 'An account with this email already exists.';
        }
    }

    if ($errors) {
        set_form_state($data, $errors);
        flash('error', 'Please correct the highlighted fields.');
        redirect('auth/register.php');
    }

    // Generate a unique username from the email address
    $baseUsername = strtolower(preg_replace('/[^a-z0-9]/i', '', explode('@', $data['email'])[0])) ?: 'resident';
    $username = $baseUsername;
    $i = 1;
    $check = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    while (true) {
        $check->execute([$username]);
        if ((int) $check->fetchColumn() === 0) {
            break;
        }
        $username = $baseUsername . $i++;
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
                    trim($data['first_name'] . ' ' . $data['last_name']),
                ]);
                $householdId = (int) db()->lastInsertId();
            }
        }

        $nextId = (int) db()->query('SELECT COALESCE(MAX(id), 0) + 1 FROM residents')->fetchColumn();
        $residentCode = 'RES-' . date('Y') . '-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
        while (true) {
            $checkCode = db()->prepare('SELECT COUNT(*) FROM residents WHERE resident_code = ?');
            $checkCode->execute([$residentCode]);
            if ((int) $checkCode->fetchColumn() === 0) {
                break;
            }
            $nextId++;
            $residentCode = 'RES-' . date('Y') . '-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
        }

        $residentStmt = db()->prepare('INSERT INTO residents
            (resident_code, household_id, first_name, middle_name, last_name, suffix, gender, birth_date, civil_status,
             contact_number, email, address, purok, occupation, verified, registered_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NOW())');
        $residentStmt->execute([
            $residentCode, $householdId, $data['first_name'], $data['middle_name'] ?: null, $data['last_name'],
            $data['suffix'] ?: null, $data['gender'], $data['birth_date'], $data['civil_status'],
            $data['contact_number'] ?: null, $data['email'], $data['address'], $data['purok'],
            $data['occupation'] ?: null,
        ]);
        $residentId = (int) db()->lastInsertId();

        $roleStmt = db()->prepare('SELECT id FROM roles WHERE slug = ? LIMIT 1');
        $roleStmt->execute(['resident']);
        $roleId = (int) $roleStmt->fetchColumn();

        $userStmt = db()->prepare('INSERT INTO users (role_id, resident_id, username, email, password_hash, first_name, last_name, phone, status)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, "active")');
        $userStmt->execute([
            $roleId, $residentId, $username, $data['email'],
            password_hash($data['password'], PASSWORD_DEFAULT),
            $data['first_name'], $data['last_name'], $data['contact_number'] ?: null,
        ]);
        $userId = (int) db()->lastInsertId();

        db()->commit();

        log_activity('resident.register', 'resident', $residentId, 'Registered a resident account (' . $residentCode . ')');
        notify_roles(['admin', 'staff'], 'New resident registration',
            $data['first_name'] . ' ' . $data['last_name'] . ' registered a resident account and is awaiting verification.',
            'admin/residents.php?verified=0');

        $user = [
            'id' => $userId,
            'role_slug' => 'resident',
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
        ];
        login_user($user);
        notify($userId, 'Welcome to Barangay360',
            'Your resident account has been created. You can now submit certificate requests and track their status.',
            'resident/index.php');

        flash('success', 'Welcome, ' . $data['first_name'] . '! Your account is ready. Please complete your profile if needed.');
        redirect('resident/index.php');
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        error_log('[Barangay360] Registration failed: ' . $e->getMessage());
        set_form_state($data, []);
        flash('error', 'Registration could not be completed. Please try again.');
        redirect('auth/register.php');
    }
}

redirect('index.php');
