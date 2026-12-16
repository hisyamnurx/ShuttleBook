<?php
$txn = $detail['transaction'];
$res = $detail['invoice_reservation'];
$pay = $detail['paid_payment'] ?? $detail['payment'];
$cust = $detail['customer'];
$items = $detail['items'] ?? [];
$rentals = $detail['rentals'] ?? [];
?>
<div class="sb-page-head">
  <div>
    <h1>Invoice Resmi <?= e($invoice['nomor_invoice']) ?></h1>
    <p class="sb-page-head__sub">Transaksi <?= e($txn['nomor_transaksi']) ?> · Diterbitkan <?= e($invoice['generated_at']) ?></p>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <a class="sb-btn sb-btn--orange sb-btn--pill" href="/invoice/pdf?id=<?= (int) $txn['id'] ?>">Unduh PDF Resmi</a>
    <a class="sb-btn sb-btn--outline sb-btn--pill" href="/riwayat">Kembali ke Riwayat</a>
  </div>
</div>

<section class="sb-card sb-animate-in" style="max-width:820px;margin:0 auto">
  <div style="background:var(--sb-primary-dark);color:#fff;padding:22px 24px;border-radius:14px;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:20px">
    <div style="display:flex;align-items:center;gap:12px">
      <img src="/assets/img/shuttlebook-logo.png" alt="Logo" style="width:42px;height:42px;background:#fff;padding:4px;border-radius:10px">
      <div>
        <div style="font-family:var(--sb-font-display);font-weight:800;font-size:1.25rem">ShuttleBook</div>
        <div style="font-size:0.82rem;color:var(--sb-primary-soft-2)">Bukti Pelunasan &amp; Struk Transaksi</div>
      </div>
    </div>
    <div style="text-align:right">
      <div style="font-weight:800;font-size:1.1rem"><?= e($invoice['nomor_invoice']) ?></div>
      <span class="sb-badge sb-badge--warning" style="margin-top:4px;background:var(--sb-accent);color:var(--sb-ink)">LUNAS</span>
    </div>
  </div>

  <div class="sb-grid-2" style="margin-bottom:20px">
    <div style="background:var(--sb-bg);padding:14px 16px;border-radius:12px;border:1px solid var(--sb-border);font-size:0.89rem;line-height:1.65">
      <div><strong>Pelanggan:</strong> <?= e($cust['nama_lengkap'] ?? '-') ?></div>
      <div><strong>Email:</strong> <?= e($cust['email'] ?? '-') ?></div>
      <div><strong>No. Transaksi:</strong> <?= e($txn['nomor_transaksi']) ?></div>
    </div>
    <div style="background:var(--sb-bg);padding:14px 16px;border-radius:12px;border:1px solid var(--sb-border);font-size:0.89rem;line-height:1.65">
      <div><strong>Metode:</strong> <?= e($pay['metode'] ?? '-') ?></div>
      <?php if ($pay && $pay['metode'] === 'Cash'): ?>
        <div><strong>Uang Diterima:</strong> <?= e(rupiah((string) $pay['uang_diterima'])) ?> · <strong>Kembalian:</strong> <?= e(rupiah((string) $pay['kembalian'])) ?></div>
      <?php elseif ($pay && !empty($pay['gateway_ref'])): ?>
        <div><strong>Referensi Gateway:</strong> <?= e($pay['gateway_ref']) ?></div>
      <?php endif; ?>
      <div><strong>Waktu Lunas:</strong> <?= e($pay['paid_at'] ?? $txn['created_at']) ?></div>
    </div>
  </div>

  <div class="sb-table-wrap">
    <table class="sb-table">
      <thead>
        <tr><th>Layanan / Item</th><th style="text-align:center">Qty</th><th class="num">Harga Satuan</th><th class="num">Subtotal</th></tr>
      </thead>
      <tbody>
        <?php if ($res): ?>
          <?php foreach (($res['slots'] ?? []) ?: [$res] as $part): ?>
              <tr>
                <td><strong><?= e($part['court_name']) ?></strong><br><small style="color:var(--sb-text-muted)"><?= e(format_tanggal_id((string) $part['tanggal'], true)) ?> · <?= e(format_jam_slot((string) $part['jam_mulai'], (string) $part['jam_selesai'])) ?> (<?= e($res['kode_booking']) ?>)</small></td>
                <td style="text-align:center">1 slot</td>
                <td class="num"><?= e(rupiah((string) $part['total_lapangan'])) ?></td>
                <td class="num"><strong><?= e(rupiah((string) $part['total_lapangan'])) ?></strong></td>
              </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        <?php foreach ($rentals as $rn): ?>
          <tr>
            <td>Sewa Raket: <?= e($rn['nama_item'] ?: $rn['racket_name']) ?></td>
            <td style="text-align:center"><?= (int) $rn['qty'] ?> unit</td>
            <td class="num"><?= e(rupiah((string) $rn['harga_satuan'])) ?></td>
            <td class="num"><strong><?= e(rupiah((string) $rn['subtotal'])) ?></strong></td>
          </tr>
        <?php endforeach; ?>
        <?php foreach ($items as $it): ?>
          <tr>
            <td>Produk: <?= e($it['nama_item']) ?></td>
            <td style="text-align:center"><?= (int) $it['qty'] ?></td>
            <td class="num"><?= e(rupiah((string) $it['harga_satuan'])) ?></td>
            <td class="num"><strong><?= e(rupiah((string) $it['subtotal'])) ?></strong></td>
          </tr>
        <?php endforeach; ?>
        <tr style="background:var(--sb-bg)">
          <td colspan="3" style="text-align:right;font-weight:700">Grand Total</td>
          <td class="num" style="font-size:1.1rem;font-weight:800;color:var(--sb-primary-dark)"><?= e(rupiah((string) $txn['grand_total'])) ?></td>
        </tr>
      </tbody>
    </table>
  </div>
</section>
