<?php
declare(strict_types=1);

$activeNav = $activeNav ?? 'admin_dashboard';
?>
<aside class="admin-sidebar no-print" aria-label="Navigasi Admin">
  <p class="admin-sidebar-title">Panel Operator</p>
  <nav class="admin-nav">
    <a class="<?= $activeNav === 'admin_dashboard' ? 'is-active' : '' ?>" href="<?= e(appUrl('admin/index.php')) ?>">Dashboard Pesanan</a>
    <a class="<?= $activeNav === 'admin_produk' ? 'is-active' : '' ?>" href="<?= e(appUrl('admin/produk.php')) ?>">Kelola Produk</a>
    <a href="<?= e(appUrl('index.php')) ?>">Katalog Publik</a>
    <a href="<?= e(appUrl('lacak.php')) ?>">Lacak Pesanan</a>
  </nav>
</aside>
