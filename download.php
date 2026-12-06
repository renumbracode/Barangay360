<?php
/**
 * Authenticated file download gateway.
 * Usage: download.php?type=document&id=12
 *        download.php?type=attachment&id=34
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$user = current_user();
$type = (string) ($_GET['type'] ?? '');
$id = (int) ($_GET['id'] ?? 0);
$file = null;
$downloadName = 'download';

if ($type === 'document') {
    $stmt = db()->prepare('SELECT * FROM barangay_documents WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $document = $stmt->fetch();
    if (!$document) {
        deny_access('The document could not be found.');
    }
    if ($document['status'] === 'archived' && !is_staff_or_above()) {
        deny_access('This document is not available for download.');
    }
    $file = $document['file_path'];
    $downloadName = $document['file_name'] ?: basename((string) $file);
} elseif ($type === 'attachment') {
    $stmt = db()->prepare('SELECT a.*, r.resident_id AS request_resident_id
                           FROM request_attachments a
                           JOIN service_requests r ON r.id = a.request_id
                           WHERE a.id = ? LIMIT 1');
    $stmt->execute([$id]);
    $attachment = $stmt->fetch();
    if (!$attachment) {
        deny_access('The attachment could not be found.');
    }
    $isOwner = (int) ($user['resident_id'] ?? 0) === (int) $attachment['request_resident_id'];
    if (!$isOwner && !is_staff_or_above()) {
        deny_access('You do not have permission to download this attachment.');
    }
    $file = $attachment['file_path'];
    $downloadName = $attachment['file_name'] ?: basename((string) $file);
} else {
    deny_access('Unknown download request.');
}

$clean = str_replace('\\', '/', (string) $file);
if (!str_starts_with($clean, 'uploads/') || str_contains($clean, '..')) {
    deny_access('The requested file is not available.');
}
$absolute = APP_ROOT . '/' . $clean;
if (!is_file($absolute)) {
    deny_access('The requested file no longer exists.');
}

$mime = @mime_content_type($absolute) ?: 'application/octet-stream';
$safeName = preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($downloadName)) ?: 'download';

if (!headers_sent()) {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($absolute));
    header('Content-Disposition: attachment; filename="' . $safeName . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
}
readfile($absolute);
exit;
