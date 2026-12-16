<?php
use ShuttleBook\Http\View;

$txn = $detail['transaction'];
$res = $detail['reservation'];
$pay = $detail['payment'];
$inv = $detail['invoice'];
$items = $detail['items'] ?? [];
$rentals = $detail['rentals'] ?? [];
$isLunas = $txn['status'] === 'Lunas';
$isBatal = $txn['status'] === 'Batal';
?>
<div class="sb-page-head">
  <div>
    <h1><?= $isLunas ? 'Pembayaran Berhasil' : ($isBatal ? 'Transaksi Dibatalkan / Kedaluwarsa' : 'Pembayaran Tagihan') ?></h1>
    <p class="sb-page-head__sub">Nomor Transaksi: <strong><?= e($txn['nomor_transaksi']) ?></strong> <?= $res ? '· Kode Booking: <strong>' . e($res['kode_booking']) . '</strong>' : '' ?></p>
  </div>
  <div class="sb-stepper">
    <span class="sb-step is-done"><span class="sb-step__num">1</span> Pilih jadwal</span>
    <span class="sb-step <?= $isLunas ? 'is-done' : 'is-active' ?>"><span class="sb-step__num">2</span> Pembayaran</span>
    <span class="sb-step <?= $isLunas ? 'is-active' : '' ?>"><span class="sb-step__num">3</span> Selesai</span>
  </div>
</div>

