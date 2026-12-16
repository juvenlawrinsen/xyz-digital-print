<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

if (currentUser() !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    redirectTo('index.php');
}

$error = null;
$errors = [];
$old = [
    'nama_lengkap' => '',
    'email' => '',
    'no_telepon' => '',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrfOrAbort();

    $nama = trim((string) ($_POST['nama_lengkap'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $telepon = trim((string) ($_POST['no_telepon'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    $old = [
        'nama_lengkap' => $nama,
        'email' => $email,
        'no_telepon' => $telepon,
    ];

    if ($nama === '' || mb_strlen($nama, 'UTF-8') > 100) {
        $errors['nama_lengkap'] = 'Nama lengkap wajib diisi (maksimal 100 karakter).';
    }
    if ($email === '' || mb_strlen($email, 'UTF-8') > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Masukkan alamat email yang valid (maksimal 100 karakter).';
    }
    if ($telepon === '' || mb_strlen($telepon, 'UTF-8') > 20 || preg_match('/^[0-9+\-\s]{6,20}$/', $telepon) !== 1) {
        $errors['no_telepon'] = 'Nomor telepon wajib diisi (6–20 karakter angka).';
    }
    if (mb_strlen($password, 'UTF-8') < 6) {
        $errors['password'] = 'Kata sandi minimal 6 karakter.';
    }
    if ($password !== $passwordConfirm) {
        $errors['password_confirm'] = 'Konfirmasi kata sandi tidak cocok.';
    }

    if ($errors === []) {
        $pdo = getPdo();
        $checkStmt = $pdo->prepare('SELECT id_user FROM users WHERE email = ? LIMIT 1');
        $checkStmt->execute([$email]);
        if ($checkStmt->fetch() !== false) {
            $errors['email'] = 'Email sudah terdaftar. Silakan gunakan email lain atau login.';
        }
    }

    if ($errors === []) {
        $pdo = getPdo();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $insertStmt = $pdo->prepare(
            "INSERT INTO users (nama_lengkap, email, password_hash, no_telepon, role)
             VALUES (?, ?, ?, ?, 'pelanggan')"
        );
        $insertStmt->execute([$nama, $email, $hash, $telepon]);

        flashSet('success', 'Registrasi berhasil. Silakan login dengan akun Anda.');
        redirectTo('login.php');
    }

    http_response_code(422);
    $error = 'Mohon periksa kembali data pendaftaran Anda.';
}

renderView('register.php', [
    'pageTitle' => 'Daftar Akun — XYZ Digital Print',
    'activeNav' => 'beranda',
    'error' => $error,
    'errors' => $errors,
    'old' => $old,
]);
