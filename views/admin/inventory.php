<?php use ShuttleBook\Http\View; ?>
<div class="sb-page-head">
  <div>
    <h1>Inventori, Raket &amp; Mutasi Stok</h1>
    <p class="sb-page-head__sub">Kelola master produk POS, raket sewa, penyesuaian stok aman (anti negatif), dan pengembalian raket.</p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="sb-btn sb-btn--primary sb-btn--sm" type="button" data-modal-open="modalAddProduct">+ Tambah Produk</button>
    <button class="sb-btn sb-btn--teal sb-btn--sm" type="button" data-modal-open="modalAddRacket">+ Tambah Raket</button>
    <button class="sb-btn sb-btn--orange sb-btn--sm" type="button" data-modal-open="modalAdjustStock">Mutasi Stok</button>
  </div>
</div>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px">
  <a class="sb-btn sb-btn--sm <?= $tab === 'produk' ? 'sb-btn--primary' : 'sb-btn--outline' ?>" href="/admin/inventori?tab=produk">Produk POS (<?= count($products) ?>)</a>
  <a class="sb-btn sb-btn--sm <?= $tab === 'raket' ? 'sb-btn--primary' : 'sb-btn--outline' ?>" href="/admin/inventori?tab=raket">Master Raket (<?= count($rackets) ?>)</a>
  <a class="sb-btn sb-btn--sm <?= $tab === 'pengembalian' ? 'sb-btn--primary' : 'sb-btn--outline' ?>" href="/admin/inventori?tab=pengembalian">Pengembalian Raket (<?= count($unreturnedRentals) ?>)</a>
  <a class="sb-btn sb-btn--sm <?= $tab === 'mutasi' ? 'sb-btn--primary' : 'sb-btn--outline' ?>" href="/admin/inventori?tab=mutasi">Riwayat Mutasi</a>
</div>

<?php if ($tab === 'produk'): ?>
  <section class="sb-card">
    <div class="sb-table-wrap">
      <table class="sb-table" id="tblInventori" data-sb-paginate="8">
        <thead><tr><th>Kode</th><th>Nama Produk</th><th class="num">Harga</th><th class="num">Stok</th><th>Status</th><th>Edit Master</th></tr></thead>
        <tbody>
          <?php foreach ($products as $p): ?>
            <tr>
              <td class="sb-nowrap"><code><?= e($p['kode']) ?></code></td>
              <td><strong><?= e($p['nama']) ?></strong><br><small style="color:var(--sb-text-muted)">Min: <?= (int) $p['stockmin'] ?> <?= e($p['satuan']) ?></small></td>
              <td class="num"><?= e(rupiah((string) $p['harga'])) ?></td>
              <td class="num"><strong><?= (int) $p['stok'] ?></strong> <?= e($p['satuan']) ?></td>
              <td><span class="sb-badge <?= e(View::badgeClass((string) $p['status'])) ?>"><?= e($p['status']) ?></span></td>
              <td>
                <form action="/admin/inventori/produk" method="post" class="sb-inline-edit">
                  <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                  <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                  <input type="hidden" name="kode" value="<?= e($p['kode']) ?>">
                  <input class="sb-input" name="nama" value="<?= e($p['nama']) ?>" style="width:125px" aria-label="Nama">
                  <input class="sb-input" name="satuan" value="<?= e($p['satuan']) ?>" style="width:66px" aria-label="Satuan">
                  <input class="sb-input" name="harga" value="<?= (int) (float) $p['harga'] ?>" style="width:74px" aria-label="Harga">
                  <input class="sb-input" name="stockmin" type="number" min="0" value="<?= (int) $p['stockmin'] ?>" style="width:56px" aria-label="Stok min">
                  <select name="status" data-sb-select data-sb-size="sm" style="width:104px" aria-label="Status">
                    <option value="Aktif" <?= $p['status'] === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="Nonaktif" <?= $p['status'] === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                  </select>
                  <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit">Simpan</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

<?php elseif ($tab === 'raket'): ?>
  <section class="sb-card">
    <div class="sb-table-wrap">
      <table class="sb-table" data-sb-paginate="8">
        <thead><tr><th>Kode</th><th>Nama Raket</th><th class="num">Tarif Sewa</th><th class="num">Stok</th><th>Status</th><th>Edit Master</th></tr></thead>
        <tbody>
          <?php foreach ($rackets as $r): ?>
            <tr>
              <td class="sb-nowrap"><code><?= e($r['kode']) ?></code></td>
              <td><strong><?= e($r['nama']) ?></strong></td>
              <td class="num"><?= e(rupiah((string) $r['harga_sewa'])) ?></td>
              <td class="num"><strong><?= (int) $r['stok'] ?></strong> unit</td>
              <td><span class="sb-badge <?= e(View::badgeClass((string) $r['status'])) ?>"><?= e($r['status']) ?></span></td>
              <td>
                <form action="/admin/inventori/raket" method="post" class="sb-inline-edit">
                  <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                  <input type="hidden" name="racket_id" value="<?= (int) $r['id'] ?>">
                  <input type="hidden" name="kode" value="<?= e($r['kode']) ?>">
                  <input class="sb-input" name="nama" value="<?= e($r['nama']) ?>" style="width:145px" aria-label="Nama">
                  <input class="sb-input" name="harga_sewa" value="<?= (int) (float) $r['harga_sewa'] ?>" style="width:86px" aria-label="Harga sewa">
                  <select name="status" data-sb-select data-sb-size="sm" style="width:104px" aria-label="Status">
                    <option value="Aktif" <?= $r['status'] === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="Nonaktif" <?= $r['status'] === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                  </select>
                  <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit">Simpan</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