<div class="sb-split-main">
  <div style="display:flex;flex-direction:column;gap:20px">
    <?php if ($isLunas): ?>
      <section class="sb-card sb-animate-in" style="border-color:var(--sb-primary)">
        <div style="display:flex;align-items:center;gap:14px;margin-bottom:16px">
          <div style="width:48px;height:48px;border-radius:14px;background:var(--sb-success-bg);color:var(--sb-primary-dark);display:flex;align-items:center;justify-content:center">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
          </div>
          <div>
            <span class="sb-badge sb-badge--success">Lunas / Paid</span>
            <h2 style="font-size:1.3rem;margin-top:4px">Transaksi telah terkonfirmasi</h2>
          </div>
        </div>
        <p style="color:var(--sb-text-secondary);margin-bottom:18px">
          <?php if ($pay): ?>
            Dibayar via <strong><?= e($pay['metode']) ?></strong> pada <?= e($pay['paid_at'] ?? $txn['created_at']) ?>.
            <?php if ($pay['metode'] === 'Cash'): ?>
              Uang diterima <?= e(rupiah((string) $pay['uang_diterima'])) ?>, kembalian <?= e(rupiah((string) $pay['kembalian'])) ?>.
            <?php endif; ?>
          <?php endif; ?>
        </p>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <a class="sb-btn sb-btn--orange sb-btn--pill" href="/invoice/pdf?id=<?= (int) $txn['id'] ?>">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            Unduh Invoice PDF
          </a>
          <a class="sb-btn sb-btn--outline sb-btn--pill" href="/invoice?id=<?= (int) $txn['id'] ?>">Lihat Pratinjau Struk</a>
          <a class="sb-btn sb-btn--ghost sb-btn--pill" href="/riwayat">Ke Riwayat Saya</a>
        </div>
      </section>

    <?php elseif ($isBatal): ?>
      <section class="sb-card">
        <span class="sb-badge sb-badge--danger">Batal</span>
        <h2 style="font-size:1.25rem;margin-top:10px">Transaksi tidak lagi aktif</h2>
        <p style="color:var(--sb-text-secondary);margin:8px 0 18px">Masa penahanan berakhir atau pesanan telah dibatalkan. Silakan buat pemesanan baru apabila masih ingin bermain.</p>
        <a class="sb-btn sb-btn--primary sb-btn--pill" href="/jadwal">Cari Jadwal Baru</a>
      </section>

    <?php elseif ($mode === 'cash'): ?>
      <section class="sb-card">
        <span class="sb-badge sb-badge--warning">Menunggu Konfirmasi Kasir Tunai</span>
        <h2 style="font-size:1.25rem;margin-top:10px">Bayar Tunai di Kasir GOR ShuttleBook</h2>
        <p style="color:var(--sb-text-secondary);margin:8px 0 16px">Serahkan uang tunai sebesar <strong><?= e(rupiah((string) $txn['grand_total'])) ?></strong> kepada Admin di meja kasir dengan menyebutkan kode di bawah. Penyewa tidak dapat melunasi pembayaran tunai sendiri.</p>
        <div style="background:var(--sb-bg);border:1px solid var(--sb-border);border-radius:12px;padding:16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
          <div>
            <div style="font-size:0.78rem;color:var(--sb-text-muted)">NOMOR TRANSAKSI</div>
            <div style="font-family:var(--sb-font-display);font-weight:800;font-size:1.2rem"><?= e($txn['nomor_transaksi']) ?></div>
          </div>
          <?php if ($res): ?>
            <div>
              <div style="font-size:0.78rem;color:var(--sb-text-muted)">KODE BOOKING</div>
              <div style="font-family:var(--sb-font-display);font-weight:800;font-size:1.2rem;color:var(--sb-primary-dark)"><?= e($res['kode_booking']) ?></div>
            </div>
          <?php endif; ?>
        </div>
        <div style="margin-top:16px">
          <a class="sb-btn sb-btn--outline sb-btn--sm" href="/pembayaran?id=<?= (int) $txn['id'] ?>">Beralih ke Pembayaran Digital Sandbox</a>
        </div>
      </section>

    <?php else: ?>
      <!-- Simulasi pembayaran digital -->
      <section class="sb-card">
        <div class="sb-card__header">
          <div>
            <span class="sb-badge sb-badge--warning">Sandbox Mode · <?= e($pay['status'] ?? 'Pending') ?></span>
            <h2 style="font-size:1.25rem;margin-top:6px"><?= e($instructions['channel'] ?? 'Pembayaran Digital Sandbox') ?></h2>
          </div>
          <form action="/pembayaran/metode" method="post" style="display:flex;gap:6px;flex-wrap:wrap">
            <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="transaction_id" value="<?= (int) $txn['id'] ?>">
            <?php foreach (['QRIS', 'E-Wallet', 'Transfer'] as $m): ?>
              <button type="submit" name="metode" value="<?= e($m) ?>" class="sb-btn sb-btn--sm <?= ($pay['metode'] ?? 'QRIS') === $m ? 'sb-btn--primary' : 'sb-btn--outline' ?>"><?= e($m) ?></button>
            <?php endforeach; ?>
          </form>
        </div>

        <div style="display:grid;grid-template-columns:auto 1fr;gap:20px;align-items:center;background:var(--sb-bg);padding:18px;border-radius:14px;border:1px solid var(--sb-border);margin-bottom:18px">
          <!-- Tampilan QR atau kode berdasarkan data simulasi -->
          <div style="width:128px;height:128px;background:#fff;border:1px solid var(--sb-border);border-radius:10px;padding:10px;display:flex;align-items:center;justify-content:center">
            <svg viewBox="0 0 100 100" width="108" height="108" aria-label="Kode QR Sandbox">
              <rect x="4" y="4" width="26" height="26" fill="none" stroke="#063C39" stroke-width="6"/>
              <rect x="12" y="12" width="10" height="10" fill="#063C39"/>
              <rect x="70" y="4" width="26" height="26" fill="none" stroke="#063C39" stroke-width="6"/>
              <rect x="78" y="12" width="10" height="10" fill="#063C39"/>
              <rect x="4" y="70" width="26" height="26" fill="none" stroke="#063C39" stroke-width="6"/>
              <rect x="12" y="78" width="10" height="10" fill="#FFA407"/>
              <rect x="42" y="12" width="16" height="8" fill="#063C39"/>
              <rect x="40" y="36" width="20" height="20" rx="4" fill="#008981"/>
              <rect x="12" y="42" width="16" height="16" fill="#063C39"/>
              <rect x="70" y="44" width="18" height="12" fill="#063C39"/>
              <rect x="42" y="70" width="14" height="24" fill="#063C39"/>
              <rect x="66" y="70" width="24" height="24" fill="#063C39"/>
            </svg>
          </div>
          <div>
            <div style="font-size:0.78rem;font-weight:700;color:var(--sb-text-muted);text-transform:uppercase"><?= e($instructions['label'] ?? 'Referensi Gateway') ?></div>
            <div style="font-family:var(--sb-font-display);font-weight:800;font-size:1.1rem;word-break:break-all;margin:4px 0"><?= e($instructions['code'] ?? ($pay['gateway_ref'] ?? '-')) ?></div>
            <div style="font-size:0.82rem;color:var(--sb-text-secondary)">Ref: <code><?= e($pay['gateway_ref'] ?? '-') ?></code></div>
            <p style="font-size:0.84rem;color:var(--sb-text-muted);margin-top:6px"><?= e($instructions['hint'] ?? '') ?></p>
          </div>
        </div>

        <!-- Tombol simulasi hasil pembayaran digital -->
        <div style="border:1.5px dashed var(--sb-primary);border-radius:14px;padding:16px;background:var(--sb-primary-soft)">
          <div style="font-weight:700;color:var(--sb-primary-dark);margin-bottom:4px">Panel Simulasi Payment Gateway (DEMO / SANDBOX)</div>
          <p style="font-size:0.84rem;color:var(--sb-text-secondary);margin-bottom:12px">Tombol simulasi di bawah mengirimkan callback ber-signature HMAC-SHA256 ke backend nyata untuk menguji pelunasan, kegagalan, kedaluwarsa, maupun idempotensi.</p>

          <form action="/pembayaran/simulate" method="post" style="display:flex;gap:10px;flex-wrap:wrap">
            <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="transaction_id" value="<?= (int) $txn['id'] ?>">
            <input type="hidden" name="gateway_ref" value="<?= e($pay['gateway_ref'] ?? '') ?>">

            <button class="sb-btn sb-btn--orange sb-btn--sm" type="submit" name="sim_status" value="Paid">Simulasi Bayar Berhasil (Paid)</button>
            <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit" name="sim_status" value="Failed">Simulasi Gagal (Failed)</button>
            <button class="sb-btn sb-btn--danger sb-btn--sm" type="submit" name="sim_status" value="Expired">Simulasi Kedaluwarsa (Expired)</button>
            <button class="sb-btn sb-btn--ghost sb-btn--sm" type="submit" name="sim_status" value="InvalidSignature">Uji Signature Tidak Sah</button>
          </form>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($isLunas && $pay && !empty($pay['gateway_ref'])): ?>
      <div class="sb-card sb-card--tight" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <div style="font-size:0.88rem;color:var(--sb-text-secondary)">
          Ingin menguji idempotensi <code>FR-13</code>? Kirim ulang callback Paid untuk ref <code><?= e($pay['gateway_ref']) ?></code>.
        </div>
        <form action="/pembayaran/simulate" method="post">
          <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
          <input type="hidden" name="transaction_id" value="<?= (int) $txn['id'] ?>">
          <input type="hidden" name="gateway_ref" value="<?= e($pay['gateway_ref']) ?>">
          <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit" name="sim_status" value="Paid">Uji Callback Duplikat</button>
        </form>
      </div>
    <?php endif; ?>
  </div>

  <!-- Ringkasan pada panel samping -->
  <aside class="sb-card">
    <h2 style="font-size:1.15rem;margin-bottom:12px">Rincian Transaksi</h2>
    <?php if ($res && $txn['status'] === 'Pending'): ?>
      <a class="sb-btn sb-btn--outline" href="/checkout?reservation_id=<?= (int) $res['id'] ?>&amp;edit=1">Ubah rincian pesanan</a>
      <div class="sb-alert sb-alert--warning" style="margin-bottom:12px;font-size:0.85rem;font-weight:600">
        Batas bayar: <span data-countdown="<?= e(date('c', strtotime((string) $res['expires_at']))) ?>"><?= e($res['expires_at']) ?></span>
      </div>
    <?php endif; ?>

    <dl style="display:flex;flex-direction:column;gap:8px;margin:0 0 14px;padding-bottom:14px;border-bottom:1px solid var(--sb-border);font-size:0.9rem">
      <?php if ($res): ?>
        <?php foreach (($res['slots'] ?? []) ?: [$res] as $part): ?>
            <div style="display:flex;justify-content:space-between;gap:8px">
              <dt style="color:var(--sb-text-secondary)"><?= e($part['court_name']) ?> (<?= e(substr((string) $part['jam_mulai'], 0, 5)) ?>-<?= e(substr((string) $part['jam_selesai'], 0, 5)) ?>)</dt>
              <dd style="margin:0;font-weight:600"><?= e(rupiah((string) $part['total_lapangan'])) ?></dd>
            </div>
        <?php endforeach; ?>
      <?php endif; ?>
      <?php foreach ($rentals as $rn): ?>
        <div style="display:flex;justify-content:space-between;gap:8px">
          <dt style="color:var(--sb-text-secondary)"><?= e($rn['nama_item'] ?: $rn['racket_name']) ?> (<?= (int) $rn['qty'] ?>x)</dt>
          <dd style="margin:0;font-weight:600"><?= e(rupiah((string) $rn['subtotal'])) ?></dd>
        </div>
      <?php endforeach; ?>
      <?php foreach ($items as $it): ?>
        <div style="display:flex;justify-content:space-between;gap:8px">
          <dt style="color:var(--sb-text-secondary)"><?= e($it['nama_item']) ?> (<?= (int) $it['qty'] ?>x)</dt>
          <dd style="margin:0;font-weight:600"><?= e(rupiah((string) $it['subtotal'])) ?></dd>
        </div>
      <?php endforeach; ?>
    </dl>

    <div style="display:flex;justify-content:space-between;align-items:center">
      <span style="font-weight:700">Total Tagihan</span>
      <strong style="font-family:var(--sb-font-display);font-size:1.35rem"><?= e(rupiah((string) $txn['grand_total'])) ?></strong>
    </div>
  </aside>
</div>
