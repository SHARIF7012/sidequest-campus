<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_session.php';

// Controlled request errors unwind any open transaction before sending JSON.
class EventRequestError extends RuntimeException {}

function invalidEventInput(): never
{
    throw new EventRequestError('Invalid input', 400);
}

function queryId($value): int
{
    if (!is_string($value) || !ctype_digit($value) || (int) $value < 1 || (int) $value > 2147483647) {
        invalidEventInput();
    }
    return (int) $value;
}

function sessionHost(bool $https): int
{
    if (isset($_SERVER['HTTP_ORIGIN'])) {
        $origin = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '');
        $port = $https ? '/:443$/D' : '/:80$/D';
        if (strcasecmp(preg_replace($port, '', $origin), preg_replace($port, '', $_SERVER['HTTP_ORIGIN'])) !== 0) {
            throw new EventRequestError('Origin not allowed', 403);
        }
    }
    configureAuthSession($https);
    if (!openExistingAuthSession()) {
        throw new EventRequestError('Authentication required', 401);
    }
    $host = $_SESSION['user_id'] ?? null;
    if (!is_int($host) || $host < 1) {
        endAuthSession();
        throw new EventRequestError('Authentication required', 401);
    }
    return $host;
}

function runStatement(PDO $pdo, string $sql, array $params): PDOStatement
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement;
}
