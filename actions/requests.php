<?php
/**
 * Service request actions: submit, process status, generate certificate, feedback.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

/**
 * Build a certificate body from the configured template and live record data.
 */
function compose_certificate_body(array $request, array $resident, array $service, string $certificateNo): string
{
    $template = trim((string) ($service['template_content'] ?? ''));
    if ($template === '') {
        $template = "TO WHOM IT MAY CONCERN:\n\nThis is to certify that {{resident_name}}, {{age}} years old, {{civil_status}}, a bona fide resident of {{address}}, {{barangay}}, {{municipality}}, {{province}}, is requesting this certification for {{purpose}}.\n\nIssued this {{date}} at {{barangay}}, {{municipality}}, Philippines.\n\nReference No.: {{reference}}";
    }

    $map = [
        '{{resident_name}}'  => full_name($resident),
        '{{age}}'            => age_from_dob($resident['birth_date'] ?? null),
        '{{civil_status}}'   => $resident['civil_status'] ?? '',
        '{{address}}'        => $resident['address'] ?? '',
        '{{purok}}'          => $resident['purok'] ?? '',
        '{{barangay}}'       => setting('barangay_name', 'Barangay San Isidro'),
        '{{municipality}}'   => setting('municipality', ''),
        '{{province}}'       => setting('province', ''),
        '{{purpose}}'        => $request['purpose'] ?? '',
        '{{date}}'           => date('F j, Y'),
        '{{reference}}'      => $request['reference_no'] ?? '',
        '{{certificate_no}}' => $certificateNo,
        '{{captain}}'        => setting('captain_name', ''),
        '{{secretary}}'      => setting('secretary_name', ''),
    ];

    return str_replace(array_keys($map), array_values($map), $template);
}

/**
 * Create (or return) the certificate record for an approved request.
 */
