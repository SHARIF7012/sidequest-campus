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

$mediaType = explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0];
if (strtolower(trim($mediaType)) !== 'application/json') {
    respond(415, ['error' => 'Content type must be application/json']);
}

$input = json_decode(file_get_contents('php://input'));
if (!is_string($input->email ?? null) || !is_string($input->password ?? null)) {
    respond(400, ['error' => 'Invalid or missing input']);
}

$loginEmail = strtolower(preg_replace('/^\s+|\s+$/uD', '', $input->email));
$loginPassword = $input->password;
if (mb_strlen($loginEmail, 'UTF-8') > 100
    || !filter_var($loginEmail, FILTER_VALIDATE_EMAIL)
    || preg_match('/^\s*$/uD', $loginPassword)
    || strlen($loginPassword) > 72
    || str_contains($loginPassword, "\0")) {
    respond(400, ['error' => 'Invalid or missing input']);
}

try {
    require dirname(__DIR__) . '/config.php';
    $statement = $pdo->prepare(
        'SELECT user_id, full_name, matric_no, email, password_hash FROM users WHERE email = :email'
    );
    $statement->execute(['email' => $loginEmail]);
    $user = $statement->fetch();
    if (!$user || !password_verify($loginPassword, $user['password_hash'])) {
        respond(401, ['error' => 'Invalid email or password']);
    }

    unset($user['password_hash']);
    $user['user_id'] = (int) $user['user_id'];

    configureAuthSession($https);
    if (!session_start() || !session_regenerate_id(true)) {
        respond(500, ['error' => 'Internal server error']);
    }
    $_SESSION = $user;
    if (!session_write_close()) {
        respond(500, ['error' => 'Internal server error']);
    }
    restore_error_handler();
    respond(200, ['message' => 'Login successful', 'user' => $user]);
} catch (Throwable $error) {
    respond(500, ['error' => 'Internal server error']);
}
