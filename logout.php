<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

requirePostMethod();
requireCsrfOrAbort();

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $params['path'] ?? '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool) ($params['secure'] ?? false),
            'httponly' => (bool) ($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]
    );
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

redirectTo('index.php');