function ensure_certificate(int $requestId, int $userId): ?int
{
    $stmt = db()->prepare('SELECT c.id FROM certificates c WHERE c.request_id = ? LIMIT 1');
    $stmt->execute([$requestId]);
    $existing = $stmt->fetchColumn();
    if ($existing) {
        return (int) $existing;
    }

    $stmt = db()->prepare('SELECT r.*, s.template_content, s.name AS service_name,
                                  res.first_name, res.middle_name, res.last_name, res.suffix, res.birth_date,
                                  res.civil_status, res.address, res.purok
                           FROM service_requests r
                           JOIN service_types s ON s.id = r.service_type_id
                           JOIN residents res ON res.id = r.resident_id
                           WHERE r.id = ? LIMIT 1');
    $stmt->execute([$requestId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $next = (int) db()->query('SELECT COALESCE(MAX(id), 0) + 1 FROM certificates')->fetchColumn();
    $certificateNo = 'CERT-' . date('Y') . '-' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    $attempts = 0;
    while (true) {
        $check = db()->prepare('SELECT COUNT(*) FROM certificates WHERE certificate_no = ?');
        $check->execute([$certificateNo]);
        if ((int) $check->fetchColumn() === 0 || $attempts > 50) {
            break;
        }
        $next++;
        $attempts++;
        $certificateNo = 'CERT-' . date('Y') . '-' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    $content = compose_certificate_body($row, $row, $row, $certificateNo);
    $stmt = db()->prepare('INSERT INTO certificates (request_id, certificate_no, issued_date, issued_by, content)
                           VALUES (?, ?, CURDATE(), ?, ?)');
    $stmt->execute([$requestId, $certificateNo, $userId, $content]);

    return (int) db()->lastInsertId();
}

$action = $_GET['action'] ?? '';

// ------------------------------------------------------------------
// Resident: submit a new request
// ------------------------------------------------------------------
if ($action === 'create') {
    require_resident();
    if (!is_post()) redirect('resident/request_new.php');
    verify_csrf();

    $user = current_user();
    $residentId = (int) ($user['resident_id'] ?? 0);
    if ($residentId <= 0) {
        flash('error', 'Your account is not linked to a resident record. Please contact the barangay office.');
        redirect('resident/profile.php');
    }

    $serviceId = input_int('service_type_id');
    $purpose = trim((string) input('purpose'));

    $stmt = db()->prepare('SELECT * FROM service_types WHERE id = ? AND is_active = 1');
    $stmt->execute([$serviceId]);
    $service = $stmt->fetch();
    if (!$service) {
        flash('error', 'Please select a valid service.');
        redirect('resident/request_new.php');
    }
    if (mb_strlen($purpose) < 10) {
        set_form_state(['purpose' => $purpose, 'service_type_id' => $serviceId], ['purpose' => 'Please describe the purpose (at least 10 characters).']);
        flash('error', 'Please provide a clear purpose for your request.');
        redirect('resident/request_new.php?service=' . $serviceId);
    }

    try {
        db()->beginTransaction();
        $reference = generate_reference('REQ');
        while (true) {
            $check = db()->prepare('SELECT COUNT(*) FROM service_requests WHERE reference_no = ?');
            $check->execute([$reference]);
            if ((int) $check->fetchColumn() === 0) break;
            $reference = generate_reference('REQ');
        }

        $stmt = db()->prepare('INSERT INTO service_requests
            (reference_no, resident_id, service_type_id, purpose, status, submitted_at)
            VALUES (?, ?, ?, ?, "Pending", NOW())');
        $stmt->execute([$reference, $residentId, $serviceId, $purpose]);
        $requestId = (int) db()->lastInsertId();

        db()->prepare('INSERT INTO request_status_history (request_id, status, remarks, changed_by, created_at)
                       VALUES (?, "Pending", "Request submitted online.", ?, NOW())')
            ->execute([$requestId, (int) $user['id']]);

        db()->commit();

        // Optional attachments (best-effort - the request is already saved)
        $attachmentErrors = [];
        if (!empty($_FILES['attachments']['name'][0])) {
            $count = count($_FILES['attachments']['name']);
            for ($i = 0; $i < $count; $i++) {
                $file = [
                    'name' => $_FILES['attachments']['name'][$i],
                    'type' => $_FILES['attachments']['type'][$i],
                    'tmp_name' => $_FILES['attachments']['tmp_name'][$i],
                    'error' => $_FILES['attachments']['error'][$i],
                    'size' => $_FILES['attachments']['size'][$i],
                ];
                if ($file['error'] === UPLOAD_ERR_NO_FILE) continue;
                $upload = store_upload($file, 'requests/' . $requestId, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx'], 5 * 1024 * 1024);
                if ($upload['ok']) {
                    db()->prepare('INSERT INTO request_attachments (request_id, file_name, file_path, file_type, file_size, uploaded_by)
                                   VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$requestId, $upload['name'], $upload['path'], $upload['type'], $upload['size'], (int) $user['id']]);
                } else {
                    $attachmentErrors[] = $upload['error'];
                }
            }
        }

        log_activity('request.create', 'request', $requestId,
            'Submitted request ' . $reference . ' for ' . $service['name'] . '.');
        notify((int) $user['id'], 'Request submitted',
            'Your ' . $service['name'] . ' request (' . $reference . ') has been received and is now pending review.',
            'resident/request_view.php?id=' . $requestId);
        notify_roles(['admin', 'staff'], 'New service request',
            'A new ' . $service['name'] . ' request (' . $reference . ') was submitted.',
            'admin/request_view.php?id=' . $requestId);

        if ($attachmentErrors) {
            flash('warning', 'Request saved, but some attachments were not uploaded: ' . implode(' ', array_unique($attachmentErrors)));
        }
        flash('success', 'Your request has been submitted. Reference number: ' . $reference);
        redirect('resident/request_view.php?id=' . $requestId);
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('[Barangay360] Request creation failed: ' . $e->getMessage());
        flash('error', 'The request could not be submitted. Please try again.');
        redirect('resident/request_new.php?service=' . $serviceId);
    }
}

// ------------------------------------------------------------------
// Staff: update request status
// ------------------------------------------------------------------
if ($action === 'update_status') {
    require_staff();
    if (!is_post()) redirect('admin/requests.php');
    verify_csrf();

    $user = current_user();
    $requestId = input_int('request_id');
    $status = (string) input('status');
    $remarks = trim((string) input('remarks'));
    $statuses = ['Pending', 'Under Review', 'For Compliance', 'Approved', 'Rejected', 'Ready for Pickup', 'Released'];
    if (!in_array($status, $statuses, true)) {
        flash('error', 'Invalid request status.');
        redirect('admin/request_view.php?id=' . $requestId);
    }
    if (in_array($status, ['Rejected', 'For Compliance'], true) && $remarks === '') {
        flash('error', 'Remarks are required when rejecting a request or requesting compliance.');
        redirect('admin/request_view.php?id=' . $requestId);
    }
    if ($status === 'Approved' && !user_has_role(['admin', 'captain'])) {
        flash('error', 'Only the Barangay Captain or an Administrator can approve requests.');
        redirect('admin/request_view.php?id=' . $requestId);
    }

    $stmt = db()->prepare('SELECT r.*, s.name AS service_name, s.requires_approval, res.id AS resident_id,
                                  u.id AS resident_user_id
                           FROM service_requests r
                           JOIN service_types s ON s.id = r.service_type_id
                           JOIN residents res ON res.id = r.resident_id
                           LEFT JOIN users u ON u.resident_id = res.id
                           WHERE r.id = ? LIMIT 1');
    $stmt->execute([$requestId]);
    $request = $stmt->fetch();
    if (!$request) {
        flash('error', 'Request not found.');
        redirect('admin/requests.php');
    }

    if ($status === 'Ready for Pickup' && !in_array($request['status'], ['Approved', 'Ready for Pickup'], true)) {
        flash('error', 'A request must be approved before it can be marked ready for pickup.');
        redirect('admin/request_view.php?id=' . $requestId);
    }
    if ($status === 'Released' && !in_array($request['status'], ['Approved', 'Ready for Pickup', 'Released'], true)) {
        flash('error', 'A request must be approved before it can be released.');
        redirect('admin/request_view.php?id=' . $requestId);
    }

    try {
        $approvedAt = $request['approved_at'];
        $releasedAt = $request['released_at'];
        $approvedBy = $request['approved_by'];
        $processedAt = $request['processed_at'] ?: date('Y-m-d H:i:s');

        if ($status === 'Approved') {
            $approvedAt = date('Y-m-d H:i:s');
            $approvedBy = (int) $user['id'];
        }
        if ($status === 'Released') {
            $releasedAt = date('Y-m-d H:i:s');
        }

        $certificateId = null;
        if (in_array($status, ['Approved', 'Ready for Pickup', 'Released'], true)) {
            $certificateId = ensure_certificate($requestId, (int) $user['id']);
        }

        $stmt = db()->prepare('UPDATE service_requests SET
            status = ?, remarks = ?, assigned_to = COALESCE(assigned_to, ?), approved_by = ?, processed_at = ?, approved_at = ?, released_at = ?
            WHERE id = ?');
        $stmt->execute([
            $status, $remarks ?: null, (int) $user['id'], $approvedBy ?: null, $processedAt,
            $approvedAt ?: null, $releasedAt ?: null, $requestId,
        ]);

        db()->prepare('INSERT INTO request_status_history (request_id, status, remarks, changed_by, created_at)
                       VALUES (?, ?, ?, ?, NOW())')
            ->execute([$requestId, $status, $remarks ?: null, (int) $user['id']]);

        log_activity('request.update', 'request', $requestId,
            'Updated request ' . $request['reference_no'] . ' to ' . $status . '.');

        if (!empty($request['resident_user_id'])) {
            notify((int) $request['resident_user_id'], 'Request status updated',
                'Your ' . $request['service_name'] . ' request (' . $request['reference_no'] . ') is now: ' . $status . '.',
                'resident/request_view.php?id=' . $requestId);
        }

        $msg = 'Request status updated to ' . $status . '.';
        if ($certificateId && $status === 'Approved') {
            $msg .= ' A certificate has been generated and is ready for printing.';
        }
        flash('success', $msg);
    } catch (Throwable $e) {
        error_log('[Barangay360] Request update failed: ' . $e->getMessage());
        flash('error', 'The request could not be updated. Please try again.');
    }
    redirect('admin/request_view.php?id=' . $requestId);
}

// ------------------------------------------------------------------
// Staff: generate certificate
// ------------------------------------------------------------------
if ($action === 'generate_certificate') {
    require_staff();
    if (!is_post()) redirect('admin/requests.php');
    verify_csrf();

    $user = current_user();
    $requestId = input_int('request_id');
    $stmt = db()->prepare('SELECT status, reference_no FROM service_requests WHERE id = ?');
    $stmt->execute([$requestId]);
    $request = $stmt->fetch();
    if (!$request) {
        flash('error', 'Request not found.');
        redirect('admin/requests.php');
    }
    if (!in_array($request['status'], ['Approved', 'Ready for Pickup', 'Released'], true)) {
        flash('error', 'Certificates can only be generated for approved requests.');
        redirect('admin/request_view.php?id=' . $requestId);
    }

    $certificateId = ensure_certificate($requestId, (int) $user['id']);
    if (!$certificateId) {
        flash('error', 'The certificate could not be generated.');
        redirect('admin/request_view.php?id=' . $requestId);
    }

    log_activity('certificate.generate', 'request', $requestId,
        'Generated certificate for request ' . $request['reference_no'] . '.');
    flash('success', 'Certificate generated. You may now print or release it.');
    redirect('admin/certificate.php?id=' . $requestId);
}

// ------------------------------------------------------------------
// Staff: assign request
// ------------------------------------------------------------------
if ($action === 'assign') {
    require_staff();
    if (!is_post()) redirect('admin/requests.php');
    verify_csrf();

    $requestId = input_int('request_id');
    $assignee = input_int('assigned_to');
    $stmt = db()->prepare('SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
                           WHERE u.id = ? AND u.status = "active" AND r.slug IN ("admin","staff","captain") LIMIT 1');
    $stmt->execute([$assignee]);
    if (!$stmt->fetch()) {
        flash('error', 'Please choose a valid staff member.');
        redirect('admin/request_view.php?id=' . $requestId);
    }
    db()->prepare('UPDATE service_requests SET assigned_to = ? WHERE id = ?')->execute([$assignee, $requestId]);
    log_activity('request.assign', 'request', $requestId, 'Assigned request to user #' . $assignee . '.');
    flash('success', 'Request assignment updated.');
    redirect('admin/request_view.php?id=' . $requestId);
}

// ------------------------------------------------------------------
// Resident: submit feedback for a released request
// ------------------------------------------------------------------
if ($action === 'feedback') {
    require_resident();
    if (!is_post()) redirect('resident/requests.php');
    verify_csrf();

    $user = current_user();
    $requestId = input_int('request_id');
    $rating = max(1, min(5, input_int('rating', 5)));
    $comments = trim((string) input('comments'));

    $stmt = db()->prepare('SELECT r.id, r.status, r.resident_id FROM service_requests r WHERE r.id = ? LIMIT 1');
    $stmt->execute([$requestId]);
    $request = $stmt->fetch();
    if (!$request || (int) $request['resident_id'] !== (int) ($user['resident_id'] ?? 0)) {
        flash('error', 'Request not found.');
        redirect('resident/requests.php');
    }
    if ($request['status'] !== 'Released') {
        flash('error', 'Feedback can only be submitted for released requests.');
        redirect('resident/request_view.php?id=' . $requestId);
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM feedback WHERE request_id = ?');
    $stmt->execute([$requestId]);
    if ((int) $stmt->fetchColumn() > 0) {
        flash('info', 'You have already submitted feedback for this request.');
        redirect('resident/request_view.php?id=' . $requestId);
    }

    db()->prepare('INSERT INTO feedback (resident_id, request_id, rating, comments) VALUES (?, ?, ?, ?)')
        ->execute([(int) $request['resident_id'], $requestId, $rating, $comments ?: null]);
    log_activity('feedback.submit', 'request', $requestId, 'Resident submitted service feedback.');
    flash('success', 'Thank you for your feedback!');
    redirect('resident/request_view.php?id=' . $requestId);
}

flash('error', 'Unknown request action.');
redirect('index.php');
