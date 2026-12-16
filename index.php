<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$rawKategori = (string) ($_GET['kategori'] ?? 'semua');
$activeCategory = in_array($rawKategori, ['semua', 'dimensi', 'merchandise_po'], true)
    ? $rawKategori
    : 'semua';

$pdo = getPdo();
if ($activeCategory === 'semua') {
    $stmt = $pdo->prepare(
        'SELECT id_produk, nama_produk, kategori, harga_dasar, minimal_order, estimasi_hari, status_aktif
         FROM produk
         WHERE status_aktif = 1
         ORDER BY id_produk ASC'
    );
    $stmt->execute();
} else {
    $stmt = $pdo->prepare(
        'SELECT id_produk, nama_produk, kategori, harga_dasar, minimal_order, estimasi_hari, status_aktif
         FROM produk
         WHERE status_aktif = 1 AND kategori = ?
         ORDER BY id_produk ASC'
    );
    $stmt->execute([$activeCategory]);
}

$products = $stmt->fetchAll();

renderView('home.php', [
    'pageTitle' => 'Beranda — XYZ Digital Print',
    'activeNav' => $activeCategory === 'semua' ? 'beranda' : 'katalog',
    'products' => $products,
    'activeCategory' => $activeCategory,
]);
