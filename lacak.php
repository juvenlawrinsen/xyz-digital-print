<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$searchKode = trim((string) ($_GET['kode'] ?? ''));
$order = null;
$timeline = [];
$isOwner = false;
$notFound = false;

if ($searchKode !== '') {
    $pdo = getPdo();
    // Public non-PII projection only: excludes email, no_telepon, nama_lengkap, bukti_bayar, file_desain.
    $stmt = $pdo->prepare(
        'SELECT
            p.id_pesanan,
            p.kode_pesanan,
            p.id_user,
            pr.nama_produk,
            pr.kategori,
            d.panjang_cm,
            d.lebar_cm,
            d.jumlah,
            d.opsi_finishing,
            d.file_proof,
            d.catatan_preflight,
            p.total_harga,
            p.status_bayar,
            p.status_proofing,
            p.status_produksi,
            p.estimasi_selesai,
            p.tanggal_pesan
         FROM pesanan p
         INNER JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
         INNER JOIN produk pr ON pr.id_produk = d.id_produk
         WHERE p.kode_pesanan = ?
         LIMIT 1'
    );
    $stmt->execute([$searchKode]);
    $row = $stmt->fetch();

    if ($row === false) {
        $notFound = true;
    } else {
        $order = $row;
        $user = currentUser();
        $isOwner = $user !== null && (int) $user['id_user'] === (int) $order['id_user'];

        $tlStmt = $pdo->prepare(
            'SELECT tahap_status, keterangan, waktu_update
             FROM riwayat_produksi
             WHERE id_pesanan = ?
             ORDER BY waktu_update DESC, id_riwayat DESC'
        );
        $tlStmt->execute([(int) $order['id_pesanan']]);
        $timeline = $tlStmt->fetchAll();
    }
}

renderView('lacak.php', [
    'pageTitle' => 'Lacak Pesanan — XYZ Digital Print',
    'activeNav' => 'lacak',
    'searchKode' => $searchKode,
    'order' => $order,
    'timeline' => $timeline,
    'isOwner' => $isOwner,
    'notFound' => $notFound,
]);
