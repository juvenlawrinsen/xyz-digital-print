<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

requireAdminUser();
$pdo = getPdo();
$errors = [];
$editingProduct = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrfOrAbort();

    $rawId = trim((string) ($_POST['id_produk'] ?? ''));
    $editId = $rawId !== '' ? parseStrictPositiveInt($rawId) : null;
    if ($rawId !== '' && $editId === null) {
        $errors['id_produk'] = 'ID produk tidak valid.';
    }

    $namaProduk = trim((string) ($_POST['nama_produk'] ?? ''));
    $kategori = trim((string) ($_POST['kategori'] ?? ''));
    $hargaDasar = parseStrictPositiveFloat($_POST['harga_dasar'] ?? null);
    $minimalOrder = parseStrictPositiveInt($_POST['minimal_order'] ?? null);
    $estimasiHari = parseStrictPositiveInt($_POST['estimasi_hari'] ?? null);
    $statusAktifRaw = trim((string) ($_POST['status_aktif'] ?? '1'));

    if ($namaProduk === '' || mb_strlen($namaProduk, 'UTF-8') > 100) {
        $errors['nama_produk'] = 'Nama produk wajib diisi (maksimal 100 karakter).';
    }
    if (!in_array($kategori, ['dimensi', 'merchandise_po'], true)) {
        $errors['kategori'] = 'Kategori produk harus dimensi atau merchandise_po.';
    }
    if ($hargaDasar === null || $hargaDasar <= 0 || $hargaDasar > 999999999) {
        $errors['harga_dasar'] = 'Harga dasar harus lebih besar dari 0.';
    }
    if ($minimalOrder === null || $minimalOrder < 1 || $minimalOrder > 100000) {
        $errors['minimal_order'] = 'Minimal order minimal 1.';
    }
    if ($estimasiHari === null || $estimasiHari < 1 || $estimasiHari > 365) {
        $errors['estimasi_hari'] = 'Estimasi hari pengerjaan minimal 1 hari.';
    }
    if (!in_array($statusAktifRaw, ['0', '1'], true)) {
        $errors['status_aktif'] = 'Status aktif tidak valid.';
    }

    if ($errors === []) {
        $statusAktif = (int) $statusAktifRaw;
        $hargaRounded = round((float) $hargaDasar, 2);

        if ($editId !== null) {
            $checkStmt = $pdo->prepare('SELECT id_produk FROM produk WHERE id_produk = ? LIMIT 1');
            $checkStmt->execute([$editId]);
            if ($checkStmt->fetch() === false) {
                renderHttpError(404, 'Produk Tidak Ditemukan', 'Produk yang akan diubah tidak ditemukan.');
            }

            $upd = $pdo->prepare(
                'UPDATE produk
                 SET nama_produk = ?, kategori = ?, harga_dasar = ?, minimal_order = ?, estimasi_hari = ?, status_aktif = ?
                 WHERE id_produk = ?'
            );
            $upd->execute([
                $namaProduk,
                $kategori,
                $hargaRounded,
                $minimalOrder,
                $estimasiHari,
                $statusAktif,
                $editId,
            ]);
            flashSet('success', 'Data produk berhasil diperbarui.');
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO produk (nama_produk, kategori, harga_dasar, minimal_order, estimasi_hari, status_aktif)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $namaProduk,
                $kategori,
                $hargaRounded,
                $minimalOrder,
                $estimasiHari,
                $statusAktif,
            ]);
            flashSet('success', 'Produk baru berhasil ditambahkan.');
        }

        redirectTo('admin/produk.php');
    }

    http_response_code(422);
    flashSet('error', 'Mohon periksa kembali data produk.');
    $editingProduct = [
        'id_produk' => $editId ?? '',
        'nama_produk' => $namaProduk,
        'kategori' => $kategori,
        'harga_dasar' => (string) ($_POST['harga_dasar'] ?? ''),
        'minimal_order' => (string) ($_POST['minimal_order'] ?? '1'),
        'estimasi_hari' => (string) ($_POST['estimasi_hari'] ?? '2'),
        'status_aktif' => $statusAktifRaw,
    ];
} elseif (isset($_GET['edit'])) {
    $editId = parseStrictPositiveInt($_GET['edit']);
    if ($editId !== null) {
        $editStmt = $pdo->prepare(
            'SELECT id_produk, nama_produk, kategori, harga_dasar, minimal_order, estimasi_hari, status_aktif
             FROM produk
             WHERE id_produk = ?
             LIMIT 1'
        );
        $editStmt->execute([$editId]);
        $row = $editStmt->fetch();
        if ($row !== false) {
            $editingProduct = $row;
        }
    }
}

$products = $pdo->query(
    'SELECT id_produk, nama_produk, kategori, harga_dasar, minimal_order, estimasi_hari, status_aktif
     FROM produk
     ORDER BY id_produk ASC'
)->fetchAll();

renderView('admin/produk.php', [
    'pageTitle' => 'Kelola Produk — Admin XYZ Digital Print',
    'activeNav' => 'admin_produk',
    'products' => $products,
    'editingProduct' => $editingProduct,
    'errors' => $errors,
]);
