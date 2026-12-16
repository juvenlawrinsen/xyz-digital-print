<?php
declare(strict_types=1);

$extraScripts = $extraScripts ?? [];
?>
    </div>
  </main>

  <footer class="site-footer no-print">
    <div class="container footer-inner">
      <span><strong>XYZ Digital Print</strong> — Pontianak</span>
      <span>Sistem Manajemen Penjualan Pre-Order &amp; Pelacakan Produksi</span>
    </div>
  </footer>

  <script src="<?= e(appUrl('assets/js/app.js')) ?>" defer></script>
  <?php foreach ($extraScripts as $scriptPath): ?>
    <script src="<?= e(appUrl((string) $scriptPath)) ?>" defer></script>
  <?php endforeach; ?>
</body>
</html>
