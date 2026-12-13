<?php
$active = $activeNav ?? 'dashboard';
$pendingBadge = (int) ($pendingCount ?? 0);
$initials = 'AD';
if (isset($currentUser)) {
    $words = preg_split('/\s+/', trim($currentUser->getNamaLengkap())) ?: [];
    $initials = strtoupper(substr($words[0] ?? 'A', 0, 1) . substr($words[1] ?? 'D', 0, 1));
}
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'Panel Admin | ShuttleBook') ?></title>
  <link rel="icon" type="image/png" href="/assets/img/shuttlebook-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/tokens.css">
  <link rel="stylesheet" href="/assets/css/base.css">
  <link rel="stylesheet" href="/assets/css/layout.css">
  <link rel="stylesheet" href="/assets/css/components.css">
  <link rel="stylesheet" href="/assets/css/pages.css">
</head>
<body>
<div class="sb-admin-shell">
  <div class="sb-mobile-drawer__backdrop" id="sb-admin-backdrop" data-admin-nav-close style="display:none;position:fixed;inset:0;z-index:190"></div>
  <aside class="sb-sidebar" id="sb-admin-sidebar">
    <div class="sb-sidebar__brand">
      <img src="/assets/img/shuttlebook-logo.png" alt="Logo ShuttleBook">
      <div>
        <div class="sb-sidebar__title">ShuttleBook</div>
        <div class="sb-sidebar__sub">Panel admin</div>
      </div>
    </div>

    <div>
      <div class="sb-sidebar__section">Operasional</div>
      <nav class="sb-sidebar__nav" aria-label="Navigasi admin">
        <a class="sb-sidebar__link <?= $active === 'dashboard' ? 'is-active' : '' ?>" href="/admin">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
          Dashboard
        </a>
        <a class="sb-sidebar__link <?= $active === 'reservasi' ? 'is-active' : '' ?>" href="/admin/reservasi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          Reservasi
        </a>
        <a class="sb-sidebar__link <?= $active === 'lapangan' ? 'is-active' : '' ?>" href="/admin/lapangan">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="12" y1="5" x2="12" y2="19"/></svg>
          Lapangan &amp; jadwal
        </a>
        <a class="sb-sidebar__link <?= $active === 'kasir' ? 'is-active' : '' ?>" href="/admin/kasir">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
          Kasir / POS
          <?php if ($pendingBadge > 0): ?>
            <span style="margin-left:auto;background:var(--sb-accent);color:var(--sb-ink);font-size:0.72rem;font-weight:800;padding:2px 8px;border-radius:99px"><?= $pendingBadge ?></span>
          <?php endif; ?>
        </a>
        <a class="sb-sidebar__link <?= $active === 'inventori' ? 'is-active' : '' ?>" href="/admin/inventori">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
          Inventori &amp; Stok
        </a>
        <a class="sb-sidebar__link <?= $active === 'laporan' ? 'is-active' : '' ?>" href="/admin/laporan">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>
          Laporan
        </a>
      </nav>
    </div>

    <div class="sb-sidebar__footer">
      <a class="sb-sidebar__link" href="/">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
        Lihat Situs Penyewa
      </a>
    </div>
  </aside>

  <div class="sb-admin-main">
    <header class="sb-admin-header">
      <div class="sb-admin-header__left">
        <button class="sb-btn sb-btn--outline sb-btn--sm sb-admin-mobile-btn" type="button" data-admin-nav-open aria-label="Buka menu admin">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
          Menu
        </button>
        <span class="sb-admin-header__title"><?= e(explode('|', $pageTitle ?? 'Panel Admin')[0]) ?></span>
      </div>

      <div class="sb-admin-header__actions">
        <a href="/admin/kasir" class="sb-btn sb-btn--ghost sb-btn--sm sb-admin-pending-link" title="Transaksi Menunggu Kasir">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
          <?php if ($pendingBadge > 0): ?>
            <span class="sb-badge sb-badge--warning sb-hide-xs"><?= $pendingBadge ?> Pending</span>
            <span class="sb-cart-badge sb-show-xs-only"><?= $pendingBadge ?></span>
          <?php endif; ?>
        </a>
        <div class="sb-topbar__desktop-auth" style="gap:8px">
          <span style="width:34px;height:34px;border-radius:50%;background:var(--sb-primary-soft);color:var(--sb-primary-dark);font-weight:700;font-size:0.82rem;display:inline-flex;align-items:center;justify-content:center"><?= e($initials) ?></span>
          <span style="font-weight:600;font-size:0.88rem"><?= e($currentUser?->getNamaLengkap() ?? 'Admin') ?></span>
        </div>
        <form action="/logout" method="post" style="margin:0">
          <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
          <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit">Keluar</button>
        </form>
      </div>
    </header>

    <div class="sb-toast-stack" id="sb-toast-stack" aria-live="polite"></div>
    <script type="application/json" id="sb-flash-json"><?= json_encode($flashes ?? [], JSON_UNESCAPED_UNICODE) ?></script>

    <main class="sb-admin-content">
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
    </main>
  </div>
</div>

<script src="/assets/js/app.js?v=20261210"></script>
<script src="/assets/js/booking.js"></script>
<script src="/assets/js/cart-pos.js?v=20261210"></script>
<script src="/assets/js/charts.js?v=20261210"></script>
</body>
</html>
