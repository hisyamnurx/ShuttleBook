<?php use ShuttleBook\Http\View; ?>
<div class="sb-page-head">
  <div>
    <h1>Lapangan &amp; Jadwal Operasional</h1>
    <p class="sb-page-head__sub">Kelola master lapangan (nonaktif tanpa hapus histori) dan slot jadwal bebas bentrok.</p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="sb-btn sb-btn--primary sb-btn--sm" type="button" data-modal-open="modalAddCourt">+ Tambah Lapangan</button>
    <button class="sb-btn sb-btn--orange sb-btn--sm" type="button" data-modal-open="modalAddSlot">+ Tambah Slot</button>
    <button class="sb-btn sb-btn--outline sb-btn--sm" type="button" data-modal-open="modalBatchSlot">Generator Slot Massal</button>
  </div>
</div>

<!-- Data lapangan -->
<section class="sb-card" style="margin-bottom:24px">
  <h2 class="sb-card__title" style="margin-bottom:12px">Daftar Lapangan</h2>
  <div class="sb-table-wrap">
    <table class="sb-table" id="tblLapangan" data-sb-paginate="8">
      <thead><tr><th>Nama</th><th>Deskripsi</th><th class="num">Harga / Jam</th><th>Status</th><th>Ubah Data</th></tr></thead>
      <tbody>
        <?php foreach ($courts as $c): ?>
          <tr>
            <td class="sb-nowrap"><strong><?= e($c['nama']) ?></strong></td>
            <td><?= e($c['deskripsi'] ?: '-') ?></td>
            <td class="num"><?= e(rupiah((string) $c['harga_per_jam'])) ?></td>
            <td><span class="sb-badge <?= e(View::badgeClass((string) $c['status'])) ?>"><?= e($c['status']) ?></span></td>
            <td>
              <form action="/admin/lapangan/save" method="post" class="sb-inline-edit">
                <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                <input type="hidden" name="court_id" value="<?= (int) $c['id'] ?>">
                <input class="sb-input" name="nama" value="<?= e($c['nama']) ?>" style="width:118px" aria-label="Nama">
                <input class="sb-input" name="deskripsi" value="<?= e($c['deskripsi'] ?? '') ?>" style="width:155px" aria-label="Deskripsi">
                <input class="sb-input" name="harga_per_jam" value="<?= (int) (float) $c['harga_per_jam'] ?>" style="width:82px" aria-label="Harga">
                <select name="status" data-sb-select data-sb-size="sm" style="width:108px" aria-label="Status">
                  <option value="Aktif" <?= $c['status'] === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                  <option value="Nonaktif" <?= $c['status'] === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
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

