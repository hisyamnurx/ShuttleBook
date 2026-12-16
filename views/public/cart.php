<div class="sb-page-head">
  <div>
    <h1>Keranjang Belanja</h1>
    <p class="sb-page-head__sub">Atur item booking lapangan, sewa raket, dan produk POS sebelum checkout.</p>
  </div>
  <div style="display:flex;gap:10px">
    <a class="sb-btn sb-btn--outline sb-btn--sm" href="/katalog">+ Tambah Produk/Raket</a>
    <a class="sb-btn sb-btn--outline sb-btn--sm" href="/jadwal">Pilih Jadwal Lapangan</a>
  </div>
</div>

<?php if ($summary['is_empty']): ?>
  <div class="sb-empty">
    <div class="sb-empty__icon">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>
    </div>
    <h2 style="font-size:1.2rem;margin-bottom:6px">Keranjang Anda masih kosong</h2>
    <p style="margin-bottom:18px">Pilih slot lapangan terlebih dahulu atau tambahkan perlengkapan dari katalog POS.</p>
    <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
      <a class="sb-btn sb-btn--orange sb-btn--pill" href="/jadwal">Lihat Jadwal Lapangan</a>
      <a class="sb-btn sb-btn--outline sb-btn--pill" href="/katalog">Buka Katalog POS</a>
    </div>
  </div>
