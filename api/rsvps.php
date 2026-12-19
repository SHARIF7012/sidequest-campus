<?php
declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('Asia/Kuala_Lumpur');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require __DIR__ . '/auth_session.php';

class RsvpRequestError extends RuntimeException {}

// Execute prepared SQL statement
function rsvpStatement(PDO $pdo, string $sql, array $params): PDOStatement
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

// Get authenticated user
function rsvpUser(bool $https, string $method): int
{
    if ($method !== 'GET' && isset($_SERVER['HTTP_ORIGIN'])) {
        $origin = ($https ? 'https://' : 'http://')
            . ($_SERVER['HTTP_HOST'] ?? '');

        $port = $https ? '/:443$/D' : '/:80$/D';

        if (strcasecmp(
            preg_replace($port, '', $origin),
            preg_replace($port, '', $_SERVER['HTTP_ORIGIN'])
        ) !== 0) {
            throw new RsvpRequestError('Origin not allowed', 403);
        }
    }

    configureAuthSession($https);

    if (!openExistingAuthSession()) {
        throw new RsvpRequestError('Authentication required', 401);
    }

    $userId = $_SESSION['user_id'] ?? null;

    if (!is_int($userId) || $userId < 1) {
        endAuthSession();
        throw new RsvpRequestError('Authentication required', 401);
    }

    return $userId;
}

// Validate event ID
function rsvpEventId(string $method): int
{
    if ($method === 'POST') {
        $type = explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0];

        if (strcasecmp(trim($type), 'application/json') !== 0) {
            throw new RsvpRequestError(
                'Content type must be application/json',
                415
            );
        }

        $input = json_decode(file_get_contents('php://input'));

        if ($_GET || !is_object($input)) {
            throw new RsvpRequestError('Invalid input', 400);
        }

        $data = get_object_vars($input);

        if (count($data) !== 1 ||
            !isset($data['event_id']) ||
            !is_int($data['event_id'])) {
            throw new RsvpRequestError('Invalid event ID', 400);
        }

        $id = $data['event_id'];

    } else {
        $value = $_GET['event_id'] ?? null;

        if (count($_GET) !== 1 ||
            !is_string($value) ||
            !ctype_digit($value)) {
            throw new RsvpRequestError('Invalid event ID', 400);
        }

        if (file_get_contents('php://input') !== '') {
            throw new RsvpRequestError('Invalid input', 400);
        }

        $id = (int) $value;
    }

    if ($id < 1 || $id > 2147483647) {
        throw new RsvpRequestError('Invalid event ID', 400);
    }

    return $id;
}

// Count joined participants
function participantCount(PDO $pdo, int $eventId): int
{
    $stmt = rsvpStatement(
        $pdo,
        "SELECT COUNT(*) FROM rsvps
         WHERE event_id = ? AND status = 'joined'",
        [$eventId]
    );

    return (int) $stmt->fetchColumn();
}