<?php elseif ($tab === 'pengembalian'): ?>
  <section class="sb-card">
    <h2 class="sb-card__title" style="margin-bottom:12px">Sewa Raket Belum Dikembalikan</h2>
    <?php if (empty($unreturnedRentals)): ?>
      <div class="sb-empty"><p>Seluruh raket sewa pada transaksi Lunas sudah dikembalikan.</p></div>
    <?php else: ?>
      <div class="sb-table-wrap">
        <table class="sb-table" data-sb-paginate="8">
          <thead><tr><th>Transaksi / Booking</th><th>Penyewa</th><th>Raket</th><th style="text-align:center">Sisa Kembali</th><th>Catat Pengembalian</th></tr></thead>
          <tbody>
            <?php foreach ($unreturnedRentals as $rn): ?>
              <?php $sisa = (int) $rn['qty'] - (int) $rn['qty_dikembalikan']; ?>
              <tr>
                <td><strong><?= e($rn['nomor_transaksi']) ?></strong><br><small><?= e($rn['kode_booking'] ?? 'POS') ?></small></td>
                <td><?= e($rn['penyewa_name']) ?></td>
                <td><strong><?= e($rn['racket_name']) ?></strong> (<code><?= e($rn['racket_kode']) ?></code>)</td>
                <td style="text-align:center"><strong><?= $sisa ?></strong> dari <?= (int) $rn['qty'] ?></td>
                <td>
                  <form action="/admin/inventori/kembali" method="post" style="display:flex;gap:8px;align-items:center">
                    <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                    <input type="hidden" name="rental_id" value="<?= (int) $rn['id'] ?>">
                    <input type="hidden" name="action_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <input class="sb-input" type="number" name="qty" min="1" max="<?= $sisa ?>" value="<?= $sisa ?>" style="width:74px;min-height:36px;padding:4px 8px">
                    <button class="sb-btn sb-btn--primary sb-btn--sm" type="submit">Catat Kembali</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

