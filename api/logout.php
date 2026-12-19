<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/auth_session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Method not allowed']);
}

$https = requireAuthTransport();
if (isset($_SERVER['HTTP_ORIGIN'])) {
    $origin = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '');
    $defaultPort = $https ? '/:443$/D' : '/:80$/D';
    if (strcasecmp(preg_replace($defaultPort, '', $origin),
        preg_replace($defaultPort, '', $_SERVER['HTTP_ORIGIN'])) !== 0) {
        respond(403, ['error' => 'Origin not allowed']);
    }
}

$mediaType = explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0];
if (strtolower(trim($mediaType)) !== 'application/json') {
    respond(415, ['error' => 'Content type must be application/json']);
}

$body = json_decode(file_get_contents('php://input'));
if (!is_object($body) || get_object_vars($body) !== []) {
    respond(400, ['error' => 'Invalid input']);
}

try {
    configureAuthSession($https);
    if (openExistingAuthSession()) {
        endAuthSession();
    }
    respond(200, ['message' => 'Logout successful']);
} catch (Throwable $error) {
    respond(500, ['error' => 'Internal server error']);
}
