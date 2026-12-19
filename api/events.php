<?php
declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('Asia/Kuala_Lumpur');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/event_request.php';
require __DIR__ . '/recap_files.php';

function exactDate($value, string $format): string
{
    if (!is_string($value) || str_contains($value, "\0") || substr($value, 0, 4) < '1000') {
        invalidEventInput();
    }
    $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
    if (!$date || $date->format($format) !== $value) {
        invalidEventInput();
    }
    return $value;
}

function validateMedia($value, bool $banner): void
{
    if ($value === null) {
        return;
    }
    if (!is_string($value) || $value === '' || mb_strlen($value, 'UTF-8') > 255
        || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
        invalidEventInput();
    }
    $path = parse_url($value, PHP_URL_PATH) ?? '';
    $relative = $banner && $path === $value && preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_./-]*$~D', $value);
    if (!$relative && (!filter_var($value, FILTER_VALIDATE_URL) || !is_string($path)
        || !in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), $banner ? ['http','https'] : ['https'], true)
        || parse_url($value, PHP_URL_USER) !== null)) {
        invalidEventInput();
    }
    do {
        $previous = $path;
        $path = rawurldecode($path);
    } while ($previous !== $path);
    if (preg_match('~(?:^|/)\.\.(?:/|$)|[\x00-\x1f\x7f\\\\]~', $path)) {
        invalidEventInput();
    }
}

function eventBody(): array
{
    $type = explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0];
    if (strcasecmp(trim($type), 'application/json') !== 0) {
        throw new EventRequestError('Content type must be application/json', 415);
    }
    $input = json_decode(file_get_contents('php://input'));
    if (!is_object($input)) {
        invalidEventInput();
    }
    $data = get_object_vars($input);
    $core = ['category_id','title','description','venue','event_date','max_slots'];
    if (array_diff($core, array_keys($data)) || array_diff(array_keys($data), $core, ['banner_img','recap_video_url'])) {
        invalidEventInput();
    }
    foreach (['category_id','max_slots'] as $key) {
        if (!is_int($data[$key]) || $data[$key] < 1 || $data[$key] > 2147483647) {
            invalidEventInput();
        }
    }
    foreach (['title','description','venue'] as $key) {
        $text = $data[$key];
        if (!is_string($text) || str_contains($text, "\0") || preg_match('/^\s*$/uD', $text)
            || ($key === 'description' ? strlen($text) > 65535 : mb_strlen($text, 'UTF-8') > 150)) {
            invalidEventInput();
        }
    }
    exactDate($data['event_date'], 'Y-m-d H:i:s');
    validateMedia($data['banner_img'] ?? null, true);
    validateMedia($data['recap_video_url'] ?? null, false);
    return $data;
}

function readEvents(PDO $pdo): never
{
    $conditions = [];
    $params = [];
    $detail = isset($_GET['id']);
    $direction = 'ASC';
    if ($detail) {
        if (count($_GET) !== 1) {
            invalidEventInput();
        }
        $conditions[] = 'e.event_id = ?';
        $params[] = queryId($_GET['id']);
    } else {
        if (array_diff(array_keys($_GET), ['category_id','date','available','search','scope'])) {
            invalidEventInput();
        }
        $scope = $_GET['scope'] ?? 'upcoming';
        if (!in_array($scope, ['upcoming','past','next48h','all'], true)) {
            invalidEventInput();
        }
        if ($scope !== 'all') {
            $now = new DateTimeImmutable();
            $conditions[] = $scope === 'past' ? 'e.event_date <= ?' : 'e.event_date > ?';
            $params[] = $now->format('Y-m-d H:i:s');
            if ($scope === 'past') {
                $direction = 'DESC';
            } elseif ($scope === 'next48h') {
                $conditions[] = 'e.event_date <= ?';
                $params[] = $now->modify('+48 hours')->format('Y-m-d H:i:s');
            }
        }
        if (isset($_GET['category_id'])) {
            $conditions[] = 'e.category_id = ?';
            $params[] = queryId($_GET['category_id']);
        }
        if (isset($_GET['date'])) {
            $date = exactDate($_GET['date'], 'Y-m-d');
            $conditions[] = 'e.event_date BETWEEN ? AND ?';
            $params[] = $date . ' 00:00:00';
            $params[] = $date . ' 23:59:59';
        }
        if (isset($_GET['available'])) {
            if (!in_array($_GET['available'], ['0','1'], true)) {
                invalidEventInput();
            }
            $conditions[] = $_GET['available'] === '1'
                ? 'e.max_slots > COALESCE(r.joined_count, 0)' : 'e.max_slots <= COALESCE(r.joined_count, 0)';
        }
        if (isset($_GET['search'])) {
            $term = $_GET['search'];
            if (!is_string($term) || !mb_check_encoding($term, 'UTF-8') || str_contains($term, "\0")
                || mb_strlen($term, 'UTF-8') > 150) {
                invalidEventInput();
            }
            $conditions[] = '(INSTR(e.title, ?) OR INSTR(e.description, ?) OR INSTR(e.venue, ?))';
            array_push($params, $term, $term, $term);
        }
    }
    $sql = "SELECT e.event_id, e.host_id, u.full_name AS host_name, e.category_id, c.category_name,
                   c.badge_color, e.title, e.description, e.venue, e.event_date, e.max_slots,
                   e.banner_img, e.recap_video_url, COALESCE(r.joined_count, 0) AS participant_count,
                   CAST(GREATEST(0, e.max_slots - COALESCE(r.joined_count, 0)) AS SIGNED) AS available_slots
            FROM events e JOIN users u ON u.user_id = e.host_id
            JOIN categories c ON c.category_id = e.category_id
            LEFT JOIN (SELECT event_id, COUNT(*) AS joined_count FROM rsvps
                       WHERE status = 'joined' GROUP BY event_id) r ON r.event_id = e.event_id";
    if ($conditions) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $stmt = $pdo->prepare($sql . " ORDER BY e.event_date $direction, e.event_id ASC");
    $stmt->execute($params);
    if ($detail) {
        $row = $stmt->fetch();
        if (!$row) {
            throw new EventRequestError('Event not found', 404);
        }
        respond(200, $row);
    }
    respond(200, $stmt->fetchAll());
}

