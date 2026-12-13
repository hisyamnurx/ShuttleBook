<div class="sb-auth-wrap sb-animate-in">
  <div class="sb-auth-side">
    <div>
      <a href="/" class="sb-auth-brand">
        <img src="/assets/img/shuttlebook-logo.png" alt="Logo ShuttleBook" style="width:42px;height:42px;background:#fff;padding:4px;border-radius:10px">
        <span style="font-family:var(--sb-font-display);font-weight:800;font-size:1.3rem">ShuttleBook</span>
      </a>
      <h1 style="color:#fff;font-size:1.9rem;margin-bottom:12px">Buat akun Penyewa baru.</h1>
      <p style="color:rgba(255,255,255,0.84);font-size:0.93rem">Pesan slot lapangan secara real-time, atur ulang jadwal, sewa raket, dan simpan seluruh riwayat transaksi Anda.</p>
    </div>
    <div style="font-size:0.84rem;color:rgba(255,255,255,0.8)">
      Pendaftaran publik hanya membentuk akun berperan <strong>Penyewa</strong> sesuai aturan keamanan sistem.
    </div>
  </div>

  <div class="sb-auth-form">
    <h2 style="font-size:1.45rem;margin-bottom:6px">Daftar Akun</h2>
    <p style="color:var(--sb-text-secondary);font-size:0.9rem;margin-bottom:20px">Lengkapi data diri Anda di bawah ini.</p>

    <form action="/register" method="post" style="display:flex;flex-direction:column;gap:14px">
      <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">

      <div class="sb-field">
        <label class="sb-label" for="txtNama">Nama Lengkap <span class="req">*</span></label>
        <input class="sb-input <?= isset($errors['nama_lengkap']) ? 'is-error' : '' ?>" id="txtNama" name="nama_lengkap" type="text" required value="<?= e($old['nama_lengkap'] ?? '') ?>" placeholder="Nama lengkap Anda">
        <?php if (isset($errors['nama_lengkap'])): ?><span class="sb-field-error"><?= e($errors['nama_lengkap']) ?></span><?php endif; ?>
      </div>

      <div class="sb-grid-2">
        <div class="sb-field">
          <label class="sb-label" for="txtEmail">Email <span class="req">*</span></label>
          <input class="sb-input <?= isset($errors['email']) ? 'is-error' : '' ?>" id="txtEmail" name="email" type="email" required value="<?= e($old['email'] ?? '') ?>" placeholder="nama@contoh.com">
          <?php if (isset($errors['email'])): ?><span class="sb-field-error"><?= e($errors['email']) ?></span><?php endif; ?>
        </div>
        <div class="sb-field">
          <label class="sb-label" for="txtTelp">No. Telepon <span class="req">*</span></label>
          <input class="sb-input <?= isset($errors['no_telp']) ? 'is-error' : '' ?>" id="txtTelp" name="no_telp" type="tel" required value="<?= e($old['no_telp'] ?? '') ?>" placeholder="0812xxxxxxxx">
          <?php if (isset($errors['no_telp'])): ?><span class="sb-field-error"><?= e($errors['no_telp']) ?></span><?php endif; ?>
        </div>
      </div>

      <div class="sb-field">
        <label class="sb-label" for="txtUser">Username <span class="req">*</span></label>
        <input class="sb-input <?= isset($errors['username']) ? 'is-error' : '' ?>" id="txtUser" name="username" type="text" required value="<?= e($old['username'] ?? '') ?>" placeholder="Min. 4 karakter huruf/angka/_">
        <?php if (isset($errors['username'])): ?><span class="sb-field-error"><?= e($errors['username']) ?></span><?php endif; ?>
      </div>

      <div class="sb-grid-2">
        <div class="sb-field">
          <label class="sb-label" for="txtPassReg">Kata Sandi <span class="req">*</span></label>
          <div class="sb-input-group">
            <input class="sb-input <?= isset($errors['password']) ? 'is-error' : '' ?>" id="txtPassReg" name="password" type="password" required autocomplete="new-password" placeholder="Min. 6 karakter">
            <?php $passwordFieldId = 'txtPassReg'; require dirname(__DIR__) . '/partials/password_toggle.php'; ?>
          </div>
          <?php if (isset($errors['password'])): ?><span class="sb-field-error"><?= e($errors['password']) ?></span><?php endif; ?>
        </div>

        <div class="sb-field">
          <label class="sb-label" for="txtPassConf">Konfirmasi Sandi <span class="req">*</span></label>
          <div class="sb-input-group">
            <input class="sb-input <?= isset($errors['password_confirm']) ? 'is-error' : '' ?>" id="txtPassConf" name="password_confirm" type="password" required autocomplete="new-password" placeholder="Ulangi kata sandi">
            <?php $passwordFieldId = 'txtPassConf'; require dirname(__DIR__) . '/partials/password_toggle.php'; ?>
          </div>
          <?php if (isset($errors['password_confirm'])): ?><span class="sb-field-error"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
        </div>
      </div>

      <button class="sb-btn sb-btn--orange sb-btn--pill sb-btn--block" id="btnDaftar" type="submit" style="margin-top:6px">Daftar Sekarang</button>
    </form>

    <p style="margin-top:18px;font-size:0.88rem;color:var(--sb-text-secondary);text-align:center">
      Sudah memiliki akun? <a href="/login" style="font-weight:700">Masuk di sini</a>
    </p>
    <div style="margin-top:12px;text-align:center">
      <a href="/" class="sb-auth-back">
        <svg class="sb-icon-inline" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        <span>Kembali ke Beranda</span>
      </a>
    </div>
  </div>
</div>
