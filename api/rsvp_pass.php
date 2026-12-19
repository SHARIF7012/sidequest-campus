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

    $pdo->exec("SET SESSION time_zone = '+08:00'");
    $statement = $pdo->prepare(
        "SELECT attendee.full_name, attendee.matric_no, r.rsvp_id, r.registered_at,
                e.title, e.event_date, e.venue, host.full_name AS host_name
         FROM rsvps r
         JOIN users attendee ON attendee.user_id = r.user_id
         JOIN events e ON e.event_id = r.event_id
         JOIN users host ON host.user_id = e.host_id
         WHERE r.event_id = ? AND r.user_id = ? AND r.status = 'joined'"
    );
    $statement->execute([(int) $id, $userId]);
    $pass = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$pass) {
        respond(404, ['error' => 'RSVP pass not found']);
    }
    respond(200, $pass);
} catch (Throwable $error) {
    respond(500, ['error' => 'Internal server error']);
}
