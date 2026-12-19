<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/auth_session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

$https = requireAuthTransport();
try {
    configureAuthSession($https);
    if (!openExistingAuthSession()) {
        respond(401, ['error' => 'Authentication required']);
    }
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) || $userId < 1) {
        endAuthSession();
        respond(401, ['error' => 'Authentication required']);
    }

    require dirname(__DIR__) . '/config.php';
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $account = $pdo->prepare('SELECT user_id FROM users WHERE user_id = ?');
    $account->execute([$userId]);
    if (!$account->fetchColumn()) {
        endAuthSession();
        respond(401, ['error' => 'Authentication required']);
    }
    if (!session_write_close()) {
        throw new RuntimeException('Session close failed');
    }

    $id = $_GET['event_id'] ?? null;
    if (count($_GET) !== 1 || !is_string($id) || !ctype_digit($id)
        || (int) $id < 1 || (int) $id > 2147483647 || file_get_contents('php://input') !== '') {
        respond(400, ['error' => 'Invalid event ID']);
    }

    $event = $pdo->prepare('SELECT host_id FROM events WHERE event_id = ?');
    $event->execute([(int) $id]);
    $hostId = $event->fetchColumn();
    if ($hostId === false) {
        respond(404, ['error' => 'Event not found']);
    }
    if ((int) $hostId !== $userId) {
        respond(403, ['error' => 'Forbidden']);
    }

    // Return RSVP timestamps in Malaysia local time regardless of the server default.
    $pdo->exec("SET SESSION time_zone = '+08:00'");
    $attendees = $pdo->prepare(
        "SELECT u.user_id, u.full_name, u.matric_no, r.registered_at
         FROM events e
         JOIN rsvps r ON r.event_id = e.event_id
         JOIN users u ON u.user_id = r.user_id
         WHERE e.event_id = ? AND e.host_id = ? AND r.status = 'joined'
         ORDER BY r.registered_at, r.rsvp_id"
    );
    $attendees->execute([(int) $id, $userId]);
    respond(200, $attendees->fetchAll());
} catch (Throwable $error) {
    respond(500, ['error' => 'Internal server error']);
}
