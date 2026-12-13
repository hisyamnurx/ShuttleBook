<?php if ($adjustments): ?>
  <section class="sb-card sb-card--tight">
    <h3 class="sb-card__title">Penyesuaian pembayaran (simulasi)</h3>
    <?php foreach ($adjustments as $adjustment): ?>
      <?php
        $isRefund = $adjustment['type'] === 'Refund' || (float) $adjustment['amount'] < 0;
        $status = match ($adjustment['status']) {
            'Applied' => 'Selesai',
            'Closed' => 'Ditutup',
            default => 'Menunggu Admin',
        };
      ?>
      <div style="padding-top:12px;margin-top:12px;border-top:1px solid var(--sb-border)">
        <strong><?= $isRefund ? 'Refund simulasi' : 'Selisih reschedule simulasi' ?> · <?= e(rupiah(ltrim((string) $adjustment['amount'], '-'))) ?></strong>
        <span class="sb-badge sb-badge--neutral"><?= e($status) ?></span>
        <p><?= e($adjustment['reason']) ?></p>
        <small>
          Transaksi asal <?= e($adjustment['transaction_reference'] ?? '-') ?> ·
          Dicatat <?= e($adjustment['created_at']) ?> oleh <?= e($adjustment['actor_name']) ?>
          <?php if ($adjustment['applied_at']): ?>
            · Selesai <?= e($adjustment['applied_at']) ?><?= $adjustment['applied_by'] ? ' oleh ' . e($adjustment['applied_by']) : '' ?>
          <?php endif; ?>
        </small>
        <?php if ($canSettleRefund && $isRefund && $adjustment['status'] === 'Pending'): ?>
          <form action="/admin/reservasi/refund" method="post" style="margin-top:8px">
            <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="reservation_id" value="<?= (int) $adjustment['reservation_id'] ?>">
            <input type="hidden" name="adjustment_id" value="<?= (int) $adjustment['id'] ?>">
            <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit">Selesaikan refund simulasi</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
<?php endif; ?>
