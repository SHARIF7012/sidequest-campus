<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/auth_session.php';
require __DIR__ . '/banner_image.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Method not allowed']);
}
$https = requireAuthTransport();
if (isset($_SERVER['HTTP_ORIGIN'])) {
    $origin = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '');
    $port = $https ? '/:443$/D' : '/:80$/D';
    if (strcasecmp(preg_replace($port, '', $origin), preg_replace($port, '', $_SERVER['HTTP_ORIGIN'])) !== 0) {
        respond(403, ['error' => 'Origin not allowed']);
    }
}
try {
    configureAuthSession($https);
    if (!openExistingAuthSession()) {
        respond(401, ['error' => 'Authentication required']);
    }
    $userId = $_SESSION['user_id'] ?? null;
    require dirname(__DIR__) . '/config.php';
    $account = $pdo->prepare('SELECT user_id FROM users WHERE user_id = ?');
    $account->execute([$userId]);
    if (!is_int($userId) || $userId < 1 || !$account->fetchColumn()) {
        endAuthSession();
        respond(401, ['error' => 'Authentication required']);
    }
    if (!session_write_close()) {
        throw new RuntimeException('Session close failed');
    }
    restore_error_handler();
    if (strcasecmp(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]), 'multipart/form-data') !== 0) {
        respond(415, ['error' => 'Content type must be multipart/form-data']);
    }
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 5 * 1024 * 1024) {
        respond(413, ['error' => 'Upload too large']);
    }
    $id = $_POST['event_id'] ?? null;
    if ($_GET || count($_POST) !== 1 || array_keys($_FILES) !== ['banner']
        || !is_string($id) || !ctype_digit($id) || (int) $id < 1 || (int) $id > 2147483647) {
        respond(400, ['error' => 'Expected event_id and one banner image']);
    }
    $event = $pdo->prepare('SELECT host_id FROM events WHERE event_id = ?');
    $event->execute([(int) $id]);
    $host = $event->fetchColumn();
    if ($host === false) {
        respond(404, ['error' => 'Event not found']);
    }
    if ((int) $host !== $userId) {
        respond(403, ['error' => 'Forbidden']);
    }

    $extension = uploadedImageExtension($_FILES['banner'], 'Banner');
    $relative = 'uploads/banners/' . bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = dirname(__DIR__) . '/' . $relative;
    $pdo->beginTransaction();
    $update = $pdo->prepare('UPDATE events SET banner_img = ? WHERE event_id = ? AND host_id = ?');
    $update->execute([$relative, (int) $id, $userId]);
    if ($update->rowCount() !== 1) {
        $pdo->rollBack();
        respond(404, ['error' => 'Event not found']);
    }
    if (!move_uploaded_file($_FILES['banner']['tmp_name'], $destination)) {
        throw new RuntimeException('Banner storage unavailable');
    }
    $pdo->commit();
    respond(200, ['banner_img' => $relative]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
        if (isset($destination) && is_file($destination)) {
            unlink($destination);
        }
    }
    respond(500, ['error' => 'Internal server error']);
}
