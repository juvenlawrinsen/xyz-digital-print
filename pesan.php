<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$pdo = getPdo();
$stmt = $pdo->prepare(
    'SELECT id_produk, nama_produk, kategori, harga_dasar, minimal_order, estimasi_hari, status_aktif
     FROM produk
     WHERE status_aktif = 1
     ORDER BY id_produk ASC'
);
$stmt->execute();
$products = $stmt->fetchAll();

$requestedId = parseStrictPositiveInt($_GET['id'] ?? null);
$selectedProduct = null;
if ($requestedId !== null) {
    foreach ($products as $product) {
        if ((int) $product['id_produk'] === $requestedId) {
            $selectedProduct = $product;
            break;
        }
    }
}
if ($selectedProduct === null && $products !== []) {
    $selectedProduct = $products[0];
}

$formErrors = [];
$oldInput = [];
if (!empty($_SESSION['_pesan_errors']) && is_array($_SESSION['_pesan_errors'])) {
    $formErrors = $_SESSION['_pesan_errors'];
    unset($_SESSION['_pesan_errors']);
}
if (!empty($_SESSION['_pesan_old']) && is_array($_SESSION['_pesan_old'])) {
    $oldInput = $_SESSION['_pesan_old'];
    unset($_SESSION['_pesan_old']);
}

renderView('pesan.php', [
    'pageTitle' => 'Pesan Cetak & Pre-Order — XYZ Digital Print',
    'activeNav' => 'pesan',
    'products' => $products,
    'selectedProduct' => $selectedProduct,
    'bankInfo' => getBankTransferInfo(),
    'formErrors' => $formErrors,
    'oldInput' => $oldInput,
    'canSubmit' => currentUser() !== null,
]);
