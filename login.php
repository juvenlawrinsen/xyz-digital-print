<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$existingUser = currentUser();
if ($existingUser !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    redirectTo($existingUser['role'] === 'admin' ? 'admin/index.php' : 'index.php');
}

$returnTo = sanitizeReturnTo((string) ($_GET['return_to'] ?? $_POST['return_to'] ?? ''));
$error = null;
$errors = [];
$old = ['email' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrfOrAbort();

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $old['email'] = $email;

    if ($email === '') {
        $errors['email'] = 'Email wajib diisi.';
    }
    if ($password === '') {
        $errors['password'] = 'Kata sandi wajib diisi.';
    }

    if ($errors === []) {
        $pdo = getPdo();
        $stmt = $pdo->prepare(
            'SELECT id_user, nama_lengkap, email, password_hash, role
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user !== false && password_verify($password, (string) $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['id_user'] = (int) $user['id_user'];
            $_SESSION['nama_lengkap'] = (string) $user['nama_lengkap'];
            $_SESSION['role'] = (string) $user['role'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            if ($user['role'] === 'admin') {
                redirectTo('admin/index.php');
            }
            if ($returnTo !== '') {
                redirectTo($returnTo);
            }
            redirectTo('index.php');
        }

        http_response_code(401);
        $error = 'Email atau kata sandi tidak valid.';
    } else {
        http_response_code(422);
        $error = 'Mohon lengkapi email dan kata sandi.';
    }
}

renderView('login.php', [
    'pageTitle' => 'Login — XYZ Digital Print',
    'activeNav' => 'beranda',
    'error' => $error,
    'errors' => $errors,
    'old' => $old,
    'returnTo' => $returnTo,
]);