function mutateEvent(PDO $pdo, string $method, bool $https): never
{
    $host = sessionHost($https);
    $id = null;
    if ($method === 'POST') {
        if ($_GET) {
            invalidEventInput();
        }
    } else {
        $id = queryId($_GET['id'] ?? null);
        if (count($_GET) !== 1) {
            invalidEventInput();
        }
    }
    $data = $method === 'DELETE' ? [] : eventBody();
    if ($method === 'DELETE' && file_get_contents('php://input') !== '') {
        invalidEventInput();
    }
    $pdo->beginTransaction();
    if (!runStatement($pdo, 'SELECT user_id FROM users WHERE user_id = ? LOCK IN SHARE MODE', [$host])->fetchColumn()) {
        endAuthSession();
        throw new EventRequestError('Authentication required', 401);
    }
    $event = [];
    if ($id !== null) {
        $event = runStatement($pdo, 'SELECT * FROM events WHERE event_id = ? FOR UPDATE', [$id])->fetch();
        if (!$event) {
            throw new EventRequestError('Event not found', 404);
        }
        if ((int) $event['host_id'] !== $host) {
            throw new EventRequestError('Forbidden', 403);
        }
    }
    if ($method === 'DELETE') {
        $paths = runStatement($pdo, 'SELECT image_path FROM event_recap_photos WHERE event_id = ?', [$id])
            ->fetchAll(PDO::FETCH_COLUMN);
        runStatement($pdo, 'DELETE FROM events WHERE event_id = ? AND host_id = ?', [$id, $host]);
        $pdo->commit();
        finishRecapDeletion($pdo, $paths);
    }
    if ($data['event_date'] <= date('Y-m-d H:i:s') && $data['event_date'] !== ($event['event_date'] ?? null)) {
        invalidEventInput();
    }
    if (!runStatement($pdo, 'SELECT category_id FROM categories WHERE category_id = ? LOCK IN SHARE MODE',
        [$data['category_id']])->fetchColumn()) {
        invalidEventInput();
    }
    foreach (['banner_img','recap_video_url'] as $field) {
        if (!array_key_exists($field, $data)) {
            $data[$field] = $event[$field] ?? null;
        }
    }
    $data['host_id'] = $host;
    if ($method === 'POST') {
        runStatement($pdo, 'INSERT INTO events (host_id, category_id, title, description, venue, event_date,
            max_slots, banner_img, recap_video_url) VALUES (:host_id, :category_id, :title, :description,
            :venue, :event_date, :max_slots, :banner_img, :recap_video_url)', $data);
        $created = (int) $pdo->lastInsertId();
        $pdo->commit();
        respond(201, ['message' => 'Event created successfully', 'event_id' => $created]);
    }
    // RSVP writers must lock the same event row before checking capacity or changing status.
    $joined = runStatement($pdo, "SELECT COUNT(*) FROM rsvps WHERE event_id = ? AND status = 'joined'", [$id]);
    if ($data['max_slots'] < (int) $joined->fetchColumn()) {
        throw new EventRequestError('Capacity below participant count', 409);
    }
    $data['event_id'] = $id;
    runStatement($pdo, 'UPDATE events SET category_id=:category_id, title=:title, description=:description,
        venue=:venue, event_date=:event_date, max_slots=:max_slots, banner_img=:banner_img,
        recap_video_url=:recap_video_url WHERE event_id=:event_id AND host_id=:host_id', $data);
    $pdo->commit();
    respond(200, ['message' => 'Event updated successfully']);
}

try {
    $method = $_SERVER['REQUEST_METHOD'];
    $https = requireAuthTransport();
    if (!in_array($method, ['GET','POST','PUT','DELETE'], true)) {
        header('Allow: GET, POST, PUT, DELETE');
        respond(405, ['error' => 'Method not allowed']);
    }
    require dirname(__DIR__) . '/config.php';
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    switch ($method) {
        case 'GET':
            readEvents($pdo);
        case 'POST':
        case 'PUT':
        case 'DELETE':
            mutateEvent($pdo, $method, $https);
    }
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($error instanceof EventRequestError) {
        respond($error->getCode(), ['error' => $error->getMessage()]);
    }
    if ($error instanceof PDOException && in_array($error->errorInfo[1] ?? null, [1205,1213,1451,1452], true)) {
        respond(409, ['error' => 'Conflicting database state']);
    }
    respond(500, ['error' => 'Internal server error']);
}