<!-- Slot jadwal -->
<section class="sb-card">
  <div class="sb-card__header">
    <div>
      <h2 class="sb-card__title">Daftar Slot Jadwal</h2>
      <p class="sb-card__sub">Tandai Maintenance atau atur ulang slot kosong; slot terpesan/ditahan dilindungi dari konflik.</p>
    </div>
    <form action="/admin/lapangan" method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <input class="sb-input" type="date" name="tanggal" value="<?= e($filterDate) ?>" style="min-height:44px;height:44px;width:155px">
      <div style="min-width:175px">
        <select name="court_id" data-sb-select>
          <option value="">Semua lapangan</option>
          <?php foreach ($courts as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= (int) $filterCourt === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['nama']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="sb-btn sb-btn--primary" type="submit" style="height:44px">Tampilkan</button>
    </form>
  </div>

  <div class="sb-table-wrap">
    <table class="sb-table" id="tblJadwal" data-sb-paginate="10">
      <thead><tr><th>Lapangan</th><th>Tanggal</th><th>Jam</th><th>Status</th><th>Reservasi Aktif</th><th>Kelola Slot</th></tr></thead>
      <tbody>
        <?php if (empty($schedules)): ?>
          <tr><td colspan="6" style="text-align:center;color:var(--sb-text-muted);padding:24px">Belum ada slot pada filter tanggal ini. Gunakan "Generator Slot Massal" atau "+ Tambah Slot".</td></tr>
        <?php endif; ?>
        <?php foreach ($schedules as $s): ?>
          <tr>
            <td><strong><?= e($s['court_name']) ?></strong></td>
            <td><?= e(format_tanggal_id((string) $s['tanggal'], true)) ?></td>
            <td><?= e(format_jam_slot((string) $s['jam_mulai'], (string) $s['jam_selesai'])) ?></td>
            <td><span class="sb-badge <?= e(View::badgeClass((string) $s['status_slot'])) ?>"><?= e($s['status_slot']) ?></span></td>
            <td><?= $s['kode_booking'] ? e($s['kode_booking'] . ' (' . $s['reservation_status'] . ')') : '-' ?></td>
            <td>
              <?php if (in_array($s['status_slot'], ['Ditahan', 'Terpesan'], true)): ?>
                <span style="font-size:0.8rem;color:var(--sb-text-muted)">Terkunci reservasi aktif</span>
              <?php elseif ($s['tanggal'] . ' ' . $s['jam_mulai'] <= date('Y-m-d H:i:s')): ?>
                <span style="font-size:0.8rem;color:var(--sb-text-muted)">Jadwal telah dimulai</span>
              <?php else: ?>
                <form action="/admin/jadwal/save" method="post" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
                  <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
                  <input type="hidden" name="schedule_id" value="<?= (int) $s['id'] ?>">
                  <input type="hidden" name="court_id" value="<?= (int) $s['court_id'] ?>">
                  <input type="hidden" name="tanggal" value="<?= e($s['tanggal']) ?>">
                  <input class="sb-input" type="time" name="jam_mulai" min="06:00" max="22:59" required value="<?= e(substr($s['jam_mulai'], 0, 5)) ?>" aria-label="Jam mulai slot">
                  <input class="sb-input" type="time" name="jam_selesai" min="06:01" max="23:00" required value="<?= e(substr($s['jam_selesai'], 0, 5)) ?>" aria-label="Jam selesai slot">
                  <button class="sb-btn sb-btn--outline sb-btn--sm" type="submit" name="status_slot" value="<?= e($s['status_slot']) ?>">Simpan jam</button>
                  <?php $nextStatus = $s['status_slot'] === 'Maintenance' ? 'Tersedia' : 'Maintenance'; ?>
                  <button class="sb-btn sb-btn--sm <?= $nextStatus === 'Maintenance' ? 'sb-btn--danger' : 'sb-btn--outline' ?>" type="submit" name="status_slot" value="<?= e($nextStatus) ?>">
                    <?= $nextStatus === 'Maintenance' ? 'Set Maintenance' : 'Buka Tersedia' ?>
                  </button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Dialog tambah lapangan -->
<div class="sb-modal" id="modalAddCourt" aria-hidden="true">
  <div class="sb-modal__backdrop" data-modal-close></div>
  <div class="sb-modal__dialog">
    <div class="sb-modal__head"><h3 class="sb-card__title">Tambah Lapangan Baru</h3><button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-modal-close>Tutup</button></div>
    <form action="/admin/lapangan/save" method="post">
      <div class="sb-modal__body" style="display:flex;flex-direction:column;gap:12px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <div class="sb-field"><label class="sb-label">Nama Lapangan <span class="req">*</span></label><input class="sb-input" name="nama" required placeholder="Contoh: Lapangan F"></div>
        <div class="sb-field"><label class="sb-label">Deskripsi</label><input class="sb-input" name="deskripsi" placeholder="Indoor, karpet BWF"></div>
        <div class="sb-field"><label class="sb-label">Harga per Jam <span class="req">*</span></label><input class="sb-input" name="harga_per_jam" type="number" min="0" required value="75000"></div>
        <div class="sb-field"><label class="sb-label" for="addCourtStatus">Status</label><select id="addCourtStatus" name="status" data-sb-select><option value="Aktif">Aktif</option><option value="Nonaktif">Nonaktif</option></select></div>
      </div>
      <div class="sb-modal__foot"><button type="button" class="sb-btn sb-btn--ghost" data-modal-close>Batal</button><button type="submit" class="sb-btn sb-btn--primary">Simpan Lapangan</button></div>
    </form>
  </div>
</div>

<!-- Dialog tambah slot -->
<div class="sb-modal" id="modalAddSlot" aria-hidden="true">
  <div class="sb-modal__backdrop" data-modal-close></div>
  <div class="sb-modal__dialog">
    <div class="sb-modal__head"><h3 class="sb-card__title">Tambah Slot Jadwal</h3><button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-modal-close>Tutup</button></div>
    <form action="/admin/jadwal/save" method="post">
      <div class="sb-modal__body" style="display:flex;flex-direction:column;gap:12px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <div class="sb-field">
          <label class="sb-label" for="addSlotCourt">Lapangan <span class="req">*</span></label>
          <select id="addSlotCourt" name="court_id" data-sb-select required>
            <?php foreach ($courts as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['nama']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="sb-field"><label class="sb-label">Tanggal <span class="req">*</span></label><input class="sb-input" type="date" name="tanggal" required value="<?= e($filterDate ?: date('Y-m-d')) ?>"></div>
        <div class="sb-grid-2">
          <div class="sb-field"><label class="sb-label">Jam Mulai <span class="req">*</span></label><input class="sb-input" type="time" name="jam_mulai" required value="09:00"></div>
          <div class="sb-field"><label class="sb-label">Jam Selesai <span class="req">*</span></label><input class="sb-input" type="time" name="jam_selesai" required value="10:00"></div>
        </div>
        <div class="sb-field"><label class="sb-label" for="addSlotStatus">Status Awal</label><select id="addSlotStatus" name="status_slot" data-sb-select><option value="Tersedia">Tersedia</option><option value="Maintenance">Maintenance</option></select></div>
      </div>
      <div class="sb-modal__foot"><button type="button" class="sb-btn sb-btn--ghost" data-modal-close>Batal</button><button type="submit" class="sb-btn sb-btn--orange">Simpan Slot</button></div>
    </form>
  </div>
</div>

<!-- Dialog pembuatan jadwal massal -->
<div class="sb-modal" id="modalBatchSlot" aria-hidden="true">
  <div class="sb-modal__backdrop" data-modal-close></div>
  <div class="sb-modal__dialog">
    <div class="sb-modal__head"><h3 class="sb-card__title">Generator Slot Jadwal Massal</h3><button type="button" class="sb-btn sb-btn--ghost sb-btn--sm" data-modal-close>Tutup</button></div>
    <form action="/admin/jadwal/batch" method="post">
      <div class="sb-modal__body" style="display:flex;flex-direction:column;gap:12px">
        <input type="hidden" name="csrf" value="<?= e($csrfToken ?? '') ?>">
        <div class="sb-field">
          <label class="sb-label" for="batchSlotCourt">Lapangan <span class="req">*</span></label>
          <select id="batchSlotCourt" name="court_id" data-sb-select required>
            <?php foreach ($courts as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['nama']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="sb-grid-2">
          <div class="sb-field"><label class="sb-label">Dari Tanggal</label><input class="sb-input" type="date" name="date_start" required value="<?= e(date('Y-m-d')) ?>"></div>
          <div class="sb-field"><label class="sb-label">Sampai Tanggal</label><input class="sb-input" type="date" name="date_end" required value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>"></div>
        </div>
        <div class="sb-grid-2">
          <div class="sb-field"><label class="sb-label">Jam Buka (06-22)</label><input class="sb-input" type="number" name="hour_start" min="6" max="22" value="8"></div>
          <div class="sb-field"><label class="sb-label">Jam Tutup (07-23)</label><input class="sb-input" type="number" name="hour_end" min="7" max="23" value="22"></div>
        </div>
      </div>
      <div class="sb-modal__foot"><button type="button" class="sb-btn sb-btn--ghost" data-modal-close>Batal</button><button type="submit" class="sb-btn sb-btn--primary">Buat Slot Otomatis</button></div>
    </form>
  </div>
</div>
