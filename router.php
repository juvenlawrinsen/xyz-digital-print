<?php
declare(strict_types=1);

// Development router for `php -S 127.0.0.1:8000 router.php`.
// Normalizes dot/repeated-slash segments and blocks direct access to uploads/, config/,
// tests/, includes/, views/, dotfiles, and internal root files.

function sendRouterError(int $status, string $message): bool
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $message;
    return true;
}

function isBlockedRouterPath(string $normalizedPath): bool
{
    $blockedPrefixes = [
        '/uploads',
        '/config',
        '/tests',
        '/includes',
        '/views',
        '/.git',
    ];

    foreach ($blockedPrefixes as $prefix) {
        if ($normalizedPath === $prefix || str_starts_with($normalizedPath, $prefix . '/')) {
            return true;
        }
    }

    $blockedExact = [
        '/database.sql',
        '/README.md',
        '/router.php',
        '/.htaccess',
    ];

    if (in_array($normalizedPath, $blockedExact, true)) {
        return true;
    }

    foreach (explode('/', ltrim($normalizedPath, '/')) as $segment) {
        if ($segment !== '' && str_starts_with($segment, '.')) {
            return true;
        }
    }

    return false;
}

$rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$qPos = strpos($rawUri, '?');
$uriPath = $qPos === false ? $rawUri : substr($rawUri, 0, $qPos);
if ($uriPath === '') {
    $uriPath = '/';
}

$decodedPath = rawurldecode($uriPath);
if (str_contains($decodedPath, "\0") || str_contains($decodedPath, '\\')) {
    return sendRouterError(403, '403 Forbidden');
}

$segments = [];
foreach (explode('/', $decodedPath) as $segment) {
    if ($segment === '' || $segment === '.') {
        continue;
    }
    if ($segment === '..' || str_starts_with($segment, '.')) {
        return sendRouterError(403, '403 Forbidden');
    }
    $segments[] = $segment;
}

$normalized = '/' . implode('/', $segments);

if (isBlockedRouterPath($normalized)) {
    return sendRouterError(403, '403 Forbidden');
}

if ($normalized === '/') {
    require __DIR__ . '/index.php';
    return true;
}

$rootReal = realpath(__DIR__);
$candidate = $rootReal !== false ? realpath($rootReal . $normalized) : false;

if ($candidate !== false && $rootReal !== false) {
    if ($candidate !== $rootReal && !str_starts_with($candidate, $rootReal . DIRECTORY_SEPARATOR)) {
        return sendRouterError(403, '403 Forbidden');
    }

    $relNormalized = $candidate === $rootReal
        ? '/'
        : '/' . str_replace('\\', '/', substr($candidate, strlen($rootReal) + 1));

    if (isBlockedRouterPath($relNormalized)) {
        return sendRouterError(403, '403 Forbidden');
    }

    if (is_dir($candidate)) {
        $indexCandidate = $candidate . DIRECTORY_SEPARATOR . 'index.php';
        if (is_file($indexCandidate)) {
            return false;
        }
    } elseif (is_file($candidate)) {
        return false;
    }
}

return sendRouterError(404, '404 Not Found');