<?php else: ?>
  <div class="sb-split-main">
    <div class="sb-card" style="display:flex;flex-direction:column;gap:18px">
      <?php if (!empty($summary['reservation'])): ?>
        <?php $r = $summary['reservation']; ?>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;padding-bottom:16px;border-bottom:1px solid var(--sb-border)">
          <div>
            <span class="sb-badge sb-badge--warning">Booking Lapangan · <?= e($r['kode_booking']) ?></span>
            <h3 style="font-size:1.08rem;margin-top:6px"><?= e(!empty($r['slots']) ? count($r['slots']).' slot' : $r['court_name']) ?></h3>
            <p style="font-size:0.86rem;color:var(--sb-text-secondary)"><?= e(format_tanggal_id((string) $r['tanggal'])) ?> · <?= e(\ShuttleBook\Http\View::slotTimes($r)) ?></p>
          </div>
          <div style="text-align:right">
            <strong style="font-size:1.05rem"><?= e(rupiah((string) $r['total_lapangan'])) ?></strong>
            <form action="/keranjang/remove" method="post" style="margin-top:6px">
              <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
              <input type="hidden" name="type" value="reservation">
              <button class="sb-btn sb-btn--ghost sb-btn--sm" type="submit" style="color:var(--sb-danger-text)">Lepas dari keranjang</button>
            </form>
          </div>
        </div>
      <?php endif; ?>

      <?php foreach ($summary['rackets'] as $rkItem): ?>
        <?php $rk = $rkItem['racket']; ?>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;padding-bottom:14px;border-bottom:1px solid var(--sb-border)">
          <div>
            <div style="font-size:0.75rem;color:var(--sb-primary-hover);font-weight:700">SEWA RAKET · <?= e($rk['kode']) ?></div>
            <strong><?= e($rk['nama']) ?></strong>
            <div style="font-size:0.84rem;color:var(--sb-text-secondary)"><?= e(rupiah((string) $rk['harga_sewa'])) ?> / unit · Stok: <?= (int) $rk['stok'] ?></div>
          </div>
          <div style="display:flex;align-items:center;gap:10px">
            <form action="/keranjang/update" method="post" style="display:inline">
              <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
              <input type="hidden" name="type" value="racket">
              <input type="hidden" name="item_id" value="<?= (int) $rk['id'] ?>">
              <input type="hidden" name="delta" value="-1">
              <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit" aria-label="Kurangi jumlah">&minus;</button>
            </form>
            <strong style="min-width:28px;text-align:center"><?= (int) $rkItem['qty'] ?></strong>
            <form action="/keranjang/update" method="post" style="display:inline">
              <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
              <input type="hidden" name="type" value="racket">
              <input type="hidden" name="item_id" value="<?= (int) $rk['id'] ?>">
              <input type="hidden" name="delta" value="1">
              <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit" aria-label="Tambah jumlah">+</button>
            </form>
            <strong style="min-width:96px;text-align:right"><?= e(rupiah((string) $rkItem['subtotal'])) ?></strong>
            <form action="/keranjang/remove" method="post">
              <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
              <input type="hidden" name="type" value="racket">
              <input type="hidden" name="item_id" value="<?= (int) $rk['id'] ?>">
              <button class="sb-btn sb-btn--ghost sb-btn--sm" type="submit">Hapus</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>

      <?php foreach ($summary['products'] as $pItem): ?>
        <?php $pr = $pItem['product']; ?>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;padding-bottom:14px;border-bottom:1px solid var(--sb-border)">
          <div>
            <div style="font-size:0.75rem;color:var(--sb-text-muted);font-weight:700">PRODUK POS · <?= e($pr['kode']) ?></div>
            <strong><?= e($pr['nama']) ?></strong>
            <div style="font-size:0.84rem;color:var(--sb-text-secondary)"><?= e(rupiah((string) $pr['harga'])) ?> / <?= e($pr['satuan']) ?> · Stok: <?= (int) $pr['stok'] ?></div>
          </div>
          <div style="display:flex;align-items:center;gap:10px">
            <form action="/keranjang/update" method="post" style="display:inline">
              <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
              <input type="hidden" name="type" value="product">
              <input type="hidden" name="item_id" value="<?= (int) $pr['id'] ?>">
              <input type="hidden" name="delta" value="-1">
              <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit" aria-label="Kurangi jumlah">&minus;</button>
            </form>
            <strong style="min-width:28px;text-align:center"><?= (int) $pItem['qty'] ?></strong>
            <form action="/keranjang/update" method="post" style="display:inline">
              <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
              <input type="hidden" name="type" value="product">
              <input type="hidden" name="item_id" value="<?= (int) $pr['id'] ?>">
              <input type="hidden" name="delta" value="1">
              <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit" aria-label="Tambah jumlah">+</button>
            </form>
            <strong style="min-width:96px;text-align:right"><?= e(rupiah((string) $pItem['subtotal'])) ?></strong>
            <form action="/keranjang/remove" method="post">
              <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
              <input type="hidden" name="type" value="product">
              <input type="hidden" name="item_id" value="<?= (int) $pr['id'] ?>">
              <button class="sb-btn sb-btn--ghost sb-btn--sm" type="submit">Hapus</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <aside class="sb-card">
      <h2 style="font-size:1.2rem;margin-bottom:14px">Ringkasan Tagihan</h2>
      <dl style="display:flex;flex-direction:column;gap:10px;margin:0 0 16px;padding-bottom:14px;border-bottom:1px solid var(--sb-border);font-size:0.9rem">
        <div style="display:flex;justify-content:space-between"><dt style="color:var(--sb-text-secondary)">Sewa Lapangan</dt><dd style="margin:0;font-weight:700"><?= e(rupiah((string) $summary['court_total'])) ?></dd></div>
        <div style="display:flex;justify-content:space-between"><dt style="color:var(--sb-text-secondary)">Sewa Raket</dt><dd style="margin:0;font-weight:700"><?= e(rupiah((string) $summary['racket_total'])) ?></dd></div>
        <div style="display:flex;justify-content:space-between"><dt style="color:var(--sb-text-secondary)">Produk POS</dt><dd style="margin:0;font-weight:700"><?= e(rupiah((string) $summary['product_total'])) ?></dd></div>
      </dl>
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px">
        <span style="font-weight:700">Grand Total</span>
        <strong id="lblGrand" style="font-family:var(--sb-font-display);font-size:1.35rem"><?= e(rupiah((string) $summary['grand_total'])) ?></strong>
      </div>
      <a class="sb-btn sb-btn--orange sb-btn--pill sb-btn--block" id="btnCheckout" href="/checkout">Lanjut ke Checkout</a>
    </aside>
  </div>
<?php endif; ?>
