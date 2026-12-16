<?php use ShuttleBook\Infrastructure\DecimalMath; ?>
<div style="margin-bottom:14px">
  <a href="/jadwal" style="display:inline-flex;align-items:center;gap:6px;font-size:0.88rem;font-weight:600">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
    Kembali ke jadwal
  </a>
</div>

<div class="sb-page-head">
  <div>
    <h1>Checkout</h1>
    <p class="sb-page-head__sub">Periksa pesanan, tambahkan perlengkapan bila perlu, lalu pilih metode pembayaran.</p>
  </div>
  <div class="sb-stepper">
    <span class="sb-step is-done"><span class="sb-step__num">1</span> Pilih jadwal</span>
    <span class="sb-step is-active"><span class="sb-step__num">2</span> Checkout</span>
    <span class="sb-step"><span class="sb-step__num">3</span> Selesai</span>
  </div>
</div>

<?php if ($summary['is_empty']): ?>
  <div class="sb-empty">
    <h2 style="font-size:1.2rem;margin-bottom:6px">Belum ada pesanan siap checkout</h2>
    <p style="margin-bottom:16px">Silakan pilih slot lapangan atau tambahkan item produk/raket terlebih dahulu.</p>
    <a class="sb-btn sb-btn--orange sb-btn--pill" href="/jadwal">Pilih Jadwal Lapangan</a>
  </div>
