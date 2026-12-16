<?php use ShuttleBook\Http\View; ?>
<div class="sb-page-head">
  <div>
    <h1>Kasir / POS</h1>
    <p class="sb-page-head__sub">Proses pelunasan pembayaran tunai reservasi atau catat penjualan produk langsung di kasir.</p>
  </div>
</div>

<div style="display:flex;gap:8px;margin-bottom:20px">
  <a class="sb-btn sb-btn--sm <?= $tab === 'bayar' ? 'sb-btn--primary' : 'sb-btn--outline' ?>" href="/admin/kasir?tab=bayar">Bayar reservasi &amp; tagihan (<?= count($pendingList) ?>)</a>
  <a class="sb-btn sb-btn--sm <?= $tab === 'pos' ? 'sb-btn--primary' : 'sb-btn--outline' ?>" href="/admin/kasir?tab=pos">Penjualan produk POS</a>
</div>

<?php if ($tab === 'pos'): ?>
  <div class="sb-split-main">
    <section class="sb-card">
      <h2 class="sb-card__title" style="margin-bottom:14px">Tambah Produk Penjualan Langsung</h2>
      <form id="sb-pos-quick-form" action="/admin/kasir/pos-item" method="post">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <div class="sb-pos-quick-grid">
          <div class="sb-field">
            <label class="sb-label" for="txtKode">Kode Produk <span class="req">*</span></label>
            <input class="sb-input" id="txtKode" name="kode" type="text" placeholder="Contoh: PRD-001" autocomplete="off">
          </div>
          <div class="sb-field">
            <label class="sb-label" for="numQty">Jumlah <span class="req">*</span></label>
            <input class="sb-input" id="numQty" name="qty" type="text" inputmode="numeric" value="1">
          </div>
          <div class="sb-field">
            <span class="sb-label">Harga</span>
            <div class="sb-pos-metric" id="lblHarga">-</div>
          </div>
          <div class="sb-field">
            <span class="sb-label">Subtotal</span>
            <div class="sb-pos-metric sb-pos-metric--total" id="lblSubtotal">-</div>
          </div>
          <button class="sb-btn sb-btn--primary" id="btnTambah" type="submit" style="height:44px">Tambah</button>
        </div>
        <div class="sb-pos-lookup-hint" id="lblProdukNama"></div>
      </form>

      <div class="sb-pos-chips">
        <?php foreach ($products as $p): ?>
          <button type="button" class="sb-pos-chip" data-pick-kode="<?= e($p['kode']) ?>"><?= e($p['kode']) ?> · <?= e($p['nama']) ?> (<?= (int) $p['stok'] ?>)</button>
        <?php endforeach; ?>
      </div>

      <h3 style="font-size:1rem;margin-bottom:10px">Daftar Item POS</h3>
      <?php if (empty($posSummary['products'])): ?>
        <div class="sb-empty" style="padding:24px"><p>Belum ada produk di daftar kasir.</p></div>
      <?php else: ?>
        <div class="sb-table-wrap">
          <table class="sb-table">
            <thead><tr><th>Produk</th><th class="num">Harga</th><th style="text-align:center">Qty</th><th class="num">Subtotal</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($posSummary['products'] as $item): ?>
                <?php $pr = $item['product']; ?>
                <tr>
                  <td><strong><?= e($pr['nama']) ?></strong><br><small><?= e($pr['kode']) ?></small></td>
                  <td class="num"><?= e(rupiah((string) $pr['harga'])) ?></td>
                  <td style="text-align:center"><?= (int) $item['qty'] ?></td>
                  <td class="num"><strong><?= e(rupiah((string) $item['subtotal'])) ?></strong></td>
                  <td>
                    <form action="/admin/kasir/pos-item" method="post">
                      <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                      <input type="hidden" name="pos_action" value="remove">
                      <input type="hidden" name="product_id" value="<?= (int) $pr['id'] ?>">
                      <button class="sb-btn sb-btn--ghost sb-btn--sm" type="submit">Hapus</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <aside class="sb-card">
      <h2 class="sb-card__title" style="margin-bottom:12px">Pembayaran Tunai POS</h2>
      <form action="/admin/kasir/pos-jual" method="post" style="display:flex;flex-direction:column;gap:14px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <div class="sb-field">
          <label class="sb-label" for="posCustomer">Pelanggan</label>
          <select id="posCustomer" name="customer_id" data-sb-select>
            <?php foreach ($users as $u): ?>
              <option value="<?= (int) $u['id'] ?>"><?= e($u['nama_lengkap']) ?> (<?= e($u['username']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 0;border-top:1px solid var(--sb-border);border-bottom:1px solid var(--sb-border)">
          <span>Total Tagihan</span>
          <strong id="lblTotal" data-amount="<?= (float) $posSummary['grand_total'] ?>" style="font-family:var(--sb-font-display);font-size:1.35rem"><?= e(rupiah((string) $posSummary['grand_total'])) ?></strong>
        </div>

        <div class="sb-field">
          <label class="sb-label" for="txtBayar">Uang Diterima <span class="req">*</span></label>
          <input class="sb-input" id="txtBayar" name="uang_diterima" type="text" placeholder="Contoh: 100000" required>
          <span class="sb-field-hint" id="cashStatusHint"></span>
        </div>

        <div style="display:flex;gap:6px;flex-wrap:wrap">
          <button type="button" class="sb-btn sb-btn--outline sb-btn--sm" data-cash-preset="<?= (int) (float) $posSummary['grand_total'] ?>">Uang Pas</button>
          <button type="button" class="sb-btn sb-btn--outline sb-btn--sm" data-cash-preset="50000">Rp50.000</button>
          <button type="button" class="sb-btn sb-btn--outline sb-btn--sm" data-cash-preset="100000">Rp100.000</button>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center">
          <span style="font-weight:600">Kembalian</span>
          <strong id="lblKembali" style="font-family:var(--sb-font-display);font-size:1.3rem">Rp0</strong>
        </div>

        <button class="sb-btn sb-btn--orange sb-btn--pill sb-btn--block" id="btnProses" type="submit" <?= empty($posSummary['products']) ? 'disabled' : '' ?>>
          Konfirmasi Penjualan Tunai
        </button>
      </form>
    </aside>
  </div>

<?php else: ?>
  <div class="sb-split-main" style="margin-bottom:24px">
    <section class="sb-card">
      <div class="sb-card__header">
        <div>
          <h2 class="sb-card__title">Cari Transaksi / Reservasi Pending</h2>
          <p class="sb-card__sub">Pilih transaksi Pending untuk disahkan pembayaran tunainya.</p>
        </div>
        <form action="/admin/kasir" method="get" style="display:flex;gap:8px">
          <input class="sb-input" type="search" name="q" value="<?= e($search) ?>" placeholder="Kode booking atau TRX..." style="min-height:38px;width:210px">
          <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit">Cari</button>
        </form>
      </div>

      <?php if (empty($pendingList)): ?>
        <div class="sb-empty"><p>Tidak ada transaksi Pending menunggu kasir saat ini.</p></div>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:10px" data-sb-paginate-list="6">
          <?php foreach ($pendingList as $p): ?>
            <?php $isSel = $selectedDetail && (int) $selectedDetail['transaction']['id'] === (int) $p['id']; ?>
            <a href="/admin/kasir?trx_id=<?= (int) $p['id'] ?>" class="sb-choice-card <?= $isSel ? 'is-selected' : '' ?>" style="color:inherit">
              <div>
                <div style="display:flex;align-items:center;gap:8px">
                  <strong><?= e($p['kode_booking'] ?: $p['nomor_transaksi']) ?></strong>
                  <span class="sb-badge sb-badge--warning">Pending</span>
                </div>
                <div style="font-size:0.84rem;color:var(--sb-text-secondary)"><?= e($p['user_name']) ?> · <?= e(!empty($p['slot_count']) ? $p['slot_count'] . ' slot' : ($p['court_name'] ? ($p['court_name'] . ' ' . format_jam_slot((string) $p['jam_mulai'], (string) $p['jam_selesai'])) : 'POS Tanpa Booking')) ?></div>
              </div>
              <strong><?= e(rupiah((string) $p['grand_total'])) ?></strong>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <aside class="sb-card">
      <h2 class="sb-card__title" style="margin-bottom:4px">Pembayaran tunai</h2>
      <p class="sb-card__sub" style="margin-bottom:14px">Hitung kembalian sebelum mengesahkan pelunasan.</p>

      <?php if (!$selectedDetail): ?>
        <div class="sb-empty" style="padding:24px"><p>Pilih salah satu transaksi dari daftar di sebelah kiri.</p></div>
      <?php else: ?>
        <?php $tx = $selectedDetail['transaction']; $r = $selectedDetail['reservation']; ?>
        <div style="background:var(--sb-bg);padding:12px 14px;border-radius:10px;border:1px solid var(--sb-border);margin-bottom:14px;font-size:0.86rem">
          <div><strong><?= e($tx['nomor_transaksi']) ?></strong> · <?= e($selectedDetail['customer']['nama_lengkap'] ?? '-') ?></div>
          <?php if ($r): ?><div><?= e($r['kode_booking']) ?> · <?= e(!empty($r['slots']) ? View::slotTimes($r) : $r['court_name']) ?></div><?php endif; ?>
          <div style="margin-top:4px">Status: <span class="sb-badge <?= e(View::badgeClass((string) $tx['status'])) ?>"><?= e($tx['status']) ?></span></div>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
          <span>Total tagihan</span>
          <strong id="lblTotal" data-amount="<?= (float) $tx['grand_total'] ?>" style="font-family:var(--sb-font-display);font-size:1.35rem"><?= e(rupiah((string) $tx['grand_total'])) ?></strong>
        </div>

        <?php if ($tx['status'] === 'Pending'): ?>
          <form action="/admin/kasir/bayar" method="post" style="display:flex;flex-direction:column;gap:12px">
            <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="transaction_id" value="<?= (int) $tx['id'] ?>">

            <div class="sb-field">
              <label class="sb-label" for="txtBayar">Uang diterima <span class="req">*</span></label>
              <input class="sb-input" id="txtBayar" name="uang_diterima" type="text" placeholder="Contoh: 100000" required>
              <span class="sb-field-hint" id="cashStatusHint"></span>
            </div>

            <div style="display:flex;gap:6px;flex-wrap:wrap">
              <button type="button" class="sb-btn sb-btn--outline sb-btn--sm" data-cash-preset="<?= (int) (float) $tx['grand_total'] ?>">Uang Pas</button>
              <button type="button" class="sb-btn sb-btn--outline sb-btn--sm" data-cash-preset="50000">Rp50.000</button>
              <button type="button" class="sb-btn sb-btn--outline sb-btn--sm" data-cash-preset="100000">Rp100.000</button>
              <button type="button" class="sb-btn sb-btn--outline sb-btn--sm" data-cash-preset="200000">Rp200.000</button>
            </div>

            <div style="display:flex;justify-content:space-between;align-items:center;padding-top:6px">
              <span style="font-weight:600">Kembalian</span>
              <strong id="lblKembali" style="font-family:var(--sb-font-display);font-size:1.35rem">Rp0</strong>
            </div>

            <button class="sb-btn sb-btn--orange sb-btn--pill sb-btn--block" id="btnProses" type="submit">Konfirmasi pembayaran</button>
          </form>
        <?php elseif ($tx['status'] === 'Lunas'): ?>
          <a class="sb-btn sb-btn--primary sb-btn--pill sb-btn--block" href="/invoice/pdf?id=<?= (int) $tx['id'] ?>">Unduh Invoice PDF</a>
        <?php endif; ?>
      <?php endif; ?>
    </aside>
  </div>

  <!-- Transaksi Lunas terbaru -->
  <section class="sb-card">
    <h2 class="sb-card__title" style="margin-bottom:12px">Transaksi Lunas Terbaru</h2>
    <div class="sb-table-wrap">
      <table class="sb-table" data-sb-paginate="8">
        <thead><tr><th>No. Transaksi</th><th>Pelanggan</th><th>Metode</th><th class="num">Total</th><th>Waktu</th><th>Struk</th></tr></thead>
        <tbody>
          <?php foreach ($recentPaid as $rp): ?>
            <tr>
              <td><strong><?= e($rp['nomor_transaksi']) ?></strong></td>
              <td><?= e($rp['user_name']) ?></td>
              <td><?= e($rp['payment_metode'] ?? '-') ?></td>
              <td class="num"><?= e(rupiah((string) $rp['grand_total'])) ?></td>
              <td><?= e($rp['paid_at'] ?? $rp['created_at']) ?></td>
              <td><a class="sb-btn sb-btn--outline sb-btn--sm" href="/invoice/pdf?id=<?= (int) $rp['id'] ?>">PDF</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>
