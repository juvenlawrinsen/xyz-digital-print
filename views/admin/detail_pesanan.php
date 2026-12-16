<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/header.php';

$idPesanan = (int) $order['id_pesanan'];
$isDimensi = $order['kategori'] === 'dimensi';
$specText = $isDimensi
    ? number_format((float) $order['panjang_cm'], 0, ',', '.') . ' × ' . number_format((float) $order['lebar_cm'], 0, ',', '.') . ' cm (' . (int) $order['jumlah'] . ' lembar)'
    : (int) $order['jumlah'] . ' pcs';
$proofLocked = $order['status_proofing'] === 'disetujui';
?>

<div class="admin-shell">
  <?php require dirname(__DIR__, 2) . '/includes/admin_sidebar.php'; ?>

  <div class="stack-md">
    <div class="section-head" style="margin-bottom:0;">
      <div>
        <h1 class="page-title">Kelola Pesanan <span class="mono"><?= e((string) $order['kode_pesanan']) ?></span></h1>
        <p class="page-subtitle">Pelanggan: <?= e((string) $order['nama_lengkap']) ?> (<?= e((string) $order['email']) ?> · <?= e((string) $order['no_telepon']) ?>)</p>
      </div>
      <div class="flex-row">
        <a class="btn btn-outline btn-sm" href="<?= e(appUrl('nota.php?kode=' . urlencode((string) $order['kode_pesanan']))) ?>">Lihat Nota</a>
        <a class="btn btn-outline btn-sm" href="<?= e(appUrl('admin/index.php')) ?>">Kembali ke Antrean</a>
      </div>
    </div>

    <!-- 1. Info Pesanan & Hasil Preflight -->
    <section class="card" aria-label="Info pesanan dan preflight">
      <div class="card-header">
        <h2 class="card-title">1. Info Pesanan &amp; Hasil Preflight</h2>
        <a class="btn btn-primary btn-sm" href="<?= e(appUrl('file.php?type=desain&id=' . $idPesanan . '&download=1')) ?>">
          Unduh File Desain Asli
        </a>
      </div>

      <div class="table-wrap">
        <table class="data-table">
          <tbody>
            <tr>
              <th>Produk</th>
              <td><strong><?= e((string) $order['nama_produk']) ?></strong></td>
              <th>Spesifikasi</th>
              <td class="mono"><?= e($specText) ?></td>
            </tr>
            <tr>
              <th>Finishing</th>
              <td><?= e((string) $order['opsi_finishing']) ?></td>
              <th>Total Harga</th>
              <td class="mono"><strong><?= e(formatRp($order['total_harga'])) ?></strong></td>
            </tr>
            <tr>
              <th>Catatan Preflight</th>
              <td colspan="3" class="mono"><?= e((string) ($order['catatan_preflight'] ?? '—')) ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <div class="admin-detail-grid">
      <!-- 2. Verifikasi Pembayaran -->
      <section class="card" aria-label="Verifikasi pembayaran">
        <div class="card-header">
          <h2 class="card-title">2. Verifikasi Pembayaran</h2>
          <span class="badge <?= $order['status_bayar'] === 'lunas' ? 'badge-ok' : ($order['status_bayar'] === 'ditolak' ? 'badge-err' : 'badge-warn') ?>">
            <?= e((string) $order['status_bayar']) ?>
          </span>
        </div>

        <?php if (!empty($order['bukti_bayar'])): ?>
          <?php $buktiUrl = appUrl('file.php?type=bukti&id=' . $idPesanan); ?>
          <div class="form-group">
            <img class="proof-preview-img" src="<?= e($buktiUrl) ?>" alt="Bukti transfer pesanan <?= e((string) $order['kode_pesanan']) ?>">
            <p class="form-hint" style="margin-top:6px;">
              <a href="<?= e($buktiUrl) ?>" target="_blank" rel="noopener noreferrer">Buka bukti transfer ukuran penuh</a>
            </p>
          </div>
        <?php else: ?>
          <div class="alert alert-warning">Pelanggan belum mengunggah bukti transfer.</div>
        <?php endif; ?>

        <form method="post" action="<?= e(appUrl('admin/detail_pesanan.php?id=' . $idPesanan)) ?>">
          <?= csrfField() ?>
          <input type="hidden" name="id_pesanan" value="<?= e((string) $idPesanan) ?>">
          <input type="hidden" name="action" value="verify_payment">

          <div class="form-group">
            <label class="form-label" for="status_bayar">Status Pembayaran</label>
            <select id="status_bayar" name="status_bayar" class="form-control">
              <option value="menunggu" <?= $order['status_bayar'] === 'menunggu' ? 'selected' : '' ?>>menunggu</option>
              <option value="lunas" <?= $order['status_bayar'] === 'lunas' ? 'selected' : '' ?>>lunas</option>
              <option value="ditolak" <?= $order['status_bayar'] === 'ditolak' ? 'selected' : '' ?>>ditolak</option>
            </select>
            <?php if (isset($errors['status_bayar'])): ?>
              <p class="field-error"><?= e((string) $errors['status_bayar']) ?></p>
            <?php endif; ?>
          </div>

          <button type="submit" class="btn btn-primary">Simpan Status Pembayaran</button>
        </form>
      </section>

      <!-- 3. Unggah Pratinjau Cetak (Digital Proof) -->
      <section class="card" aria-label="Unggah pratinjau cetak">
        <div class="card-header">
          <h2 class="card-title">3. Unggah Pratinjau Cetak (Digital Proof)</h2>
          <span class="badge <?= $proofLocked ? 'badge-ok' : ($order['status_proofing'] === 'revisi' ? 'badge-err' : 'badge-warn') ?>">
            <?= e((string) $order['status_proofing']) ?>
          </span>
        </div>

        <?php if (!empty($order['file_proof'])): ?>
          <?php
            $proofUrl = appUrl('file.php?type=proof&id=' . $idPesanan);
            $isPdfProof = str_ends_with(strtolower((string) $order['file_proof']), '.pdf');
          ?>
          <div class="form-group">
            <?php if ($isPdfProof): ?>
              <a class="btn btn-outline btn-sm" href="<?= e($proofUrl) ?>" target="_blank" rel="noopener noreferrer">Buka Pratinjau PDF Saat Ini</a>
            <?php else: ?>
              <img class="proof-preview-img" src="<?= e($proofUrl) ?>" alt="Pratinjau cetak saat ini">
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($proofLocked): ?>
          <div class="alert alert-success" style="margin-bottom:0;">
            <strong>Pratinjau Terkunci — Disetujui Pelanggan.</strong> Unggah ulang pratinjau dinonaktifkan untuk menjaga integritas persetujuan.
          </div>
        <?php else: ?>
          <form method="post" action="<?= e(appUrl('admin/detail_pesanan.php?id=' . $idPesanan)) ?>" enctype="multipart/form-data">
            <?= csrfField() ?>
            <input type="hidden" name="id_pesanan" value="<?= e((string) $idPesanan) ?>">
            <input type="hidden" name="action" value="upload_proof">

            <div class="form-group">
              <label class="form-label" for="file_proof">File Pratinjau (JPG, PNG, atau PDF — maks. 15 MB)</label>
              <input
                id="file_proof"
                name="file_proof"
                type="file"
                accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                class="form-control<?= isset($errors['file_proof']) ? ' is-invalid' : '' ?>"
                required
              >
              <?php if (isset($errors['file_proof'])): ?>
                <p class="field-error"><?= e((string) $errors['file_proof']) ?></p>
              <?php endif; ?>
            </div>

            <div class="form-group">
              <label class="form-label" for="catatan_proof">Catatan untuk Pelanggan (Opsional)</label>
              <textarea id="catatan_proof" name="catatan_proof" rows="2" class="form-control" placeholder="Contoh: Mohon cek ejaan dan ukuran margin..."></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Unggah Pratinjau &amp; Minta ACC</button>
          </form>
        <?php endif; ?>
      </section>
    </div>

    <!-- 4. Pembaruan Status Produksi -->
    <section class="card" aria-label="Pembaruan status produksi">
      <div class="card-header">
        <h2 class="card-title">4. Pembaruan Status Produksi</h2>
        <span class="badge badge-primary mono"><?= e((string) $order['status_produksi']) ?></span>
      </div>

      <?php if ($cetakGuardBlocked): ?>
        <div class="alert alert-warning">
          <strong>Aturan Produksi:</strong> Pesanan belum berstatus pembayaran <code>lunas</code> dan/atau pratinjau belum <code>disetujui</code>. Perpindahan ke tahap <code>cetak</code>, <code>finishing</code>, atau <code>siap_diambil</code> memerlukan centang override dan keterangan wajib.
        </div>
      <?php endif; ?>

      <form
        id="admin-production-form"
        method="post"
        action="<?= e(appUrl('admin/detail_pesanan.php?id=' . $idPesanan)) ?>"
        data-cetak-blocked="<?= $cetakGuardBlocked ? '1' : '0' ?>"
      >
        <?= csrfField() ?>
        <input type="hidden" name="id_pesanan" value="<?= e((string) $idPesanan) ?>">
        <input type="hidden" name="action" value="update_production">

        <div class="form-grid form-group">
          <div>
            <label class="form-label" for="status_produksi">Tahap Produksi</label>
            <select id="status_produksi" name="status_produksi" class="form-control">
              <?php foreach (['validasi', 'proofing', 'cetak', 'finishing', 'siap_diambil'] as $stage): ?>
                <option value="<?= e($stage) ?>" <?= $order['status_produksi'] === $stage ? 'selected' : '' ?>>
                  <?= e($stage) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (isset($errors['status_produksi'])): ?>
              <p class="field-error"><?= e((string) $errors['status_produksi']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label" for="estimasi_selesai">Estimasi Selesai (Opsional)</label>
            <input
              id="estimasi_selesai"
              name="estimasi_selesai"
              type="date"
              class="form-control mono"
              value="<?= e((string) ($order['estimasi_selesai'] ?? '')) ?>"
            >
            <?php if (isset($errors['estimasi_selesai'])): ?>
              <p class="field-error"><?= e((string) $errors['estimasi_selesai']) ?></p>
            <?php endif; ?>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="keterangan">Keterangan Operator</label>
          <textarea
            id="keterangan"
            name="keterangan"
            rows="2"
            class="form-control"
            placeholder="Catat progres pengerjaan atau alasan override..."
          ></textarea>
        </div>

        <?php if ($cetakGuardBlocked): ?>
          <div id="override-cetak-wrap" class="form-group is-hidden">
            <label class="checkbox-row" for="override_cetak">
              <input id="override_cetak" name="override_cetak" type="checkbox" value="1">
              <span>Override aturan cetak (misal pesanan langsung di toko) — wajib isi keterangan operator di atas</span>
            </label>
            <p id="cetak-guard-error" class="field-error is-hidden"></p>
          </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary">Simpan Pembaruan Produksi</button>
      </form>
    </section>

    <!-- 5. Riwayat Produksi -->
    <section class="card" aria-label="Riwayat produksi">
      <div class="card-header">
        <h2 class="card-title">Riwayat Produksi</h2>
      </div>

      <?php if ($timeline === []): ?>
        <p class="page-subtitle">Belum ada riwayat produksi.</p>
      <?php else: ?>
        <ul class="timeline">
          <?php foreach ($timeline as $item): ?>
            <li class="timeline-item">
              <div class="timeline-meta">
                <span class="badge badge-primary mono"><?= e((string) $item['tahap_status']) ?></span>
                <span class="timeline-time"><?= e((string) $item['waktu_update']) ?></span>
              </div>
              <p class="timeline-note"><?= e((string) ($item['keterangan'] ?? '')) ?></p>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
