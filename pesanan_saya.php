<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$user = requireAuthenticatedUser();
$pdo = getPdo();
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrfOrAbort();

    $idPesanan = parseStrictPositiveInt($_POST['id_pesanan'] ?? null);
    if ($idPesanan === null) {
        renderHttpError(400, 'Permintaan Tidak Valid', 'ID pesanan tidak valid.');
    }

    $orderStmt = $pdo->prepare(
        'SELECT id_pesanan, kode_pesanan, id_user, bukti_bayar, status_bayar, status_produksi
         FROM pesanan
         WHERE id_pesanan = ?
         LIMIT 1'
    );
    $orderStmt->execute([$idPesanan]);
    $targetOrder = $orderStmt->fetch();

    if ($targetOrder === false) {
        renderHttpError(404, 'Pesanan Tidak Ditemukan', 'Pesanan tidak ditemukan.');
    }
    if ((int) $targetOrder['id_user'] !== (int) $user['id_user']) {
        renderHttpError(403, 'Akses Ditolak', 'Anda tidak memiliki izin untuk mengubah pesanan ini.');
    }
    if ($targetOrder['status_bayar'] === 'lunas') {
        renderHttpError(409, 'Pembayaran Sudah Lunas', 'Bukti pembayaran tidak dapat diubah karena pembayaran sudah diverifikasi lunas.');
    }

    $buktiCheck = validateUploadedFile($_FILES['bukti_bayar'] ?? null, 'bukti', true);
    if (!$buktiCheck['ok']) {
        http_response_code(422);
        $errors[(string) $idPesanan] = $buktiCheck['error'];
        flashSet('error', $buktiCheck['error']);
    } else {
        $newFilename = null;
        try {
            $newFilename = storeValidatedUpload(
                $buktiCheck,
                'bukti',
                (string) $targetOrder['kode_pesanan']
            );

            $pdo->beginTransaction();
            $upd = $pdo->prepare(
                "UPDATE pesanan
                 SET bukti_bayar = ?, status_bayar = 'menunggu'
                 WHERE id_pesanan = ? AND id_user = ? AND status_bayar IN ('menunggu', 'ditolak')"
            );
            $upd->execute([$newFilename, $idPesanan, $user['id_user']]);

            if ($upd->rowCount() === 0) {
                $pdo->rollBack();
                deleteStoredUpload('bukti', $newFilename);
                renderHttpError(409, 'Pembayaran Sudah Lunas', 'Status pembayaran sudah berubah dan tidak dapat diperbarui.');
            }

            $log = $pdo->prepare(
                'INSERT INTO riwayat_produksi (id_pesanan, tahap_status, keterangan)
                 VALUES (?, ?, ?)'
            );
            $log->execute([
                $idPesanan,
                (string) $targetOrder['status_produksi'],
                'Pelanggan mengunggah ulang bukti pembayaran.',
            ]);
            $pdo->commit();

            $oldBukti = $targetOrder['bukti_bayar'];
            if (is_string($oldBukti) && $oldBukti !== '' && !str_starts_with($oldBukti, 'seed_')) {
                deleteStoredUpload('bukti', $oldBukti);
            }

            flashSet('success', 'Bukti pembayaran berhasil diunggah dan menunggu verifikasi admin.');
            redirectTo('pesanan_saya.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            deleteStoredUpload('bukti', $newFilename);
            error_log('Re-upload bukti error: ' . $ex->getMessage());
            renderHttpError(500, 'Gagal Mengunggah Bukti', 'Terjadi gangguan saat menyimpan bukti pembayaran.');
        }
    }
}

$listStmt = $pdo->prepare(
    'SELECT
        p.id_pesanan,
        p.kode_pesanan,
        p.total_harga,
        p.bukti_bayar,
        p.status_bayar,
        p.status_proofing,
        p.status_produksi,
        p.estimasi_selesai,
        p.tanggal_pesan,
        pr.nama_produk,
        pr.kategori,
        d.panjang_cm,
        d.lebar_cm,
        d.jumlah,
        d.opsi_finishing
     FROM pesanan p
     INNER JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
     INNER JOIN produk pr ON pr.id_produk = d.id_produk
     WHERE p.id_user = ?
     ORDER BY p.tanggal_pesan DESC, p.id_pesanan DESC'
);
$listStmt->execute([$user['id_user']]);
$orders = $listStmt->fetchAll();

renderView('pesanan_saya.php', [
    'pageTitle' => 'Pesanan Saya — XYZ Digital Print',
    'activeNav' => 'pesanan_saya',
    'orders' => $orders,
    'errors' => $errors,
]);
