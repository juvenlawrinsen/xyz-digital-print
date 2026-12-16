<?php
declare(strict_types=1);

require_once __DIR__ . '/pricing.php';
require_once __DIR__ . '/upload.php';

function envValue(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val !== false) {
        return (string) $val;
    }
    if (isset($_ENV[$key])) {
        return (string) $_ENV[$key];
    }
    if (isset($_SERVER[$key])) {
        return (string) $_SERVER[$key];
    }
    return $default;
}

function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    return false;
}

function appBasePath(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $rootDir = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
    $scriptFile = str_replace('\\', '/', realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: '');
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));

    if ($scriptFile !== '' && str_starts_with($scriptFile, $rootDir . '/')) {
        $relScript = substr($scriptFile, strlen($rootDir));
        if ($scriptName !== '' && str_ends_with($scriptName, $relScript)) {
            $prefix = substr($scriptName, 0, strlen($scriptName) - strlen($relScript));
            $cached = rtrim($prefix, '/');
            return $cached;
        }
    }

    $cached = '';
    return $cached;
}

function appUrl(string $path = ''): string
{
    $base = appBasePath();
    $trimmed = ltrim($path, '/');
    if ($trimmed === '') {
        return $base === '' ? '/' : $base . '/';
    }
    return ($base === '' ? '' : $base) . '/' . $trimmed;
}

function initSession(): void
{
    if (PHP_SAPI === 'cli' && session_status() === PHP_SESSION_NONE) {
        return;
    }
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        $cookiePath = appBasePath();
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $cookiePath === '' ? '/' : $cookiePath . '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => isHttpsRequest(),
        ]);
        session_start();
    }
}

function sendSecurityHeaders(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header(
        "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'"
    );
}

function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatRp(float|int|string $amount): string
{
    return 'Rp' . number_format((float) $amount, 0, ',', '.');
}

function csrfToken(): string
{
    initSession();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifyCsrfToken(?string $token): bool
{
    initSession();
    if (!is_string($token) || $token === '') {
        return false;
    }
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($expected) || $expected === '') {
        return false;
    }
    return hash_equals($expected, $token);
}

function requireCsrfOrAbort(): void
{
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;
    if (!verifyCsrfToken($token)) {
        renderHttpError(403, 'Permintaan Ditolak (CSRF)', 'Token keamanan tidak valid atau sesi telah kedaluwarsa. Silakan muat ulang halaman dan coba lagi.');
    }
}

function currentUser(): ?array
{
    initSession();
    if (
        empty($_SESSION['id_user']) ||
        empty($_SESSION['nama_lengkap']) ||
        empty($_SESSION['role'])
    ) {
        return null;
    }
    $role = (string) $_SESSION['role'];
    if ($role !== 'pelanggan' && $role !== 'admin') {
        return null;
    }
    return [
        'id_user' => (int) $_SESSION['id_user'],
        'nama_lengkap' => (string) $_SESSION['nama_lengkap'],
        'role' => $role,
    ];
}

function flashSet(string $type, string $message): void
{
    initSession();
    $_SESSION['_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function flashGet(): ?array
{
    initSession();
    if (empty($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return [
        'type' => (string) ($flash['type'] ?? 'warning'),
        'message' => (string) ($flash['message'] ?? ''),
    ];
}

function getPdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = envValue('DB_HOST', '127.0.0.1');
    $port = envValue('DB_PORT', '3306');
    $dbName = envValue('DB_NAME', 'xyz_digital_print');
    $user = envValue('DB_USER', 'root');
    $pass = envValue('DB_PASS', '');
    $socket = envValue('DB_SOCKET', '');

    $dsn = $socket !== ''
        ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, $dbName)
        : sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbName);

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (PDOException $ex) {
        error_log('XYZ Digital Print DB connection failed: ' . $ex->getCode());
        renderHttpError(
            503,
            'Layanan Basis Data Tidak Tersedia',
            'Sistem sedang tidak dapat terhubung ke basis data. Silakan coba beberapa saat lagi.'
        );
    }
}

function redirectTo(string $relativePath, int $status = 302): never
{
    header('Location: ' . appUrl($relativePath), true, $status);
    exit;
}

function sanitizeReturnTo(?string $raw): string
{
    if (!is_string($raw)) {
        return '';
    }
    $trimmed = trim($raw);
    if ($trimmed === '' || str_contains($trimmed, "\r") || str_contains($trimmed, "\n")) {
        return '';
    }
    if (str_starts_with($trimmed, '//') || str_contains($trimmed, '://') || str_contains($trimmed, '\\')) {
        return '';
    }
    $trimmed = ltrim($trimmed, '/');
    $parts = parse_url($trimmed);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
        return '';
    }
    $path = $parts['path'] ?? '';
    if ($path !== 'pesan.php' && $path !== 'lacak.php') {
        return '';
    }
    $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
    return $path . $query;
}

