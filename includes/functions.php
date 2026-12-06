<?php
/**
 * Shared helper library: database access, security, formatting,
 * notifications, logging, uploads, pagination and settings.
 */

// ------------------------------------------------------------------
// Database
// ------------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = $GLOBALS['b360_db_config'] ?? [];
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $c['host'] ?? '127.0.0.1',
        $c['port'] ?? '3306',
        $c['name'] ?? 'barangay360',
        $c['charset'] ?? 'utf8mb4'
    );

    try {
        $pdo = new PDO($dsn, $c['user'] ?? 'root', $c['pass'] ?? '', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        error_log('[Barangay360] DB connection failed: ' . $e->getMessage());
        render_db_setup_error();
    }

    return $pdo;
}

function render_db_setup_error(): void
{
    if (!headers_sent()) {
        http_response_code(503);
    }
    $installUrl = BASE_URL . '/database/install.php';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>Setup required - Barangay360</title>';
    echo '<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f4f6fa;color:#1d2b3a;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:24px}.card{background:#fff;border:1px solid #e3e9f2;border-radius:18px;box-shadow:0 20px 60px rgba(16,42,68,.10);max-width:560px;padding:40px}.mark{width:54px;height:54px;border-radius:14px;background:#14406b;color:#fff;display:flex;align-items:center;justify-content:center;font-size:24px;margin-bottom:20px}h1{margin:0 0 10px;font-size:26px;color:#0b1f33}p{color:#5b6b80;line-height:1.65;margin:0 0 18px}a.btn{display:inline-block;background:#14406b;color:#fff;text-decoration:none;padding:13px 22px;border-radius:10px;font-weight:600}a.secondary{color:#5b6b80;font-size:13px;display:block;margin-top:18px}code{background:#f1f5fa;padding:2px 6px;border-radius:5px;font-size:13px}</style></head><body>';
    echo '<div class="card"><div class="mark">&#9878;</div><h1>Database setup required</h1>';
    echo '<p>Barangay360 is installed but the MySQL database is not ready yet. Run the installer to create the schema and demo data, or import <code>database/schema.sql</code> manually.</p>';
    echo '<a class="btn" href="' . $installUrl . '">Run installation</a>';
    echo '<span class="secondary">XAMPP default: user <code>root</code>, empty password. Edit <code>config/database.php</code> if your credentials differ.</span></div></body></html>';
    exit;
}

// ------------------------------------------------------------------
// URLs & output
// ------------------------------------------------------------------
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function redirect(string $path): never
{
    if (preg_match('#^https?://#i', $path)) {
        $location = $path;
    } else {
        // Already an absolute local path (e.g. from dashboard_url()); do not
        // prefix BASE_URL a second time.
        $base = rtrim(BASE_URL, '/');
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $location = $path;
        } else {
            $location = url($path);
        }
    }

    header('Location: ' . $location);
    exit;
}

function redirect_back(string $fallback = 'index.php'): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($ref && $host && str_contains($ref, $host)) {
        header('Location: ' . $ref);
        exit;
    }
    redirect($fallback);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, mixed $default = ''): mixed
{
    $value = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $value;
}

function input_int(string $key, int $default = 0): int
{
    $value = filter_var($_POST[$key] ?? $_GET[$key] ?? $default, FILTER_VALIDATE_INT);
    return $value === false ? $default : (int) $value;
}

// ------------------------------------------------------------------
// Flash messages
// ------------------------------------------------------------------
function flash(string $type, string $message): void
{
    $_SESSION['flash'][$type][] = $message;
}

function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function render_flashes(): string
{
    $flashes = take_flashes();
    if (!$flashes) {
        return '';
    }
    $icons = [
        'success' => 'bi-check-circle-fill',
        'error'   => 'bi-exclamation-octagon-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        'info'    => 'bi-info-circle-fill',
    ];
    $html = '<div class="flash-stack">';
    foreach ($flashes as $type => $messages) {
        $type = in_array($type, ['success', 'error', 'warning', 'info'], true) ? $type : 'info';
        foreach ((array) $messages as $message) {
            $html .= '<div class="flash flash-' . $type . '" role="alert">'
                . '<i class="bi ' . ($icons[$type] ?? $icons['info']) . '"></i>'
                . '<div class="flash-text">' . e($message) . '</div>'
                . '<button type="button" class="flash-close" aria-label="Dismiss"><i class="bi bi-x-lg"></i></button>'
                . '</div>';
        }
    }
    return $html . '</div>';
}

