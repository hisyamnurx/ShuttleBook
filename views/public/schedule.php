<div style="margin-bottom:14px">
  <a href="/" style="display:inline-flex;align-items:center;gap:6px;font-size:0.88rem;font-weight:600">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
    Kembali ke beranda
  </a>
</div>

<div class="sb-page-head">
  <div>
    <h1>Jadwal lapangan</h1>
    <p class="sb-page-head__sub">Pilih beberapa jam atau lapangan pada tanggal yang sama. Klik lagi slot hijau untuk membatalkan pilihan.</p>
  </div>
  <div class="sb-stepper" aria-label="Langkah pemesanan">
    <span class="sb-step is-active"><span class="sb-step__num">1</span> Pilih jadwal</span>
    <span class="sb-step"><span class="sb-step__num">2</span> Checkout</span>
    <span class="sb-step"><span class="sb-step__num">3</span> Selesai</span>
  </div>
</div>

<?php if (!empty($dateError)): ?>
  <div class="sb-alert sb-alert--error" style="margin-bottom:16px"><?= e($dateError) ?></div>
<?php endif; ?>

<div class="sb-split-main">
  <section class="sb-card">
    <form id="sb-schedule-filter" action="/jadwal" method="get">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;padding-bottom:16px;border-bottom:1px solid var(--sb-border)">
        <div>
          <h2 style="font-size:1.3rem"><?= e($selectedCourt['nama'] ?? 'Pilih Lapangan') ?></h2>
          <p style="font-size:0.87rem;color:var(--sb-text-secondary);margin-top:2px">
            <?= e($selectedCourt['deskripsi'] ?? '') ?> · <?= e(rupiah((string) ($selectedCourt['harga_per_jam'] ?? '0'))) ?> / jam
          </p>
        </div>

        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
          <div style="min-width:210px">
            <label class="sr-only" for="cmbLapangan">Pilih Lapangan</label>
            <select id="cmbLapangan" name="court_id" data-sb-select>
              <?php foreach ($courts as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) ($selectedCourt['id'] ?? 0) ? 'selected' : '' ?>>
                  <?= e($c['nama']) ?> · <?= e(rupiah((string) $c['harga_per_jam'])) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="sb-cal-wrap" data-sb-cal data-today="<?= e($today) ?>">
            <input type="hidden" id="dtTanggal" name="tanggal" value="<?= e($selectedDate) ?>">
            <button type="button" class="sb-btn sb-btn--outline" data-cal-trigger style="min-height:44px;height:44px;padding:9px 14px">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              <?= e(format_tanggal_id($selectedDate, true)) ?>
            </button>
            <div class="sb-cal-popover" data-cal-popover>
              <div class="sb-cal__head">
                <button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-cal-prev aria-label="Bulan sebelumnya"><svg class="sb-icon-inline" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
                <span data-cal-title></span>
                <button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-cal-next aria-label="Bulan berikutnya"><svg class="sb-icon-inline" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
              </div>
              <div class="sb-cal__grid" data-cal-grid></div>
            </div>
          </div>
        </div>
      </div>
    </form>

    <!-- Pilihan cepat tujuh hari -->
    <div class="sb-date-strip">
      <?php
        $shortDays = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        foreach ($quickDays as $qd):
            $ts = strtotime($qd);
            $dayLbl = $shortDays[(int) date('w', $ts)];
            $dayNum = date('d', $ts);
      ?>
        <button type="button" class="sb-date-chip <?= $qd === $selectedDate ? 'is-active' : '' ?>" data-date-quick="<?= e($qd) ?>">
          <span class="sb-date-chip__day"><?= e($dayLbl) ?></span>
          <span class="sb-date-chip__num"><?= e($dayNum) ?></span>
        </button>
      <?php endforeach; ?>
    </div>

    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px">
      <div class="sb-slot-legend" style="margin-bottom:0">
        <span class="sb-legend-dot"><i style="background:#D1EEEA;border:1px solid #008981"></i> Tersedia</span>
        <span class="sb-legend-dot"><i style="background:#008981"></i> Dipilih</span>
        <span class="sb-legend-dot"><i style="background:#9EAFA9"></i> Terpesan</span>
        <span class="sb-legend-dot"><i style="background:#FFA407"></i> Ditahan</span>
        <span class="sb-legend-dot"><i style="background:#9A4134"></i> Maintenance</span>
      </div>

      <div style="display:flex;gap:6px">
        <button type="button" class="sb-btn sb-btn--primary sb-btn--sm" data-view-mode="cards">Slot Lapangan</button>
        <button type="button" class="sb-btn sb-btn--outline sb-btn--sm" data-view-mode="matrix">Matriks Semua</button>
      </div>
    </div>

    <!-- Mode 1. Pilihan slot untuk lapangan terpilih -->
    <div data-view-panel="cards">
      <?php if (empty($courtSlots)): ?>
        <div class="sb-empty">
          <p>Belum ada slot jadwal terdaftar untuk tanggal dan lapangan ini.</p>
        </div>
      <?php else: ?>
        <?php
          $morning = [];
          $afternoon = [];
          $evening = [];
          foreach ($courtSlots as $sl) {
              $h = (int) substr((string) $sl['jam_mulai'], 0, 2);
              if ($h < 12) $morning[] = $sl;
              elseif ($h < 18) $afternoon[] = $sl;
              else $evening[] = $sl;
          }
          $groups = [
              'Pagi' => $morning,
              'Siang & Sore' => $afternoon,
              'Malam' => $evening,
          ];
        ?>
        <div id="tblJadwal" style="display:flex;flex-direction:column;gap:18px">
          <?php foreach ($groups as $gLabel => $items): ?>
            <?php if (empty($items)) continue; ?>
            <div>
              <div style="font-size:0.84rem;font-weight:700;color:var(--sb-text-secondary);margin-bottom:8px"><?= e($gLabel) ?></div>
              <div class="sb-slot-grid">
                <?php foreach ($items as $sl): ?>
                  <?php
                    $st = (string) $sl['status_slot'];
                    $slotEndTs = strtotime($sl['tanggal'] . ' ' . $sl['jam_selesai']);
                    $isPastSlot = $sl['tanggal'] < $today || ($sl['tanggal'] === $today && $slotEndTs !== false && $slotEndTs <= time());
                    $selectable = ($st === 'Tersedia') && !$isPastSlot;
                    $durMin = max(30, (int) round((strtotime($sl['jam_selesai']) - strtotime($sl['jam_mulai'])) / 60));
                    $durHours = $durMin / 60;
                    $price = \ShuttleBook\Infrastructure\DecimalMath::computeSlotPrice((string) $sl['harga_per_jam'], $sl['jam_mulai'], $sl['jam_selesai']);
                    $cls = match ($st) {
                        'Tersedia' => $isPastSlot ? 'sb-slot-pill--terpesan' : 'sb-slot-pill--tersedia',
                        'Ditahan' => 'sb-slot-pill--ditahan',
                        'Maintenance' => 'sb-slot-pill--maintenance',
                        default => 'sb-slot-pill--terpesan',
                    };
                    $metaLabel = $isPastSlot ? 'Lewat' : ($st === 'Tersedia' ? rupiah($price) : $st);
                  ?>
                  <button
                    type="button"
                    class="sb-slot-pill <?= $cls ?>"
                    <?= $selectable ? '' : 'disabled' ?>
                    data-slot-select
                    data-slot-id="<?= (int) $sl['id'] ?>"
                    data-court-id="<?= (int) $sl['court_id'] ?>" aria-pressed="false"
                    data-minutes="<?= (int) ((strtotime($sl['jam_selesai']) - strtotime($sl['jam_mulai'])) / 60) ?>"
                    data-court-name="<?= e($sl['court_name']) ?>"
                    data-date-label="<?= e(format_tanggal_id((string) $sl['tanggal'], true)) ?>"
                    data-time-label="<?= e(format_jam_slot((string) $sl['jam_mulai'], (string) $sl['jam_selesai'])) ?>"
                    data-duration-label="<?= e(rtrim(rtrim(number_format($durHours, 1, ',', ''), '0'), ',') . ' jam') ?>"
                    data-price="<?= $price ?>"
                  >
                    <span class="sb-slot-pill__time"><?= e(str_replace(':', '.', substr((string) $sl['jam_mulai'], 0, 5))) ?></span>
                    <span class="sb-slot-pill__meta"><?= e($metaLabel) ?></span>
                  </button>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Mode 2. Matriks ketersediaan semua lapangan -->
    <div data-view-panel="matrix" style="display:none">
      <div class="sb-table-wrap">
        <table class="sb-table">
          <thead>
            <tr>
              <th>Lapangan</th>
              <?php foreach ($matrixHours as $hk): ?>
                <th style="text-align:center"><?= e(str_replace(':', '.', $hk)) ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($courts as $c): ?>
              <tr>
                <td>
                  <strong><?= e($c['nama']) ?></strong><br>
                  <small style="color:var(--sb-text-muted)"><?= e(rupiah((string) $c['harga_per_jam'])) ?>/jam</small>
                </td>
                <?php foreach ($matrixHours as $hk): ?>
                  <?php $cell = $matrixByCourtHour[(int) $c['id']][$hk] ?? null; ?>
                  <td style="text-align:center;padding:6px">
                    <?php if (!$cell): ?>
                      <span style="color:var(--sb-text-muted)">-</span>
                    <?php else: ?>
                      <?php
                        $cst = (string) $cell['status_slot'];
                        $cEnd = strtotime($cell['tanggal'] . ' ' . $cell['jam_selesai']);
                        $cPast = $cell['tanggal'] < $today || ($cell['tanggal'] === $today && $cEnd !== false && $cEnd <= time());
                        $cSel = $cst === 'Tersedia' && !$cPast;
                        $cDur = max(0.5, (strtotime($cell['jam_selesai']) - strtotime($cell['jam_mulai'])) / 3600);
                        $cPrice = \ShuttleBook\Infrastructure\DecimalMath::computeSlotPrice((string) $cell['harga_per_jam'], $cell['jam_mulai'], $cell['jam_selesai']);
                      ?>
                      <button
                        type="button"
                        class="sb-btn sb-btn--sm <?= $cSel ? 'sb-btn--outline' : 'sb-btn--ghost' ?>"
                        style="min-height:32px;padding:4px 8px;font-size:0.76rem;width:100%"
                        <?= $cSel ? '' : 'disabled' ?>
                        data-slot-select
                        data-slot-id="<?= (int) $cell['id'] ?>"
                        data-court-id="<?= (int) $cell['court_id'] ?>" aria-pressed="false"
                    data-minutes="<?= (int) ((strtotime($cell['jam_selesai']) - strtotime($cell['jam_mulai'])) / 60) ?>"
                    data-court-name="<?= e($cell['court_name']) ?>"
                        data-date-label="<?= e(format_tanggal_id((string) $cell['tanggal'], true)) ?>"
                        data-time-label="<?= e(format_jam_slot((string) $cell['jam_mulai'], (string) $cell['jam_selesai'])) ?>"
                        data-duration-label="<?= e(rtrim(rtrim(number_format($cDur, 1, ',', ''), '0'), ',') . ' jam') ?>"
                        data-price="<?= $cPrice ?>"
                      >
                        <?= e($cPast ? 'Lewat' : ($cst === 'Tersedia' ? 'Pilih' : $cst)) ?>
                      </button>
                    <?php endif; ?>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- Ringkasan reservasi yang tetap terlihat di sisi kanan -->
  <aside class="sb-card" style="position:sticky;top:84px">
    <h2 style="font-size:1.25rem">Ringkasan booking</h2>
    <p style="font-size:0.86rem;color:var(--sb-text-secondary);margin:4px 0 14px">Periksa jadwal sebelum checkout.</p>

    <div class="sb-court-art sb-court-art--sm" style="margin-bottom:16px">
      <?php require dirname(__DIR__) . '/partials/court_svg.php'; ?>
    </div>

    <dl style="display:flex;flex-direction:column;gap:10px;margin:0 0 16px;padding-bottom:14px;border-bottom:1px solid var(--sb-border);font-size:0.9rem">
      <div style="display:flex;justify-content:space-between;gap:10px">
        <dt style="color:var(--sb-text-secondary)">Lapangan</dt>
        <dd id="summaryCourt" style="text-align:right;margin:0;font-weight:700"><?= e($selectedCourt['nama'] ?? '-') ?></dd>
      </div>
      <div style="display:flex;justify-content:space-between;gap:10px">
        <dt style="color:var(--sb-text-secondary)">Tanggal</dt>
        <dd id="summaryDate" style="margin:0;font-weight:700"><?= e(format_tanggal_id($selectedDate, true)) ?></dd>
      </div>
      <div style="display:flex;justify-content:space-between;gap:10px">
        <dt style="color:var(--sb-text-secondary)">Waktu</dt>
        <dd id="summaryTime" style="text-align:right;margin:0;font-weight:700">Belum dipilih</dd>
      </div>
      <div style="display:flex;justify-content:space-between;gap:10px">
        <dt style="color:var(--sb-text-secondary)">Total durasi</dt>
        <dd id="summaryDuration" style="margin:0;font-weight:700">-</dd>
      </div>
    </dl>

    <style>
      .sb-slot-pill--tersedia:not(.is-selected):hover { background:white; border-color:var(--sb-border-strong); }
      .sb-slot-pill.is-selected { position:relative; }
      .sb-slot-pill.is-selected::after {
        content:""; position:absolute; top:9px; right:12px; width:6px; height:11px;
        border:solid var(--sb-primary); border-width:0 2px 2px 0; transform:rotate(45deg);
      }
      aside:has(#pickedSlots .sb-picked:nth-child(2)) .sb-court-art { display:none; }
      [data-view-panel="matrix"] [data-slot-select]:enabled:not(.is-selected):hover { background:white; color:var(--sb-primary-dark); }
      [data-view-panel="matrix"] [data-slot-select].is-selected { background:var(--sb-primary-dark); color:white; border-color:var(--sb-primary-dark); }
      .sb-picked { display:flex; gap:8px; align-items:center; border-bottom:1px solid var(--sb-border); padding:9px 0; font-size:.84rem; }
      .sb-picked button { padding:3px; min-width:30px; min-height:30px; border:0; border-radius:50%; cursor:pointer; background:var(--sb-primary-soft); color:var(--sb-primary-dark); font-size:1.15rem; }
      #pickedSlots { max-height:240px; overflow-y:auto; margin-bottom:14px; }
      #pickedSlots:empty { display:none; }
    </style>
    <div id="pickedSlots" aria-live="polite"></div>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
      <span style="font-weight:600;color:var(--sb-text-secondary)">Total sementara</span>
      <strong id="summaryPrice" style="font-family:var(--sb-font-display);font-size:1.35rem">Rp0</strong>
    </div>

    <form id="sb-booking-form" action="/booking/create" method="post">
      <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
      <input type="hidden" name="tanggal" value="<?= e($selectedDate) ?>">
      <input type="hidden" name="court_id" value="<?= (int) ($selectedCourt['id'] ?? 0) ?>">
      <input type="hidden" id="selectedScheduleId" name="schedule_id" value="">

      <button class="sb-btn sb-btn--orange sb-btn--pill sb-btn--block" id="btnBooking" type="submit" disabled>
        Lanjut ke checkout
      </button>
    </form>
    <p style="font-size:0.8rem;color:var(--sb-text-muted);margin-top:10px;text-align:center">
      Tambahkan sewa raket atau produk POS di halaman checkout.
    </p>
  </aside>
</div>