function requireAuthenticatedUser(?string $returnTo = null): array
{
    $user = currentUser();
    if ($user !== null) {
        return $user;
    }
    $safeReturn = sanitizeReturnTo($returnTo);
    $target = $safeReturn !== '' ? 'login.php?return_to=' . urlencode($safeReturn) : 'login.php';
    flashSet('warning', 'Silakan login terlebih dahulu untuk melanjutkan.');
    redirectTo($target);
}

function requireAdminUser(): array
{
    $user = currentUser();
    if ($user === null) {
        flashSet('warning', 'Silakan login sebagai admin untuk mengakses halaman ini.');
        redirectTo('login.php');
    }
    if ($user['role'] !== 'admin') {
        renderHttpError(403, 'Akses Ditolak', 'Halaman ini hanya dapat diakses oleh operator/admin.');
    }
    return $user;
}

function requirePostMethod(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        renderHttpError(405, 'Metode Tidak Diizinkan', 'Endpoint ini hanya menerima permintaan POST.');
    }
}

function renderHttpError(int $statusCode, string $title, string $message): never
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        . e($title)
        . ' — XYZ Digital Print</title></head><body style="font-family:system-ui,-apple-system,sans-serif;background:#F6F7F9;color:#181C24;margin:0;padding:32px;">'
        . '<main style="max-width:640px;margin:40px auto;background:#fff;border:1px solid #D9DEE5;border-radius:6px;padding:24px;">'
        . '<h1 style="margin:0 0 12px;font-size:20px;">' . e($title) . '</h1>'
        . '<p style="margin:0 0 16px;color:#5A6475;line-height:1.5;">' . e($message) . '</p>'
        . '<a href="' . e(appUrl('index.php')) . '" style="color:#1B4D7E;font-weight:600;text-decoration:none;">Kembali ke Beranda</a>'
        . '</main></body></html>';
    exit;
}

function resolveViewsDir(): string
{
    $override = envValue('XYZ_VIEWS_DIR', '');
    if ($override !== '' && is_dir($override)) {
        return rtrim($override, '/\\');
    }
    return dirname(__DIR__) . '/views';
}

function renderView(string $viewRelPath, array $viewData = []): void
{
    $viewsDir = resolveViewsDir();
    $viewFile = $viewsDir . '/' . ltrim($viewRelPath, '/');
    if (!is_file($viewFile)) {
        renderHttpError(500, 'Template Tidak Ditemukan', 'Tampilan halaman belum tersedia.');
    }

    if (!array_key_exists('basePath', $viewData)) {
        $viewData['basePath'] = str_starts_with(ltrim($viewRelPath, '/'), 'admin/') ? '../' : '';
    }

    extract($viewData, EXTR_SKIP);
    require $viewFile;
}

function getBankTransferInfo(): array
{
    $bank = envValue('XYZ_BANK_NAME', '');
    $account = envValue('XYZ_BANK_ACCOUNT', '');
    $holder = envValue('XYZ_BANK_HOLDER', '');
    $isPlaceholder = ($bank === '' || $account === '' || $holder === '');

    return [
        'bank' => $bank !== '' ? $bank : 'Bank BCA (Contoh / Placeholder)',
        'accountNumber' => $account !== '' ? $account : '1234-5678-90 (Placeholder)',
        'accountHolder' => $holder !== '' ? $holder : 'XYZ Digital Print (Placeholder)',
        'isPlaceholder' => $isPlaceholder,
    ];
}

function escapeLike(string $value): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}

initSession();
sendSecurityHeaders();
