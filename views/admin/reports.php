<?php
$rev = $report['revenue'];
$qsExport = http_build_query([
    'dari' => $filters['dari'],
    'sampai' => $filters['sampai'],
    'court_id' => $filters['court_id'] ?? '',
    'status' => $filters['status'],
    'product_id' => $filters['product_id'] ?? '',
    'racket_id' => $filters['racket_id'] ?? '',
]);
?>
<div class="sb-page-head">
  <div>
    <h1>Laporan Operasional</h1>
    <p class="sb-page-head__sub">Pendapatan bruto mencakup semua transaksi Lunas dalam periode terpilih. Filter lapangan, produk, dan raket hanya berlaku pada rincian terkait.</p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="sb-btn sb-btn--outline sb-btn--sm" href="/admin/laporan/export?<?= e($qsExport) ?>&amp;format=csv">Ekspor CSV</a>
    <a class="sb-btn sb-btn--orange sb-btn--sm" href="/admin/laporan/export?<?= e($qsExport) ?>&amp;format=pdf">Ekspor PDF</a>
  </div>
</div>

<!-- Penyaring periode dan entitas (DPPL Tabel 50) -->
<form class="sb-card sb-card--tight sb-filter-bar <?= in_array($tab, ['produk', 'raket'], true) ? 'sb-filter-bar--5' : 'sb-filter-bar--4' ?>" action="/admin/laporan" method="get">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="sb-field"><label class="sb-label" for="repDari">Dari Tanggal</label><input class="sb-input" id="repDari" name="dari" type="date" value="<?= e($filters['dari']) ?>"></div>
  <div class="sb-field"><label class="sb-label" for="repSampai">Sampai Tanggal</label><input class="sb-input" id="repSampai" name="sampai" type="date" value="<?= e($filters['sampai']) ?>"></div>
  <div class="sb-field">
    <label class="sb-label" for="repCourt">Lapangan</label>
    <select id="repCourt" name="court_id" data-sb-select>
      <option value="">Semua lapangan</option>
      <?php foreach ($courts as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $filters['court_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['nama']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="sb-field">
    <label class="sb-label" for="repStatus">Status Booking</label>
    <select id="repStatus" name="status" data-sb-select>
      <option value="">Semua status</option>
      <?php foreach (['Menunggu Pembayaran', 'Confirmed', 'Selesai', 'Dibatalkan', 'Kedaluwarsa'] as $st): ?><option value="<?= e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php if (in_array($tab, ['produk', 'raket'], true)): ?>
    <?php
      $isProduct = $tab === 'produk';
      $itemField = $isProduct ? 'product_id' : 'racket_id';
      $unusedField = $isProduct ? 'racket_id' : 'product_id';
      $itemLabel = $isProduct ? 'Produk' : 'Raket';
    ?>
    <div class="sb-field">
      <label class="sb-label" for="repItem"><?= e($itemLabel) ?></label>
      <select id="repItem" name="<?= e($itemField) ?>" data-sb-select>
        <option value="">Semua <?= e(strtolower($itemLabel)) ?></option>
        <?php foreach ($isProduct ? $products : $rackets as $item): ?>
          <option value="<?= (int) $item['id'] ?>" <?= (int) $filters[$itemField] === (int) $item['id'] ? 'selected' : '' ?>><?= e($item['kode'] . ' · ' . $item['nama']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <input type="hidden" name="<?= e($unusedField) ?>" value="<?= e((string) ($filters[$unusedField] ?? '')) ?>">
  <?php else: ?>
    <input type="hidden" name="product_id" value="<?= e((string) ($filters['product_id'] ?? '')) ?>">
    <input type="hidden" name="racket_id" value="<?= e((string) ($filters['racket_id'] ?? '')) ?>">
  <?php endif; ?>
  <button class="sb-btn sb-btn--primary sb-filter-bar__submit" type="submit">Terapkan Filter</button>
</form>

<!-- Ringkasan indikator utama -->
<div class="sb-grid-4 sb-stagger" style="margin-bottom:22px">
  <div class="sb-kpi"><div class="sb-kpi__label">Total Pendapatan</div><div class="sb-kpi__value"><?= e(rupiah((string) $rev['total_pendapatan'])) ?></div><div class="sb-kpi__meta"><?= (int) $rev['total_transaksi_lunas'] ?> transaksi lunas</div></div>
  <div class="sb-kpi"><div class="sb-kpi__label">Pendapatan Booking</div><div class="sb-kpi__value"><?= e(rupiah((string) $rev['pendapatan_booking'])) ?></div><div class="sb-kpi__meta">Sewa arena</div></div>
  <div class="sb-kpi"><div class="sb-kpi__label">Produk POS Terjual</div><div class="sb-kpi__value"><?= e(rupiah((string) $rev['pendapatan_produk'])) ?></div><div class="sb-kpi__meta">Minuman &amp; perlengkapan</div></div>
  <div class="sb-kpi"><div class="sb-kpi__label">Pendapatan Sewa Raket</div><div class="sb-kpi__value"><?= e(rupiah((string) $rev['pendapatan_sewa'])) ?></div><div class="sb-kpi__meta">Add-on sewa raket</div></div>
</div>

<!-- Lima tab laporan -->
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px">
  <?php
    $tabs = [
        'pendapatan' => 'Ringkasan Pendapatan',
        'booking' => 'Laporan Booking',
        'produk' => 'Produk Terjual',
        'raket' => 'Penyewaan Raket',
        'utilisasi' => 'Utilisasi Lapangan',
    ];
    foreach ($tabs as $tk => $tl):
  ?>
    <a class="sb-btn sb-btn--sm <?= $tab === $tk ? 'sb-btn--primary' : 'sb-btn--outline' ?>" href="/admin/laporan?<?= e($qsExport) ?>&amp;tab=<?= e($tk) ?>"><?= e($tl) ?></a>
  <?php endforeach; ?>
</div>

<?php if ($tab === 'pendapatan'): ?>
  <section class="sb-card sb-card--tight" style="margin-bottom:18px">
    <h2 class="sb-card__title">Penyesuaian simulasi</h2>
    <p class="sb-card__sub">Pendapatan memakai nilai transaksi Lunas. Penyesuaian simulasi dicatat terpisah.</p>
    <p>Refund menunggu Admin <?= e(rupiah($report['adjustments']['refund_pending'])) ?> · Refund selesai <?= e(rupiah($report['adjustments']['refund_applied'])) ?> · Selisih dibayar <?= e(rupiah($report['adjustments']['extra_applied'])) ?></p>
  </section>
  <section class="sb-card">
    <h2 class="sb-card__title" style="margin-bottom:12px">Tren Pendapatan Harian (Transaksi Lunas)</h2>
    <?php if (empty($report['daily_series'])): ?>
      <div class="sb-empty"><p>Tidak ada transaksi Lunas pada periode <?= e($filters['dari']) ?> s/d <?= e($filters['sampai']) ?> (nilai Rp0).</p></div>
    <?php else: ?>
      <?php
        $chartSeries = array_map(static fn (array $r): array => [
            'date' => $r['tgl'],
            'label' => substr((string) $r['tgl'], 5),
            'total' => (float) $r['total'],
        ], $report['daily_series']);
      ?>
      <div class="sb-chart-wrap" data-sb-chart="bar" data-series="<?= e(json_encode($chartSeries)) ?>" style="margin-bottom:18px"></div>
      <div class="sb-table-wrap">
        <table class="sb-table" data-sb-paginate="10">
          <thead><tr><th>Tanggal</th><th class="num">Jumlah Transaksi</th><th class="num">Total Pendapatan</th></tr></thead>
          <tbody>
            <?php foreach ($report['daily_series'] as $ds): ?>
              <tr><td><?= e(format_tanggal_id((string) $ds['tgl'], true)) ?></td><td class="num"><?= (int) $ds['jumlah_trx'] ?></td><td class="num"><strong><?= e(rupiah((string) $ds['total'])) ?></strong></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

<?php elseif ($tab === 'booking'): ?>
  <section class="sb-card">
    <h2 class="sb-card__title" style="margin-bottom:12px">Rekap Booking per Lapangan &amp; Status</h2>
    <?php if (empty($report['bookings'])): ?>
      <div class="sb-empty"><p>Belum ada data booking pada periode ini (0 reservasi).</p></div>
    <?php else: ?>
      <div class="sb-table-wrap">
        <table class="sb-table" data-sb-paginate="10">
          <thead><tr><th>Lapangan</th><th>Status</th><th class="num">Jumlah</th><th class="num">Nilai Lapangan</th></tr></thead>
          <tbody>
            <?php foreach ($report['bookings'] as $b): ?>
              <tr><td><strong><?= e($b['court_name']) ?></strong></td><td><?= e($b['status']) ?></td><td class="num"><?= (int) $b['jumlah'] ?></td><td class="num"><?= e(rupiah((string) $b['nilai_lapangan'])) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

<?php elseif ($tab === 'produk'): ?>
  <section class="sb-card">
    <h2 class="sb-card__title" style="margin-bottom:12px">Ringkasan Produk POS Terjual</h2>
    <?php if (empty($report['products'])): ?>
      <div class="sb-empty"><p>Belum ada produk terjual pada periode ini (0 unit).</p></div>
    <?php else: ?>
      <div class="sb-table-wrap">
        <table class="sb-table" data-sb-paginate="10">
          <thead><tr><th>Kode</th><th>Nama Produk</th><th class="num">Qty Terjual</th><th class="num">Total Penjualan</th></tr></thead>
          <tbody>
            <?php foreach ($report['products'] as $p): ?>
              <tr><td><code><?= e($p['kode']) ?></code></td><td><strong><?= e($p['nama']) ?></strong></td><td class="num"><?= (int) $p['total_qty'] ?> <?= e($p['satuan']) ?></td><td class="num"><strong><?= e(rupiah((string) $p['total_nilai'])) ?></strong></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

<?php elseif ($tab === 'raket'): ?>
  <section class="sb-card">
    <h2 class="sb-card__title" style="margin-bottom:12px">Laporan Penyewaan Raket</h2>
    <?php if (empty($report['rackets'])): ?>
      <div class="sb-empty"><p>Belum ada penyewaan raket pada periode ini (0 unit).</p></div>
    <?php else: ?>
      <div class="sb-table-wrap">
        <table class="sb-table" data-sb-paginate="10">
          <thead><tr><th>Kode</th><th>Nama Raket</th><th class="num">Qty Disewa</th><th class="num">Dikembalikan</th><th class="num">Pendapatan Sewa</th></tr></thead>
          <tbody>
            <?php foreach ($report['rackets'] as $r): ?>
              <tr><td><code><?= e($r['kode']) ?></code></td><td><strong><?= e($r['nama']) ?></strong></td><td class="num"><?= (int) $r['total_sewa_qty'] ?></td><td class="num"><?= (int) $r['total_kembali_qty'] ?></td><td class="num"><strong><?= e(rupiah((string) $r['total_nilai'])) ?></strong></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

<?php else: ?>
  <section class="sb-card">
    <h2 class="sb-card__title" style="margin-bottom:12px">Utilisasi Lapangan</h2>
    <div class="sb-table-wrap">
      <table class="sb-table" data-sb-paginate="10">
        <thead><tr><th>Lapangan</th><th class="num">Total Slot</th><th class="num">Terpakai</th><th class="num">Tersedia</th><th class="num">Maintenance</th><th class="num">Tingkat Utilisasi</th></tr></thead>
        <tbody>
          <?php foreach ($report['utilization'] as $u): ?>
            <?php $tot = (int) $u['total_slot']; $pct = $tot > 0 ? round(((int) $u['slot_terpakai'] / $tot) * 100, 1) : 0; ?>
            <tr>
              <td><strong><?= e($u['court_name']) ?></strong></td>
              <td class="num"><?= $tot ?></td>
              <td class="num"><?= (int) $u['slot_terpakai'] ?></td>
              <td class="num"><?= (int) $u['slot_tersedia'] ?></td>
              <td class="num"><?= (int) $u['slot_maintenance'] ?></td>
              <td class="num"><strong><?= $pct ?>%</strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>
