<?php
/**
 * System settings (administrator only).
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
verify_csrf();

if (($_GET['action'] ?? '') !== 'save') {
    flash('error', 'Unknown settings action.');
    redirect('admin/settings.php');
}

$allowed = [
    'barangay_name', 'municipality', 'province', 'address', 'contact_number', 'email', 'office_hours',
    'captain_name', 'secretary_name', 'treasurer_name', 'certificate_intro', 'system_tagline',
];

$values = [];
foreach ($allowed as $key) {
    $values[$key] = trim((string) input($key));
}

$errors = [];
if ($values['barangay_name'] === '') {
    $errors[] = 'Barangay name is required.';
}
if ($values['email'] !== '' && !valid_email($values['email'])) {
    $errors[] = 'The office email address is invalid.';
}

if ($errors) {
    flash('error', implode(' ', $errors));
    redirect('admin/settings.php');
}

try {
    $stmt = db()->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
                           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($values as $key => $value) {
        $stmt->execute([$key, $value]);
    }
    unset($GLOBALS['b360_settings']);
    log_activity('settings.update', 'settings', null, 'Updated barangay system settings.');
    flash('success', 'System settings saved successfully.');
} catch (Throwable $e) {
    error_log('[Barangay360] Settings save failed: ' . $e->getMessage());
    flash('error', 'Settings could not be saved. Please try again.');
}

redirect('admin/settings.php');
