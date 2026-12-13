<div class="sb-auth-wrap sb-animate-in">
  <div class="sb-auth-side">
    <div>
      <a href="/" class="sb-auth-brand">
        <img src="/assets/img/shuttlebook-logo.png" alt="Logo ShuttleBook" style="width:42px;height:42px;background:#fff;padding:4px;border-radius:10px">
        <span style="font-family:var(--sb-font-display);font-weight:800;font-size:1.3rem">ShuttleBook</span>
      </a>
      <h1 style="color:#fff;font-size:1.95rem;margin-bottom:12px">Masuk ke akun Anda.</h1>
      <p style="color:rgba(255,255,255,0.84);font-size:0.93rem">Kelola reservasi lapangan, penyewaan raket, pembayaran digital sandbox, dan unduh invoice resmi secara terpusat.</p>
    </div>

  </div>

  <div class="sb-auth-form">
    <h2 style="font-size:1.45rem;margin-bottom:6px">Masuk</h2>
    <p style="color:var(--sb-text-secondary);font-size:0.9rem;margin-bottom:22px">Gunakan username atau email terdaftar Anda.</p>

    <?php if (!empty($loginError)): ?>
      <div class="sb-alert sb-alert--error" style="margin-bottom:16px"><?= e($loginError) ?></div>
    <?php endif; ?>

    <form action="/login" method="post" style="display:flex;flex-direction:column;gap:16px">
      <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">

      <div class="sb-field">
        <label class="sb-label" for="txtLogin">Username atau Email <span class="req">*</span></label>
        <input class="sb-input" id="txtLogin" name="identitas" type="text" required autocomplete="username" placeholder="Username atau email" value="<?= e($oldIdentitas ?? '') ?>">
      </div>

      <div class="sb-field">
        <label class="sb-label" for="txtPass">Kata Sandi <span class="req">*</span></label>
        <div class="sb-input-group">
          <input class="sb-input" id="txtPass" name="password" type="password" required autocomplete="current-password" placeholder="Masukkan kata sandi">
          <?php $passwordFieldId = 'txtPass'; require dirname(__DIR__) . '/partials/password_toggle.php'; ?>
        </div>
      </div>

      <button class="sb-btn sb-btn--primary sb-btn--pill sb-btn--block" id="btnLogin" type="submit" style="margin-top:4px">Masuk ke ShuttleBook</button>
    </form>

    <p style="margin-top:20px;font-size:0.88rem;color:var(--sb-text-secondary);text-align:center">
      Belum punya akun? <a href="/register" style="font-weight:700">Daftar akun Penyewa</a>
    </p>
    <div style="margin-top:12px;text-align:center">
      <a href="/" class="sb-auth-back">
        <svg class="sb-icon-inline" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        <span>Kembali ke Beranda</span>
      </a>
    </div>
  </div>
</div>
