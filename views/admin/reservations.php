<?php use ShuttleBook\Http\View; ?>
<div class="sb-page-head">
  <div>
    <h1>Manajemen Reservasi</h1>
    <p class="sb-page-head__sub">Cari, filter, ubah status sesuai transisi sah, reschedule, dan pantau audit log.</p>
  </div>
</div>

<form class="sb-card sb-card--tight sb-filter-bar" action="/admin/reservasi" method="get">
  <div class="sb-field">
    <label class="sb-label" for="txtCari">Cari Reservasi</label>
    <input class="sb-input" id="txtCari" name="q" type="search" value="<?= e($filters['search']) ?>" placeholder="Kode booking, nama penyewa, lapangan...">
  </div>
  <div class="sb-field">
    <label class="sb-label" for="fltStatus">Status</label>
    <select id="fltStatus" name="status" data-sb-select>
      <option value="">Semua status</option>
      <?php foreach (['Menunggu Pembayaran', 'Confirmed', 'Selesai', 'Dibatalkan', 'Kedaluwarsa'] as $st): ?>
        <option value="<?= e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="sb-field">
    <label class="sb-label" for="fltDari">Dari Tanggal</label>
    <input class="sb-input" id="fltDari" name="dari" type="date" value="<?= e($filters['dateFrom']) ?>">
  </div>
  <div class="sb-field">
    <label class="sb-label" for="fltSampai">Sampai Tanggal</label>
    <input class="sb-input" id="fltSampai" name="sampai" type="date" value="<?= e($filters['dateTo']) ?>">
  </div>
  <button class="sb-btn sb-btn--primary sb-filter-bar__submit" type="submit">Filter</button>
</form>

