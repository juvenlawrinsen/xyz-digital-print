<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/header.php';

$statusTabs = [
    'semua' => 'Semua',
    'validasi' => 'Validasi',
    'proofing' => 'Proofing',
    'cetak' => 'Cetak',
    'finishing' => 'Finishing',
    'siap_diambil' => 'Siap Diambil',
];
?>

<div class="admin-shell">
  <?php require dirname(__DIR__, 2) . '/includes/admin_sidebar.php'; ?>

  <div class="stack-md">
    <div class="section-head" style="margin-bottom:0;">
      <div>
        <h1 class="page-title">Dashboard Antrean Produksi</h1>
        <p class="page-subtitle">Pantau pesanan masuk, verifikasi pembayaran, dan kelola tahapan produksi.</p>
      </div>
    </div>

    <section class="stats-grid" aria-label="Ringkasan statistik antrean">
      <div class="stat-card">
        <div class="stat-label">Pesanan Menunggu Validasi</div>
        <div class="stat-value"><?= e((string) ($stats['validasi'] ?? 0)) ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Menunggu ACC Proofing</div>
        <div class="stat-value"><?= e((string) ($stats['menunggu_acc'] ?? 0)) ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Sedang Diproduksi</div>
        <div class="stat-value"><?= e((string) ($stats['produksi'] ?? 0)) ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Siap Diambil</div>
        <div class="stat-value"><?= e((string) ($stats['siap_diambil'] ?? 0)) ?></div>
      </div>
    </section>

    <section class="card" aria-label="Daftar pesanan masuk">
      <div class="section-head">
        <div class="filter-tabs" role="navigation" aria-label="Filter status produksi">
          <?php foreach ($statusTabs as $key => $label): ?>
            <?php
              $tabUrl = 'admin/index.php?status=' . urlencode($key);
              if ($searchQuery !== '') {
                  $tabUrl .= '&q=' . urlencode($searchQuery);
              }
            ?>
            <a class="filter-tab<?= $filterStatus === $key ? ' is-active' : '' ?>" href="<?= e(appUrl($tabUrl)) ?>">
              <?= e($label) ?>
            </a>
          <?php endforeach; ?>
        </div>

        <form class="track-form" method="get" action="<?= e(appUrl('admin/index.php')) ?>">
          <input type="hidden" name="status" value="<?= e((string) $filterStatus) ?>">
          <label class="sr-only" for="admin-search-q">Cari kode pesanan atau nama pelanggan</label>
          <input
            id="admin-search-q"
            class="form-control"
            type="search"
            name="q"
            value="<?= e((string) $searchQuery) ?>"
            placeholder="Cari kode atau nama pelanggan..."
          >
          <button type="submit" class="btn btn-outline btn-sm">Cari</button>
        </form>
      </div>

      <?php if ($orders === []): ?>
        <p class="page-subtitle">Tidak ada pesanan yang sesuai dengan filter saat ini.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Kode Pesanan</th>
                <th>Tanggal</th>
                <th>Pelanggan</th>
                <th>Produk &amp; Ringkasan Spek</th>
                <th>Total Harga</th>
                <th>Status Bayar</th>
                <th>Status Proofing</th>
                <th>Status Produksi</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($orders as $ord): ?>
                <?php
                  $isDimensi = $ord['kategori'] === 'dimensi';
                  $spec = $isDimensi
                      ? number_format((float) $ord['panjang_cm'], 0, ',', '.') . '×' . number_format((float) $ord['lebar_cm'], 0, ',', '.') . ' cm (' . (int) $ord['jumlah'] . ' lbr)'
                      : (int) $ord['jumlah'] . ' pcs';
                  $payBadge = match ($ord['status_bayar']) {
                      'lunas' => 'badge-ok',
                      'ditolak' => 'badge-err',
                      default => 'badge-warn',
                  };
                  $proofBadge = match ($ord['status_proofing']) {
                      'disetujui' => 'badge-ok',
                      'revisi' => 'badge-err',
                      'menunggu_acc' => 'badge-warn',
                      default => '',
                  };
                ?>
                <tr>
                  <td class="mono"><strong><?= e((string) $ord['kode_pesanan']) ?></strong></td>
                  <td class="mono"><?= e((string) $ord['tanggal_pesan']) ?></td>
                  <td><?= e((string) $ord['nama_lengkap']) ?></td>
                  <td>
                    <strong><?= e((string) $ord['nama_produk']) ?></strong><br>
                    <span class="mono form-hint"><?= e($spec) ?> · <?= e((string) $ord['opsi_finishing']) ?></span>
                  </td>
                  <td class="mono"><strong><?= e(formatRp($ord['total_harga'])) ?></strong></td>
                  <td><span class="badge <?= e($payBadge) ?>"><?= e((string) $ord['status_bayar']) ?></span></td>
                  <td><span class="badge <?= e($proofBadge) ?>"><?= e((string) $ord['status_proofing']) ?></span></td>
                  <td><span class="badge badge-primary"><?= e((string) $ord['status_produksi']) ?></span></td>
                  <td>
                    <a class="btn btn-primary btn-sm" href="<?= e(appUrl('admin/detail_pesanan.php?id=' . (int) $ord['id_pesanan'])) ?>">Kelola</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
