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
$unauthenticated = ['authenticated' => false, 'error' => 'Authentication required'];
try {
    configureAuthSession($https);
    if (!openExistingAuthSession()) {
        respond(401, $unauthenticated);
    }
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) || $userId < 1) {
        endAuthSession();
        respond(401, $unauthenticated);
    }

    require dirname(__DIR__) . '/config.php';
    $statement = $pdo->prepare('SELECT user_id, full_name, matric_no, email FROM users WHERE user_id = ?');
    $statement->execute([$userId]);
    $user = $statement->fetch();
    if (!$user) {
        endAuthSession();
        respond(401, $unauthenticated);
    }
    $user['user_id'] = (int) $user['user_id'];
    if (!session_write_close()) {
        throw new RuntimeException('Session close failed');
    }
    respond(200, ['authenticated' => true, 'user' => $user]);
} catch (Throwable $error) {
    respond(500, ['error' => 'Internal server error']);
}
