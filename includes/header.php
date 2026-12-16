<?php
declare(strict_types=1);

$user = currentUser();
$flash = flashGet();
$activeNav = $activeNav ?? 'beranda';
$pageTitle = $pageTitle ?? 'XYZ Digital Print';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <link rel="stylesheet" href="<?= e(appUrl('assets/css/style.css')) ?>">
</head>
<body>
  <header class="site-header no-print">
    <div class="container navbar">
      <a class="brand" href="<?= e(appUrl('index.php')) ?>">
        <span class="brand-mark" aria-hidden="true">XYZ</span>
        <span>XYZ Digital Print</span>
      </a>

      <button
        id="nav-toggle"
        type="button"
        class="nav-toggle"
        aria-expanded="false"
        aria-controls="nav-menu"
      >
        Menu
      </button>

      <div id="nav-menu" class="nav-collapse">
        <nav aria-label="Navigasi utama">
          <ul class="nav-links">
            <li>
              <a class="nav-link<?= $activeNav === 'beranda' ? ' is-active' : '' ?>" href="<?= e(appUrl('index.php')) ?>">Beranda</a>
            </li>
            <li>
              <a class="nav-link<?= $activeNav === 'katalog' ? ' is-active' : '' ?>" href="<?= e(appUrl('index.php#katalog')) ?>">Katalog</a>
            </li>
            <li>
              <a class="nav-link<?= $activeNav === 'pesan' ? ' is-active' : '' ?>" href="<?= e(appUrl('pesan.php')) ?>">Pesan</a>
            </li>
            <li>
              <a class="nav-link<?= $activeNav === 'lacak' ? ' is-active' : '' ?>" href="<?= e(appUrl('lacak.php')) ?>">Lacak Pesanan</a>
            </li>
          </ul>
        </nav>

        <div class="nav-actions">
          <?php if ($user === null): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(appUrl('login.php')) ?>">Login</a>
            <a class="btn btn-primary btn-sm" href="<?= e(appUrl('register.php')) ?>">Daftar</a>
          <?php elseif ($user['role'] === 'admin'): ?>
            <a class="btn btn-outline btn-sm<?= str_starts_with($activeNav, 'admin_') ? ' is-active' : '' ?>" href="<?= e(appUrl('admin/index.php')) ?>">Dashboard Admin</a>
            <span class="nav-user"><?= e($user['nama_lengkap']) ?></span>
            <form method="post" action="<?= e(appUrl('logout.php')) ?>" class="inline-form">
              <?= csrfField() ?>
              <button type="submit" class="btn btn-outline btn-sm">Keluar</button>
            </form>
          <?php else: ?>
            <a class="btn btn-outline btn-sm<?= $activeNav === 'pesanan_saya' ? ' is-active' : '' ?>" href="<?= e(appUrl('pesanan_saya.php')) ?>">Pesanan Saya</a>
            <span class="nav-user"><?= e($user['nama_lengkap']) ?></span>
            <form method="post" action="<?= e(appUrl('logout.php')) ?>" class="inline-form">
              <?= csrfField() ?>
              <button type="submit" class="btn btn-outline btn-sm">Keluar</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </header>

  <main class="page-section">
    <div class="container">
      <?php if ($flash !== null && $flash['message'] !== ''): ?>
        <?php
          $alertClass = match ($flash['type']) {
              'success' => 'alert-success',
              'error' => 'alert-error',
              default => 'alert-warning',
          };
        ?>
        <div class="alert <?= e($alertClass) ?> no-print" role="status">
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>
