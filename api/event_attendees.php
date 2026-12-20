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

    session_write_close();

    $eventId = $_GET['event_id'] ?? null;

    if (
        count($_GET) !== 1 ||
        !is_string($eventId) ||
        !ctype_digit($eventId) ||
        (int) $eventId < 1
    ) {
        respond(400, ['error' => 'Invalid event ID']);
    }

    require dirname(__DIR__) . '/config.php';

    $eventStatement = $pdo->prepare(
        'SELECT event_id, host_id
         FROM events
         WHERE event_id = ?'
    );

    $eventStatement->execute([(int) $eventId]);
    $event = $eventStatement->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        respond(404, ['error' => 'Event not found']);
    }

    if ((int) $event['host_id'] !== $userId) {
        respond(403, ['error' => 'Forbidden']);
    }

    $attendeeStatement = $pdo->prepare(
        "SELECT
            u.full_name,
            u.matric_no,
            r.registered_at
         FROM rsvps r
         INNER JOIN users u
             ON u.user_id = r.user_id
         WHERE r.event_id = ?
           AND r.status = 'joined'
         ORDER BY r.registered_at ASC"
    );

    $attendeeStatement->execute([(int) $eventId]);

    respond(200, $attendeeStatement->fetchAll(PDO::FETCH_ASSOC));

} catch (Throwable $error) {
    respond(500, ['error' => 'Internal server error']);
}