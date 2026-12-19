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
requireAuthTransport();
try {
    require dirname(__DIR__) . '/config.php';
    $statement = $pdo->query('SELECT category_id, category_name, badge_color FROM categories ORDER BY category_id');
    respond(200, $statement->fetchAll());
} catch (Throwable $error) {
    respond(500, ['error' => 'Internal server error']);
}
