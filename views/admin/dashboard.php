<?php
use ShuttleBook\Http\View;

$snap = $dash['snapshot'];
$revToday = $snap['revenue_today'];
$usedSlots = (int) $snap['used_slots_today'];
$totalSlots = max(1, (int) $snap['total_slots_today']);
$utilPct = (int) $snap['total_slots_today'] > 0 ? round(($usedSlots / $totalSlots) * 100) : 0;
?>
<div class="sb-page-head">
  <div>
    <h1>Dashboard</h1>
    <p class="sb-page-head__sub">Ringkasan operasional ShuttleBook berdasarkan data database aktual.</p>
  </div>
  <span class="sb-btn sb-btn--outline sb-btn--sm" style="cursor:default">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
    <?= e(format_tanggal_id($dash['today'])) ?>
  </span>
</div>

<div class="sb-grid-4 sb-stagger" style="margin-bottom:22px">
  <div class="sb-kpi">
    <div class="sb-kpi__label">Pendapatan hari ini</div>
    <div class="sb-kpi__value"><?= e(rupiah((string) $revToday['total_pendapatan'])) ?></div>
    <div class="sb-kpi__meta"><?= (int) $revToday['total_transaksi_lunas'] ?> transaksi lunas</div>
  </div>
  <div class="sb-kpi">
    <div class="sb-kpi__label">Reservasi hari ini</div>
    <div class="sb-kpi__value"><?= (int) $snap['reservations_today'] ?></div>
    <div class="sb-kpi__meta" style="color:var(--sb-accent-text)"><?= (int) $snap['waiting_payment'] ?> menunggu pembayaran</div>
  </div>
  <div class="sb-kpi">
    <div class="sb-kpi__label">Utilisasi lapangan</div>
    <div class="sb-kpi__value"><?= $utilPct ?>%</div>
    <div class="sb-kpi__meta"><?= $usedSlots ?> dari <?= (int) $snap['total_slots_today'] ?> slot hari ini</div>
  </div>
  <div class="sb-kpi">
    <div class="sb-kpi__label">Transaksi POS &amp; Kasir</div>
    <div class="sb-kpi__value"><?= (int) $snap['pos_today_count'] ?></div>
    <div class="sb-kpi__meta"><?= (int) $snap['cash_today_count'] ?> transaksi tunai hari ini</div>
  </div>
</div>

<div class="sb-split-main" style="margin-bottom:22px">
  <section class="sb-card">
    <div class="sb-card__header">
      <div>
        <h2 class="sb-card__title">Pendapatan 7 Hari Terakhir</h2>
        <p class="sb-card__sub">Booking, sewa raket, dan penjualan produk (transaksi Lunas).</p>
      </div>
      <a class="sb-btn sb-btn--outline sb-btn--sm" href="/admin/laporan">Lihat Laporan</a>
    </div>
    <div class="sb-chart-wrap" data-sb-chart="bar" data-series="<?= e(json_encode($dash['chart_7days'])) ?>"></div>
    <div style="display:flex;gap:16px;font-size:0.78rem;color:var(--sb-text-secondary);margin-top:8px">
      <span class="sb-legend-dot"><i style="background:#006B63"></i> Harian</span>
      <span class="sb-legend-dot"><i style="background:#FFA407"></i> Tertinggi</span>
    </div>
  </section>

  <section class="sb-card" style="display:flex;flex-direction:column;gap:14px">
    <div>
      <h2 class="sb-card__title">Perlu ditangani</h2>
      <p class="sb-card__sub">Antrean pembayaran, stok minimum, dan jadwal maintenance.</p>
    </div>

    <div style="display:flex;align-items:center;gap:12px;padding:12px;border-radius:10px;background:var(--sb-bg)">
      <span class="sb-search-item__icon">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/></svg>
      </span>
      <div>
        <div style="font-weight:700;font-size:0.9rem">Pembayaran menunggu</div>
        <div style="font-size:0.82rem;color:var(--sb-text-secondary)"><?= (int) $snap['pending_transactions'] ?> transaksi berstatus Pending</div>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:12px;padding:12px;border-radius:10px;background:var(--sb-bg)">
      <span class="sb-search-item__icon" style="background:var(--sb-warning-bg);color:var(--sb-warning-text)">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/></svg>
      </span>
      <div>
        <div style="font-weight:700;font-size:0.9rem">Stok produk menipis</div>
        <div style="font-size:0.82rem;color:var(--sb-text-secondary)">
          <?php if (empty($snap['low_stock_products'])): ?>
            Semua stok aman di atas batas minimum
          <?php else: ?>
            <?= count($snap['low_stock_products']) ?> produk di bawah/sama batas min (<?= e($snap['low_stock_products'][0]['nama']) ?>: <?= (int) $snap['low_stock_products'][0]['stok'] ?>)
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:12px;padding:12px;border-radius:10px;background:var(--sb-bg)">
      <span class="sb-search-item__icon" style="background:var(--sb-danger-bg);color:var(--sb-danger-text)">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="12" y1="5" x2="12" y2="19"/></svg>
      </span>
      <div>
        <div style="font-weight:700;font-size:0.9rem">Perawatan lapangan</div>
        <div style="font-size:0.82rem;color:var(--sb-text-secondary)">
          <?= count($snap['maintenance_slots']) ?> slot bertanda Maintenance mendatang
        </div>
      </div>
    </div>

    <a class="sb-btn sb-btn--outline sb-btn--block" href="/admin/kasir" style="margin-top:auto">Buka kasir / POS</a>
  </section>
</div>

<section class="sb-card">
  <div class="sb-card__header">
    <div>
      <h2 class="sb-card__title">Reservasi terbaru</h2>
      <p class="sb-card__sub">Daftar pemesanan lapangan terkini.</p>
    </div>
    <a class="sb-btn sb-btn--ghost sb-btn--sm" href="/admin/reservasi">Lihat semua <svg class="sb-icon-inline" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg></a>
  </div>
  <div class="sb-table-wrap">
    <table class="sb-table" data-sb-paginate="5">
      <thead>
        <tr><th>Kode booking</th><th>Penyewa</th><th>Lapangan</th><th>Tanggal</th><th>Jam</th><th>Status</th><th>Aksi</th></tr>
      </thead>
      <tbody>
        <?php foreach ($recentReservations as $r): ?>
          <tr>
            <td><strong><?= e($r['kode_booking']) ?></strong></td>
            <td><?= e($r['user_name']) ?></td>
            <td><?= e(!empty($r['slots']) ? count($r['slots']).' slot' : $r['court_name']) ?></td>
            <td><?= e(format_tanggal_id((string) $r['tanggal'], true)) ?></td>
            <td><?= e(\ShuttleBook\Http\View::slotTimes($r)) ?></td>
            <td><span class="sb-badge <?= e(View::badgeClass((string) $r['status'])) ?>"><?= e($r['status']) ?></span></td>
            <td><a class="sb-btn sb-btn--outline sb-btn--sm" href="/admin/reservasi?detail=<?= (int) $r['id'] ?>">Detail</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
