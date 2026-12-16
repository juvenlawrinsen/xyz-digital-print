<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/header.php';

$isEditing = $editingProduct !== null && ($editingProduct['id_produk'] ?? '') !== '';
$editId = $isEditing ? (string) $editingProduct['id_produk'] : '';
$editNama = (string) ($editingProduct['nama_produk'] ?? '');
$editKategori = (string) ($editingProduct['kategori'] ?? 'dimensi');
$editHarga = (string) ($editingProduct['harga_dasar'] ?? '');
$editMin = (string) ($editingProduct['minimal_order'] ?? '1');
$editEst = (string) ($editingProduct['estimasi_hari'] ?? '2');
$editAktif = (string) ($editingProduct['status_aktif'] ?? '1');
?>

<div class="admin-shell">
  <?php require dirname(__DIR__, 2) . '/includes/admin_sidebar.php'; ?>

  <div class="stack-md">
    <div class="section-head" style="margin-bottom:0;">
      <div>
        <h1 class="page-title">Kelola Katalog Produk</h1>
        <p class="page-subtitle">Tambah produk baru, ubah harga dasar, atau aktif/nonaktifkan produk.</p>
      </div>
    </div>

    <section class="card" aria-label="Form produk">
      <div class="card-header">
        <h2 class="card-title"><?= $isEditing ? 'Ubah Produk #' . e($editId) : 'Tambah Produk Baru' ?></h2>
        <?php if ($isEditing): ?>
          <a class="btn btn-outline btn-sm" href="<?= e(appUrl('admin/produk.php')) ?>">Batal Edit</a>
        <?php endif; ?>
      </div>

      <form method="post" action="<?= e(appUrl('admin/produk.php')) ?>" novalidate>
        <?= csrfField() ?>
        <input type="hidden" name="id_produk" value="<?= e($editId) ?>">

        <div class="form-grid form-group">
          <div>
            <label class="form-label" for="prod-nama">Nama Produk</label>
            <input
              id="prod-nama"
              name="nama_produk"
              type="text"
              maxlength="100"
              class="form-control<?= isset($errors['nama_produk']) ? ' is-invalid' : '' ?>"
              value="<?= e($editNama) ?>"
              required
            >
            <?php if (isset($errors['nama_produk'])): ?>
              <p class="field-error"><?= e((string) $errors['nama_produk']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label" for="prod-kategori">Kategori</label>
            <select
              id="prod-kategori"
              name="kategori"
              class="form-control<?= isset($errors['kategori']) ? ' is-invalid' : '' ?>"
              required
            >
              <option value="dimensi" <?= $editKategori === 'dimensi' ? 'selected' : '' ?>>dimensi (per m²)</option>
              <option value="merchandise_po" <?= $editKategori === 'merchandise_po' ? 'selected' : '' ?>>merchandise_po (per pcs)</option>
            </select>
            <?php if (isset($errors['kategori'])): ?>
              <p class="field-error"><?= e((string) $errors['kategori']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label" for="prod-harga">Harga Dasar (Rp)</label>
            <input
              id="prod-harga"
              name="harga_dasar"
              type="number"
              min="1"
              step="0.01"
              class="form-control mono<?= isset($errors['harga_dasar']) ? ' is-invalid' : '' ?>"
              value="<?= e($editHarga) ?>"
              required
            >
            <?php if (isset($errors['harga_dasar'])): ?>
              <p class="field-error"><?= e((string) $errors['harga_dasar']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label" for="prod-min">Minimal Order</label>
            <input
              id="prod-min"
              name="minimal_order"
              type="number"
              min="1"
              max="100000"
              step="1"
              class="form-control mono<?= isset($errors['minimal_order']) ? ' is-invalid' : '' ?>"
              value="<?= e($editMin) ?>"
              required
            >
            <?php if (isset($errors['minimal_order'])): ?>
              <p class="field-error"><?= e((string) $errors['minimal_order']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label" for="prod-est">Estimasi Hari Pengerjaan</label>
            <input
              id="prod-est"
              name="estimasi_hari"
              type="number"
              min="1"
              max="365"
              step="1"
              class="form-control mono<?= isset($errors['estimasi_hari']) ? ' is-invalid' : '' ?>"
              value="<?= e($editEst) ?>"
              required
            >
            <?php if (isset($errors['estimasi_hari'])): ?>
              <p class="field-error"><?= e((string) $errors['estimasi_hari']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label" for="prod-aktif">Status Aktif</label>
            <select
              id="prod-aktif"
              name="status_aktif"
              class="form-control<?= isset($errors['status_aktif']) ? ' is-invalid' : '' ?>"
            >
              <option value="1" <?= $editAktif === '1' ? 'selected' : '' ?>>Aktif (Tampil di Katalog)</option>
              <option value="0" <?= $editAktif === '0' ? 'selected' : '' ?>>Nonaktif (Disembunyikan)</option>
            </select>
            <?php if (isset($errors['status_aktif'])): ?>
              <p class="field-error"><?= e((string) $errors['status_aktif']) ?></p>
            <?php endif; ?>
          </div>
        </div>

        <button type="submit" class="btn btn-primary">
          <?= $isEditing ? 'Simpan Perubahan Produk' : 'Tambah Produk' ?>
        </button>
      </form>
    </section>

    <section class="card" aria-label="Daftar produk">
      <div class="card-header">
        <h2 class="card-title">Daftar Produk</h2>
      </div>

      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Nama Produk</th>
              <th>Kategori</th>
              <th>Harga Dasar</th>
              <th>Min. Order</th>
              <th>Estimasi</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($products as $prod): ?>
              <tr>
                <td class="mono"><?= e((string) $prod['id_produk']) ?></td>
                <td><strong><?= e((string) $prod['nama_produk']) ?></strong></td>
                <td class="mono"><?= e((string) $prod['kategori']) ?></td>
                <td class="mono"><?= e(formatRp($prod['harga_dasar'])) ?></td>
                <td class="mono"><?= e((string) $prod['minimal_order']) ?></td>
                <td class="mono"><?= e((string) $prod['estimasi_hari']) ?> hari</td>
                <td>
                  <?php if ((int) $prod['status_aktif'] === 1): ?>
                    <span class="badge badge-ok">Aktif</span>
                  <?php else: ?>
                    <span class="badge badge-err">Nonaktif</span>
                  <?php endif; ?>
                </td>
                <td>
                  <a class="btn btn-outline btn-sm" href="<?= e(appUrl('admin/produk.php?edit=' . (int) $prod['id_produk'])) ?>">Edit</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
