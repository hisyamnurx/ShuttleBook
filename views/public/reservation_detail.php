<?php
use ShuttleBook\Http\View;

$canMutate = in_array($res['status'], ['Menunggu Pembayaran', 'Confirmed'], true);
$canRate = $res['status'] === 'Selesai' && empty($res['rating_id']);
?>
<div style="margin-bottom:14px">
  <a href="/riwayat" style="display:inline-flex;align-items:center;gap:6px;font-size:0.88rem;font-weight:600">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
    Kembali ke riwayat
  </a>
</div>

<div class="sb-page-head">
  <div>
    <h1>Detail Reservasi <?= e($res['kode_booking']) ?></h1>
    <p class="sb-page-head__sub"><?= e($res['court_name']) ?> · <?= e(format_tanggal_id((string) $res['tanggal'])) ?> · <?= e(format_jam_slot((string) $res['jam_mulai'], (string) $res['jam_selesai'])) ?></p>
  </div>
  <span class="sb-badge <?= e(View::badgeClass((string) $res['status'])) ?>" style="font-size:0.88rem;padding:6px 14px"><?= e($res['status']) ?></span>
</div>

<div class="sb-split-main">
  <div style="display:flex;flex-direction:column;gap:20px">
    <!-- Info Utama -->
    <section class="sb-card">
      <h2 style="font-size:1.15rem;margin-bottom:12px">Ringkasan Pemesanan</h2>
      <dl style="display:grid;grid-template-columns:repeat(2, minmax(0,1fr));gap:12px;margin:0;font-size:0.9rem">
        <div><dt style="color:var(--sb-text-muted);font-size:0.8rem">Lapangan</dt><dd style="margin:2px 0 0;font-weight:700"><?= e($res['court_name']) ?></dd></div>
        <div><dt style="color:var(--sb-text-muted);font-size:0.8rem">Biaya Lapangan</dt><dd style="margin:2px 0 0;font-weight:700"><?= e(rupiah((string) $res['total_lapangan'])) ?></dd></div>
        <div><dt style="color:var(--sb-text-muted);font-size:0.8rem">Tanggal &amp; Jam</dt><dd style="margin:2px 0 0;font-weight:700"><?= e(format_tanggal_id((string) $res['tanggal'], true)) ?> · <?= e(format_jam_slot((string) $res['jam_mulai'], (string) $res['jam_selesai'])) ?></dd></div>
        <div>
          <dt style="color:var(--sb-text-muted);font-size:0.8rem">Status Transaksi</dt>
          <dd style="margin:2px 0 0;font-weight:700">
            <?php if (!empty($res['transaction_id'])): ?>
              <?= e($res['nomor_transaksi']) ?> (<?= e($res['transaction_status']) ?>)
            <?php else: ?>
              Belum checkout
            <?php endif; ?>
          </dd>
        </div>
      </dl>

      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:18px">
        <?php if ($res['status'] === 'Menunggu Pembayaran'): ?>
          <a class="sb-btn sb-btn--orange sb-btn--sm" href="/checkout?reservation_id=<?= (int) $res['id'] ?>">Lanjutkan Pembayaran</a>
        <?php endif; ?>
        <?php if (!empty($res['transaction_id']) && $res['transaction_status'] === 'Lunas'): ?>
          <a class="sb-btn sb-btn--primary sb-btn--sm" href="/invoice/pdf?id=<?= (int) $res['transaction_id'] ?>">Unduh Invoice PDF</a>
        <?php endif; ?>
      </div>
    </section>

    <?php $canSettleRefund = false; require __DIR__ . '/../partials/booking_adjustments.php'; ?>

    <!-- FR-07 Perubahan jadwal -->
    <?php if ($canMutate): ?>
    <section class="sb-card">
      <div class="sb-card__header">
        <div>
          <h2 class="sb-card__title">Reschedule Jadwal</h2>
          <p class="sb-card__sub">Pindahkan booking ke slot lain secara atomik. Jika gagal, jadwal lama tetap aman.</p>
        </div>
      </div>

      <form action="/reservasi/detail" method="get" style="display:flex;gap:10px;align-items:end;margin-bottom:14px">
        <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
        <div class="sb-field" style="flex:1">
          <label class="sb-label" for="dtBaru">Tanggal Baru</label>
          <input class="sb-input" id="dtBaru" name="tanggal_baru" type="date" min="<?= e(date('Y-m-d')) ?>" value="<?= e($targetDate) ?>">
        </div>
        <button class="sb-btn sb-btn--outline" type="submit" style="height:44px">Cek Slot Pengganti</button>
      </form>

      <form action="/reservasi/reschedule" method="post" style="display:flex;flex-direction:column;gap:12px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="reservation_id" value="<?= (int) $res['id'] ?>">
        <div class="sb-field">
          <label class="sb-label" for="cmbJam">Pilih Slot Pengganti (<?= e(format_tanggal_id($targetDate, true)) ?>) <span class="req">*</span></label>
          <select id="cmbJam" name="new_schedule_id" data-sb-select>
            <option value="">Pilih slot pengganti yang tersedia</option>
            <?php foreach ($availableReplacements as $av): $bookingPrice = \ShuttleBook\Infrastructure\DecimalMath::computeSlotPrice((string) $av['harga_per_jam'], $av['jam_mulai'], $av['jam_selesai']); ?>
              <option value="<?= (int) $av['id'] ?>">
                <?= e($av['court_name']) ?> · <?= e(format_jam_slot((string) $av['jam_mulai'], (string) $av['jam_selesai'])) ?> (<?= e(rupiah($bookingPrice)) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sb-field">
          <label class="sb-label" for="txtAlasanResch">Catatan (Opsional)</label>
          <input class="sb-input" id="txtAlasanResch" name="alasan" type="text" placeholder="Contoh: Berhalangan di jam semula">
        </div>
        <?php if ($res['status'] === 'Confirmed'): ?>
          <div class="sb-field">
            <label class="sb-label" for="txtSelisihSimulasi">Pelunasan selisih (simulasi)</label>
            <input class="sb-input" id="txtSelisihSimulasi" name="selisih_simulasi" inputmode="decimal" placeholder="Selisih harga dalam rupiah">
            <small>Isi jika slot baru lebih mahal. Biaya slot awal <?= e(rupiah((string) $res['total_lapangan'])) ?>.</small>
          </div>
        <?php endif; ?>
        <button class="sb-btn sb-btn--primary" id="btnReschedule" type="submit" style="align-self:flex-start">Konfirmasi Reschedule</button>
      </form>
    </section>

    <!-- FR-08 Pembatalan -->
    <section class="sb-card">
      <h2 class="sb-card__title" style="margin-bottom:4px">Pembatalan Booking</h2>
      <p class="sb-card__sub" style="margin-bottom:14px">Slot jadwal akan langsung dilepaskan kembali ke daftar tersedia. Riwayat transaksi tetap disimpan.</p>
      <form action="/reservasi/cancel" method="post" style="display:flex;flex-direction:column;gap:12px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="reservation_id" value="<?= (int) $res['id'] ?>">
        <div class="sb-field">
          <label class="sb-label" for="txtAlasan">Alasan Pembatalan (Opsional)</label>
          <textarea class="sb-textarea" id="txtAlasan" name="alasan" placeholder="Tulis alasan pembatalan..."></textarea>
        </div>
        <button class="sb-btn sb-btn--danger" id="btnBatal" type="submit" style="align-self:flex-start">Batalkan Booking</button>
      </form>
    </section>
    <?php endif; ?>

    <!-- FR-16 Penilaian dan ulasan -->
    <?php if ($canRate): ?>
    <section class="sb-card">
      <h2 class="sb-card__title" style="margin-bottom:4px">Beri Rating &amp; Ulasan Lapangan</h2>
      <p class="sb-card__sub" style="margin-bottom:14px">Sesi Anda telah selesai. Berikan penilaian 1-5 bintang untuk <?= e($res['court_name']) ?>.</p>
      <form action="/reservasi/rating" method="post" style="display:flex;flex-direction:column;gap:14px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="reservation_id" value="<?= (int) $res['id'] ?>">

        <div class="sb-field">
          <span class="sb-label">Nilai Rating <span class="req">*</span></span>
          <div class="sb-star-picker" id="starRating" data-star-picker>
            <input type="hidden" name="nilai" value="5">
            <?php for ($s = 1; $s <= 5; $s++): ?>
              <button type="button" class="sb-star-btn is-active" data-star-val="<?= $s ?>" aria-label="<?= $s ?> bintang">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
              </button>
            <?php endfor; ?>
          </div>
        </div>

        <div class="sb-field">
          <label class="sb-label" for="txtUlasan">Ulasan Anda</label>
          <textarea class="sb-textarea" id="txtUlasan" name="ulasan" placeholder="Bagaimana kondisi lapangan, karpet, dan pencahayaannya?"></textarea>
        </div>

        <button class="sb-btn sb-btn--orange sb-btn--pill" id="btnKirim" type="submit" style="align-self:flex-start">Kirim Rating &amp; Ulasan</button>
      </form>
    </section>
    <?php elseif (!empty($res['rating_id'])): ?>
    <section class="sb-card">
      <h2 class="sb-card__title" style="margin-bottom:8px">Rating Anda</h2>
      <div class="sb-stars" style="margin-bottom:8px;font-weight:700;display:inline-flex;align-items:center;gap:5px"><svg class="sb-icon-inline" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg> <?= (int) $res['rating_nilai'] ?> / 5</div>
      <p style="color:var(--sb-text-secondary)">“<?= e($res['rating_ulasan'] ?: 'Tidak ada komentar tambahan.') ?>”</p>
    </section>
    <?php endif; ?>
  </div>

  <!-- Urutan riwayat perubahan -->
  <aside class="sb-card">
    <h2 style="font-size:1.12rem;margin-bottom:14px">Riwayat Status Reservasi</h2>
    <?php if (empty($histories)): ?>
      <p style="font-size:0.86rem;color:var(--sb-text-muted)">Belum ada catatan perubahan.</p>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:12px" data-sb-paginate-list="6">
        <?php foreach ($histories as $h): ?>
          <div style="border-left:2px solid var(--sb-primary);padding-left:12px">
            <div style="font-size:0.78rem;color:var(--sb-text-muted)"><?= e($h['created_at']) ?> · <?= e($h['actor_name']) ?></div>
            <div style="font-weight:700;font-size:0.88rem;margin:2px 0"><?= e($h['status_lama']) ?> <svg class="sb-icon-inline" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg> <?= e($h['status_baru']) ?></div>
            <div style="font-size:0.84rem;color:var(--sb-text-secondary)"><?= e($h['catatan']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </aside>
</div>