<?php else: ?>
  <section class="sb-card">
    <h2 class="sb-card__title" style="margin-bottom:12px">Riwayat Pergerakan Stok (<code>inventory_movements</code>)</h2>
    <div class="sb-table-wrap">
      <table class="sb-table" data-sb-paginate="10">
        <thead><tr><th>Waktu</th><th>Jenis</th><th>Item</th><th>Arah</th><th class="num">Qty</th><th>Catatan</th><th>Aktor</th></tr></thead>
        <tbody>
          <?php foreach ($movements as $m): ?>
            <tr>
              <td><?= e($m['created_at']) ?></td>
              <td><?= e($m['item_type']) ?></td>
              <td><strong><?= e($m['item_type'] === 'Produk' ? ($m['product_name'] ?? '-') : ($m['racket_name'] ?? '-')) ?></strong></td>
              <td><span class="sb-badge <?= e(View::badgeClass((string) $m['jenis'])) ?>"><?= e($m['jenis']) ?></span></td>
              <td class="num"><strong><?= (int) $m['qty'] ?></strong></td>
              <td><?= e($m['catatan']) ?></td>
              <td><?= e($m['actor_name']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<!-- Dialog tambah produk -->
<div class="sb-modal" id="modalAddProduct" aria-hidden="true">
  <div class="sb-modal__backdrop" data-modal-close></div>
  <div class="sb-modal__dialog">
    <div class="sb-modal__head"><h3 class="sb-card__title">Tambah Produk POS</h3><button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-modal-close>Tutup</button></div>
    <form action="/admin/inventori/produk" method="post">
      <div class="sb-modal__body" style="display:flex;flex-direction:column;gap:12px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <div class="sb-grid-2">
          <div class="sb-field"><label class="sb-label">Kode Produk <span class="req">*</span></label><input class="sb-input" name="kode" required placeholder="PRD-006"></div>
          <div class="sb-field"><label class="sb-label">Satuan <span class="req">*</span></label><input class="sb-input" name="satuan" required value="buah"></div>
        </div>
        <div class="sb-field"><label class="sb-label">Nama Produk <span class="req">*</span></label><input class="sb-input" name="nama" required placeholder="Kaos Kaki Badminton"></div>
        <div class="sb-grid-3">
          <div class="sb-field"><label class="sb-label">Harga (Rp)</label><input class="sb-input" name="harga" type="number" min="0" required value="25000"></div>
          <div class="sb-field"><label class="sb-label">Stok Awal</label><input class="sb-input" name="stok" type="number" min="0" required value="10"></div>
          <div class="sb-field"><label class="sb-label">Stok Min</label><input class="sb-input" name="stockmin" type="number" min="0" required value="3"></div>
        </div>
      </div>
      <div class="sb-modal__foot"><button type="button" class="sb-btn sb-btn--ghost" data-modal-close>Batal</button><button type="submit" class="sb-btn sb-btn--primary">Simpan Produk</button></div>
    </form>
  </div>
</div>

<!-- Dialog tambah raket -->
<div class="sb-modal" id="modalAddRacket" aria-hidden="true">
  <div class="sb-modal__backdrop" data-modal-close></div>
  <div class="sb-modal__dialog">
    <div class="sb-modal__head"><h3 class="sb-card__title">Tambah Master Raket</h3><button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-modal-close>Tutup</button></div>
    <form action="/admin/inventori/raket" method="post">
      <div class="sb-modal__body" style="display:flex;flex-direction:column;gap:12px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <div class="sb-field"><label class="sb-label">Kode Raket <span class="req">*</span></label><input class="sb-input" name="kode" required placeholder="RKT-006"></div>
        <div class="sb-field"><label class="sb-label">Nama Raket <span class="req">*</span></label><input class="sb-input" name="nama" required placeholder="Raket Pro Carbon"></div>
        <div class="sb-grid-2">
          <div class="sb-field"><label class="sb-label">Tarif Sewa (Rp)</label><input class="sb-input" name="harga_sewa" type="number" min="0" required value="30000"></div>
          <div class="sb-field"><label class="sb-label">Stok Awal</label><input class="sb-input" name="stok" type="number" min="0" required value="4"></div>
        </div>
      </div>
      <div class="sb-modal__foot"><button type="button" class="sb-btn sb-btn--ghost" data-modal-close>Batal</button><button type="submit" class="sb-btn sb-btn--teal">Simpan Raket</button></div>
    </form>
  </div>
</div>

<!-- Dialog penyesuaian stok -->
<div class="sb-modal" id="modalAdjustStock" aria-hidden="true">
  <div class="sb-modal__backdrop" data-modal-close></div>
  <div class="sb-modal__dialog">
    <div class="sb-modal__head"><h3 class="sb-card__title">Penyesuaian Stok</h3><button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-modal-close>Tutup</button></div>
    <form action="/admin/inventori/mutasi" method="post">
      <div class="sb-modal__body" style="display:flex;flex-direction:column;gap:12px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <div class="sb-field"><label class="sb-label" for="mutItemType">Jenis Item</label><select name="item_type" data-sb-select id="mutItemType"><option value="Produk">Produk POS</option><option value="Raket">Raket</option></select></div>
        <div class="sb-field">
          <label class="sb-label" for="mutItemId">Pilih Item</label>
          <select id="mutItemId" name="item_id" data-sb-select data-filter-group-by="mutItemType">
            <optgroup label="Produk POS" data-group="Produk"><?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>">[Produk] <?= e($p['kode']) ?> · <?= e($p['nama']) ?> (Stok <?= (int) $p['stok'] ?>)</option><?php endforeach; ?></optgroup>
            <optgroup label="Raket" data-group="Raket"><?php foreach ($rackets as $r): ?><option value="<?= (int) $r['id'] ?>">[Raket] <?= e($r['kode']) ?> · <?= e($r['nama']) ?> (Stok <?= (int) $r['stok'] ?>)</option><?php endforeach; ?></optgroup>
          </select>
        </div>
        <div class="sb-grid-2">
          <div class="sb-field"><label class="sb-label" for="mutJenis">Arah Mutasi</label><select id="mutJenis" name="jenis" data-sb-select><option value="Masuk">Masuk (+ Stok)</option><option value="Keluar">Keluar (- Stok)</option></select></div>
          <div class="sb-field"><label class="sb-label">Jumlah <span class="req">*</span></label><input class="sb-input" type="number" name="qty" min="1" required value="1"></div>
        </div>
        <div class="sb-field"><label class="sb-label">Catatan Sumber</label><input class="sb-input" name="catatan" required placeholder="Contoh: Restock mingguan gudang"></div>
      </div>
      <div class="sb-modal__foot"><button type="button" class="sb-btn sb-btn--ghost" data-modal-close>Batal</button><button type="submit" class="sb-btn sb-btn--orange">Catat Mutasi</button></div>
    </form>
  </div>
</div>
