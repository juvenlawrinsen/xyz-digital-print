<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

requireAdminUser();
$pdo = getPdo();

$idPesanan = parseStrictPositiveInt($_GET['id'] ?? $_POST['id_pesanan'] ?? null);
if ($idPesanan === null) {
    renderHttpError(404, 'Pesanan Tidak Ditemukan', 'ID pesanan tidak valid.');
}

function loadAdminOrder(PDO $pdo, int $idPesanan): ?array
{
    $stmt = $pdo->prepare(
        'SELECT
            p.id_pesanan,
            p.kode_pesanan,
            p.id_user,
            p.total_harga,
            p.bukti_bayar,
            p.status_bayar,
            p.status_proofing,
            p.status_produksi,
            p.estimasi_selesai,
            p.tanggal_pesan,
            u.nama_lengkap,
            u.email,
            u.no_telepon,
            pr.nama_produk,
            pr.kategori,
            d.id_detail,
            d.panjang_cm,
            d.lebar_cm,
            d.jumlah,
            d.opsi_finishing,
            d.file_desain,
            d.file_proof,
            d.catatan_preflight,
            d.subtotal
         FROM pesanan p
         INNER JOIN users u ON u.id_user = p.id_user
         INNER JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
         INNER JOIN produk pr ON pr.id_produk = d.id_produk
         WHERE p.id_pesanan = ?
         LIMIT 1'
    );
    $stmt->execute([$idPesanan]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

$order = loadAdminOrder($pdo, $idPesanan);
if ($order === null) {
    renderHttpError(404, 'Pesanan Tidak Ditemukan', 'Data pesanan tidak ditemukan.');
}

$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrfOrAbort();
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'verify_payment') {
        $newPayStatus = trim((string) ($_POST['status_bayar'] ?? ''));
        if (!in_array($newPayStatus, PAYMENT_STATUSES, true)) {
            http_response_code(422);
            $errors['status_bayar'] = 'Status pembayaran tidak valid.';
            flashSet('error', $errors['status_bayar']);
        } else {
            $pdo->beginTransaction();
            $upd = $pdo->prepare('UPDATE pesanan SET status_bayar = ? WHERE id_pesanan = ?');
            $upd->execute([$newPayStatus, $idPesanan]);

            $log = $pdo->prepare(
                'INSERT INTO riwayat_produksi (id_pesanan, tahap_status, keterangan)
                 VALUES (?, ?, ?)'
            );
            $log->execute([
                $idPesanan,
                (string) $order['status_produksi'],
                "Status pembayaran diperbarui oleh admin menjadi {$newPayStatus}.",
            ]);
            $pdo->commit();

            flashSet('success', 'Status pembayaran berhasil diperbarui.');
            redirectTo('admin/detail_pesanan.php?id=' . $idPesanan);
        }
    } elseif ($action === 'upload_proof') {
        if ($order['status_proofing'] === 'disetujui') {
            renderHttpError(409, 'Pratinjau Terkunci', 'Pratinjau cetak sudah disetujui pelanggan dan tidak dapat diubah.');
        }

        $proofCheck = validateUploadedFile($_FILES['file_proof'] ?? null, 'proof', true);
        if (!$proofCheck['ok']) {
            http_response_code(422);
            $errors['file_proof'] = $proofCheck['error'];
            flashSet('error', $proofCheck['error']);
        } else {
            $newProofFile = null;
            try {
                $pdo->beginTransaction();
                $lockStmt = $pdo->prepare('SELECT status_proofing FROM pesanan WHERE id_pesanan = ? FOR UPDATE');
                $lockStmt->execute([$idPesanan]);
                $locked = $lockStmt->fetch();
                if ($locked === false || $locked['status_proofing'] === 'disetujui') {
                    $pdo->rollBack();
                    renderHttpError(409, 'Pratinjau Terkunci', 'Pratinjau cetak sudah disetujui pelanggan.');
                }

                $newProofFile = storeValidatedUpload(
                    $proofCheck,
                    'proof',
                    (string) $order['kode_pesanan']
                );

                $updDetail = $pdo->prepare('UPDATE detail_pesanan SET file_proof = ? WHERE id_pesanan = ?');
                $updDetail->execute([$newProofFile, $idPesanan]);

                $updOrder = $pdo->prepare(
                    "UPDATE pesanan
                     SET status_proofing = 'menunggu_acc', status_produksi = 'proofing'
                     WHERE id_pesanan = ?"
                );
                $updOrder->execute([$idPesanan]);

                $catatanProof = trim((string) ($_POST['catatan_proof'] ?? ''));
                $note = $catatanProof !== ''
                    ? 'Pratinjau cetak diunggah oleh operator: ' . mb_substr($catatanProof, 0, 1000, 'UTF-8')
                    : 'Pratinjau cetak diunggah oleh operator dan menunggu persetujuan pelanggan.';

                $log = $pdo->prepare(
                    "INSERT INTO riwayat_produksi (id_pesanan, tahap_status, keterangan)
                     VALUES (?, 'proofing', ?)"
                );
                $log->execute([$idPesanan, $note]);
                $pdo->commit();

                $oldProof = $order['file_proof'];
                if (is_string($oldProof) && $oldProof !== '' && !str_starts_with($oldProof, 'seed_')) {
                    deleteStoredUpload('proof', $oldProof);
                }

                flashSet('success', 'Pratinjau cetak berhasil diunggah dan menunggu ACC pelanggan.');
                redirectTo('admin/detail_pesanan.php?id=' . $idPesanan);
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                deleteStoredUpload('proof', $newProofFile);
                error_log('Admin upload proof error: ' . $ex->getMessage());
                renderHttpError(500, 'Gagal Mengunggah Pratinjau', 'Terjadi gangguan saat menyimpan berkas pratinjau.');
            }
        }
    } elseif ($action === 'update_production') {
        $newStage = trim((string) ($_POST['status_produksi'] ?? ''));
        $rawEta = trim((string) ($_POST['estimasi_selesai'] ?? ''));
        $keterangan = trim((string) ($_POST['keterangan'] ?? ''));
        $overrideCetak = (string) ($_POST['override_cetak'] ?? '') === '1';

        if (!in_array($newStage, PRODUCTION_STAGES, true)) {
            $errors['status_produksi'] = 'Tahap produksi tidak valid.';
        }

        $etaValue = $order['estimasi_selesai'];
        if ($rawEta !== '') {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $rawEta);
            if ($dt === false || $dt->format('Y-m-d') !== $rawEta) {
                $errors['estimasi_selesai'] = 'Format tanggal estimasi selesai harus YYYY-MM-DD.';
            } else {
                $etaValue = $rawEta;
            }
        }

        $cetakGuardBlocked = ($order['status_bayar'] !== 'lunas' || $order['status_proofing'] !== 'disetujui');
        $requiresGuard = in_array($newStage, ['cetak', 'finishing', 'siap_diambil'], true) && $cetakGuardBlocked;

        if ($requiresGuard && (!$overrideCetak || $keterangan === '')) {
            $errors['status_produksi'] = 'Pesanan belum lunas dan/atau pratinjau belum disetujui pelanggan. Centang opsi override dan isi keterangan wajib untuk melanjutkan ke tahap cetak.';
        }

        if ($errors !== []) {
            http_response_code(422);
            flashSet('error', reset($errors));
        } else {
            $pdo->beginTransaction();
            $upd = $pdo->prepare(
                'UPDATE pesanan
                 SET status_produksi = ?, estimasi_selesai = ?
                 WHERE id_pesanan = ?'
            );
            $upd->execute([$newStage, $etaValue, $idPesanan]);

            $logNote = $keterangan !== ''
                ? mb_substr($keterangan, 0, 1000, 'UTF-8')
                : "Status produksi diperbarui ke tahap {$newStage}.";
            if ($requiresGuard && $overrideCetak && !str_contains(strtolower($logNote), 'override')) {
                $logNote = '[Override] ' . $logNote;
            }

            $log = $pdo->prepare(
                'INSERT INTO riwayat_produksi (id_pesanan, tahap_status, keterangan)
                 VALUES (?, ?, ?)'
            );
            $log->execute([$idPesanan, $newStage, $logNote]);
            $pdo->commit();

            flashSet('success', 'Status produksi dan riwayat berhasil diperbarui.');
            redirectTo('admin/detail_pesanan.php?id=' . $idPesanan);
        }
    } else {
        http_response_code(400);
        $errors['action'] = 'Aksi tidak dikenali.';
    }

    $order = loadAdminOrder($pdo, $idPesanan) ?? $order;
}

$tlStmt = $pdo->prepare(
    'SELECT tahap_status, keterangan, waktu_update
     FROM riwayat_produksi
     WHERE id_pesanan = ?
     ORDER BY waktu_update DESC, id_riwayat DESC'
);
$tlStmt->execute([$idPesanan]);
$timeline = $tlStmt->fetchAll();

$cetakGuardBlocked = ($order['status_bayar'] !== 'lunas' || $order['status_proofing'] !== 'disetujui');

renderView('admin/detail_pesanan.php', [
    'pageTitle' => 'Detail Pesanan ' . (string) $order['kode_pesanan'] . ' — Admin XYZ Digital Print',
    'activeNav' => 'admin_dashboard',
    'order' => $order,
    'timeline' => $timeline,
    'cetakGuardBlocked' => $cetakGuardBlocked,
    'errors' => $errors,
]);
