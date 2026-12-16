<?php
use ShuttleBook\Domain\Role;
$active = $activeNav ?? '';
$isAdmin = isset($currentUser) && $currentUser->getRole() === Role::ADMIN;
$cartQty = (int) ($cartCount ?? 0);
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'ShuttleBook') ?></title>
  <link rel="icon" type="image/png" href="/assets/img/shuttlebook-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/tokens.css">
  <link rel="stylesheet" href="/assets/css/base.css">
  <link rel="stylesheet" href="/assets/css/layout.css">
  <link rel="stylesheet" href="/assets/css/components.css?v=20261210-password">
  <link rel="stylesheet" href="/assets/css/pages.css">
</head>
<body>
<div class="sb-page-wrap">
  <header class="sb-topbar">
    <div class="sb-container sb-topbar__inner">
      <a class="sb-brand" href="/">
        <img class="sb-brand__logo" src="/assets/img/shuttlebook-logo.png" alt="Logo ShuttleBook">
        <span>ShuttleBook</span>
      </a>

      <nav class="sb-nav" aria-label="Navigasi utama">
        <a class="sb-nav__link <?= $active === 'beranda' ? 'is-active' : '' ?>" href="/">Beranda</a>
        <a class="sb-nav__link <?= $active === 'jadwal' ? 'is-active' : '' ?>" href="/jadwal">Lapangan</a>
        <a class="sb-nav__link <?= $active === 'katalog' ? 'is-active' : '' ?>" href="/katalog">Katalog</a>
        <?php if (isset($currentUser)): ?>
          <a class="sb-nav__link <?= $active === 'riwayat' ? 'is-active' : '' ?>" href="/riwayat">Reservasi saya</a>
          <?php if ($isAdmin): ?>
            <a class="sb-nav__link" href="/admin">Panel Admin</a>
          <?php endif; ?>
        <?php endif; ?>
      </nav>

      <div class="sb-topbar__actions">
        <a class="sb-cart-link" href="/keranjang" aria-label="Keranjang belanja">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>
          <?php if ($cartQty > 0): ?>
            <span class="sb-cart-badge" id="sbCartBadge"><?= $cartQty ?></span>
          <?php endif; ?>
        </a>

        <div class="sb-topbar__desktop-auth">
          <?php if (isset($currentUser)): ?>
            <a class="sb-btn sb-btn--ghost sb-btn--sm" href="/profil">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              <?= e($currentUser->getUsername()) ?>
            </a>
            <form action="/logout" method="post" style="margin:0">
              <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
              <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit">Keluar</button>
            </form>
          <?php else: ?>
            <a class="sb-btn sb-btn--ghost sb-btn--sm" href="/login">Akun saya</a>
          <?php endif; ?>
          <a class="sb-btn sb-btn--orange sb-btn--sm sb-btn--pill" href="/jadwal">Pesan lapangan</a>
        </div>

        <button class="sb-mobile-toggle" type="button" data-mobile-nav-open aria-label="Buka menu navigasi">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
      </div>
    </div>
  </header>

  <!-- Panel navigasi ponsel -->
  <div class="sb-mobile-drawer" id="sb-mobile-drawer" aria-hidden="true">
    <div class="sb-mobile-drawer__backdrop" data-mobile-nav-close></div>
    <div class="sb-mobile-drawer__panel">
      <div style="display:flex;align-items:center;justify-content:space-between">
        <span class="sb-brand"><img class="sb-brand__logo" src="/assets/img/shuttlebook-logo.png" alt="Logo"><span>ShuttleBook</span></span>
        <button class="sb-btn sb-btn--ghost sb-btn--sm" type="button" data-mobile-nav-close>Tutup</button>
      </div>
      <div style="display:flex;flex-direction:column;gap:6px">
        <a class="sb-nav__link <?= $active === 'beranda' ? 'is-active' : '' ?>" href="/">Beranda</a>
        <a class="sb-nav__link <?= $active === 'jadwal' ? 'is-active' : '' ?>" href="/jadwal">Lapangan &amp; Jadwal</a>
        <a class="sb-nav__link <?= $active === 'katalog' ? 'is-active' : '' ?>" href="/katalog">Katalog Produk &amp; Raket</a>
        <a class="sb-nav__link <?= $active === 'keranjang' ? 'is-active' : '' ?>" href="/keranjang">Keranjang (<?= $cartQty ?>)</a>
        <?php if (isset($currentUser)): ?>
          <a class="sb-nav__link <?= $active === 'riwayat' ? 'is-active' : '' ?>" href="/riwayat">Reservasi &amp; Transaksi</a>
          <a class="sb-nav__link <?= $active === 'profil' ? 'is-active' : '' ?>" href="/profil">Profil Saya</a>
          <?php if ($isAdmin): ?>
            <a class="sb-nav__link" href="/admin">Panel Admin</a>
          <?php endif; ?>
        <?php else: ?>
          <a class="sb-nav__link" href="/login">Masuk Akun</a>
          <a class="sb-nav__link" href="/register">Daftar Akun</a>
        <?php endif; ?>
      </div>
      <div style="margin-top:auto;display:flex;flex-direction:column;gap:10px">
        <a class="sb-btn sb-btn--orange sb-btn--pill sb-btn--block" href="/jadwal">Pesan lapangan</a>
        <?php if (isset($currentUser)): ?>
          <form action="/logout" method="post">
            <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
            <button class="sb-btn sb-btn--outline sb-btn--block" type="submit">Keluar</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="sb-toast-stack" id="sb-toast-stack" aria-live="polite"></div>
  <script type="application/json" id="sb-flash-json"><?= json_encode($flashes ?? [], JSON_UNESCAPED_UNICODE) ?></script>

  <main class="sb-main">
    <div class="sb-container">
      <?php if (!empty($flashes)): ?>
        <div style="display:flex;flex-direction:column;gap:10px;margin-bottom:18px" class="sb-animate-in">
          <?php foreach ($flashes as $fl): ?>
            <div class="sb-alert sb-alert--<?= e($fl['type'] === 'error' ? 'error' : ($fl['type'] === 'success' ? 'success' : ($fl['type'] === 'warning' ? 'warning' : 'info'))) ?>">
              <span><?= e($fl['message']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?= $content ?>
    </div>
  </main>

  <footer class="sb-footer">
    <div class="sb-container sb-footer__inner">
      <div style="display:flex;align-items:center;gap:10px">
        <img src="/assets/img/shuttlebook-logo.png" alt="ShuttleBook" style="width:24px;height:24px;object-fit:contain">
        <strong style="color:var(--sb-ink)">ShuttleBook</strong>
        <span>· Reservasi badminton dan perlengkapan bermain.</span>
      </div>
      <div class="sb-footer__links">
        <a href="/jadwal">Jadwal</a>
        <a href="/katalog">Katalog POS</a>
        <a href="/tentang">Kelompok 3 · Universitas Telkom Purwokerto</a>
      </div>
    </div>
  </footer>
</div>

<script src="/assets/js/app.js?v=20261210"></script>
<script src="/assets/js/booking.js?v=multi16"></script>
<script src="/assets/js/cart-pos.js?v=20261210"></script>
</body>
</html>
