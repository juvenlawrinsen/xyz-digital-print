<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

requirePostMethod();
$user = requireAuthenticatedUser('pesan.php');
requireCsrfOrAbort();

$pdo = getPdo();
$prodStmt = $pdo->prepare(
    'SELECT id_produk, nama_produk, kategori, harga_dasar, minimal_order, estimasi_hari, status_aktif
     FROM produk
     WHERE status_aktif = 1
     ORDER BY id_produk ASC'
);
$prodStmt->execute();
$products = $prodStmt->fetchAll();

$requestedId = parseStrictPositiveInt($_POST['id_produk'] ?? null);
$selectedProduct = null;
if ($requestedId !== null) {
    foreach ($products as $product) {
        if ((int) $product['id_produk'] === $requestedId) {
            $selectedProduct = $product;
            break;
        }
    }
}

$oldInput = [
    'id_produk' => (string) ($_POST['id_produk'] ?? ''),
    'panjang_cm' => (string) ($_POST['panjang_cm'] ?? ''),
    'lebar_cm' => (string) ($_POST['lebar_cm'] ?? ''),
    'jumlah' => (string) ($_POST['jumlah'] ?? ''),
    'opsi_finishing' => (string) ($_POST['opsi_finishing'] ?? ''),
    'konfirmasi_preflight' => (string) ($_POST['konfirmasi_preflight'] ?? ''),
];

$formErrors = [];
$pricing = ['ok' => false, 'errors' => []];

if ($selectedProduct === null) {
    $formErrors['id_produk'] = 'Produk tidak ditemukan atau sedang tidak aktif.';
} else {
    $pricing = calculateOrderPricing($selectedProduct, $_POST);
    if (!$pricing['ok']) {
        $formErrors = array_merge($formErrors, $pricing['errors']);
    }
}

$desainCheck = validateUploadedFile($_FILES['file_desain'] ?? null, 'desain', true);
if (!$desainCheck['ok']) {
    $formErrors['file_desain'] = $desainCheck['error'];
}

$buktiCheck = validateUploadedFile($_FILES['bukti_bayar'] ?? null, 'bukti', false);
if (!$buktiCheck['ok']) {
    $formErrors['bukti_bayar'] = $buktiCheck['error'];
}

$preflight = null;
if ($selectedProduct !== null && $pricing['ok'] && $desainCheck['ok']) {
    $preflight = evaluateDesignPreflight(
        (string) $selectedProduct['kategori'],
        (string) $desainCheck['mime'],
        (string) $desainCheck['tmp_path'],
        $pricing['panjang_cm'] !== null ? (float) $pricing['panjang_cm'] : null,
        $pricing['lebar_cm'] !== null ? (float) $pricing['lebar_cm'] : null
    );

    if ($preflight['status'] === 'ERROR') {
        $formErrors['file_desain'] = $preflight['catatan'];
    } elseif ($preflight['requires_ack'] && (string) ($_POST['konfirmasi_preflight'] ?? '') !== '1') {
        $formErrors['konfirmasi_preflight'] = 'Centang persetujuan peringatan kualitas file sebelum melanjutkan checkout.';
    }
}

if ($formErrors !== [] || $selectedProduct === null || !$pricing['ok'] || !$desainCheck['ok'] || $preflight === null) {
    http_response_code(422);
    flashSet('error', 'Mohon periksa kembali spesifikasi pesanan dan berkas yang diunggah.');
    renderView('pesan.php', [
        'pageTitle' => 'Pesan Cetak & Pre-Order — XYZ Digital Print',
        'activeNav' => 'pesan',
        'products' => $products,
        'selectedProduct' => $selectedProduct ?? ($products[0] ?? null),
        'bankInfo' => getBankTransferInfo(),
        'formErrors' => $formErrors,
        'oldInput' => $oldInput,
        'canSubmit' => true,
    ]);
    exit;
}

$ym = date('Ym');
$prefixLike = "XYZ-{$ym}-%";
$kodePesanan = '';
$movedDesain = null;
$movedBukti = null;
$maxAttempts = 5;

