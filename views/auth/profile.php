<div class="sb-page-head">
  <div>
    <h1>Profil &amp; Keamanan Akun</h1>
    <p class="sb-page-head__sub">Kelola informasi pribadi dan kata sandi akun ShuttleBook Anda.</p>
  </div>
  <span class="sb-badge sb-badge--success"><?= e($user->getRole()->value) ?> · <?= e($user->getStatus()->value) ?></span>
</div>

<div class="sb-grid-2 sb-stagger">
  <section class="sb-card">
    <div class="sb-card__header">
      <div>
        <h2 class="sb-card__title">Informasi Profil</h2>
        <p class="sb-card__sub">Username: <strong><?= e($user->getUsername()) ?></strong></p>
      </div>
    </div>
    <form action="/profil" method="post" style="display:flex;flex-direction:column;gap:14px">
      <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
      <div class="sb-field">
        <label class="sb-label" for="txtNama">Nama Lengkap <span class="req">*</span></label>
        <input class="sb-input <?= isset($errors['nama_lengkap']) ? 'is-error' : '' ?>" id="txtNama" name="nama_lengkap" type="text" required value="<?= e($user->getNamaLengkap()) ?>">
        <?php if (isset($errors['nama_lengkap'])): ?><span class="sb-field-error"><?= e($errors['nama_lengkap']) ?></span><?php endif; ?>
      </div>
      <div class="sb-field">
        <label class="sb-label" for="txtEmail">Email <span class="req">*</span></label>
        <input class="sb-input <?= isset($errors['email']) ? 'is-error' : '' ?>" id="txtEmail" name="email" type="email" required value="<?= e($user->getEmail()) ?>">
        <?php if (isset($errors['email'])): ?><span class="sb-field-error"><?= e($errors['email']) ?></span><?php endif; ?>
      </div>
      <div class="sb-field">
        <label class="sb-label" for="txtTelp">No. Telepon <span class="req">*</span></label>
        <input class="sb-input <?= isset($errors['no_telp']) ? 'is-error' : '' ?>" id="txtTelp" name="no_telp" type="tel" required value="<?= e($user->getNoTelp()) ?>">
        <?php if (isset($errors['no_telp'])): ?><span class="sb-field-error"><?= e($errors['no_telp']) ?></span><?php endif; ?>
      </div>
      <button class="sb-btn sb-btn--primary sb-btn--pill" id="btnSimpan" type="submit" style="align-self:flex-start">Simpan Perubahan</button>
    </form>
  </section>

  <section class="sb-card">
    <div class="sb-card__header">
      <div>
        <h2 class="sb-card__title">Ubah Kata Sandi</h2>
        <p class="sb-card__sub">Membutuhkan verifikasi kata sandi lama sebelum disimpan.</p>
      </div>
    </div>
    <form action="/profil/password" method="post" style="display:flex;flex-direction:column;gap:14px">
      <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
      <div class="sb-field">
        <label class="sb-label" for="txtPassLama">Kata Sandi Lama <span class="req">*</span></label>
        <div class="sb-input-group">
          <input class="sb-input <?= isset($errors['password_lama']) ? 'is-error' : '' ?>" id="txtPassLama" name="password_lama" type="password" required autocomplete="current-password">
          <?php $passwordFieldId = 'txtPassLama'; require dirname(__DIR__) . '/partials/password_toggle.php'; ?>
        </div>
        <?php if (isset($errors['password_lama'])): ?><span class="sb-field-error"><?= e($errors['password_lama']) ?></span><?php endif; ?>
      </div>
      <div class="sb-field">
        <label class="sb-label" for="txtPassBaru">Kata Sandi Baru <span class="req">*</span></label>
        <div class="sb-input-group">
          <input class="sb-input <?= isset($errors['password_baru']) ? 'is-error' : '' ?>" id="txtPassBaru" name="password_baru" type="password" required autocomplete="new-password" placeholder="Minimal 6 karakter">
          <?php $passwordFieldId = 'txtPassBaru'; require dirname(__DIR__) . '/partials/password_toggle.php'; ?>
        </div>
        <?php if (isset($errors['password_baru'])): ?><span class="sb-field-error"><?= e($errors['password_baru']) ?></span><?php endif; ?>
      </div>
      <div class="sb-field">
        <label class="sb-label" for="txtPassKonf">Konfirmasi Kata Sandi Baru <span class="req">*</span></label>
        <div class="sb-input-group">
          <input class="sb-input <?= isset($errors['password_konfirmasi']) ? 'is-error' : '' ?>" id="txtPassKonf" name="password_konfirmasi" type="password" required autocomplete="new-password">
          <?php $passwordFieldId = 'txtPassKonf'; require dirname(__DIR__) . '/partials/password_toggle.php'; ?>
        </div>
        <?php if (isset($errors['password_konfirmasi'])): ?><span class="sb-field-error"><?= e($errors['password_konfirmasi']) ?></span><?php endif; ?>
      </div>
      <button class="sb-btn sb-btn--outline sb-btn--pill" type="submit" style="align-self:flex-start">Perbarui Kata Sandi</button>
    </form>
  </section>
</div>
