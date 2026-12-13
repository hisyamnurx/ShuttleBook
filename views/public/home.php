<section class="sb-hero sb-animate-in">
  <div>
    <div class="sb-hero__eyebrow">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
      Lapangan Badminton di Purwokerto
    </div>
    <h1>Cari jadwal.<br>Pesan lapangan.</h1>
    <p class="sb-hero__lead">Lihat slot yang tersedia secara real-time, pesan jam main Anda tanpa bentrok, dan tambahkan sewa raket atau perlengkapan saat checkout.</p>
    <div style="display:flex;gap:12px;flex-wrap:wrap">
      <a class="sb-btn sb-btn--orange sb-btn--pill" href="/jadwal">Lihat jadwal lapangan</a>
      <a class="sb-btn sb-btn--outline sb-btn--pill" href="/katalog" style="background:rgba(255,255,255,0.1);border-color:rgba(255,255,255,0.28);color:#fff">Katalog produk &amp; raket</a>
    </div>
  </div>
  <div class="sb-court-art">
    <?php require dirname(__DIR__) . '/partials/court_svg.php'; ?>
  </div>
</section>

<form class="sb-search-bar sb-animate-in" action="/jadwal" method="get">
  <div class="sb-search-item">
    <span class="sb-search-item__icon">
      <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
    </span>
    <div class="sb-field" style="flex:1;min-width:0">
      <label class="sb-label" for="homeTanggal">Tanggal main</label>
      <input class="sb-input" id="homeTanggal" name="tanggal" type="date" min="<?= e($today) ?>" value="<?= e($selectedDate) ?>">
    </div>
  </div>

  <div class="sb-search-item">
    <span class="sb-search-item__icon">
      <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
    </span>
    <div class="sb-field" style="flex:1;min-width:0">
      <span class="sb-label">Lokasi</span>
      <div class="sb-search-static">GOR ShuttleBook Purwokerto</div>
    </div>
  </div>

  <div class="sb-search-item">
    <span class="sb-search-item__icon">
      <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="12" y1="5" x2="12" y2="19"/></svg>
    </span>
    <div class="sb-field" style="flex:1;min-width:0">
      <label class="sb-label" for="homeCourt">Pilih lapangan</label>
      <select id="homeCourt" name="court_id" data-sb-select>
        <?php foreach ($courts as $c): ?>
          <option value="<?= (int) $c['id'] ?>"><?= e($c['nama']) ?> (<?= e(rupiah((string) $c['harga_per_jam'])) ?>/jam)</option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <button class="sb-btn sb-btn--primary sb-btn--pill" type="submit" style="height:44px;padding:0 24px">Cek ketersediaan</button>
</form>

<section style="margin-top:38px">
  <div class="sb-page-head">
    <div>
      <h2 style="font-size:1.55rem">Pilih lapangan</h2>
      <p class="sb-page-head__sub">Harga per jam dan jumlah slot tersedia pada <?= e(format_tanggal_id($selectedDate)) ?>.</p>
    </div>
    <a class="sb-btn sb-btn--outline sb-btn--sm sb-btn--pill" href="/jadwal?tanggal=<?= e($selectedDate) ?>">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
      Lihat matriks semua lapangan
    </a>
  </div>

  <div class="sb-grid-3 sb-stagger">
    <?php foreach ($courts as $c): ?>
      <?php
        $cid = (int) $c['id'];
        $availCount = (int) ($availMap[$cid] ?? 0);
        $avgRating = round((float) ($c['avg_rating'] ?? 0), 1);
        $totalRatings = (int) ($c['total_rating'] ?? 0);
      ?>
      <article class="sb-card" style="display:flex;flex-direction:column;gap:14px">
        <div class="sb-court-art sb-court-art--sm">
          <?php require dirname(__DIR__) . '/partials/court_svg.php'; ?>
        </div>
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px">
          <div>
            <h3 style="font-size:1.12rem"><?= e($c['nama']) ?></h3>
            <p style="font-size:0.84rem;color:var(--sb-text-secondary);margin-top:3px">
              <?= e($c['deskripsi'] ?: 'Indoor · Standar turnamen') ?> · <?= $availCount ?> slot tersedia
            </p>
          </div>
          <span class="sb-badge <?= $availCount > 0 ? 'sb-badge--success' : 'sb-badge--neutral' ?>">
            <?= $availCount > 0 ? 'Tersedia' : 'Penuh' ?>
          </span>
        </div>

        <div style="display:flex;align-items:center;gap:8px;font-size:0.83rem;color:var(--sb-text-secondary)">
          <span class="sb-stars" aria-label="Rating <?= $avgRating ?>">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
          </span>
          <strong><?= $totalRatings > 0 ? number_format($avgRating, 1) : 'Baru' ?></strong>
          <span>(<?= $totalRatings ?> ulasan)</span>
        </div>

        <div style="border-top:1px solid var(--sb-border);padding-top:14px;margin-top:auto;display:flex;align-items:center;justify-content:space-between;gap:10px">
          <div>
            <strong style="font-family:var(--sb-font-display);font-size:1.05rem"><?= e(rupiah((string) $c['harga_per_jam'])) ?></strong>
            <span style="font-size:0.82rem;color:var(--sb-text-muted)">/ jam</span>
          </div>
          <a class="sb-btn sb-btn--outline sb-btn--sm" href="/jadwal?tanggal=<?= e($selectedDate) ?>&amp;court_id=<?= $cid ?>">Pilih lapangan</a>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<?php if (!empty($featuredProducts)): ?>
