<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/header.php';

$isDimensi = $order['kategori'] === 'dimensi';
$specText = $isDimensi
    ? number_format((float) $order['panjang_cm'], 0, ',', '.') . ' × ' . number_format((float) $order['lebar_cm'], 0, ',', '.') . ' cm (' . (int) $order['jumlah'] . ' lembar)'
    : (int) $order['jumlah'] . ' pcs';
?>

<div class="nota-sheet">
  <div class="nota-header">
    <div>
      <h1 style="margin:0 0 4px;font-size:22px;">XYZ Digital Print — Pontianak</h1>
      <p class="page-subtitle">Nota Digital / Bukti Pemesanan Pre-Order</p>
    </div>
    <div style="text-align:right;">
      <div class="form-hint">Kode Pesanan</div>
      <div class="nota-code"><?= e((string) $order['kode_pesanan']) ?></div>
    </div>
  </div>

  <div class="nota-meta-grid">
    <div>
      <div class="form-hint">Nama Pemesan</div>
      <strong><?= e((string) $order['nama_lengkap']) ?></strong>
    </div>
    <div>
      <div class="form-hint">Tanggal Pesan</div>
      <strong class="mono"><?= e((string) $order['tanggal_pesan']) ?></strong>
    </div>
    <div>
      <div class="form-hint">Status Pembayaran</div>
      <strong class="mono"><?= e((string) $order['status_bayar']) ?></strong>
    </div>
    <div>
      <div class="form-hint">Estimasi Selesai</div>
      <strong class="mono"><?= e((string) ($order['estimasi_selesai'] ?? '—')) ?></strong>
    </div>
  </div>

  <div class="table-wrap" style="margin-bottom:18px;">
    <table class="data-table">
      <thead>
        <tr>
          <th>Produk</th>
          <th>Ukuran / Jumlah</th>
          <th>Finishing</th>
          <th>Catatan Preflight</th>
          <th>Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td><strong><?= e((string) $order['nama_produk']) ?></strong></td>
          <td class="mono"><?= e($specText) ?></td>
          <td><?= e((string) $order['opsi_finishing']) ?></td>
          <td class="mono"><?= e((string) ($order['catatan_preflight'] ?? '—')) ?></td>
          <td class="mono"><strong><?= e(formatRp($order['subtotal'])) ?></strong></td>
        </tr>
      </tbody>
    </table>
  </div>

  <div class="summary-total" style="margin-bottom:18px;">
    <span>Total Bayar</span>
    <strong><?= e(formatRp($order['total_harga'])) ?></strong>
  </div>

  <div class="bank-box" style="margin-bottom:18px;">
    <strong>Instruksi Pelacakan Status Produksi</strong>
    <p style="margin:6px 0 0;">
      Pantau progres cetak dan persetujuan pratinjau desain kapan saja melalui halaman
      <a href="<?= e(appUrl('lacak.php?kode=' . urlencode((string) $order['kode_pesanan']))) ?>">
        <span class="mono">lacak.php?kode=<?= e((string) $order['kode_pesanan']) ?></span>
      </a>
      dengan memasukkan kode pesanan <strong class="mono"><?= e((string) $order['kode_pesanan']) ?></strong>.
    </p>
  </div>

  <div class="flex-row no-print">
    <button id="btn-print-nota" type="button" class="btn btn-primary">Cetak / Simpan PDF</button>
    <a class="btn btn-outline" href="<?= e(appUrl('lacak.php?kode=' . urlencode((string) $order['kode_pesanan']))) ?>">Lacak / Proofing</a>
    <a class="btn btn-outline" href="<?= e(appUrl('pesanan_saya.php')) ?>">Pesanan Saya</a>
  </div>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
