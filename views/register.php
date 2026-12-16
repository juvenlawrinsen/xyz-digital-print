<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/header.php';
?>

<div class="auth-wrap">
  <div class="card">
    <div class="card-header">
      <h1 class="card-title">Daftar Akun Pelanggan</h1>
    </div>

    <?php if (!empty($error)): ?>
      <div class="alert alert-error" role="alert"><?= e((string) $error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(appUrl('register.php')) ?>" novalidate>
      <?= csrfField() ?>

      <div class="form-group">
        <label class="form-label" for="reg-nama">Nama Lengkap</label>
        <input
          id="reg-nama"
          class="form-control<?= isset($errors['nama_lengkap']) ? ' is-invalid' : '' ?>"
          type="text"
          name="nama_lengkap"
          maxlength="100"
          value="<?= e((string) ($old['nama_lengkap'] ?? '')) ?>"
          autocomplete="name"
          required
        >
        <?php if (isset($errors['nama_lengkap'])): ?>
          <p class="field-error"><?= e((string) $errors['nama_lengkap']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="reg-email">Email</label>
        <input
          id="reg-email"
          class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
          type="email"
          name="email"
          maxlength="100"
          value="<?= e((string) ($old['email'] ?? '')) ?>"
          autocomplete="email"
          required
        >
        <?php if (isset($errors['email'])): ?>
          <p class="field-error"><?= e((string) $errors['email']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="reg-telepon">Nomor Telepon / WhatsApp</label>
        <input
          id="reg-telepon"
          class="form-control<?= isset($errors['no_telepon']) ? ' is-invalid' : '' ?>"
          type="tel"
          name="no_telepon"
          maxlength="20"
          value="<?= e((string) ($old['no_telepon'] ?? '')) ?>"
          autocomplete="tel"
          required
        >
        <?php if (isset($errors['no_telepon'])): ?>
          <p class="field-error"><?= e((string) $errors['no_telepon']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="reg-password">Kata Sandi</label>
        <input
          id="reg-password"
          class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
          type="password"
          name="password"
          minlength="6"
          autocomplete="new-password"
          required
        >
        <p class="form-hint">Minimal 6 karakter.</p>
        <?php if (isset($errors['password'])): ?>
          <p class="field-error"><?= e((string) $errors['password']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="reg-password-confirm">Konfirmasi Kata Sandi</label>
        <input
          id="reg-password-confirm"
          class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>"
          type="password"
          name="password_confirm"
          minlength="6"
          autocomplete="new-password"
          required
        >
        <?php if (isset($errors['password_confirm'])): ?>
          <p class="field-error"><?= e((string) $errors['password_confirm']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <button type="submit" class="btn btn-primary btn-block">Daftar Akun</button>
      </div>
    </form>

    <p class="form-hint">
      Sudah memiliki akun?
      <a href="<?= e(appUrl('login.php')) ?>">Login di sini</a>.
    </p>
  </div>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