// ------------------------------------------------------------------
// CSRF protection
// ------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals($_SESSION['_csrf'] ?? '', $token)) {
        flash('error', 'Your security token is invalid or expired. Please try again.');
        redirect_back();
    }
}

// ------------------------------------------------------------------
// Form state (old input + validation errors)
// ------------------------------------------------------------------
function set_form_state(array $old = [], array $errors = []): void
{
    $_SESSION['_old'] = $old;
    $_SESSION['_errors'] = $errors;
}

function old(string $key, mixed $default = ''): string
{
    return (string) ($_SESSION['_old'][$key] ?? $default ?? '');
}

function field_error(string $key, string $class = 'is-invalid'): string
{
    return isset($_SESSION['_errors'][$key]) ? $class : '';
}

function error_message(string $key): string
{
    return isset($_SESSION['_errors'][$key])
        ? '<div class="invalid-feedback">' . e($_SESSION['_errors'][$key]) . '</div>'
        : '';
}

function has_form_errors(): bool
{
    return !empty($_SESSION['_errors']);
}

function clear_form_state(): void
{
    unset($_SESSION['_old'], $_SESSION['_errors']);
}

// ------------------------------------------------------------------
// Validation
// ------------------------------------------------------------------
function valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

function password_is_strong(string $password): bool
{
    return strlen($password) >= 8
        && preg_match('/[A-Za-z]/', $password)
        && preg_match('/[0-9]/', $password);
}