<div class="<?= $detail ? 'sb-split-main' : '' ?>" style="margin-bottom:24px">
  <section class="sb-card">
    <div class="sb-table-wrap">
      <table class="sb-table" id="tblReservasi" data-sb-paginate="8">
        <thead>
          <tr><th>Kode Booking</th><th>Penyewa</th><th>Lapangan &amp; Jadwal</th><th class="num">Total</th><th>Status</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <?php if (empty($reservations)): ?>
            <tr><td colspan="6" style="text-align:center;color:var(--sb-text-muted);padding:26px">Tidak ada data reservasi untuk filter ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($reservations as $r): ?>
            <tr>
              <td><strong><?= e($r['kode_booking']) ?></strong></td>
              <td><?= e($r['user_name']) ?><br><small style="color:var(--sb-text-muted)">@<?= e($r['username']) ?></small></td>
              <td>
                <strong><?= e(!empty($r['slots']) ? count($r['slots']).' slot' : $r['court_name']) ?></strong><br>
                <small style="color:var(--sb-text-secondary)"><?= e(format_tanggal_id((string) $r['tanggal'], true)) ?> · <?= e(\ShuttleBook\Http\View::slotTimes($r)) ?></small>
              </td>
              <td class="num"><?= e(rupiah((string) $r['total_lapangan'])) ?></td>
              <td><span class="sb-badge <?= e(View::badgeClass((string) $r['status'])) ?>"><?= e($r['status']) ?></span></td>
              <td><a class="sb-btn sb-btn--outline sb-btn--sm" href="/admin/reservasi?detail=<?= (int) $r['id'] ?>">Detail</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <?php if ($detail): ?>
  <aside class="sb-card" style="display:flex;flex-direction:column;gap:16px">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px">
      <div>
        <span class="sb-badge <?= e(View::badgeClass((string) $detail['status'])) ?>"><?= e($detail['status']) ?></span>
        <h2 style="font-size:1.2rem;margin-top:6px"><?= e($detail['kode_booking']) ?></h2>
        <p style="font-size:0.85rem;color:var(--sb-text-secondary)"><?= e($detail['user_name']) ?> · <?= e(!empty($detail['slots']) ? count($detail['slots']).' slot' : $detail['court_name']) ?></p>
        <p style="font-size:0.85rem;color:var(--sb-text-secondary)"><?= e(format_tanggal_id((string) $detail['tanggal'], true)) ?> · <?= e(\ShuttleBook\Http\View::slotTimes($detail)) ?></p>
      </div>
      <a class="sb-btn sb-btn--ghost sb-btn--sm" href="/admin/reservasi">Tutup</a>
    </div>

    <?php if (in_array($detail['status'], ['Menunggu Pembayaran', 'Confirmed'], true)): ?>
      <form action="/admin/reservasi/status" method="post" style="display:flex;flex-direction:column;gap:10px;padding-top:12px;border-top:1px solid var(--sb-border)">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="reservation_id" value="<?= (int) $detail['id'] ?>">
        <div class="sb-field">
          <label class="sb-label" for="cmbAksi">Ubah Status Reservasi</label>
          <select id="cmbAksi" name="target_status" data-sb-select>
            <?php if ($detail['status'] === 'Confirmed' && \ShuttleBook\Repository\ReservationRepository::hasEnded($detail)): ?>
              <option value="Selesai">Tandai Selesai (Sesi dimainkan)</option>
            <?php endif; ?>
            <option value="Dibatalkan">Batalkan Reservasi (Lepas slot)</option>
          </select>
        </div>
        <div class="sb-field">
          <label class="sb-label" for="catatanAdmin">Catatan Perubahan</label>
          <input class="sb-input" id="catatanAdmin" name="catatan" type="text" placeholder="Catatan operasional...">
        </div>
        <button class="sb-btn sb-btn--primary sb-btn--sm" type="submit">Simpan Perubahan Status</button>
      </form>

      <form action="/admin/reservasi/reschedule" method="post" style="display:flex;flex-direction:column;gap:10px;padding-top:12px;border-top:1px solid var(--sb-border)">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="reservation_id" value="<?= (int) $detail['id'] ?>">
        <div class="sb-field">
          <?php if (!empty($detail['slots'])): ?>
            <label class="sb-label" for="sourceSlot">Slot yang dipindahkan</label>
            <select id="sourceSlot" name="source_schedule_id" class="sb-input" required style="margin-bottom:10px">
              <option value="">Pilih slot asal</option>
              <?php foreach ($detail['slots'] as $part): ?>
                <option value="<?= (int) $part['schedule_id'] ?>"><?= e($part['court_name'] . ' · ' . format_jam_slot($part['jam_mulai'], $part['jam_selesai']) . ' · ' . rupiah($part['total_lapangan'])) ?></option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
          <label class="sb-label" for="adminReschSlot">Reschedule Cepat (<?= e(format_tanggal_id($replacementDate, true)) ?>)</label>
          <select id="adminReschSlot" name="new_schedule_id" data-sb-select>
            <option value="">Pilih slot tersedia</option>
            <?php foreach ($availableSlots as $av): ?>
              <?php $price = \ShuttleBook\Infrastructure\DecimalMath::computeSlotPrice((string) $av['harga_per_jam'], $av['jam_mulai'], $av['jam_selesai']); ?>
              <option value="<?= (int) $av['id'] ?>"><?= e($av['court_name']) ?> · <?= e(format_jam_slot((string) $av['jam_mulai'], (string) $av['jam_selesai'])) ?> · <?= e(rupiah($price)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <input class="sb-input" name="alasan" type="text" placeholder="Alasan reschedule admin">
        <?php if ($detail['status'] === 'Confirmed'): ?>
          <label class="sb-label" for="adminSelisihSimulasi">Pelunasan selisih (simulasi)</label>
          <input class="sb-input" id="adminSelisihSimulasi" name="selisih_simulasi" inputmode="decimal" placeholder="Isi jika harga naik">
          <small>Biaya slot awal <?= e(rupiah((string) $detail['total_lapangan'])) ?>.</small>
        <?php endif; ?>
        <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit">Pindahkan Jadwal</button>
      </form>
    <?php endif; ?>

    <?php $canSettleRefund = true; require __DIR__ . '/../partials/booking_adjustments.php'; ?>

    <div style="padding-top:12px;border-top:1px solid var(--sb-border)">
      <div style="font-weight:700;font-size:0.88rem;margin-bottom:8px">Histori Reservasi</div>
      <?php foreach ($histories as $h): ?>
        <div style="border-left:2px solid var(--sb-primary);padding-left:10px;margin-bottom:8px;font-size:0.82rem">
          <div style="color:var(--sb-text-muted)"><?= e($h['created_at']) ?> · <?= e($h['actor_name']) ?></div>
          <div><strong><?= e($h['status_lama']) ?> <svg class="sb-icon-inline" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg> <?= e($h['status_baru']) ?></strong></div>
          <div style="color:var(--sb-text-secondary)"><?= e($h['catatan']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </aside>
  <?php endif; ?>
</div>

<!-- Cuplikan catatan audit (FR-18, NFR-10) -->
<section class="sb-card">
  <h2 class="sb-card__title" style="margin-bottom:12px">Audit Aktivitas Terbaru</h2>
  <div class="sb-table-wrap">
    <table class="sb-table" data-sb-paginate="8">
      <thead><tr><th>Waktu</th><th>Aktor</th><th>Aksi</th><th>Entitas</th><th>Detail</th></tr></thead>
      <tbody>
        <?php foreach ($auditLogs as $log): ?>
          <tr>
            <td><?= e($log['created_at']) ?></td>
            <td><?= e($log['actor_name'] ?? 'Sistem') ?></td>
            <td><code><?= e($log['aksi']) ?></code></td>
            <td><?= e($log['entity']) ?> #<?= (int) $log['entity_id'] ?></td>
            <td style="max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><small><?= e($log['detail']) ?></small></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
