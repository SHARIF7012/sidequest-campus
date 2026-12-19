<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/event_request.php';
require __DIR__ . '/banner_image.php';
require __DIR__ . '/recap_files.php';

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
    header('Allow: GET, POST, DELETE');
    respond(405, ['error' => 'Method not allowed']);
}
$https = requireAuthTransport();
$createdFile = null;
$committing = false;
try {
    require dirname(__DIR__) . '/config.php';
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    if ($method === 'GET') {
        $eventId = queryId($_GET['event_id'] ?? null);
        if (count($_GET) !== 1 || file_get_contents('php://input') !== '') {
            invalidEventInput();
        }
        $rows = runStatement($pdo, 'SELECT e.recap_video_url, p.photo_id, p.image_path
            FROM events e LEFT JOIN event_recap_photos p ON p.event_id = e.event_id
            WHERE e.event_id = ? ORDER BY p.photo_id', [$eventId])->fetchAll();
        if (!$rows) {
            throw new EventRequestError('Event not found', 404);
        }
        $photos = [];
        foreach ($rows as $row) {
            if ($row['photo_id'] !== null) {
                $photos[] = ['photo_id' => (int) $row['photo_id'], 'image_path' => $row['image_path']];
            }
        }
        respond(200, ['event_id' => $eventId, 'recap_video_url' => $rows[0]['recap_video_url'], 'photos' => $photos]);
    }

    $host = sessionHost($https);
    if (!runStatement($pdo, 'SELECT user_id FROM users WHERE user_id = ?', [$host])->fetchColumn()) {
        endAuthSession();
        throw new EventRequestError('Authentication required', 401);
    }
    if (!session_write_close()) {
        throw new RuntimeException('Session close failed');
    }
    restore_error_handler();
    if ($method === 'POST') {
        $type = trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]);
        if (strcasecmp($type, 'multipart/form-data') !== 0) {
            throw new EventRequestError('Content type must be multipart/form-data', 415);
        }
        if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 5 * 1024 * 1024) {
            throw new EventRequestError('Upload too large', 413);
        }
        $eventId = queryId($_POST['event_id'] ?? null);
        if ($_GET || count($_POST) !== 1 || array_keys($_FILES) !== ['photo']) {
            invalidEventInput();
        }
    } else {
        $eventId = queryId($_GET['event_id'] ?? null);
        $photoId = queryId($_GET['photo_id'] ?? null);
        if (count($_GET) !== 2 || file_get_contents('php://input') !== '') {
            invalidEventInput();
        }
    }
    $pdo->beginTransaction();
    $owner = runStatement($pdo, 'SELECT host_id FROM events WHERE event_id = ? FOR UPDATE', [$eventId])->fetchColumn();
    if ($owner === false) {
        throw new EventRequestError('Event not found', 404);
    }
    if ((int) $owner !== $host) {
        throw new EventRequestError('Forbidden', 403);
    }
    if ($method === 'DELETE') {
        $path = runStatement($pdo, 'SELECT image_path FROM event_recap_photos WHERE event_id = ? AND photo_id = ?',
            [$eventId, $photoId])->fetchColumn();
        if ($path === false) {
            throw new EventRequestError('Photo not found', 404);
        }
        runStatement($pdo, 'DELETE FROM event_recap_photos WHERE event_id = ? AND photo_id = ?', [$eventId, $photoId]);
        $pdo->commit();
        finishRecapDeletion($pdo, [$path]);
    }

    $extension = uploadedImageExtension($_FILES['photo'], 'Photo');
    $relative = 'uploads/recaps/' . bin2hex(random_bytes(16)) . '.' . $extension;
    runStatement($pdo, 'INSERT INTO event_recap_photos (event_id, image_path) VALUES (?, ?)', [$eventId, $relative]);
    $photoId = (int) $pdo->lastInsertId();
    $destination = dirname(__DIR__) . '/' . $relative;
    // Exclusive creation prevents overwriting an existing file, including an orphan.
    $reservation = fopen($destination, 'xb');
    if (!$reservation) {
        throw new RuntimeException('Photo storage unavailable');
    }
    $createdFile = $destination;
    fclose($reservation);
    if (!move_uploaded_file($_FILES['photo']['tmp_name'], $destination)) {
        throw new RuntimeException('Photo storage unavailable');
    }
    $committing = true;
    $pdo->commit();
    respond(201, ['photo_id' => $photoId, 'image_path' => $relative]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($createdFile !== null) {
        // On an uncertain commit outcome, retain the file for reconciliation.
        if ($committing || !unlink($createdFile)) {
            error_log('Review recap upload file: ' . $relative);
        }
    }
    if ($error instanceof EventRequestError) {
        respond($error->getCode(), ['error' => $error->getMessage()]);
    }
    respond(500, ['error' => 'Internal server error']);
}
