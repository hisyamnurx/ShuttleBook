<?php use ShuttleBook\Http\View; ?>
<div class="sb-page-head">
  <div>
    <h1>Riwayat Reservasi &amp; Transaksi</h1>
    <p class="sb-page-head__sub">Tinjau booking aktif, ubah jadwal, batalkan, beri rating, atau unduh invoice PDF.</p>
  </div>
  <div style="display:flex;gap:8px">
    <a class="sb-btn sb-btn--sm <?= $tab === 'reservasi' ? 'sb-btn--primary' : 'sb-btn--outline' ?>" href="/riwayat?tab=reservasi">Reservasi Lapangan</a>
    <a class="sb-btn sb-btn--sm <?= $tab === 'transaksi' ? 'sb-btn--primary' : 'sb-btn--outline' ?>" href="/riwayat?tab=transaksi">Semua Transaksi</a>
  </div>
</div>

<!-- Bilah dengan empat pilihan penyaringan -->
<form class="sb-card sb-card--tight sb-filter-bar" action="/riwayat" method="get" style="margin-bottom:22px">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="sb-field">
    <label class="sb-label" for="fltCari">Cari Kode / Lapangan</label>
    <input class="sb-input" id="fltCari" name="q" type="search" value="<?= e($search) ?>" placeholder="Kode booking atau transaksi...">
  </div>
  <div class="sb-field">
    <label class="sb-label" for="fltStatus">Status</label>
    <select id="fltStatus" name="status" data-sb-select>
      <option value="">Semua status</option>
      <?php if ($tab === 'transaksi'): ?>
        <?php foreach (['Pending', 'Lunas', 'Batal'] as $st): ?>
          <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e($st) ?></option>
        <?php endforeach; ?>
      <?php else: ?>
        <?php foreach (['Menunggu Pembayaran', 'Confirmed', 'Selesai', 'Dibatalkan', 'Kedaluwarsa'] as $st): ?>
          <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e($st) ?></option>
        <?php endforeach; ?>
      <?php endif; ?>
    </select>
  </div>
  <div class="sb-field">
    <label class="sb-label" for="fltDari">Dari Tanggal</label>
    <input class="sb-input" id="fltDari" name="dari" type="date" value="<?= e($dateFrom) ?>">
  </div>
  <div class="sb-field">
    <label class="sb-label" for="fltSampai">Sampai Tanggal</label>
    <input class="sb-input" id="fltSampai" name="sampai" type="date" value="<?= e($dateTo) ?>">
  </div>
  <button class="sb-btn sb-btn--primary sb-filter-bar__submit" type="submit">Terapkan</button>
</form>

<?php if ($tab === 'transaksi'): ?>
  <?php if (empty($transactions)): ?>
    <div class="sb-empty"><p>Riwayat transaksi belum tersedia untuk filter ini.</p></div>
  <?php else: ?>
    <div class="sb-table-wrap sb-animate-in">
      <table class="sb-table" data-sb-paginate="8">
        <thead>
          <tr><th>No. Transaksi</th><th>Tanggal</th><th>Keterangan</th><th>Metode</th><th class="num">Total</th><th>Status</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <?php foreach ($transactions as $tx): ?>
            <tr>
              <td><strong><?= e($tx['nomor_transaksi']) ?></strong></td>
              <td><?= e(substr((string) $tx['created_at'], 0, 16)) ?></td>
              <td><?= $tx['kode_booking'] ? e((!empty($tx['slot_count']) ? $tx['slot_count'] . ' slot' : $tx['court_name']) . ' · ' . $tx['kode_booking']) : 'Pembelian POS / Raket' ?></td>
              <td><?= e($tx['payment_metode'] ?? '-') ?></td>
              <td class="num"><strong><?= e(rupiah((string) $tx['grand_total'])) ?></strong></td>
              <td><span class="sb-badge <?= e(View::badgeClass((string) $tx['status'])) ?>"><?= e($tx['status']) ?></span></td>
              <td>
                <div style="display:flex;gap:6px">
                  <?php if ($tx['status'] === 'Pending'): ?>
                    <a class="sb-btn sb-btn--orange sb-btn--sm" href="/pembayaran?id=<?= (int) $tx['id'] ?>">Bayar</a>
                  <?php elseif ($tx['status'] === 'Lunas'): ?>
                    <a class="sb-btn sb-btn--outline sb-btn--sm" href="/invoice?id=<?= (int) $tx['id'] ?>">Invoice</a>
                    <a class="sb-btn sb-btn--primary sb-btn--sm" href="/invoice/pdf?id=<?= (int) $tx['id'] ?>">PDF</a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

