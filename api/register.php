<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function invalidInput(): never
{
    respond(400, ['error' => 'Invalid or missing input']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Method not allowed']);
}

$mediaType = explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0];
if (strtolower(trim($mediaType)) !== 'application/json') {
    respond(415, ['error' => 'Content type must be application/json']);
}

$input = json_decode(file_get_contents('php://input'));
if (!is_object($input)) {
    invalidInput();
}

foreach (['full_name', 'matric_no', 'email', 'password'] as $field) {
    if (!is_string($input->$field ?? null) || preg_match('/^\s*$/uD', $input->$field)) {
        invalidInput();
    }
}

function trimWhitespace(string $value): string
{
    return preg_replace('/^\s+|\s+$/uD', '', $value);
}

$fullName = trimWhitespace($input->full_name);
$matricNo = mb_strtoupper(trimWhitespace($input->matric_no), 'UTF-8');
$email = strtolower(trimWhitespace($input->email));
$password = $input->password;

if (mb_strlen($fullName, 'UTF-8') > 100
    || mb_strlen($matricNo, 'UTF-8') > 20
    || mb_strlen($email, 'UTF-8') > 100
    || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || mb_strlen($password, 'UTF-8') < 12
    || strlen($password) > 72
    || str_contains($password, "\0")) {
    invalidInput();
}

try {
    require dirname(__DIR__) . '/config.php';
    $statement = $pdo->prepare(
        'INSERT INTO users (full_name, matric_no, email, password_hash)
         VALUES (:full_name, :matric_no, :email, :password_hash)'
    );
    $statement->execute([
        'full_name' => $fullName,
        'matric_no' => $matricNo,
        'email' => $email,
        'password_hash' => password_hash($input->password, PASSWORD_DEFAULT),
    ]);
    respond(201, ['message' => 'Registration successful', 'user_id' => (int) $pdo->lastInsertId()]);
} catch (PDOException $error) {
    if (($error->errorInfo[1] ?? null) === 1062) {
        respond(409, ['error' => 'Email or matric number already registered']);
    }
    respond(500, ['error' => 'Database error']);
} catch (Throwable $error) {
    respond(500, ['error' => 'Database error']);
}
