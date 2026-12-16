<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

requireAdminUser();
$pdo = getPdo();

$statsRow = $pdo->query(
    "SELECT
        SUM(CASE WHEN status_produksi = 'validasi' THEN 1 ELSE 0 END) AS validasi,
        SUM(CASE WHEN status_proofing = 'menunggu_acc' THEN 1 ELSE 0 END) AS menunggu_acc,
        SUM(CASE WHEN status_produksi IN ('cetak', 'finishing') THEN 1 ELSE 0 END) AS produksi,
        SUM(CASE WHEN status_produksi = 'siap_diambil' THEN 1 ELSE 0 END) AS siap_diambil
     FROM pesanan"
)->fetch();

$stats = [
    'validasi' => (int) ($statsRow['validasi'] ?? 0),
    'menunggu_acc' => (int) ($statsRow['menunggu_acc'] ?? 0),
    'produksi' => (int) ($statsRow['produksi'] ?? 0),
    'siap_diambil' => (int) ($statsRow['siap_diambil'] ?? 0),
];

$rawStatus = trim((string) ($_GET['status'] ?? 'semua'));
$allowedStatuses = ['semua', 'validasi', 'proofing', 'cetak', 'finishing', 'siap_diambil'];
$filterStatus = in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : 'semua';
$searchQuery = trim((string) ($_GET['q'] ?? ''));

$where = [];
$params = [];

if ($filterStatus !== 'semua') {
    $where[] = 'p.status_produksi = ?';
    $params[] = $filterStatus;
}

if ($searchQuery !== '') {
    $like = '%' . escapeLike($searchQuery) . '%';
    $where[] = "(p.kode_pesanan LIKE ? ESCAPE '\\\\' OR u.nama_lengkap LIKE ? ESCAPE '\\\\')";
    $params[] = $like;
    $params[] = $like;
}

$sql = 'SELECT
            p.id_pesanan,
            p.kode_pesanan,
            p.tanggal_pesan,
            p.total_harga,
            p.status_bayar,
            p.status_proofing,
            p.status_produksi,
            p.estimasi_selesai,
            u.nama_lengkap,
            pr.nama_produk,
            pr.kategori,
            d.panjang_cm,
            d.lebar_cm,
            d.jumlah,
            d.opsi_finishing
        FROM pesanan p
        INNER JOIN users u ON u.id_user = p.id_user
        INNER JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
        INNER JOIN produk pr ON pr.id_produk = d.id_produk';

if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY p.tanggal_pesan DESC, p.id_pesanan DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

renderView('admin/dashboard.php', [
    'pageTitle' => 'Dashboard Admin — XYZ Digital Print',
    'activeNav' => 'admin_dashboard',
    'stats' => $stats,
    'orders' => $orders,
    'filterStatus' => $filterStatus,
    'searchQuery' => $searchQuery,
]);
