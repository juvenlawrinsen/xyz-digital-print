<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/header.php';

$user = currentUser();
$canViewProof = $isOwner || ($user !== null && $user['role'] === 'admin');

$stages = [
    'validasi' => 'Menunggu Validasi',
    'proofing' => 'Persetujuan Desain',
    'cetak' => 'Proses Cetak',
    'finishing' => 'Finishing',
    'siap_diambil' => 'Siap Diambil',
];
$stageKeys = array_keys($stages);

function badgeClassForPayment(string $status): string
{
    return match ($status) {
        'lunas' => 'badge-ok',
        'ditolak' => 'badge-err',
        default => 'badge-warn',
    };
}

function badgeClassForProofing(string $status): string
{
    return match ($status) {
        'disetujui' => 'badge-ok',
        'revisi' => 'badge-err',
        'menunggu_acc' => 'badge-warn',
        default => '',
    };
}
?>

<div class="section-head">
  <div>
    <h1 class="page-title">Lacak Status Produksi</h1>
    <p class="page-subtitle">Masukkan kode pesanan untuk melihat tahapan produksi dan riwayat pengerjaan.</p>
  </div>
</div>

<div class="card" style="margin-bottom:20px;">
  <form class="track-form" method="get" action="<?= e(appUrl('lacak.php')) ?>">
    <label class="sr-only" for="lacak-kode-input">Kode Pesanan</label>
    <input
      id="lacak-kode-input"
      class="form-control mono"
      type="text"
      name="kode"
      value="<?= e((string) $searchKode) ?>"
      placeholder="Masukkan Kode Pesanan (contoh: XYZ-202611-001)"
      required
    >
    <button type="submit" class="btn btn-primary">Lacak Status</button>
  </form>
</div>

<?php if ($notFound): ?>
  <div class="alert alert-error" role="alert">
    Pesanan dengan kode <strong class="mono"><?= e((string) $searchKode) ?></strong> tidak ditemukan. Periksa kembali kode pesanan Anda.
  </div>
