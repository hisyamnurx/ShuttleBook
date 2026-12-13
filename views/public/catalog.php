<div class="sb-page-head">
  <div>
    <h1>Katalog Produk POS &amp; Sewa Raket</h1>
    <p class="sb-page-head__sub">Tambahkan perlengkapan atau minuman ke keranjang, dengan atau tanpa booking lapangan.</p>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <form action="/katalog" method="get" style="display:flex;gap:8px">
      <input class="sb-input" type="search" name="q" value="<?= e($search) ?>" placeholder="Cari kode atau nama item..." style="min-height:40px;width:230px">
      <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit">Cari</button>
    </form>
    <a class="sb-btn sb-btn--primary sb-btn--sm sb-btn--pill" href="/keranjang">
      Buka Keranjang (<?= (int) ($cartCount ?? 0) ?>)
    </a>
  </div>
</div>

<!-- Formulir cepat kasir sesuai DPPL UC-10 dan Tugas 9 PS-01 sampai PS-10 -->
<section class="sb-card sb-animate-in" style="margin-bottom:26px">
  <div class="sb-card__header">
    <div>
      <h2 class="sb-card__title">Input Cepat Produk POS</h2>
      <p class="sb-card__sub">Masukkan kode produk (contoh: <code>PRD-001</code>) dan jumlah untuk menambah langsung ke keranjang.</p>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      <?php foreach ($products as $p): ?>
        <button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-pick-kode="<?= e($p['kode']) ?>"><?= e($p['kode']) ?></button>
      <?php endforeach; ?>
    </div>
  </div>

  <form id="sb-pos-quick-form" action="/keranjang/add-product" method="post">
    <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
    <input type="hidden" name="return_to" value="/katalog">
    <div class="sb-pos-quick-grid">
      <div class="sb-field">
        <label class="sb-label" for="txtKode">Kode Produk <span class="req">*</span></label>
        <input class="sb-input" id="txtKode" name="kode" type="text" placeholder="Contoh: PRD-001" autocomplete="off">
      </div>

      <div class="sb-field">
        <label class="sb-label" for="numQty">Jumlah <span class="req">*</span></label>
        <input class="sb-input" id="numQty" name="qty" type="text" inputmode="numeric" value="1" placeholder="Bilangan bulat >= 1">
      </div>

      <div class="sb-field">
        <span class="sb-label">Harga Satuan</span>
        <div class="sb-pos-metric" id="lblHarga">-</div>
      </div>

      <div class="sb-field">
        <span class="sb-label">Subtotal</span>
        <div class="sb-pos-metric sb-pos-metric--total" id="lblSubtotal">-</div>
      </div>

      <button class="sb-btn sb-btn--orange sb-btn--pill" id="btnTambah" type="submit" style="height:44px">Tambah Item</button>
    </div>
    <div class="sb-pos-lookup-hint" id="lblProdukNama"></div>
  </form>
</section>

<!-- Daftar produk -->
<section style="margin-bottom:32px">
  <h2 style="font-size:1.3rem;margin-bottom:14px">Daftar Produk POS</h2>
  <?php if (empty($products)): ?>
    <div class="sb-empty"><p>Tidak ada produk yang cocok dengan pencarian Anda.</p></div>
  <?php else: ?>
    <div class="sb-grid-3 sb-stagger">
      <?php foreach ($products as $p): ?>
        <article class="sb-card sb-card--tight" style="display:flex;flex-direction:column;gap:12px">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <span class="sb-badge sb-badge--success"><?= e($p['kode']) ?></span>
            <span style="font-size:0.82rem;font-weight:600;color:<?= (int) $p['stok'] <= (int) $p['stockmin'] ? 'var(--sb-warning-text)' : 'var(--sb-text-muted)' ?>">
              Stok: <?= (int) $p['stok'] ?> <?= e($p['satuan']) ?>
            </span>
          </div>
          <div>
            <h3 style="font-size:1.05rem"><?= e($p['nama']) ?></h3>
            <div style="font-family:var(--sb-font-display);font-weight:800;font-size:1.1rem;color:var(--sb-primary-dark);margin-top:4px">
              <?= e(rupiah((string) $p['harga'])) ?> <small style="font-weight:500;color:var(--sb-text-muted)">/ <?= e($p['satuan']) ?></small>
            </div>
          </div>
          <form action="/keranjang/add-product" method="post" style="display:flex;gap:8px;margin-top:auto">
            <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="return_to" value="/katalog">
            <input type="hidden" name="kode" value="<?= e($p['kode']) ?>">
            <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
            <input class="sb-input" type="number" name="qty" min="1" max="<?= max(1, (int) $p['stok']) ?>" value="1" style="width:82px;min-height:38px;padding:6px 10px" aria-label="Jumlah <?= e($p['nama']) ?>">
            <button class="sb-btn sb-btn--primary sb-btn--sm" type="submit" style="flex:1" <?= (int) $p['stok'] <= 0 ? 'disabled' : '' ?>>
              <?= (int) $p['stok'] <= 0 ? 'Habis' : '+ Keranjang' ?>
            </button>
          </form>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- Daftar raket yang dapat disewa (FR-09) -->
<section>
  <h2 style="font-size:1.3rem;margin-bottom:14px">Sewa Raket Badminton</h2>
  <?php if (empty($rackets)): ?>
    <div class="sb-empty"><p>Tidak ada raket yang tersedia saat ini.</p></div>
  <?php else: ?>
    <div class="sb-grid-3 sb-stagger">
      <?php foreach ($rackets as $rk): ?>
        <article class="sb-card sb-card--tight" style="display:flex;flex-direction:column;gap:12px">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <span class="sb-badge sb-badge--neutral"><?= e($rk['kode']) ?></span>
            <span style="font-size:0.82rem;font-weight:600;color:var(--sb-text-muted)">Tersedia: <?= (int) $rk['stok'] ?> unit</span>
          </div>
          <div>
            <h3 style="font-size:1.05rem"><?= e($rk['nama']) ?></h3>
            <div style="font-family:var(--sb-font-display);font-weight:800;font-size:1.1rem;color:var(--sb-primary-dark);margin-top:4px">
              <?= e(rupiah((string) $rk['harga_sewa'])) ?> <small style="font-weight:500;color:var(--sb-text-muted)">/ sesi</small>
            </div>
          </div>
          <form action="/keranjang/add-racket" method="post" style="display:flex;gap:8px;margin-top:auto">
            <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="return_to" value="/katalog">
            <input type="hidden" name="racket_id" value="<?= (int) $rk['id'] ?>">
            <input class="sb-input" type="number" name="qty" min="1" max="<?= max(1, (int) $rk['stok']) ?>" value="1" style="width:82px;min-height:38px;padding:6px 10px" aria-label="Jumlah sewa <?= e($rk['nama']) ?>">
            <button class="sb-btn sb-btn--teal sb-btn--sm" type="submit" style="flex:1" <?= (int) $rk['stok'] <= 0 ? 'disabled' : '' ?>>
              <?= (int) $rk['stok'] <= 0 ? 'Habis' : '+ Sewa Raket' ?>
            </button>
          </form>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
