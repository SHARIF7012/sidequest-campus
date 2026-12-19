<?php
declare(strict_types=1);

const AUTH_COOKIE = 'SideQuestCampus';

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function requireAuthTransport(): bool
{
    $https = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
    if (!$https && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        respond(403, ['error' => 'HTTPS required']);
    }
    return $https;
}

function configureAuthSession(bool $https): void
{
    set_error_handler(static function (int $severity, string $message): never {
        throw new ErrorException($message, 0, $severity);
    }, E_WARNING);
    session_name(AUTH_COOKIE);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_cookies', '1');
    ini_set('session.use_only_cookies', '1');
    session_cache_limiter(''); // Each endpoint sends Cache-Control: no-store.
    session_set_cookie_params([
        'path' => '/sidequest-campus/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $https,
    ]);
}

function endAuthSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE && (!session_unset() || !session_destroy())) {
        throw new RuntimeException('Session cleanup failed');
    }
    $params = session_get_cookie_params();
    unset($params['lifetime']);
    $params['expires'] = time() - 3600;
    // Strict mode may have queued a replacement for a stale cookie.
    header_remove('Set-Cookie');
    if (!setcookie(AUTH_COOKIE, '', $params)) {
        throw new RuntimeException('Cookie expiration failed');
    }
}

function openExistingAuthSession(): bool
{
    if (!isset($_COOKIE[AUTH_COOKIE])) {
        return false;
    }
    $cookie = $_COOKIE[AUTH_COOKIE];
    if (!is_string($cookie) || !preg_match('/^[a-zA-Z0-9,-]{1,256}$/D', $cookie)) {
        endAuthSession();
        return false;
    }
    if (!session_start()) {
        throw new RuntimeException('Session unavailable');
    }
    if (session_id() !== $cookie) {
        endAuthSession();
        return false;
    }
    return true;
}