<section style="margin-top:44px">
  <div class="sb-page-head">
    <div>
      <h2 style="font-size:1.45rem">Perlengkapan &amp; Minuman Lapangan</h2>
      <p class="sb-page-head__sub">Beli shuttlecock, grip, atau minuman langsung via POS maupun sebagai add-on booking.</p>
    </div>
    <a class="sb-btn sb-btn--outline sb-btn--sm sb-btn--pill" href="/katalog">Buka Katalog Lengkap</a>
  </div>
  <div class="sb-grid-4 sb-stagger">
    <?php foreach ($featuredProducts as $p): ?>
      <div class="sb-card sb-card--tight" style="display:flex;flex-direction:column;gap:8px">
        <div style="display:flex;justify-content:space-between;align-items:center">
          <span style="font-size:0.75rem;font-weight:700;color:var(--sb-primary-hover);background:var(--sb-primary-soft);padding:3px 8px;border-radius:6px"><?= e($p['kode']) ?></span>
          <span style="font-size:0.78rem;color:var(--sb-text-muted)">Stok: <?= (int) $p['stok'] ?> <?= e($p['satuan']) ?></span>
        </div>
        <h3 style="font-size:1rem"><?= e($p['nama']) ?></h3>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-top:auto;padding-top:6px">
          <strong style="color:var(--sb-primary-dark)"><?= e(rupiah((string) $p['harga'])) ?></strong>
          <a class="sb-btn sb-btn--ghost sb-btn--sm" href="/katalog">+ Beli</a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($recentRatings)): ?>
<section style="margin-top:44px">
  <div class="sb-page-head">
    <div>
      <h2 style="font-size:1.45rem">Ulasan Penyewa Terverifikasi</h2>
      <p class="sb-page-head__sub">Penilaian asli dari penyewa yang telah menyelesaikan sesi permainan.</p>
    </div>
  </div>
  <div class="sb-grid-3 sb-stagger">
    <?php foreach ($recentRatings as $rt): ?>
      <article class="sb-card sb-card--tight" style="display:flex;flex-direction:column;gap:10px">
        <div style="display:flex;justify-content:space-between;align-items:center">
          <div class="sb-stars">
            <?php for ($s = 1; $s <= 5; $s++): ?>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="<?= $s <= (int) $rt['nilai'] ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="1.8"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
            <?php endfor; ?>
          </div>
          <span style="font-size:0.78rem;color:var(--sb-text-muted)"><?= e($rt['court_name']) ?></span>
        </div>
        <p style="font-size:0.9rem;color:var(--sb-ink)">“<?= e($rt['ulasan'] ?: 'Lapangan nyaman dan terawat.') ?>”</p>
        <div style="font-size:0.8rem;font-weight:600;color:var(--sb-text-secondary);margin-top:auto"><?= e($rt['user_name']) ?></div>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
