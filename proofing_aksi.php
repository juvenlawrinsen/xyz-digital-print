<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

requirePostMethod();
$user = requireAuthenticatedUser('lacak.php');
requireCsrfOrAbort();

$idPesanan = parseStrictPositiveInt($_POST['id_pesanan'] ?? null);
$kodeInput = trim((string) ($_POST['kode_pesanan'] ?? ''));
$aksi = trim((string) ($_POST['aksi'] ?? ''));
$catatanRevisi = trim((string) ($_POST['catatan_revisi'] ?? ''));

if ($idPesanan === null && $kodeInput === '') {
    renderHttpError(400, 'Permintaan Tidak Valid', 'Identitas pesanan tidak ditemukan.');
}

$pdo = getPdo();
if ($idPesanan !== null) {
    $stmt = $pdo->prepare(
        'SELECT p.id_pesanan, p.kode_pesanan, p.id_user, p.status_proofing, d.file_proof
         FROM pesanan p
         INNER JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
         WHERE p.id_pesanan = ?
         LIMIT 1'
    );
    $stmt->execute([$idPesanan]);
} else {
    $stmt = $pdo->prepare(
        'SELECT p.id_pesanan, p.kode_pesanan, p.id_user, p.status_proofing, d.file_proof
         FROM pesanan p
         INNER JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
         WHERE p.kode_pesanan = ?
         LIMIT 1'
    );
    $stmt->execute([$kodeInput]);
}

$order = $stmt->fetch();
if ($order === false) {
    renderHttpError(404, 'Pesanan Tidak Ditemukan', 'Pesanan yang dimaksud tidak ditemukan.');
}

if ((int) $order['id_user'] !== (int) $user['id_user']) {
    renderHttpError(403, 'Akses Ditolak', 'Hanya pemilik pesanan yang dapat menyetujui atau meminta revisi pratinjau.');
}

if (!in_array($aksi, ['setujui', 'revisi'], true)) {
    renderHttpError(422, 'Aksi Tidak Valid', 'Pilih aksi persetujuan atau permintaan revisi yang valid.');
}

if ($aksi === 'revisi' && $catatanRevisi === '') {
    renderHttpError(422, 'Catatan Revisi Wajib Diisi', 'Mohon tuliskan catatan revisi sebelum mengirim permintaan revisi.');
}

if (empty($order['file_proof']) || $order['status_proofing'] === 'disetujui' || $order['status_proofing'] !== 'menunggu_acc') {
    renderHttpError(409, 'Pratinjau Terkunci', 'Pratinjau cetak sudah disetujui atau belum tersedia untuk ditindaklanjuti.');
}

try {
    $pdo->beginTransaction();

    $lockStmt = $pdo->prepare(
        'SELECT p.status_proofing, d.file_proof
         FROM pesanan p
         INNER JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
         WHERE p.id_pesanan = ?
         FOR UPDATE'
    );
    $lockStmt->execute([(int) $order['id_pesanan']]);
    $locked = $lockStmt->fetch();

    if ($locked === false || empty($locked['file_proof']) || $locked['status_proofing'] !== 'menunggu_acc') {
        $pdo->rollBack();
        renderHttpError(409, 'Pratinjau Terkunci', 'Status pratinjau sudah berubah atau telah disetujui sebelumnya.');
    }

    if ($aksi === 'setujui') {
        $upd = $pdo->prepare("UPDATE pesanan SET status_proofing = 'disetujui' WHERE id_pesanan = ?");
        $upd->execute([(int) $order['id_pesanan']]);

        $log = $pdo->prepare(
            "INSERT INTO riwayat_produksi (id_pesanan, tahap_status, keterangan)
             VALUES (?, 'proofing', 'Pelanggan menyetujui pratinjau cetak. Spesifikasi dikunci untuk produksi.')"
        );
        $log->execute([(int) $order['id_pesanan']]);

        $pdo->commit();
        flashSet('success', 'Pratinjau cetak disetujui. Spesifikasi pesanan kini terkunci untuk produksi.');
    } else {
        $upd = $pdo->prepare("UPDATE pesanan SET status_proofing = 'revisi' WHERE id_pesanan = ?");
        $upd->execute([(int) $order['id_pesanan']]);

        $note = 'Pelanggan meminta revisi pratinjau: ' . mb_substr($catatanRevisi, 0, 1000, 'UTF-8');
        $log = $pdo->prepare(
            "INSERT INTO riwayat_produksi (id_pesanan, tahap_status, keterangan)
             VALUES (?, 'proofing', ?)"
        );
        $log->execute([(int) $order['id_pesanan'], $note]);

        $pdo->commit();
        flashSet('warning', 'Permintaan revisi pratinjau telah dikirim ke operator.');
    }
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Proofing action error: ' . $ex->getMessage());
    renderHttpError(500, 'Gagal Memproses Pratinjau', 'Terjadi gangguan saat menyimpan keputusan pratinjau.');
}

redirectTo('lacak.php?kode=' . urlencode((string) $order['kode_pesanan']));
