<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_session.php';

function servePersonalEvents(bool $byRsvp): never
{
    ini_set('display_errors', '0');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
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
        require dirname(__DIR__) . '/config.php';
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $account = $pdo->prepare('SELECT user_id FROM users WHERE user_id = ?');
        if (!is_int($userId) || $userId < 1) {
            endAuthSession();
            respond(401, ['error' => 'Authentication required']);
        }
        $account->execute([$userId]);
        if (!$account->fetchColumn()) {
            endAuthSession();
            respond(401, ['error' => 'Authentication required']);
        }
        if (!session_write_close()) {
            throw new RuntimeException('Session close failed');
        }

        $status = $_GET['status'] ?? 'joined';
        if (array_diff(array_keys($_GET), $byRsvp ? ['status'] : [])
            || !in_array($status, ['joined', 'cancelled'], true)
            || file_get_contents('php://input') !== '') {
            respond(400, ['error' => 'Invalid input']);
        }

        $sql = 'SELECT e.event_id, e.host_id, u.full_name AS host_name, e.category_id,
                       c.category_name, c.badge_color, e.title, e.description, e.venue, e.event_date,
                       e.max_slots, e.banner_img, e.recap_video_url,
                       COALESCE(p.joined_count, 0) AS participant_count,
                       CAST(GREATEST(0, e.max_slots - COALESCE(p.joined_count, 0)) AS SIGNED) AS available_slots';
        if ($byRsvp) {
            $sql .= ', mine.status';
        }
        $sql .= " FROM events e JOIN users u ON u.user_id = e.host_id
                  JOIN categories c ON c.category_id = e.category_id
                  LEFT JOIN (SELECT event_id, COUNT(*) AS joined_count FROM rsvps
                             WHERE status = 'joined' GROUP BY event_id) p ON p.event_id = e.event_id";
        if ($byRsvp) {
            $sql .= ' JOIN rsvps mine ON mine.event_id = e.event_id WHERE mine.user_id = ? AND mine.status = ?';
            $params = [$userId, $status];
        } else {
            $sql .= ' WHERE e.host_id = ?';
            $params = [$userId];
        }
        $statement = $pdo->prepare($sql . ' ORDER BY e.event_date ASC, e.event_id ASC');
        $statement->execute($params);
        respond(200, $statement->fetchAll());
    } catch (Throwable $error) {
        respond(500, ['error' => 'Internal server error']);
    }
}