try {
    $method = $_SERVER['REQUEST_METHOD'];
    $https = requireAuthTransport();

    if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
        header('Allow: GET, POST, DELETE');
        respond(405, ['error' => 'Method not allowed']);
    }

    require dirname(__DIR__) . '/config.php';

    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    $userId = rsvpUser($https, $method);
    $eventId = rsvpEventId($method);

    // Start database transaction
    $pdo->beginTransaction();

    // Verify that the authenticated user still exists
    $account = rsvpStatement(
        $pdo,
        'SELECT user_id FROM users
         WHERE user_id = ? LOCK IN SHARE MODE',
        [$userId]
    )->fetchColumn();

    if (!$account) {
        endAuthSession();
        throw new RsvpRequestError('Authentication required', 401);
    }

    // Lock event row using the same locking strategy as events.php
    $lock = $method === 'GET'
        ? 'LOCK IN SHARE MODE'
        : 'FOR UPDATE';

    $event = rsvpStatement(
        $pdo,
        "SELECT event_id, event_date, max_slots
         FROM events WHERE event_id = ? $lock",
        [$eventId]
    )->fetch();

    if (!$event) {
        throw new RsvpRequestError('Event not found', 404);
    }

    // Retrieve current user's RSVP
    $rsvp = rsvpStatement(
        $pdo,
        'SELECT rsvp_id, status FROM rsvps
         WHERE event_id = ? AND user_id = ?',
        [$eventId, $userId]
    )->fetch();

    $maxSlots = (int) $event['max_slots'];
    $joined = participantCount($pdo, $eventId);

    switch ($method) {

        // Check current RSVP status
        case 'GET':

            $result = [
                'event_id' => $eventId,
                'rsvp_id' => $rsvp
                    ? (int) $rsvp['rsvp_id']
                    : null,
                'status' => $rsvp
                    ? $rsvp['status']
                    : 'not_joined',
                'max_slots' => $maxSlots,
                'participant_count' => $joined,
                'available_slots' => max(0, $maxSlots - $joined)
            ];

            $pdo->commit();
            respond(200, $result);

        // Join an event
        case 'POST':

            if ($event['event_date'] <= date('Y-m-d H:i:s')) {
                throw new RsvpRequestError(
                    'Event has already started or ended',
                    409
                );
            }

            if ($rsvp && $rsvp['status'] === 'joined') {
                throw new RsvpRequestError(
                    'You have already joined this event',
                    409
                );
            }

            if ($joined >= $maxSlots) {
                throw new RsvpRequestError('Event is full', 409);
            }

            if ($rsvp) {
                // Reactivate cancelled RSVP
                rsvpStatement(
                    $pdo,
                    "UPDATE rsvps
                     SET status = 'joined',
                         registered_at = CURRENT_TIMESTAMP
                     WHERE rsvp_id = ? AND user_id = ?",
                    [(int) $rsvp['rsvp_id'], $userId]
                );

                $rsvpId = (int) $rsvp['rsvp_id'];
                $responseStatus = 200;

            } else {
                // Create new RSVP
                rsvpStatement(
                    $pdo,
                    "INSERT INTO rsvps
                     (event_id, user_id, status)
                     VALUES (?, ?, 'joined')",
                    [$eventId, $userId]
                );

                $rsvpId = (int) $pdo->lastInsertId();
                $responseStatus = 201;
            }

            $joined = participantCount($pdo, $eventId);

            $pdo->commit();

            respond($responseStatus, [
                'message' => 'RSVP successful',
                'rsvp_id' => $rsvpId,
                'event_id' => $eventId,
                'status' => 'joined',
                'participant_count' => $joined,
                'available_slots' => max(0, $maxSlots - $joined)
            ]);

        // Cancel an RSVP
        case 'DELETE':

            if ($event['event_date'] <= date('Y-m-d H:i:s')) {
                throw new RsvpRequestError(
                    'Event has already started or ended',
                    409
                );
            }

            if (!$rsvp || $rsvp['status'] !== 'joined') {
                throw new RsvpRequestError(
                    'No active RSVP found',
                    404
                );
            }

            rsvpStatement(
                $pdo,
                "UPDATE rsvps SET status = 'cancelled'
                 WHERE event_id = ? AND user_id = ?",
                [$eventId, $userId]
            );

            $joined = participantCount($pdo, $eventId);

            $pdo->commit();

            respond(200, [
                'message' => 'RSVP cancelled successfully',
                'event_id' => $eventId,
                'status' => 'cancelled',
                'participant_count' => $joined,
                'available_slots' => max(0, $maxSlots - $joined)
            ]);
    }

} catch (Throwable $error) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($error instanceof RsvpRequestError) {
        respond($error->getCode(), [
            'error' => $error->getMessage()
        ]);
    }

    if ($error instanceof PDOException &&
        in_array(
            $error->errorInfo[1] ?? null,
            [1062, 1205, 1213, 1451, 1452],
            true
        )) {
        respond(409, ['error' => 'Conflicting database state']);
    }

    respond(500, ['error' => 'Internal server error']);
}
