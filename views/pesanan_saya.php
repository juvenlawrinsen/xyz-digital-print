<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/header.php';
?>

<div class="section-head">
  <div>
    <h1 class="page-title">Pesanan Saya</h1>
    <p class="page-subtitle">Daftar seluruh pesanan Anda beserta status pembayaran, proofing, dan produksi.</p>
  </div>
  <a class="btn btn-primary btn-sm" href="<?= e(appUrl('pesan.php')) ?>">Buat Pesanan Baru</a>
</div>

<?php if ($orders === []): ?>
  <div class="card">
    <p class="page-subtitle">Anda belum memiliki pesanan. Mulai pesan melalui katalog produk.</p>
  </div>
<?php else: ?>
  <div class="card">
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Kode Pesanan</th>
            <th>Tanggal</th>
            <th>Produk &amp; Spek</th>
            <th>Total</th>
            <th>Pembayaran</th>
            <th>Proofing</th>
            <th>Produksi</th>
            <th>Aksi &amp; Bukti Bayar</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $ord): ?>
            <?php
              $idPesanan = (int) $ord['id_pesanan'];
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
              $canUploadBukti = in_array($ord['status_bayar'], ['menunggu', 'ditolak'], true);
              $errKey = (string) $idPesanan;
            ?>
            <tr>
              <td class="mono"><strong><?= e((string) $ord['kode_pesanan']) ?></strong></td>
              <td class="mono"><?= e((string) $ord['tanggal_pesan']) ?></td>
              <td>
                <strong><?= e((string) $ord['nama_produk']) ?></strong><br>
                <span class="mono form-hint"><?= e($spec) ?> · <?= e((string) $ord['opsi_finishing']) ?></span>
              </td>
              <td class="mono"><strong><?= e(formatRp($ord['total_harga'])) ?></strong></td>
              <td><span class="badge <?= e($payBadge) ?>"><?= e((string) $ord['status_bayar']) ?></span></td>
              <td><span class="badge <?= e($proofBadge) ?>"><?= e((string) $ord['status_proofing']) ?></span></td>
              <td>
                <span class="badge badge-primary"><?= e((string) $ord['status_produksi']) ?></span><br>
                <span class="mono form-hint">Est: <?= e((string) ($ord['estimasi_selesai'] ?? '—')) ?></span>
              </td>
              <td>
                <div class="stack-sm">
                  <div class="flex-row">
                    <a class="btn btn-outline btn-sm" href="<?= e(appUrl('lacak.php?kode=' . urlencode((string) $ord['kode_pesanan']))) ?>">Lacak / Proofing</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(appUrl('nota.php?kode=' . urlencode((string) $ord['kode_pesanan']))) ?>">Lihat Nota</a>
                  </div>

                  <?php if (!empty($ord['bukti_bayar'])): ?>
                    <a class="form-hint" href="<?= e(appUrl('file.php?type=bukti&id=' . $idPesanan)) ?>" target="_blank" rel="noopener noreferrer">Lihat Bukti Terunggah</a>
                  <?php endif; ?>

                  <?php if ($canUploadBukti): ?>
                    <form method="post" action="<?= e(appUrl('pesanan_saya.php')) ?>" enctype="multipart/form-data" class="stack-sm">
                      <?= csrfField() ?>
                      <input type="hidden" name="id_pesanan" value="<?= e((string) $idPesanan) ?>">
                      <label class="sr-only" for="bukti-<?= e((string) $idPesanan) ?>">Unggah Bukti Bayar</label>
                      <input
                        id="bukti-<?= e((string) $idPesanan) ?>"
                        type="file"
                        name="bukti_bayar"
                        accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                        class="form-control"
                        data-validate-bukti="1"
                        data-error-target="bukti-err-<?= e((string) $idPesanan) ?>"
                        required
                      >
                      <p id="bukti-err-<?= e((string) $idPesanan) ?>" class="field-error<?= isset($errors[$errKey]) ? '' : ' is-hidden' ?>">
                        <?= e((string) ($errors[$errKey] ?? '')) ?>
                      </p>
                      <button type="submit" class="btn btn-primary btn-sm">
                        <?= !empty($ord['bukti_bayar']) ? 'Unggah Ulang Bukti' : 'Unggah Bukti Bayar' ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php
$extraScripts = ['assets/js/preflight.js'];
require dirname(__DIR__) . '/includes/footer.php';
?>
