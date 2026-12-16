<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$user = requireAuthenticatedUser();
$kode = trim((string) ($_GET['kode'] ?? ''));

if ($kode === '') {
    renderHttpError(404, 'Nota Tidak Ditemukan', 'Kode pesanan tidak disertakan.');
}

$pdo = getPdo();
$stmt = $pdo->prepare(
    'SELECT
        p.id_pesanan,
        p.kode_pesanan,
        p.id_user,
        p.tanggal_pesan,
        u.nama_lengkap,
        pr.nama_produk,
        pr.kategori,
        d.panjang_cm,
        d.lebar_cm,
        d.jumlah,
        d.opsi_finishing,
        d.catatan_preflight,
        d.subtotal,
        p.total_harga,
        p.status_bayar,
        p.status_proofing,
        p.status_produksi,
        p.estimasi_selesai
     FROM pesanan p
     INNER JOIN users u ON u.id_user = p.id_user
     INNER JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
     INNER JOIN produk pr ON pr.id_produk = d.id_produk
     WHERE p.kode_pesanan = ?
     LIMIT 1'
);
$stmt->execute([$kode]);
$order = $stmt->fetch();

if ($order === false) {
    renderHttpError(404, 'Nota Tidak Ditemukan', 'Pesanan dengan kode tersebut tidak ditemukan.');
}

if ($user['role'] !== 'admin' && (int) $order['id_user'] !== (int) $user['id_user']) {
    renderHttpError(403, 'Akses Ditolak', 'Anda tidak memiliki izin untuk melihat nota pesanan ini.');
}

renderView('nota.php', [
    'pageTitle' => 'Nota Pesanan ' . (string) $order['kode_pesanan'] . ' — XYZ Digital Print',
    'activeNav' => 'pesanan_saya',
    'order' => $order,
]);
