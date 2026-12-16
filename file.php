<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$user = currentUser();
if ($user === null) {
    renderHttpError(401, 'Autentikasi Diperlukan', 'Silakan login untuk mengakses berkas pesanan.');
}

$type = (string) ($_GET['type'] ?? '');
$idPesanan = parseStrictPositiveInt($_GET['id'] ?? null);

$columnMap = [
    'desain' => ['col' => 'd.file_desain', 'dir' => 'desain', 'disposition' => 'attachment'],
    'proof' => ['col' => 'd.file_proof', 'dir' => 'proof', 'disposition' => 'inline'],
    'bukti' => ['col' => 'p.bukti_bayar', 'dir' => 'bukti', 'disposition' => 'inline'],
];

if (!isset($columnMap[$type]) || $idPesanan === null) {
    renderHttpError(400, 'Permintaan Berkas Tidak Valid', 'Parameter jenis atau ID pesanan tidak valid.');
}

$pdo = getPdo();
$stmt = $pdo->prepare(
    'SELECT p.id_pesanan, p.id_user, p.kode_pesanan, p.bukti_bayar, d.file_desain, d.file_proof
     FROM pesanan p
     INNER JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
     WHERE p.id_pesanan = ?
     LIMIT 1'
);
$stmt->execute([$idPesanan]);
$row = $stmt->fetch();

if ($row === false) {
    renderHttpError(404, 'Pesanan Tidak Ditemukan', 'Data pesanan tidak ditemukan.');
}

if ($user['role'] !== 'admin' && (int) $row['id_user'] !== (int) $user['id_user']) {
    renderHttpError(403, 'Akses Ditolak', 'Anda tidak memiliki izin untuk mengakses berkas pesanan ini.');
}

$filename = match ($type) {
    'desain' => $row['file_desain'],
    'proof' => $row['file_proof'],
    'bukti' => $row['bukti_bayar'],
};

if (!is_string($filename) || $filename === '') {
    renderHttpError(404, 'Berkas Tidak Tersedia', 'Berkas yang diminta belum tersedia untuk pesanan ini.');
}

$safeName = basename($filename);
if ($safeName !== $filename || str_contains($safeName, '..')) {
    renderHttpError(404, 'Berkas Tidak Valid', 'Nama berkas tidak valid.');
}

$baseDir = realpath(__DIR__ . '/uploads/' . $columnMap[$type]['dir']);
if ($baseDir === false) {
    renderHttpError(404, 'Direktori Berkas Tidak Ditemukan', 'Berkas tidak ditemukan di server.');
}

$fullPath = realpath($baseDir . '/' . $safeName);
if ($fullPath === false || !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
    renderHttpError(404, 'Berkas Tidak Ditemukan', 'Berkas tidak ditemukan di penyimpanan server.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($fullPath);
$allowedMimes = ['image/jpeg', 'image/png', 'application/pdf'];
if (!is_string($mime) || !in_array($mime, $allowedMimes, true)) {
    renderHttpError(403, 'Tipe Berkas Ditolak', 'Tipe berkas tidak diizinkan untuk disajikan.');
}

$disposition = (($_GET['download'] ?? '') === '1')
    ? 'attachment'
    : $columnMap[$type]['disposition'];

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Disposition: ' . $disposition . '; filename="' . str_replace('"', '', $safeName) . '"');

readfile($fullPath);
exit;
