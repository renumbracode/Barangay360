<?php
/**
 * Authentication, roles and access control.
 */

function current_user(): ?array
{
    static $cached = false;
    static $user = null;

    if ($cached) {
        return $user;
    }
    $cached = true;

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    try {
        $stmt = db()->prepare('SELECT u.*, r.name AS role_name, r.slug AS role_slug, r.description AS role_description
                               FROM users u JOIN roles r ON r.id = u.role_id
                               WHERE u.id = ? LIMIT 1');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }

    if (!$row || $row['status'] !== 'active') {
        $_SESSION = [];
        return null;
    }

    $user = $row;
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function user_has_role(string|array $roles): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $roles = (array) $roles;
    return in_array($user['role_slug'], $roles, true);
}

function is_admin(): bool
{
    return user_has_role('admin');
}

function is_staff_or_above(): bool
{
    return user_has_role(['admin', 'staff', 'captain']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        flash('warning', 'Please sign in to continue.');
        redirect('auth/login.php');
    }
}

function require_roles(string|array $roles): void
{
    require_login();
    if (!user_has_role($roles)) {
        deny_access('Your account does not have permission to perform this action.');
    }
}

function require_admin(): void
{
    require_roles('admin');
}

function require_staff(): void
{
    require_roles(['admin', 'staff', 'captain']);
}

function require_resident(): void
{
    require_roles('resident');
}

function guest_only(): void
{
    if (is_logged_in()) {
        redirect(dashboard_url());
    }
}

function dashboard_url(?array $user = null): string
{
    $user = $user ?? current_user();
    if ($user && $user['role_slug'] === 'resident') {
        return url('resident/index.php');
    }
    if ($user) {
        return url('admin/index.php');
    }
    return url('index.php');
}

function role_label(?string $slug): string
{
    return match ($slug) {
        'admin'    => 'Administrator',
        'staff'    => 'Barangay Staff',
        'captain'  => 'Barangay Captain',
        'resident' => 'Resident',
        default    => 'User',
    };
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role_slug'] = $user['role_slug'];
    $_SESSION['logged_in_at'] = time();
    $_SESSION['last_activity'] = time();
    unset($_SESSION['_csrf']);

    try {
        db()->prepare('UPDATE users SET last_login_at = NOW(), failed_attempts = 0, locked_until = NULL WHERE id = ?')
            ->execute([(int) $user['id']]);
    } catch (Throwable $e) {
        // non-fatal
    }
    log_activity('login', 'user', (int) $user['id'], 'Signed in to the system', (int) $user['id']);
}

function logout_user(): void
{
    $user = current_user();
    if ($user) {
        log_activity('logout', 'user', (int) $user['id'], 'Signed out of the system');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Attempt an authenticated login with basic brute-force protection.
 * @return array{ok:bool,error?:string,user?:array}
 */
function attempt_login(string $login, string $password): array
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    // Brute-force guard: max 5 failed attempts per account/IP in 15 minutes.
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM login_attempts
                               WHERE success = 0 AND attempted_at > (NOW() - INTERVAL 15 MINUTE)
                               AND (email = ? OR ip_address = ?)");
        $stmt->execute([$login, $ip]);
        if ((int) $stmt->fetchColumn() >= 8) {
            return ['ok' => false, 'error' => 'Too many failed sign-in attempts. Please wait 15 minutes and try again.'];
        }
    } catch (Throwable $e) {
        // ignore guard failures
    }

    try {
        $stmt = db()->prepare('SELECT u.*, r.slug AS role_slug, r.name AS role_name
                               FROM users u JOIN roles r ON r.id = u.role_id
                               WHERE u.email = ? OR u.username = ? LIMIT 1');
        $stmt->execute([$login, $login]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Sign-in is temporarily unavailable. Please try again.'];
    }

    $recordAttempt = static function (bool $success) use ($login, $ip): void {
        try {
            db()->prepare('INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, ?)')
                ->execute([$login, $ip, $success ? 1 : 0]);
        } catch (Throwable $e) {
            // ignore
        }
    };

    if (!$user) {
        $recordAttempt(false);
        return ['ok' => false, 'error' => 'Invalid email/username or password.'];
    }

    if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
        return ['ok' => false, 'error' => 'This account is temporarily locked. Please try again later.'];
    }

    if (!password_verify($password, $user['password_hash'])) {
        $recordAttempt(false);
        $failed = (int) $user['failed_attempts'] + 1;
        $lock = $failed >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
        try {
            db()->prepare('UPDATE users SET failed_attempts = ?, locked_until = ? WHERE id = ?')
                ->execute([$failed, $lock, (int) $user['id']]);
        } catch (Throwable $e) {
            // ignore
        }
        return ['ok' => false, 'error' => 'Invalid email/username or password.'];
    }

    if ($user['status'] !== 'active') {
        $recordAttempt(false);
        return ['ok' => false, 'error' => 'This account has been deactivated. Please contact the barangay office.'];
    }

    $recordAttempt(true);
    return ['ok' => true, 'user' => $user];
}
