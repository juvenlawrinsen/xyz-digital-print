<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/header.php';

$dimensiFinishing = [
    'Tanpa Finishing' => 'Tanpa Finishing (+Rp0)',
    'Mata Ayam (4 Sudut)' => 'Mata Ayam (4 Sudut) (+Rp5.000/lembar)',
    'Lipat Pinggir & Lem' => 'Lipat Pinggir & Lem (+Rp7.500/lembar)',
    'Laminasi Glossy / Doff' => 'Laminasi Glossy / Doff (+Rp15.000/m²)',
];

$merchFinishing = [
    'Standar' => 'Standar (+Rp0)',
    'Kemasan Plastik/Box Satuan' => 'Kemasan Plastik/Box Satuan (+Rp2.500/pcs)',
    'Cetak 2 Sisi / Express Coating' => 'Cetak 2 Sisi / Express Coating (+Rp4.000/pcs)',
];
?>

<div class="section-head">
  <div>
    <h1 class="page-title">Pesan Cetak &amp; Pre-Order</h1>
    <p class="page-subtitle">Atur spesifikasi cetak, periksa kesiapan berkas desain, dan lihat estimasi harga secara langsung.</p>
  </div>
  <a class="btn btn-outline btn-sm" href="<?= e(appUrl('index.php#katalog')) ?>">Kembali ke Katalog</a>
</div>

<?php if ($selectedProduct === null): ?>
  <div class="alert alert-warning">Belum ada produk aktif yang tersedia untuk dipesan saat ini.</div>
