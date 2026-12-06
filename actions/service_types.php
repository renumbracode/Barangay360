<?php
/**
 * Service types & certificate templates (administrator only).
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
verify_csrf();

$action = $_GET['action'] ?? '';
$id = input_int('id');

if ($action === 'save') {
    $data = [
        'id'                 => $id,
        'name'               => trim((string) input('name')),
        'code'               => strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) input('code'))),
        'description'        => trim((string) input('description')),
        'fee'                => (float) input('fee', 0),
        'requires_approval'  => isset($_POST['requires_approval']) ? 1 : 0,
        'processing_days'    => max(0, input_int('processing_days', 3)),
        'template_content'   => trim((string) ($_POST['template_content'] ?? '')),
        'icon'               => trim((string) input('icon')) ?: 'bi-file-earmark-text',
        'is_active'          => isset($_POST['is_active']) ? 1 : 0,
    ];

    $errors = [];
    if ($data['name'] === '') $errors['name'] = 'Service name is required.';
    if ($data['code'] === '') $errors['code'] = 'A short service code is required.';
    if ($data['fee'] < 0) $errors['fee'] = 'Fee cannot be negative.';

    if (!$errors) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM service_types WHERE code = ? AND id <> ?');
        $stmt->execute([$data['code'], $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['code'] = 'That service code is already in use.';
        }
    }

    if ($errors) {
        set_form_state($data, $errors);
        flash('error', 'Please correct the highlighted fields.');
        redirect('admin/service_types.php' . ($id ? '?edit=' . $id : '?new=1'));
    }

    try {
        if ($id > 0) {
            db()->prepare('UPDATE service_types SET name = ?, code = ?, description = ?, fee = ?, requires_approval = ?,
                           processing_days = ?, template_content = ?, icon = ?, is_active = ? WHERE id = ?')
                ->execute([
                    $data['name'], $data['code'], $data['description'] ?: null, $data['fee'], $data['requires_approval'],
                    $data['processing_days'], $data['template_content'] ?: null, $data['icon'], $data['is_active'], $id,
                ]);
            log_activity('service_type.update', 'service_type', $id, 'Updated service type "' . $data['name'] . '".');
            flash('success', 'Service type updated.');
        } else {
            db()->prepare('INSERT INTO service_types (name, code, description, fee, requires_approval, processing_days, template_content, icon, is_active)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    $data['name'], $data['code'], $data['description'] ?: null, $data['fee'], $data['requires_approval'],
                    $data['processing_days'], $data['template_content'] ?: null, $data['icon'], $data['is_active'],
                ]);
            $id = (int) db()->lastInsertId();
            log_activity('service_type.create', 'service_type', $id, 'Created service type "' . $data['name'] . '".');
            flash('success', 'Service type created.');
        }
        redirect('admin/service_types.php');
    } catch (Throwable $e) {
        error_log('[Barangay360] Service type save failed: ' . $e->getMessage());
        flash('error', 'The service type could not be saved.');
        redirect('admin/service_types.php');
    }
}

if ($action === 'toggle') {
    $stmt = db()->prepare('SELECT name, is_active FROM service_types WHERE id = ?');
    $stmt->execute([$id]);
    $service = $stmt->fetch();
    if (!$service) {
        flash('error', 'Service type not found.');
        redirect('admin/service_types.php');
    }
    $newState = (int) $service['is_active'] === 1 ? 0 : 1;
    db()->prepare('UPDATE service_types SET is_active = ? WHERE id = ?')->execute([$newState, $id]);
    log_activity('service_type.toggle', 'service_type', $id,
        ($newState ? 'Activated' : 'Deactivated') . ' service type "' . $service['name'] . '".');
    flash('success', 'Service type ' . ($newState ? 'activated' : 'deactivated') . '.');
    redirect('admin/service_types.php');
}

flash('error', 'Unknown service type action.');
redirect('admin/service_types.php');