for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
    $movedDesain = null;
    $movedBukti = null;

    try {
        $pdo->beginTransaction();

        $seqStmt = $pdo->prepare(
            "SELECT MAX(CAST(SUBSTRING_INDEX(kode_pesanan, '-', -1) AS UNSIGNED)) AS max_seq
             FROM pesanan
             WHERE kode_pesanan LIKE ?
             FOR UPDATE"
        );
        $seqStmt->execute([$prefixLike]);
        $seqRow = $seqStmt->fetch();
        $nextSeq = ((int) ($seqRow['max_seq'] ?? 0)) + 1;
        $kodePesanan = sprintf('XYZ-%s-%03d', $ym, $nextSeq);

        $queueStmt = $pdo->query(
            "SELECT COUNT(*) AS active_cnt
             FROM pesanan
             WHERE status_produksi IN ('validasi', 'proofing', 'cetak', 'finishing')"
        );
        $activeQueueCount = (int) ($queueStmt->fetch()['active_cnt'] ?? 0);
        $totalDays = (int) $selectedProduct['estimasi_hari'] + intdiv($activeQueueCount, 5);
        $estimasiSelesai = (new DateTimeImmutable('today'))
            ->modify("+{$totalDays} days")
            ->format('Y-m-d');

        $desainFilename = buildStoredFilename('desain', $kodePesanan, (string) $desainCheck['ext']);
        $buktiFilename = !empty($buktiCheck['present'])
            ? buildStoredFilename('bukti', $kodePesanan, (string) $buktiCheck['ext'])
            : null;

        $subtotal = (int) $pricing['subtotal'];

        $pesananStmt = $pdo->prepare(
            "INSERT INTO pesanan (
                kode_pesanan, id_user, total_harga, bukti_bayar,
                status_bayar, status_proofing, status_produksi, estimasi_selesai
             ) VALUES (?, ?, ?, ?, 'menunggu', 'belum', 'validasi', ?)"
        );
        $pesananStmt->execute([
            $kodePesanan,
            $user['id_user'],
            $subtotal,
            $buktiFilename,
            $estimasiSelesai,
        ]);
        $idPesanan = (int) $pdo->lastInsertId();

        $detailStmt = $pdo->prepare(
            'INSERT INTO detail_pesanan (
                id_pesanan, id_produk, panjang_cm, lebar_cm, jumlah,
                opsi_finishing, file_desain, file_proof, catatan_preflight, subtotal
             ) VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?)'
        );
        $detailStmt->execute([
            $idPesanan,
            (int) $selectedProduct['id_produk'],
            $pricing['panjang_cm'],
            $pricing['lebar_cm'],
            $pricing['jumlah'],
            $pricing['opsi_finishing'],
            $desainFilename,
            $preflight['catatan'],
            $subtotal,
        ]);

        $riwayatStmt = $pdo->prepare(
            "INSERT INTO riwayat_produksi (id_pesanan, tahap_status, keterangan)
             VALUES (?, 'validasi', 'Pesanan berhasil dibuat dan menunggu verifikasi admin.')"
        );
        $riwayatStmt->execute([$idPesanan]);

        $movedDesain = storeValidatedUpload($desainCheck, 'desain', $kodePesanan, true, $desainFilename);
        if ($buktiFilename !== null) {
            $movedBukti = storeValidatedUpload($buktiCheck, 'bukti', $kodePesanan, true, $buktiFilename);
        }

        $pdo->commit();
        break;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        deleteStoredUpload('desain', $movedDesain);
        deleteStoredUpload('bukti', $movedBukti);

        $sqlState = (string) $ex->getCode();
        $isRetryable = ($sqlState === '23000' || $sqlState === '40001') && $movedDesain === null;
        if ($isRetryable && $attempt < $maxAttempts - 1) {
            continue;
        }

        error_log('Checkout DB error: ' . $sqlState);
        renderHttpError(500, 'Gagal Menyimpan Pesanan', 'Terjadi gangguan saat menyimpan pesanan. Silakan coba lagi.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        deleteStoredUpload('desain', $movedDesain);
        deleteStoredUpload('bukti', $movedBukti);

        error_log('Checkout upload/system error: ' . $ex->getMessage());
        renderHttpError(500, 'Gagal Menyimpan Berkas Pesanan', 'Terjadi gangguan saat menyimpan berkas pesanan. Silakan coba lagi.');
    }
}

flashSet('success', "Pesanan {$kodePesanan} berhasil dibuat.");
redirectTo('nota.php?kode=' . urlencode($kodePesanan));
