<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/header.php';
?>

<section class="track-strip" aria-label="Lacak cepat pesanan">
  <div>
    <h1>Layanan Cetak Kustom &amp; Pre-Order</h1>
    <p>Hitung harga cetak secara otomatis, periksa kesiapan berkas desain sebelum unggah, dan pantau progres produksi pesanan Anda.</p>
  </div>
  <form class="track-form" method="get" action="<?= e(appUrl('lacak.php')) ?>">
    <label class="sr-only" for="quick-track-kode">Kode Pesanan</label>
    <input
      id="quick-track-kode"
      class="form-control mono"
      type="text"
      name="kode"
      placeholder="Masukkan Kode Pesanan (contoh: XYZ-202611-001)"
      required
    >
    <button type="submit" class="btn btn-primary">Lacak Status</button>
  </form>
</section>

<section id="katalog" aria-labelledby="katalog-heading">
  <div class="section-head">
    <div>
      <h2 id="katalog-heading" class="page-title">Katalog Produk Cetak &amp; Merchandise</h2>
      <p class="page-subtitle">Pilih produk untuk simulasi harga dan pemesanan online.</p>
    </div>

    <div class="filter-tabs" role="navigation" aria-label="Filter kategori produk">
      <a class="filter-tab<?= $activeCategory === 'semua' ? ' is-active' : '' ?>" href="<?= e(appUrl('index.php')) ?>">Semua</a>
      <a class="filter-tab<?= $activeCategory === 'dimensi' ? ' is-active' : '' ?>" href="<?= e(appUrl('index.php?kategori=dimensi')) ?>">Cetak Dimensi / Spanduk</a>
      <a class="filter-tab<?= $activeCategory === 'merchandise_po' ? ' is-active' : '' ?>" href="<?= e(appUrl('index.php?kategori=merchandise_po')) ?>">Merchandise Pre-Order</a>
    </div>
  </div>

  <?php if ($products === []): ?>
    <div class="card">
      <p class="page-subtitle">Belum ada produk aktif pada kategori ini.</p>
    </div>
  <?php else: ?>
    <div class="product-grid">
      <?php foreach ($products as $product): ?>
        <?php
          $isDimensi = $product['kategori'] === 'dimensi';
          $unitLabel = $isDimensi ? 'm²' : 'pcs';
          $minUnit = $isDimensi ? 'lembar' : 'pcs';
        ?>
        <article class="product-card">
          <div>
            <span class="badge <?= $isDimensi ? 'badge-primary' : '' ?>">
              <?= $isDimensi ? 'Dimensi / m²' : 'Pre-Order' ?>
            </span>
            <h3 class="product-name"><?= e((string) $product['nama_produk']) ?></h3>
            <p class="product-price">
              <?= e(formatRp($product['harga_dasar'])) ?>
              <small>/ <?= e($unitLabel) ?></small>
            </p>
            <div class="product-meta">
              <div>
                <span>Minimal Order</span>
                <strong><?= e((string) $product['minimal_order']) ?> <?= e($minUnit) ?></strong>
              </div>
              <div>
                <span>Estimasi Kerja</span>
                <strong><?= e((string) $product['estimasi_hari']) ?> hari</strong>
              </div>
            </div>
          </div>

          <a class="btn btn-primary btn-block" href="<?= e(appUrl('pesan.php?id=' . (int) $product['id_produk'])) ?>">
            Pesan Sekarang
          </a>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
