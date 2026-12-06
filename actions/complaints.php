<?php
/**
 * Complaint actions: resident submission and staff handling.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$action = $_GET['action'] ?? '';

if ($action === 'create') {
    require_resident();
    if (!is_post()) redirect('resident/complaints.php');
    verify_csrf();

    $user = current_user();
    $residentId = (int) ($user['resident_id'] ?? 0);
    if ($residentId <= 0) {
        flash('error', 'Your account is not linked to a resident record.');
        redirect('resident/complaints.php');
    }

    $data = [
        'subject'     => trim((string) input('subject')),
        'category'    => trim((string) input('category')) ?: 'Complaint',
        'description' => trim((string) input('description')),
    ];
    $errors = [];
    if ($data['subject'] === '') $errors['subject'] = 'Please enter a subject.';
    if (mb_strlen($data['description']) < 20) $errors['description'] = 'Please describe the concern in at least 20 characters.';

    if ($errors) {
        set_form_state($data, $errors);
        flash('error', 'Please correct the highlighted fields.');
        redirect('resident/complaints.php?new=1');
    }

    try {
        $reference = generate_reference('CMP');
        while (true) {
            $check = db()->prepare('SELECT COUNT(*) FROM complaints WHERE reference_no = ?');
            $check->execute([$reference]);
            if ((int) $check->fetchColumn() === 0) break;
            $reference = generate_reference('CMP');
        }
        db()->prepare('INSERT INTO complaints (reference_no, resident_id, subject, category, description, status)
                       VALUES (?, ?, ?, ?, ?, "Pending")')
            ->execute([$reference, $residentId, $data['subject'], $data['category'], $data['description']]);
        $complaintId = (int) db()->lastInsertId();

        log_activity('complaint.create', 'complaint', $complaintId, 'Submitted complaint ' . $reference . '.');
        notify_roles(['admin', 'staff'], 'New complaint submitted',
            'Complaint ' . $reference . ': ' . $data['subject'], 'admin/complaint_view.php?id=' . $complaintId);
        notify((int) $user['id'], 'Complaint submitted',
            'Your complaint (' . $reference . ') has been received. The barangay will review it shortly.',
            'resident/complaint_view.php?id=' . $complaintId);

        flash('success', 'Your complaint has been submitted. Reference number: ' . $reference);
        redirect('resident/complaint_view.php?id=' . $complaintId);
    } catch (Throwable $e) {
        error_log('[Barangay360] Complaint creation failed: ' . $e->getMessage());
        flash('error', 'The complaint could not be submitted. Please try again.');
        redirect('resident/complaints.php?new=1');
    }
}

if ($action === 'update') {
    require_staff();
    if (!is_post()) redirect('admin/complaints.php');
    verify_csrf();

    $user = current_user();
    $id = input_int('id');
    $status = (string) input('status');
    $remarks = trim((string) input('remarks'));
    $statuses = ['Pending', 'In Progress', 'Resolved', 'Dismissed'];

    if (!in_array($status, $statuses, true)) {
        flash('error', 'Invalid complaint status.');
        redirect('admin/complaint_view.php?id=' . $id);
    }
    if (in_array($status, ['Resolved', 'Dismissed'], true) && $remarks === '') {
        flash('error', 'Please add remarks explaining the resolution before closing the complaint.');
        redirect('admin/complaint_view.php?id=' . $id);
    }

    $stmt = db()->prepare('SELECT c.*, u.id AS resident_user_id FROM complaints c
                           LEFT JOIN users u ON u.resident_id = c.resident_id WHERE c.id = ?');
    $stmt->execute([$id]);
    $complaint = $stmt->fetch();
    if (!$complaint) {
        flash('error', 'Complaint not found.');
        redirect('admin/complaints.php');
    }

    $resolvedAt = in_array($status, ['Resolved', 'Dismissed'], true)
        ? date('Y-m-d H:i:s')
        : ($status === 'In Progress' ? null : $complaint['resolved_at']);

    db()->prepare('UPDATE complaints SET status = ?, remarks = ?, handled_by = ?, resolved_at = ? WHERE id = ?')
        ->execute([$status, $remarks ?: null, (int) $user['id'], $resolvedAt, $id]);

    log_activity('complaint.update', 'complaint', $id,
        'Updated complaint ' . $complaint['reference_no'] . ' to ' . $status . '.');

    if (!empty($complaint['resident_user_id'])) {
        notify((int) $complaint['resident_user_id'], 'Complaint status updated',
            'Your complaint (' . $complaint['reference_no'] . ') is now: ' . $status . '.',
            'resident/complaint_view.php?id=' . $id);
    }

    flash('success', 'Complaint status updated to ' . $status . '.');
    redirect('admin/complaint_view.php?id=' . $id);
}

flash('error', 'Unknown complaint action.');
redirect('index.php');
