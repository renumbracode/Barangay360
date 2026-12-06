<?php
/**
 * Barangay360 - Core configuration
 * ------------------------------------------------------------------
 * Adjust the values below for your environment. Database credentials
 * can also be supplied through environment variables.
 */

// Application identity
define('APP_NAME', 'Barangay360');
define('APP_VERSION', '1.0.0');
define('APP_ROOT', dirname(__DIR__));
define('APP_DEBUG', true); // Set to false in production

// Uploads
define('UPLOAD_DIR', APP_ROOT . '/uploads');
define('UPLOAD_MAX_BYTES', 10 * 1024 * 1024); // 10 MB

// Timezone & locale
date_default_timezone_set('Asia/Manila');
setlocale(LC_ALL, 'en_PH');

// ------------------------------------------------------------------
// Base URL auto-detection (works in sub-folders and virtual hosts)
// ------------------------------------------------------------------
if (PHP_SAPI !== 'cli') {
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', APP_ROOT);
    if ($docRoot !== '' && str_starts_with($appRoot, $docRoot)) {
        $base = substr($appRoot, strlen($docRoot));
    } else {
        $base = '';
    }
    define('BASE_URL', rtrim($base, '/'));
} else {
    define('BASE_URL', '');
}

// ------------------------------------------------------------------
// Error handling - never expose database internals to visitors
// ------------------------------------------------------------------
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/php-error.log');

set_exception_handler(function (Throwable $e): void {
    error_log('[Barangay360] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (APP_DEBUG) {
        echo '<div style="font-family:system-ui;max-width:820px;margin:60px auto;padding:28px;border:1px solid #e3e9f2;border-radius:14px;background:#fff;color:#1d2b3a;box-shadow:0 8px 30px rgba(16,42,68,.08)">';
        echo '<h2 style="margin:0 0 8px;color:#14406b">Application error</h2>';
        echo '<p style="color:#6b7c93;margin-top:0">The request could not be completed.</p>';
        echo '<pre style="white-space:pre-wrap;background:#f6f8fb;padding:16px;border-radius:10px;font-size:13px;overflow:auto">' . htmlspecialchars($e->getMessage()) . "\n\n" . htmlspecialchars($e->getFile() . ':' . $e->getLine()) . '</pre>';
        echo '<p><a href="' . BASE_URL . '/index.php" style="color:#2f6fed">Return to home</a></p></div>';
    } else {
        echo '<!doctype html><html><body style="font-family:system-ui;text-align:center;padding:80px 20px;color:#1d2b3a">';
        echo '<h1 style="color:#14406b">Something went wrong</h1><p>Please try again later or contact the barangay office.</p>';
        echo '<a href="' . BASE_URL . '/index.php" style="color:#2f6fed">Return to home</a></body></html>';
    }
    exit;
});

// Ensure runtime directories exist
foreach ([UPLOAD_DIR, APP_ROOT . '/storage'] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

// ------------------------------------------------------------------
// Secure session
// ------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_name('B360SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL ?: '/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Idle session timeout (minutes)
define('SESSION_TIMEOUT_MINUTES', 45);
$sessionTimeout = SESSION_TIMEOUT_MINUTES * 60;
if (!empty($_SESSION['user_id']) && isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > $sessionTimeout) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_regenerate_id(true);
    $_SESSION['flash']['warning'][] = 'Your session expired due to inactivity. Please sign in again.';
}
$_SESSION['last_activity'] = time();

define('B360_APP', true);
