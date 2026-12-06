<?php
/**
 * Barangay document actions: upload, edit metadata, archive, restore.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_roles(['admin', 'staff']);
verify_csrf();

$action = $_GET['action'] ?? '';
$id = input_int('id');
$allowed = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'zip'];

if ($action === 'save') {
    $data = [
        'id'          => $id,
        'category_id' => input_int('category_id'),
        'title'       => trim((string) input('title')),
        'description' => trim((string) input('description')),
        'reference_no'=> trim((string) input('reference_no')),
        'document_date' => (string) input('document_date'),
    ];

    $errors = [];
    if ($data['category_id'] <= 0) $errors[] = 'Please select a document category.';
    if ($data['title'] === '') $errors[] = 'Document title is required.';
    if ($data['document_date'] !== '' && !valid_date($data['document_date'])) $errors[] = 'The document date is invalid.';

    $stmt = db()->prepare('SELECT id FROM document_categories WHERE id = ?');
    $stmt->execute([$data['category_id']]);
    if (!$stmt->fetch()) $errors[] = 'The selected category does not exist.';

    if ($errors) {
        set_form_state($data, ['general' => implode(' ', $errors)]);
        flash('error', implode(' ', $errors));
        redirect('admin/documents.php' . ($id ? '?edit=' . $id : '?upload=1'));
    }

    try {
        if ($id > 0) {
            $stmt = db()->prepare('SELECT * FROM barangay_documents WHERE id = ?');
            $stmt->execute([$id]);
            $doc = $stmt->fetch();
            if (!$doc) {
                flash('error', 'Document not found.');
                redirect('admin/documents.php');
            }
        }

        $fileData = null;
        $hasNewFile = !empty($_FILES['file']['name']);
        if (!$id && !$hasNewFile) {
            flash('error', 'Please attach a file for the new document.');
            set_form_state($data);
            redirect('admin/documents.php?upload=1');
        }

        if ($hasNewFile) {
            $upload = store_upload($_FILES['file'], 'documents', $allowed);
            if (!$upload['ok']) {
                flash('error', $upload['error']);
                set_form_state($data);
                redirect('admin/documents.php' . ($id ? '?edit=' . $id : '?upload=1'));
            }
            $fileData = $upload;
        }

        if ($id > 0) {
            if ($fileData) {
                delete_upload_file($doc['file_path']);
                db()->prepare('UPDATE barangay_documents SET category_id = ?, title = ?, description = ?, reference_no = ?,
                               document_date = ?, file_name = ?, file_path = ?, file_type = ?, file_size = ? WHERE id = ?')
                    ->execute([
                        $data['category_id'], $data['title'], $data['description'] ?: null, $data['reference_no'] ?: null,
                        $data['document_date'] ?: null, $fileData['name'], $fileData['path'], $fileData['type'], $fileData['size'], $id,
                    ]);
            } else {
                db()->prepare('UPDATE barangay_documents SET category_id = ?, title = ?, description = ?, reference_no = ?, document_date = ? WHERE id = ?')
                    ->execute([
                        $data['category_id'], $data['title'], $data['description'] ?: null, $data['reference_no'] ?: null,
                        $data['document_date'] ?: null, $id,
                    ]);
            }
            log_activity('document.update', 'document', $id, 'Updated document "' . $data['title'] . '".');
            flash('success', 'Document details updated.');
        } else {
            db()->prepare('INSERT INTO barangay_documents
                (category_id, title, description, reference_no, document_date, file_name, file_path, file_type, file_size, uploaded_by, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "active")')
                ->execute([
                    $data['category_id'], $data['title'], $data['description'] ?: null, $data['reference_no'] ?: null,
                    $data['document_date'] ?: null, $fileData['name'], $fileData['path'], $fileData['type'], $fileData['size'],
                    (int) current_user()['id'],
                ]);
            $id = (int) db()->lastInsertId();
            log_activity('document.upload', 'document', $id, 'Uploaded document "' . $data['title'] . '".');
            flash('success', 'Document uploaded successfully.');
        }
        redirect('admin/documents.php?view=' . $id);
    } catch (Throwable $e) {
        error_log('[Barangay360] Document save failed: ' . $e->getMessage());
        flash('error', 'The document could not be saved. Please try again.');
        redirect('admin/documents.php');
    }
}

if ($action === 'archive' || $action === 'restore') {
    $stmt = db()->prepare('SELECT id, title FROM barangay_documents WHERE id = ?');
    $stmt->execute([$id]);
    $doc = $stmt->fetch();
    if (!$doc) {
        flash('error', 'Document not found.');
        redirect('admin/documents.php');
    }
    $status = $action === 'archive' ? 'archived' : 'active';
    db()->prepare('UPDATE barangay_documents SET status = ? WHERE id = ?')->execute([$status, $id]);
    log_activity('document.' . $action, 'document', $id, ucfirst($action) . ' document "' . $doc['title'] . '".');
    flash('success', $action === 'archive' ? 'Document archived.' : 'Document restored.');
    redirect('admin/documents.php?view=' . $id);
}

flash('error', 'Unknown document action.');
redirect('admin/documents.php');