<?php else: ?>
  <div class="sb-split-main">
    <div style="display:flex;flex-direction:column;gap:20px">
      <!-- Pesanan Anda -->
      <section class="sb-card">
        <h2 style="font-size:1.22rem;margin-bottom:4px">Pesanan Anda</h2>
        <?php if (!empty($summary['reservation'])): ?>
          <?php $r = $summary['reservation']; ?>
          <p style="font-size:0.86rem;color:var(--sb-text-secondary);margin-bottom:14px"><?= e(format_tanggal_id((string) $r['tanggal'])) ?> · Kode: <strong><?= e($r['kode_booking']) ?></strong></p>
          <?php foreach (($r['slots'] ?? []) ?: [$r] as $part): ?>
              <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 0;border-bottom:1px solid var(--sb-border)">
                <div>
                  <strong><?= e($part['court_name']) ?></strong>
                  <div style="font-size:0.84rem;color:var(--sb-text-secondary)"><?= e(format_jam_slot((string) $part['jam_mulai'], (string) $part['jam_selesai'])) ?></div>
                </div>
                <strong><?= e(rupiah((string) $part['total_lapangan'])) ?></strong>
              </div>
          <?php endforeach; ?>
        <?php else: ?>
          <p style="font-size:0.86rem;color:var(--sb-text-secondary);margin-bottom:14px">Transaksi pembelian perlengkapan / POS tanpa booking lapangan.</p>
        <?php endif; ?>

        <?php
          $racketQtyMap = [];
          foreach ($summary['rackets'] as $rkIt) {
              $racketQtyMap[(int) $rkIt['racket']['id']] = (int) $rkIt['qty'];
          }
          $productQtyMap = [];
          foreach ($summary['products'] as $prIt) {
              $productQtyMap[(int) $prIt['product']['id']] = (int) $prIt['qty'];
          }
        ?>

        <?php if (!empty($summary['rackets']) || !empty($summary['products'])): ?>
          <div style="margin-top:16px">
            <div style="font-weight:700;font-size:0.95rem;margin-bottom:10px">Item pesanan saat ini</div>
            <div class="sb-checkout-items">
              <?php foreach ($summary['rackets'] as $rkItem): ?>
                <?php $rk = $rkItem['racket']; $curQ = (int) $rkItem['qty']; ?>
                <div class="sb-checkout-item">
                  <div class="sb-checkout-item__meta">
                    <div class="sb-checkout-item__tag">Sewa Raket · <?= e($rk['kode']) ?></div>
                    <div style="font-weight:700"><?= e($rk['nama']) ?></div>
                    <div style="font-size:0.81rem;color:var(--sb-text-secondary)"><?= e(rupiah((string) $rk['harga_sewa'])) ?> / unit · Stok: <?= (int) $rk['stok'] ?></div>
                  </div>
                  <div class="sb-checkout-item__actions">
                    <div class="sb-qty-stepper">
                      <form action="/keranjang/update" method="post" style="margin:0;display:flex">
                        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                        <input type="hidden" name="return_to" value="/checkout">
                        <input type="hidden" name="type" value="racket">
                        <input type="hidden" name="item_id" value="<?= (int) $rk['id'] ?>">
                        <input type="hidden" name="delta" value="-1">
                        <button class="sb-qty-stepper__btn" type="submit" aria-label="Kurangi jumlah <?= e($rk['nama']) ?>"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/></svg></button>
                      </form>
                      <span class="sb-qty-stepper__val"><?= $curQ ?></span>
                      <form action="/keranjang/update" method="post" style="margin:0;display:flex">
                        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                        <input type="hidden" name="return_to" value="/checkout">
                        <input type="hidden" name="type" value="racket">
                        <input type="hidden" name="item_id" value="<?= (int) $rk['id'] ?>">
                        <input type="hidden" name="delta" value="1">
                        <button class="sb-qty-stepper__btn" type="submit" aria-label="Tambah jumlah <?= e($rk['nama']) ?>" <?= $curQ >= (int) $rk['stok'] ? 'disabled' : '' ?>><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg></button>
                      </form>
                    </div>
                    <strong style="min-width:84px;text-align:right;font-variant-numeric:tabular-nums"><?= e(rupiah((string) $rkItem['subtotal'])) ?></strong>
                    <form action="/keranjang/remove" method="post" style="margin:0">
                      <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                      <input type="hidden" name="return_to" value="/checkout">
                      <input type="hidden" name="type" value="racket">
                      <input type="hidden" name="item_id" value="<?= (int) $rk['id'] ?>">
                      <button class="sb-btn sb-btn--ghost sb-btn--sm" type="submit" style="color:var(--sb-danger-text);padding:6px 10px">Hapus</button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>

              <?php foreach ($summary['products'] as $pItem): ?>
                <?php $pr = $pItem['product']; $curQ = (int) $pItem['qty']; ?>
                <div class="sb-checkout-item">
                  <div class="sb-checkout-item__meta">
                    <div class="sb-checkout-item__tag">Produk POS · <?= e($pr['kode']) ?></div>
                    <div style="font-weight:700"><?= e($pr['nama']) ?></div>
                    <div style="font-size:0.81rem;color:var(--sb-text-secondary)"><?= e(rupiah((string) $pr['harga'])) ?> / <?= e($pr['satuan']) ?> · Stok: <?= (int) $pr['stok'] ?></div>
                  </div>
                  <div class="sb-checkout-item__actions">
                    <div class="sb-qty-stepper">
                      <form action="/keranjang/update" method="post" style="margin:0;display:flex">
                        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                        <input type="hidden" name="return_to" value="/checkout">
                        <input type="hidden" name="type" value="product">
                        <input type="hidden" name="item_id" value="<?= (int) $pr['id'] ?>">
                        <input type="hidden" name="delta" value="-1">
                        <button class="sb-qty-stepper__btn" type="submit" aria-label="Kurangi jumlah <?= e($pr['nama']) ?>"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/></svg></button>
                      </form>
                      <span class="sb-qty-stepper__val"><?= $curQ ?></span>
                      <form action="/keranjang/update" method="post" style="margin:0;display:flex">
                        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                        <input type="hidden" name="return_to" value="/checkout">
                        <input type="hidden" name="type" value="product">
                        <input type="hidden" name="item_id" value="<?= (int) $pr['id'] ?>">
                        <input type="hidden" name="delta" value="1">
                        <button class="sb-qty-stepper__btn" type="submit" aria-label="Tambah jumlah <?= e($pr['nama']) ?>" <?= $curQ >= (int) $pr['stok'] ? 'disabled' : '' ?>><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg></button>
                      </form>
                    </div>
                    <strong style="min-width:84px;text-align:right;font-variant-numeric:tabular-nums"><?= e(rupiah((string) $pItem['subtotal'])) ?></strong>
                    <form action="/keranjang/remove" method="post" style="margin:0">
                      <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                      <input type="hidden" name="return_to" value="/checkout">
                      <input type="hidden" name="type" value="product">
                      <input type="hidden" name="item_id" value="<?= (int) $pr['id'] ?>">
                      <button class="sb-btn sb-btn--ghost sb-btn--sm" type="submit" style="color:var(--sb-danger-text);padding:6px 10px">Hapus</button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <!-- Tambahan barang saat konfirmasi pesanan (UC-09, UC-11) -->
        <div style="margin-top:18px;padding-top:16px;border-top:1px solid var(--sb-border)">
          <div style="font-weight:700;font-size:0.95rem;margin-bottom:10px">Perlengkapan tambahan (Add-on)</div>
          <div class="sb-checkout-items">
            <?php foreach (array_slice($rackets, 0, 2) as $rk): ?>
              <?php $inCartQty = $racketQtyMap[(int) $rk['id']] ?? 0; ?>
              <div class="sb-checkout-item">
                <div class="sb-checkout-item__meta">
                  <div style="font-weight:600">Sewa <?= e($rk['nama']) ?></div>
                  <div style="font-size:0.81rem;color:var(--sb-text-secondary)"><?= e(rupiah((string) $rk['harga_sewa'])) ?> / unit · Stok: <?= (int) $rk['stok'] ?><?= $inCartQty > 0 ? ' · Di pesanan: ' . $inCartQty : '' ?></div>
                </div>
                <form action="/keranjang/add-racket" method="post" style="display:flex;gap:8px;align-items:center;margin:0">
                  <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                  <input type="hidden" name="return_to" value="/checkout">
                  <input type="hidden" name="racket_id" value="<?= (int) $rk['id'] ?>">
                  <input type="hidden" name="qty" value="1">
                  <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit" <?= (int) $rk['stok'] <= 0 ? 'disabled' : '' ?>>+ Tambah Raket</button>
                </form>
              </div>
            <?php endforeach; ?>

            <?php foreach (array_slice($products, 0, 2) as $pr): ?>
              <?php $inCartQty = $productQtyMap[(int) $pr['id']] ?? 0; ?>
              <div class="sb-checkout-item">
                <div class="sb-checkout-item__meta">
                  <div style="font-weight:600"><?= e($pr['nama']) ?></div>
                  <div style="font-size:0.81rem;color:var(--sb-text-secondary)"><?= e(rupiah((string) $pr['harga'])) ?> / <?= e($pr['satuan']) ?> · Stok: <?= (int) $pr['stok'] ?><?= $inCartQty > 0 ? ' · Di pesanan: ' . $inCartQty : '' ?></div>
                </div>
                <form action="/keranjang/add-product" method="post" style="display:flex;gap:8px;align-items:center;margin:0">
                  <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                  <input type="hidden" name="return_to" value="/checkout">
                  <input type="hidden" name="kode" value="<?= e($pr['kode']) ?>">
                  <input type="hidden" name="product_id" value="<?= (int) $pr['id'] ?>">
                  <input type="hidden" name="qty" value="1">
                  <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit" <?= (int) $pr['stok'] <= 0 ? 'disabled' : '' ?>>+ Tambah</button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
          <div style="margin-top:10px">
            <a href="/keranjang" style="display:inline-flex;align-items:center;gap:5px;font-size:0.85rem;font-weight:600">Atur jumlah detail di keranjang <svg class="sb-icon-inline" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg></a>
          </div>
        </div>
      </section>

      <!-- Metode Pembayaran -->
      <section class="sb-card">
        <h2 style="font-size:1.15rem;margin-bottom:14px">Metode pembayaran</h2>
        <form id="sb-checkout-form" action="/checkout" method="post" style="display:flex;flex-direction:column;gap:12px">
          <input type="hidden" name="checkout_key" value="<?= e($checkoutKey) ?>">
          <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">

          <div class="sb-pay-option is-selected" data-method-card>
            <label class="sb-pay-option__head" data-pay-option-head>
              <div class="sb-pay-option__info">
                <span class="sb-pay-option__icon" aria-hidden="true">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                </span>
                <div>
                  <div style="font-weight:700">Pembayaran digital</div>
                  <div style="font-size:0.83rem;color:var(--sb-text-secondary)">QRIS, E-Wallet, atau Virtual Account (Payment Gateway Sandbox).</div>
                </div>
              </div>
              <input type="radio" name="channel" value="digital" checked style="accent-color:var(--sb-primary);flex-shrink:0">
            </label>

            <div class="sb-pay-option__sub" data-digital-channel-box>
              <div class="sb-pay-sublabel">Pilih saluran digital</div>
              <select id="cmbDigitalMetode" name="metode_digital" data-sb-select aria-label="Pilih saluran digital">
                <option value="QRIS">QRIS Sandbox (Instan)</option>
                <option value="E-Wallet">E-Wallet Sandbox (GoPay / OVO / DANA)</option>
                <option value="Transfer">Transfer Virtual Account Bank</option>
              </select>
            </div>
          </div>

          <div class="sb-pay-option" data-method-card>
            <label class="sb-pay-option__head" data-pay-option-head>
              <div class="sb-pay-option__info">
                <span class="sb-pay-option__icon sb-pay-option__icon--cash" aria-hidden="true">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/></svg>
                </span>
                <div>
                  <div style="font-weight:700">Tunai di lokasi</div>
                  <div style="font-size:0.83rem;color:var(--sb-text-secondary)">Admin kasir memverifikasi uang tunai dan menghitung kembalian.</div>
                </div>
              </div>
              <input type="radio" name="channel" value="cash" style="accent-color:var(--sb-primary);flex-shrink:0">
            </label>
          </div>
        </form>
      </section>
    </div>

    <!-- Rincian Pembayaran -->
    <aside class="sb-card" style="position:sticky;top:84px">
      <h2 style="font-size:1.2rem;margin-bottom:4px">Rincian pembayaran</h2>
      <p style="font-size:0.85rem;color:var(--sb-text-secondary);margin-bottom:14px"><?= !empty($summary['reservation']) ? 'Selesaikan pembayaran sebelum slot dilepas.' : 'Periksa rincian item sebelum melanjutkan pembayaran.' ?></p>

      <?php if (!empty($summary['reservation'])): ?>
        <div class="sb-alert sb-alert--warning" style="margin-bottom:14px;font-weight:600">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;margin-top:2px"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          <span>Slot ditahan · Sisa <span data-countdown="<?= e(date('c', strtotime((string) $summary['reservation']['expires_at']))) ?>">15:00</span></span>
        </div>
      <?php endif; ?>

      <dl style="display:flex;flex-direction:column;gap:8px;margin:0 0 14px;padding-bottom:14px;border-bottom:1px solid var(--sb-border);font-size:0.9rem">
        <?php if (DecimalMath::cmp((string) $summary['court_total'], '0.00') > 0): ?>
          <div style="display:flex;justify-content:space-between"><dt style="color:var(--sb-text-secondary)">Sewa arena</dt><dd style="margin:0;font-weight:600"><?= e(rupiah((string) $summary['court_total'])) ?></dd></div>
        <?php endif; ?>
        <?php foreach ($summary['rackets'] as $rk): ?>
          <div style="display:flex;justify-content:space-between"><dt style="color:var(--sb-text-secondary)"><?= e($rk['racket']['nama']) ?> (<?= (int) $rk['qty'] ?>x)</dt><dd style="margin:0;font-weight:600"><?= e(rupiah((string) $rk['subtotal'])) ?></dd></div>
        <?php endforeach; ?>
        <?php foreach ($summary['products'] as $pr): ?>
          <div style="display:flex;justify-content:space-between"><dt style="color:var(--sb-text-secondary)"><?= e($pr['product']['nama']) ?> (<?= (int) $pr['qty'] ?>x)</dt><dd style="margin:0;font-weight:600"><?= e(rupiah((string) $pr['subtotal'])) ?></dd></div>
        <?php endforeach; ?>
      </dl>

      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
        <span style="font-weight:700">Total pembayaran</span>
        <strong style="font-family:var(--sb-font-display);font-size:1.35rem"><?= e(rupiah((string) $summary['grand_total'])) ?></strong>
      </div>

      <div style="display:flex;flex-direction:column;gap:10px">
        <button class="sb-btn sb-btn--orange sb-btn--pill sb-btn--block" type="submit" form="sb-checkout-form">
          Bayar <?= e(rupiah((string) $summary['grand_total'])) ?>
        </button>
        <button class="sb-btn sb-btn--danger sb-btn--pill sb-btn--block" type="button" id="btnCancelCheckout" data-modal-open="modalCancelCheckout">
          Batalkan pesanan
        </button>
      </div>
      <p style="font-size:0.78rem;color:var(--sb-text-muted);margin-top:10px;text-align:center">
        Total tagihan dan stok diverifikasi ulang oleh server saat checkout.
      </p>
    </aside>
  </div>

  <!-- Dialog konfirmasi pembatalan pesanan -->
  <div class="sb-modal" id="modalCancelCheckout" aria-hidden="true">
    <div class="sb-modal__backdrop" data-modal-close></div>
    <div class="sb-modal__dialog">
      <div class="sb-modal__head">
        <h3 class="sb-card__title">Batalkan Pesanan?</h3>
        <button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-modal-close>Tutup</button>
      </div>
      <form action="/checkout/cancel" method="post">
        <div class="sb-modal__body" style="display:flex;flex-direction:column;gap:14px">
          <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
          <?php if (!empty($summary['reservation'])): ?>
            <?php $resCancel = $summary['reservation']; ?>
            <input type="hidden" name="reservation_id" value="<?= (int) $resCancel['id'] ?>">
            <div style="background:var(--sb-surface-subtle);border:1px solid var(--sb-border);border-radius:var(--sb-radius-sm);padding:12px 14px;font-size:0.88rem">
              <div style="font-weight:700;color:var(--sb-ink)"><?= e(!empty($resCancel['slots']) ? count($resCancel['slots']).' slot' : $resCancel['court_name']) ?></div>
              <div style="color:var(--sb-text-secondary);margin-top:2px"><?= e(format_tanggal_id((string) $resCancel['tanggal'])) ?> · <?= e(\ShuttleBook\Http\View::slotTimes($resCancel)) ?></div>
              <div style="font-size:0.8rem;color:var(--sb-text-muted);margin-top:4px">Kode booking: <strong><?= e($resCancel['kode_booking']) ?></strong></div>
            </div>
            <p style="font-size:0.9rem;color:var(--sb-text-secondary);margin:0">Slot lapangan yang sedang ditahan akan langsung dilepas kembali ke jadwal tersedia dan seluruh item di keranjang checkout akan dikosongkan.</p>
            <div class="sb-field">
              <label class="sb-label" for="txtAlasanBatalCheckout">Alasan pembatalan (opsional)</label>
              <input class="sb-input" id="txtAlasanBatalCheckout" name="alasan" type="text" maxlength="160" placeholder="Contoh: Berubah jadwal atau salah pilih jam">
            </div>
          <?php else: ?>
            <p style="font-size:0.9rem;color:var(--sb-text-secondary);margin:0">Seluruh produk dan raket pada pesanan checkout ini akan dihapus dari keranjang. Anda dapat memilih item kembali dari katalog kapan saja.</p>
          <?php endif; ?>
        </div>
        <div class="sb-modal__foot">
          <button type="button" class="sb-btn sb-btn--ghost" data-modal-close>Kembali</button>
          <button type="submit" class="sb-btn sb-btn--danger" id="btnConfirmCancelCheckout">Ya, Batalkan Pesanan</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>