<?php else: ?>
  <?php if (empty($reservations)): ?>
    <div class="sb-empty">
      <h2 style="font-size:1.15rem;margin-bottom:6px">Riwayat reservasi masih kosong</h2>
      <p style="margin-bottom:16px">Belum ada reservasi sesuai filter pencarian ini.</p>
      <a class="sb-btn sb-btn--orange sb-btn--pill" href="/jadwal">Pesan Lapangan Sekarang</a>
    </div>
  <?php else: ?>
    <style>
      /* Paginasi mengosongkan display inline saat kartu ditampilkan kembali. */
      .sb-reservation-card { display:flex; align-items:center; flex-wrap:wrap; gap:16px; }
      .sb-reservation-card__info { flex:1 1 280px; min-width:0; overflow-wrap:anywhere; }
      .sb-reservation-card__actions { display:flex; align-items:center; justify-content:flex-end; flex-wrap:wrap; gap:8px; margin-left:auto; max-width:100%; }
    </style>
    <div style="display:flex;flex-direction:column;gap:14px" class="sb-stagger" data-sb-paginate-list="5">
      <?php foreach ($reservations as $res): ?>
        <article class="sb-card sb-card--tight sb-reservation-card">
          <div class="sb-reservation-card__info">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px">
              <strong style="font-family:var(--sb-font-display);font-size:1.05rem"><?= e($res['kode_booking']) ?></strong>
              <span class="sb-badge <?= e(View::badgeClass((string) $res['status'])) ?>"><?= e($res['status']) ?></span>
              <?php if (!empty($res['rating_nilai'])): ?>
                <span class="sb-stars" style="font-size:0.84rem;font-weight:700;display:inline-flex;align-items:center;gap:4px"><svg class="sb-icon-inline" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg> <?= (int) $res['rating_nilai'] ?>/5</span>
              <?php endif; ?>
            </div>
            <div style="font-weight:600"><?= e(!empty($res['slots']) ? count($res['slots']).' slot' : $res['court_name']) ?> · <?= e(format_tanggal_id((string) $res['tanggal'])) ?></div>
            <div style="font-size:0.85rem;color:var(--sb-text-secondary)"><?= e(\ShuttleBook\Http\View::slotTimes($res)) ?>
              <?php if (isset($res['grand_total'])): ?>
                · <strong style="color:var(--sb-primary-dark)">Total <?= e(rupiah((string) $res['grand_total'])) ?></strong>
              <?php else: ?>
                · Lapangan <?= e(rupiah((string) $res['total_lapangan'])) ?>
              <?php endif; ?>
            </div>
          </div>

          <div class="sb-reservation-card__actions">
            <?php if ($res['status'] === 'Menunggu Pembayaran'): ?>
              <a class="sb-btn sb-btn--orange sb-btn--sm" href="/checkout?reservation_id=<?= (int) $res['id'] ?>">Checkout / Bayar</a>
            <?php endif; ?>
            <?php if (!empty($res['transaction_id']) && $res['transaction_status'] === 'Lunas'): ?>
              <a class="sb-btn sb-btn--outline sb-btn--sm" href="/invoice/pdf?id=<?= (int) $res['transaction_id'] ?>">Unduh PDF</a>
            <?php endif; ?>
            <a class="sb-btn sb-btn--primary sb-btn--sm" href="/reservasi/detail?id=<?= (int) $res['id'] ?>">Detail &amp; Aksi</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>
