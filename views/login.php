<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/header.php';
?>

<div class="auth-wrap">
  <div class="card">
    <div class="card-header">
      <h1 class="card-title">Login Akun</h1>
    </div>

    <?php if (!empty($error)): ?>
      <div class="alert alert-error" role="alert"><?= e((string) $error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(appUrl('login.php')) ?>" novalidate>
      <?= csrfField() ?>
      <?php if (!empty($returnTo)): ?>
        <input type="hidden" name="return_to" value="<?= e((string) $returnTo) ?>">
      <?php endif; ?>

      <div class="form-group">
        <label class="form-label" for="login-email">Email</label>
        <input
          id="login-email"
          class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
          type="email"
          name="email"
          value="<?= e((string) ($old['email'] ?? '')) ?>"
          autocomplete="email"
          required
        >
        <?php if (isset($errors['email'])): ?>
          <p class="field-error"><?= e((string) $errors['email']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="login-password">Kata Sandi</label>
        <input
          id="login-password"
          class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
          type="password"
          name="password"
          autocomplete="current-password"
          required
        >
        <?php if (isset($errors['password'])): ?>
          <p class="field-error"><?= e((string) $errors['password']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <button type="submit" class="btn btn-primary btn-block">Login</button>
      </div>
    </form>

    <p class="form-hint">
      Belum punya akun pelanggan?
      <a href="<?= e(appUrl('register.php')) ?>">Daftar di sini</a>.
    </p>
  </div>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