// ------------------------------------------------------------------
// Settings
// ------------------------------------------------------------------
function all_settings(): array
{
    if (!isset($GLOBALS['b360_settings'])) {
        $GLOBALS['b360_settings'] = [];
        try {
            $rows = db()->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
            foreach ($rows as $row) {
                $GLOBALS['b360_settings'][$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            $GLOBALS['b360_settings'] = [];
        }
    }
    return $GLOBALS['b360_settings'];
}

function setting(string $key, string $default = ''): string
{
    return (string) (all_settings()[$key] ?? $default);
}

// ------------------------------------------------------------------
// Activity logging & notifications
// ------------------------------------------------------------------
function log_activity(string $action, ?string $entityType = null, ?int $entityId = null, string $description = '', ?int $userId = null): void
{
    try {
        $user = function_exists('current_user') ? current_user() : null;
        $stmt = db()->prepare('INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address)
                               VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $userId ?? $user['id'] ?? null,
            $action,
            $entityType,
            $entityId,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('[Barangay360] Activity log failed: ' . $e->getMessage());
    }
}

function notify(int $userId, string $title, string $message, ?string $link = null): void
{
    try {
        $stmt = db()->prepare('INSERT INTO notifications (user_id, title, message, link) VALUES (?, ?, ?, ?)');
        $stmt->execute([$userId, $title, $message, $link]);
    } catch (Throwable $e) {
        error_log('[Barangay360] Notification failed: ' . $e->getMessage());
    }
}

function notify_roles(array $roleSlugs, string $title, string $message, ?string $link = null): void
{
    try {
        $placeholders = implode(',', array_fill(0, count($roleSlugs), '?'));
        $stmt = db()->prepare("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
                               WHERE r.slug IN ($placeholders) AND u.status = 'active'");
        $stmt->execute(array_values($roleSlugs));
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            notify((int) $id, $title, $message, $link);
        }
    } catch (Throwable $e) {
        error_log('[Barangay360] Role notification failed: ' . $e->getMessage());
    }
}

function unread_notification_count(int $userId): int
{
    try {
        $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function recent_notifications(int $userId, int $limit = 6): array
{
    try {
        $stmt = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ' . max(1, $limit));
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

// ------------------------------------------------------------------
// Formatting helpers
// ------------------------------------------------------------------
function format_date(?string $date, string $fallback = '—'): string
{
    if (!$date || $date === '0000-00-00') {
        return $fallback;
    }
    $ts = strtotime($date);
    return $ts ? date('M j, Y', $ts) : $fallback;
}

function format_datetime(?string $date, string $fallback = '—'): string
{
    if (!$date || $date === '0000-00-00 00:00:00') {
        return $fallback;
    }
    $ts = strtotime($date);
    return $ts ? date('M j, Y g:i A', $ts) : $fallback;
}

function format_money(float|int|string|null $amount, bool $withSymbol = true): string
{
    return ($withSymbol ? '₱' : '') . number_format((float) ($amount ?? 0), 2);
}

function age_from_dob(?string $dob): string
{
    if (!$dob) {
        return '—';
    }
    try {
        $birth = new DateTime($dob);
        return (string) $birth->diff(new DateTime('today'))->y;
    } catch (Throwable $e) {
        return '—';
    }
}

function full_name(array $r, bool $withMiddle = true): string
{
    $parts = [trim((string) ($r['first_name'] ?? ''))];
    if ($withMiddle && !empty($r['middle_name'])) {
        $parts[] = trim((string) $r['middle_name']);
    }
    $parts[] = trim((string) ($r['last_name'] ?? ''));
    $name = implode(' ', array_filter($parts));
    if (!empty($r['suffix'])) {
        $name .= ' ' . trim((string) $r['suffix']);
    }
    return trim($name);
}

function initials_from_name(?string $name): string
{
    $name = trim((string) $name);
    if ($name === '') {
        return 'U';
    }
    $parts = preg_split('/\s+/', $name) ?: [];
    $initials = '';
    foreach ($parts as $part) {
        if ($part !== '') {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }
        if (mb_strlen($initials) >= 2) {
            break;
        }
    }
    return $initials ?: 'U';
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    if (!$ts) {
        return '—';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . 'm ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . 'h ago';
    }
    if ($diff < 604800) {
        return floor($diff / 86400) . 'd ago';
    }
    return date('M j, Y', $ts);
}

function status_class(string $status): string
{
    return match ($status) {
        'Pending'          => 'is-pending',
        'Under Review'     => 'is-review',
        'For Compliance'   => 'is-compliance',
        'Approved'         => 'is-approved',
        'Rejected'         => 'is-rejected',
        'Ready for Pickup' => 'is-ready',
        'Released'         => 'is-released',
        'Planned'          => 'is-planned',
        'Ongoing'          => 'is-ongoing',
        'Completed'        => 'is-completed',
        'Cancelled'        => 'is-cancelled',
        'In Progress'      => 'is-review',
        'Resolved'         => 'is-approved',
        'Dismissed'        => 'is-cancelled',
        'Active'           => 'is-approved',
        'Inactive'         => 'is-cancelled',
        default            => 'is-neutral',
    };
}

function status_badge(string $status): string
{
    return '<span class="badge-status ' . status_class($status) . '">' . e($status) . '</span>';
}

function document_icon(?string $ext): string
{
    return match (strtolower((string) $ext)) {
        'pdf'          => 'bi-file-earmark-pdf',
        'doc', 'docx'  => 'bi-file-earmark-word',
        'xls', 'xlsx'  => 'bi-file-earmark-excel',
        'jpg', 'jpeg', 'png', 'webp' => 'bi-file-earmark-image',
        'zip'          => 'bi-file-earmark-zip',
        'txt'          => 'bi-file-earmark-text',
        default        => 'bi-file-earmark',
    };
}

function generate_reference(string $prefix): string
{
    return strtoupper($prefix) . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

// ------------------------------------------------------------------
// Pagination
// ------------------------------------------------------------------
function paginate(int $total, int $perPage, int $page): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $offset = ($page - 1) * $perPage;
    return [
        'total'   => $total,
        'perPage' => $perPage,
        'page'    => $page,
        'pages'   => $pages,
        'offset'  => $offset,
        'from'    => $total === 0 ? 0 : $offset + 1,
        'to'      => min($offset + $perPage, $total),
    ];
}

function pagination_html(array $meta, array $query, string $path): string
{
    if (($meta['pages'] ?? 1) <= 1) {
        return '';
    }
    $page = (int) $meta['page'];
    $pages = (int) $meta['pages'];
    unset($query['page']);

    $makeUrl = static function (int $p) use ($query, $path): string {
        $query['page'] = $p;
        return url($path) . '?' . http_build_query($query);
    };

    $html = '<nav class="pager" aria-label="Pagination">';
    $html .= '<span class="pager-info">Showing ' . (int) $meta['from'] . '–' . (int) $meta['to'] . ' of ' . (int) $meta['total'] . '</span>';
    $html .= '<div class="pager-pages">';
    $html .= '<a class="pager-btn' . ($page <= 1 ? ' disabled' : '') . '" href="' . ($page <= 1 ? '#' : e($makeUrl($page - 1))) . '" aria-label="Previous"><i class="bi bi-chevron-left"></i></a>';

    $start = max(1, $page - 2);
    $end = min($pages, $page + 2);
    if ($start > 1) {
        $html .= '<a class="pager-btn" href="' . e($makeUrl(1)) . '">1</a>';
        if ($start > 2) {
            $html .= '<span class="pager-gap">…</span>';
        }
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= '<a class="pager-btn' . ($i === $page ? ' active' : '') . '" href="' . e($makeUrl($i)) . '">' . $i . '</a>';
    }
    if ($end < $pages) {
        if ($end < $pages - 1) {
            $html .= '<span class="pager-gap">…</span>';
        }
        $html .= '<a class="pager-btn" href="' . e($makeUrl($pages)) . '">' . $pages . '</a>';
    }
    $html .= '<a class="pager-btn' . ($page >= $pages ? ' disabled' : '') . '" href="' . ($page >= $pages ? '#' : e($makeUrl($page + 1))) . '" aria-label="Next"><i class="bi bi-chevron-right"></i></a>';
    $html .= '</div></nav>';
    return $html;
}

// ------------------------------------------------------------------
// File uploads
// ------------------------------------------------------------------
function store_upload(array $file, string $subdir, array $allowedExt, int $maxBytes = UPLOAD_MAX_BYTES): array
{
    $result = ['ok' => false, 'error' => 'No file uploaded.', 'path' => null, 'name' => null, 'stored' => null, 'type' => null, 'size' => 0];

    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return $result;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $result['error'] = match ($file['error']) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is too large.',
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.',
            default => 'The file could not be uploaded.',
        };
        return $result;
    }
    if (($file['size'] ?? 0) > $maxBytes) {
        $result['error'] = 'The file exceeds the maximum size of ' . round($maxBytes / 1048576, 1) . ' MB.';
        return $result;
    }

    $original = (string) ($file['name'] ?? 'file');
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        $result['error'] = 'File type .' . e($ext) . ' is not allowed. Allowed: ' . implode(', ', $allowedExt) . '.';
        return $result;
    }

    $subdir = trim(str_replace(['..', '\\'], '', $subdir), '/');
    $targetDir = UPLOAD_DIR . '/' . $subdir;
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
        $result['error'] = 'The upload directory is not writable.';
        return $result;
    }

    $stored = date('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    $target = $targetDir . '/' . $stored;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        $result['error'] = 'The file could not be saved. Please try again.';
        return $result;
    }

    $mime = @mime_content_type($target) ?: 'application/octet-stream';
    $result = [
        'ok'     => true,
        'error'  => null,
        'path'   => 'uploads/' . $subdir . '/' . $stored,
        'name'   => mb_substr($original, 0, 180),
        'stored' => $stored,
        'type'   => $mime,
        'size'   => (int) ($file['size'] ?? filesize($target)),
    ];
    return $result;
}

function delete_upload_file(?string $relativePath): void
{
    if (!$relativePath) {
        return;
    }
    $clean = str_replace('\\', '/', $relativePath);
    if (!str_starts_with($clean, 'uploads/') || str_contains($clean, '..')) {
        return;
    }
    $full = APP_ROOT . '/' . $clean;
    if (is_file($full)) {
        @unlink($full);
    }
}

function human_filesize(int $bytes): string
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' MB';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

// ------------------------------------------------------------------
// Misc
// ------------------------------------------------------------------
function deny_access(string $message = 'You do not have permission to access this page.'): never
{
    if (!headers_sent()) {
        http_response_code(403);
    }
    $home = url('index.php');
    $dash = url('admin/index.php');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Access denied - ' . e(APP_NAME) . '</title>';
    echo '<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f4f6fa;color:#1d2b3a;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:24px}.card{background:#fff;border:1px solid #e3e9f2;border-radius:18px;box-shadow:0 20px 60px rgba(16,42,68,.10);max-width:520px;padding:40px;text-align:center}.icon{width:60px;height:60px;border-radius:16px;background:#fdecec;color:#c53030;display:flex;align-items:center;justify-content:center;font-size:28px;margin:0 auto 18px}h1{margin:0 0 10px;font-size:24px;color:#0b1f33}p{color:#5b6b80;line-height:1.65;margin:0 0 22px}a.btn{display:inline-block;background:#14406b;color:#fff;text-decoration:none;padding:12px 20px;border-radius:10px;font-weight:600;margin:0 4px}a.secondary{background:#eef3f9;color:#14406b}</style></head><body>';
    echo '<div class="card"><div class="icon">&#128274;</div><h1>Access denied</h1><p>' . e($message) . '</p>';
    echo '<a class="btn" href="' . $home . '">Back to home</a>';
    echo '<a class="btn secondary" href="' . $dash . '">My dashboard</a></div></body></html>';
    exit;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function selected(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? 'selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? 'checked' : '';
}

function excerpt(string $text, int $length = 140): string
{
    $text = trim(strip_tags($text));
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $length)) . '…';
}

function current_path(): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? '');
}