<?php else: ?>
  <?php
    $selKategori = (string) $selectedProduct['kategori'];
    $isDimensi = $selKategori === 'dimensi';
    $selMinOrder = max(1, (int) $selectedProduct['minimal_order']);
    $oldPanjang = ($oldInput['panjang_cm'] ?? '') !== '' ? (string) $oldInput['panjang_cm'] : '100';
    $oldLebar = ($oldInput['lebar_cm'] ?? '') !== '' ? (string) $oldInput['lebar_cm'] : '100';
    $oldJumlah = ($oldInput['jumlah'] ?? '') !== '' ? (string) $oldInput['jumlah'] : (string) $selMinOrder;
    $oldFinishing = ($oldInput['opsi_finishing'] ?? '') !== '' ? (string) $oldInput['opsi_finishing'] : ($isDimensi ? 'Tanpa Finishing' : 'Standar');
    $finishingList = $isDimensi ? $dimensiFinishing : $merchFinishing;
    $returnToUrl = 'pesan.php?id=' . (int) $selectedProduct['id_produk'];
  ?>

  <div class="order-layout">
    <div class="card">
      <div class="card-header">
        <h2 class="card-title">Formulir Spesifikasi &amp; Unggah Desain</h2>
      </div>

      <?php if (!$canSubmit): ?>
        <div class="alert alert-info">
          Anda sedang melihat simulasi kalkulator dan preflight sebagai tamu.
          <a href="<?= e(appUrl('login.php?return_to=' . urlencode($returnToUrl))) ?>"><strong>Login</strong></a>
          untuk mengirim pesanan.
        </div>
      <?php endif; ?>

      <form
        id="order-form"
        method="post"
        action="<?= e(appUrl('checkout_proses.php')) ?>"
        enctype="multipart/form-data"
        data-nama="<?= e((string) $selectedProduct['nama_produk']) ?>"
        data-kategori="<?= e($selKategori) ?>"
        data-harga-dasar="<?= e((string) $selectedProduct['harga_dasar']) ?>"
        data-minimal-order="<?= e((string) $selMinOrder) ?>"
        data-estimasi-hari="<?= e((string) $selectedProduct['estimasi_hari']) ?>"
        novalidate
      >
        <?= csrfField() ?>
        <input type="hidden" id="catatan_preflight" name="catatan_preflight" value="">

        <div class="form-group">
          <label class="form-label" for="id_produk">Pilih Produk</label>
          <select
            id="id_produk"
            name="id_produk"
            class="form-control<?= isset($formErrors['id_produk']) ? ' is-invalid' : '' ?>"
            required
          >
            <?php foreach ($products as $prod): ?>
              <?php $isSelected = (int) $prod['id_produk'] === (int) $selectedProduct['id_produk']; ?>
              <option
                value="<?= e((string) $prod['id_produk']) ?>"
                data-nama="<?= e((string) $prod['nama_produk']) ?>"
                data-kategori="<?= e((string) $prod['kategori']) ?>"
                data-harga-dasar="<?= e((string) $prod['harga_dasar']) ?>"
                data-minimal-order="<?= e((string) $prod['minimal_order']) ?>"
                data-estimasi-hari="<?= e((string) $prod['estimasi_hari']) ?>"
                <?= $isSelected ? 'selected' : '' ?>
              >
                <?= e((string) $prod['nama_produk']) ?> — <?= e(formatRp($prod['harga_dasar'])) ?>/<?= $prod['kategori'] === 'dimensi' ? 'm²' : 'pcs' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php if (isset($formErrors['id_produk'])): ?>
            <p class="field-error"><?= e((string) $formErrors['id_produk']) ?></p>
          <?php endif; ?>
        </div>

        <div id="dimensi-fields" class="form-grid form-group<?= $isDimensi ? '' : ' is-hidden' ?>">
          <div>
            <label class="form-label" for="panjang_cm">Panjang (cm)</label>
            <input
              id="panjang_cm"
              name="panjang_cm"
              type="number"
              min="1"
              max="100000"
              step="0.01"
              class="form-control mono<?= isset($formErrors['panjang_cm']) ? ' is-invalid' : '' ?>"
              value="<?= e($oldPanjang) ?>"
              <?= $isDimensi ? 'required' : 'disabled' ?>
            >
            <?php if (isset($formErrors['panjang_cm'])): ?>
              <p class="field-error"><?= e((string) $formErrors['panjang_cm']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label" for="lebar_cm">Lebar (cm)</label>
            <input
              id="lebar_cm"
              name="lebar_cm"
              type="number"
              min="1"
              max="100000"
              step="0.01"
              class="form-control mono<?= isset($formErrors['lebar_cm']) ? ' is-invalid' : '' ?>"
              value="<?= e($oldLebar) ?>"
              <?= $isDimensi ? 'required' : 'disabled' ?>
            >
            <?php if (isset($formErrors['lebar_cm'])): ?>
              <p class="field-error"><?= e((string) $formErrors['lebar_cm']) ?></p>
            <?php endif; ?>
          </div>
        </div>

        <div class="form-grid form-group">
          <div>
            <label class="form-label" for="jumlah">Jumlah Pesanan</label>
            <input
              id="jumlah"
              name="jumlah"
              type="number"
              min="<?= e((string) $selMinOrder) ?>"
              max="100000"
              step="1"
              class="form-control mono<?= isset($formErrors['jumlah']) ? ' is-invalid' : '' ?>"
              value="<?= e($oldJumlah) ?>"
              required
            >
            <p id="minimal-order-hint" class="form-hint">
              Minimal order: <?= e((string) $selMinOrder) ?> <?= $isDimensi ? 'lembar' : 'pcs' ?>
            </p>
            <?php if (isset($formErrors['jumlah'])): ?>
              <p class="field-error"><?= e((string) $formErrors['jumlah']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label" for="opsi_finishing">Opsi Finishing</label>
            <select
              id="opsi_finishing"
              name="opsi_finishing"
              class="form-control<?= isset($formErrors['opsi_finishing']) ? ' is-invalid' : '' ?>"
              required
            >
              <?php foreach ($finishingList as $optVal => $optLabel): ?>
                <option value="<?= e($optVal) ?>" <?= $oldFinishing === $optVal ? 'selected' : '' ?>>
                  <?= e($optLabel) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (isset($formErrors['opsi_finishing'])): ?>
              <p class="field-error"><?= e((string) $formErrors['opsi_finishing']) ?></p>
            <?php endif; ?>
          </div>
        </div>

        <div id="merchandise-tier-box" class="form-group<?= $isDimensi ? ' is-hidden' : '' ?>">
          <p class="form-label">Tabel Diskon Grosir Pre-Order</p>
          <table class="tier-table">
            <thead>
              <tr>
                <th>Rentang Jumlah</th>
                <th>Diskon Harga Dasar</th>
              </tr>
            </thead>
            <tbody>
              <tr data-tier-row="0">
                <td class="mono">&lt; 50 pcs</td>
                <td class="mono">0% (Harga normal)</td>
              </tr>
              <tr data-tier-row="10">
                <td class="mono">50–99 pcs</td>
                <td class="mono">10%</td>
              </tr>
              <tr data-tier-row="18">
                <td class="mono">&ge; 100 pcs</td>
                <td class="mono">18%</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="form-group">
          <label class="form-label" for="file_desain">Unggah File Desain (JPG, JPEG, PNG, atau PDF — maks. 15 MB)</label>
          <input
            id="file_desain"
            name="file_desain"
            type="file"
            accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
            class="form-control<?= isset($formErrors['file_desain']) ? ' is-invalid' : '' ?>"
            required
          >
          <?php if (isset($formErrors['file_desain'])): ?>
            <p class="field-error"><?= e((string) $formErrors['file_desain']) ?></p>
          <?php endif; ?>

          <div id="preflight-status" class="preflight-box is-hidden" aria-live="polite">
            <strong id="preflight-title"></strong>
            <p id="preflight-meta" class="mono form-hint"></p>
            <p id="preflight-detail" style="margin:6px 0 0;"></p>
            <div id="preflight-preview" class="preflight-preview is-hidden">
              <img id="preflight-thumb" class="preflight-thumb" alt="Pratinjau thumbnail desain">
            </div>
          </div>

          <div id="preflight-ack-wrap" class="form-group<?= isset($formErrors['konfirmasi_preflight']) ? '' : ' is-hidden' ?>" style="margin-top:10px;">
            <label class="checkbox-row" for="konfirmasi_preflight">
              <input
                id="konfirmasi_preflight"
                name="konfirmasi_preflight"
                type="checkbox"
                value="1"
                <?= ($oldInput['konfirmasi_preflight'] ?? '') === '1' ? 'checked' : '' ?>
              >
              <span>Saya memahami peringatan kualitas file atau akan mengganti file</span>
            </label>
            <p id="preflight-ack-error" class="field-error<?= isset($formErrors['konfirmasi_preflight']) ? '' : ' is-hidden' ?>">
              <?= e((string) ($formErrors['konfirmasi_preflight'] ?? '')) ?>
            </p>
          </div>
        </div>

        <div class="bank-box">
          <strong>Informasi Rekening Transfer Pembayaran</strong>
          <?php if (!empty($bankInfo['isPlaceholder'])): ?>
            <span class="badge badge-warn" style="margin-left:6px;">Placeholder</span>
          <?php endif; ?>
          <p style="margin:6px 0 0;">
            Bank: <strong><?= e((string) $bankInfo['bank']) ?></strong><br>
            No. Rekening: <strong class="mono"><?= e((string) $bankInfo['accountNumber']) ?></strong><br>
            Atas Nama: <strong><?= e((string) $bankInfo['accountHolder']) ?></strong>
          </p>
        </div>

        <div class="form-group">
          <label class="form-label" for="bukti_bayar">Unggah Bukti Transfer (Opsional — JPG, JPEG, atau PNG, maks. 15 MB)</label>
          <input
            id="bukti_bayar"
            name="bukti_bayar"
            type="file"
            accept=".jpg,.jpeg,.png,image/jpeg,image/png"
            class="form-control<?= isset($formErrors['bukti_bayar']) ? ' is-invalid' : '' ?>"
          >
          <p class="form-hint">Anda juga dapat mengunggah atau memperbarui bukti transfer nanti melalui halaman Pesanan Saya.</p>
          <p id="bukti-error" class="field-error<?= isset($formErrors['bukti_bayar']) ? '' : ' is-hidden' ?>">
            <?= e((string) ($formErrors['bukti_bayar'] ?? '')) ?>
          </p>
        </div>

        <div class="form-group" style="margin-top:18px;">
          <?php if ($canSubmit): ?>
            <button type="submit" class="btn btn-primary btn-block">Buat Pesanan &amp; Cetak Nota</button>
          <?php else: ?>
            <a class="btn btn-primary btn-block" href="<?= e(appUrl('login.php?return_to=' . urlencode($returnToUrl))) ?>">
              Login untuk Mengirim Pesanan
            </a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <aside class="card sticky-summary" aria-label="Ringkasan kalkulator harga">
      <div class="card-header">
        <h2 class="card-title">Ringkasan Harga</h2>
      </div>

      <p id="calculator-error" class="alert alert-error is-hidden" role="alert"></p>

      <ul class="summary-list">
        <li>
          <span>Produk</span>
          <strong id="summary-product"><?= e((string) $selectedProduct['nama_produk']) ?></strong>
        </li>
        <li>
          <span>Harga Dasar</span>
          <span id="summary-base-price" class="mono"><?= e(formatRp($selectedProduct['harga_dasar'])) ?></span>
        </li>
        <li id="summary-area-row" class="<?= $isDimensi ? '' : 'is-hidden' ?>">
          <span>Luas Cetak</span>
          <span id="summary-area" class="mono">—</span>
        </li>
        <li id="summary-discount-row" class="<?= $isDimensi ? 'is-hidden' : '' ?>">
          <span>Diskon Grosir</span>
          <span id="summary-discount" class="mono">0%</span>
        </li>
        <li>
          <span>Biaya Finishing</span>
          <span id="summary-finishing" class="mono">—</span>
        </li>
        <li>
          <span>Jumlah</span>
          <span id="summary-qty" class="mono"><?= e($oldJumlah) ?></span>
        </li>
        <li>
          <span>Estimasi Pengerjaan</span>
          <span id="summary-estimasi" class="mono"><?= e((string) $selectedProduct['estimasi_hari']) ?> hari (+ antrean aktif)</span>
        </li>
      </ul>

      <div id="summary-min-area-notice" class="alert alert-warning is-hidden" style="margin-top:12px;margin-bottom:0;">
        Minimum hitung 1 m² diterapkan
      </div>

      <div class="summary-total">
        <span>Estimasi Total</span>
        <strong id="summary-total">—</strong>
      </div>
      <p class="form-hint" style="margin-top:8px;">
        Total akhir diverifikasi ulang secara otomatis oleh server saat checkout.
      </p>
    </aside>
  </div>
<?php endif; ?>

<?php
$extraScripts = ['assets/js/calculator.js', 'assets/js/preflight.js'];
require dirname(__DIR__) . '/includes/footer.php';
?>