<?php elseif ($order !== null): ?>
  <?php
    $currentStageIdx = array_search((string) $order['status_produksi'], $stageKeys, true);
    if ($currentStageIdx === false) {
        $currentStageIdx = 0;
    }
    $isDimensi = $order['kategori'] === 'dimensi';
    $specText = $isDimensi
        ? number_format((float) $order['panjang_cm'], 0, ',', '.') . ' × ' . number_format((float) $order['lebar_cm'], 0, ',', '.') . ' cm (' . (int) $order['jumlah'] . ' lembar)'
        : (int) $order['jumlah'] . ' pcs';
  ?>

  <div class="stack-md">
    <section class="card" aria-label="Tahapan produksi">
      <div class="card-header">
        <h2 class="card-title">Progres Produksi — <span class="mono"><?= e((string) $order['kode_pesanan']) ?></span></h2>
        <span class="badge badge-primary mono"><?= e((string) $order['status_produksi']) ?></span>
      </div>

      <ol class="stepper">
        <?php foreach ($stageKeys as $idx => $stageKey): ?>
          <?php
            $stepClass = '';
            $stateText = 'Menunggu';
            if ($idx < $currentStageIdx) {
                $stepClass = 'is-done';
                $stateText = '✓ Selesai';
            } elseif ($idx === $currentStageIdx) {
                $stepClass = 'is-active';
                $stateText = 'Tahap Aktif';
            }
          ?>
          <li class="step-item <?= e($stepClass) ?>">
            <span class="step-num"><?= e((string) ($idx + 1)) ?></span>
            <span class="step-label"><?= e($stages[$stageKey]) ?></span>
            <span class="step-state"><?= e($stateText) ?></span>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>

    <section class="card" aria-label="Ringkasan pesanan">
      <div class="card-header">
        <h2 class="card-title">Ringkasan Pesanan</h2>
        <?php if ($canViewProof): ?>
          <a class="btn btn-outline btn-sm" href="<?= e(appUrl('nota.php?kode=' . urlencode((string) $order['kode_pesanan']))) ?>">Lihat Nota</a>
        <?php endif; ?>
      </div>

      <div class="table-wrap">
        <table class="data-table">
          <tbody>
            <tr>
              <th>Kode Pesanan</th>
              <td class="mono"><strong><?= e((string) $order['kode_pesanan']) ?></strong></td>
              <th>Produk</th>
              <td><?= e((string) $order['nama_produk']) ?></td>
            </tr>
            <tr>
              <th>Spesifikasi</th>
              <td class="mono"><?= e($specText) ?></td>
              <th>Finishing</th>
              <td><?= e((string) $order['opsi_finishing']) ?></td>
            </tr>
            <tr>
              <th>Total Harga</th>
              <td class="mono"><strong><?= e(formatRp($order['total_harga'])) ?></strong></td>
              <th>Estimasi Selesai</th>
              <td class="mono"><?= e((string) ($order['estimasi_selesai'] ?? '—')) ?></td>
            </tr>
            <tr>
              <th>Status Pembayaran</th>
              <td>
                <span class="badge <?= e(badgeClassForPayment((string) $order['status_bayar'])) ?>">
                  <?= e((string) $order['status_bayar']) ?>
                </span>
              </td>
              <th>Status Proofing</th>
              <td>
                <span class="badge <?= e(badgeClassForProofing((string) $order['status_proofing'])) ?>">
                  <?= e((string) $order['status_proofing']) ?>
                </span>
              </td>
            </tr>
            <?php if (!empty($order['catatan_preflight'])): ?>
              <tr>
                <th>Catatan Preflight</th>
                <td colspan="3" class="mono"><?= e((string) $order['catatan_preflight']) ?></td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php if (!empty($order['file_proof'])): ?>
      <section class="card" aria-label="Digital proofing">
        <div class="card-header">
          <h2 class="card-title">Pratinjau Cetak (Digital Proofing)</h2>
          <?php if ($order['status_proofing'] === 'disetujui'): ?>
            <span class="badge badge-ok">Spesifikasi Terkunci — Disetujui Pelanggan</span>
          <?php endif; ?>
        </div>

        <?php if ($canViewProof): ?>
          <?php
            $proofUrl = appUrl('file.php?type=proof&id=' . (int) $order['id_pesanan']);
            $isPdfProof = str_ends_with(strtolower((string) $order['file_proof']), '.pdf');
          ?>
          <div class="stack-md">
            <?php if ($isPdfProof): ?>
              <p>
                Pratinjau cetak tersedia dalam format PDF:
                <a class="btn btn-outline btn-sm" href="<?= e($proofUrl) ?>" target="_blank" rel="noopener noreferrer">Buka Pratinjau PDF</a>
              </p>
            <?php else: ?>
              <div>
                <img
                  class="proof-preview-img"
                  src="<?= e($proofUrl) ?>"
                  alt="Pratinjau cetak pesanan <?= e((string) $order['kode_pesanan']) ?>"
                >
                <p class="form-hint" style="margin-top:6px;">
                  <a href="<?= e($proofUrl) ?>" target="_blank" rel="noopener noreferrer">Buka gambar ukuran penuh</a>
                </p>
              </div>
            <?php endif; ?>

            <?php if ($order['status_proofing'] === 'disetujui'): ?>
              <div class="alert alert-success" style="margin-bottom:0;">
                <strong>Spesifikasi Terkunci — Disetujui Pelanggan.</strong> Pratinjau cetak telah disetujui dan tidak dapat diubah lagi.
              </div>
            <?php elseif ($isOwner && $order['status_proofing'] === 'menunggu_acc'): ?>
              <div class="admin-detail-grid">
                <form method="post" action="<?= e(appUrl('proofing_aksi.php')) ?>" class="card" style="background:var(--bg-page);">
                  <?= csrfField() ?>
                  <input type="hidden" name="id_pesanan" value="<?= e((string) $order['id_pesanan']) ?>">
                  <input type="hidden" name="kode_pesanan" value="<?= e((string) $order['kode_pesanan']) ?>">
                  <input type="hidden" name="aksi" value="setujui">
                  <h3 class="card-title" style="font-size:15px;margin-bottom:8px;">Setujui Pratinjau</h3>
                  <p class="form-hint" style="margin-bottom:12px;">
                    Dengan menyetujui, spesifikasi pesanan dikunci dan siap masuk tahap cetak.
                  </p>
                  <button type="submit" class="btn btn-primary">Setujui &amp; Naik Cetak</button>
                </form>

                <form method="post" action="<?= e(appUrl('proofing_aksi.php')) ?>" class="card" style="background:var(--bg-page);">
                  <?= csrfField() ?>
                  <input type="hidden" name="id_pesanan" value="<?= e((string) $order['id_pesanan']) ?>">
                  <input type="hidden" name="kode_pesanan" value="<?= e((string) $order['kode_pesanan']) ?>">
                  <input type="hidden" name="aksi" value="revisi">
                  <div class="form-group">
                    <label class="form-label" for="catatan_revisi">Catatan Revisi</label>
                    <textarea
                      id="catatan_revisi"
                      name="catatan_revisi"
                      rows="3"
                      class="form-control"
                      placeholder="Tuliskan bagian desain yang perlu diperbaiki..."
                      required
                    ></textarea>
                  </div>
                  <button type="submit" class="btn btn-danger-outline">Minta Revisi</button>
                </form>
              </div>
            <?php elseif ($order['status_proofing'] === 'revisi'): ?>
              <div class="alert alert-warning" style="margin-bottom:0;">
                Permintaan revisi telah dikirim. Menunggu operator mengunggah pratinjau terbaru.
              </div>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <p style="margin:0;">
            Status pratinjau saat ini:
            <span class="badge <?= e(badgeClassForProofing((string) $order['status_proofing'])) ?>">
              <?= e((string) $order['status_proofing']) ?>
            </span>
          </p>
          <p class="form-hint" style="margin-top:8px;">
            <a href="<?= e(appUrl('login.php?return_to=' . urlencode('lacak.php?kode=' . (string) $order['kode_pesanan']))) ?>">
              Login sebagai pemesan untuk menyetujui atau meminta revisi pratinjau
            </a>
          </p>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <section class="card" aria-label="Riwayat waktu produksi">
      <div class="card-header">
        <h2 class="card-title">Riwayat Waktu Produksi</h2>
      </div>

      <?php if ($timeline === []): ?>
        <p class="page-subtitle">Belum ada catatan riwayat produksi.</p>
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
<?php endif; ?>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
