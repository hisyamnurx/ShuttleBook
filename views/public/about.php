<?php
$members = [
    ['initials' => 'SN', 'nama' => 'Setyo Nugroho', 'nim' => '103112400024'],
    ['initials' => 'HN', 'nama' => 'Hisyam Nurdiatmoko', 'nim' => '103112400049'],
    ['initials' => 'MR', 'nama' => 'Mohammad Reyhan Aretha Fatin', 'nim' => '103112400078'],
    ['initials' => 'MF', 'nama' => 'Muhammad Faris Rachmadi', 'nim' => '103112400079'],
];
?>
<div class="sb-about-wrap sb-animate-in">
  <section class="sb-about-hero">
    <div>
      <div class="sb-about-hero__brand">
        <img class="sb-about-hero__logo" src="/assets/img/shuttlebook-logo.png" alt="Logo ShuttleBook">
        <div>
          <div class="sb-about-hero__eyebrow">Kelompok 3 · S1 Teknik Informatika</div>
          <h1 style="color:#fff;font-size:clamp(1.55rem,2.4vw,2rem);margin:0">Tentang ShuttleBook</h1>
        </div>
      </div>
      <p style="color:rgba(255,255,255,0.86);font-size:0.94rem;margin:0;line-height:1.6">
        Sistem Reservasi Lapangan Badminton &amp; POS Terintegrasi yang dibangun untuk menghadirkan alur pemesanan arena, penyewaan raket, dan transaksi kasir yang cepat, akurat, dan bebas bentrok.
      </p>
    </div>

    <div class="sb-about-hero__meta">
      <div class="sb-about-meta-row">
        <span class="sb-about-meta-row__label">Institusi</span>
        <span class="sb-about-meta-row__val">Universitas Telkom · Kampus Purwokerto</span>
      </div>
      <div class="sb-about-meta-row">
        <span class="sb-about-meta-row__label">Mata Kuliah</span>
        <span class="sb-about-meta-row__val">Implementasi &amp; Pengujian Perangkat Lunak (IPPL)</span>
      </div>
      <div class="sb-about-meta-row">
        <span class="sb-about-meta-row__label">Program Studi</span>
        <span class="sb-about-meta-row__val">S1 Teknik Informatika · 2026</span>
      </div>
    </div>
  </section>

  <section class="sb-card">
    <div class="sb-card__header" style="margin-bottom:8px">
      <div>
        <h2 class="sb-card__title">Ringkasan Platform</h2>
        <p class="sb-card__sub">Dirancang mengikuti spesifikasi kebutuhan SKPL &amp; DPPL serta pengujian masukan defensive programming.</p>
      </div>
    </div>
    <p style="color:var(--sb-text-secondary);font-size:0.93rem;line-height:1.65;margin:0">
      ShuttleBook menyatukan manajemen jadwal lapangan, keranjang add-on perlengkapan bermain, pembayaran tunai maupun digital sandbox, hingga laporan operasional dalam satu sistem berbasis PHP &amp; MySQL InnoDB.
    </p>

    <div class="sb-about-pillars">
      <div class="sb-about-pillar">
        <span class="sb-about-pillar__icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        </span>
        <div style="font-weight:700;font-size:0.93rem;margin-bottom:4px">Booking Real-Time &amp; Anti-Bentrok</div>
        <p style="font-size:0.83rem;color:var(--sb-text-secondary);margin:0">Ketersediaan slot langsung dari MySQL dengan penguncian transaksi InnoDB, reschedule atomik, dan pembatalan aman.</p>
      </div>

      <div class="sb-about-pillar">
        <span class="sb-about-pillar__icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
        </span>
        <div style="font-weight:700;font-size:0.93rem;margin-bottom:4px">POS, Sewa Raket &amp; Pembayaran</div>
        <p style="font-size:0.83rem;color:var(--sb-text-secondary);margin:0">Transaksi perlengkapan terpadu, pelunasan kasir tunai dengan kalkulasi kembalian, gateway sandbox, dan invoice PDF resmi.</p>
      </div>

      <div class="sb-about-pillar">
        <span class="sb-about-pillar__icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
        </span>
        <div style="font-weight:700;font-size:0.93rem;margin-bottom:4px">Inventori, Rating &amp; Laporan</div>
        <p style="font-size:0.83rem;color:var(--sb-text-secondary);margin:0">Pelacakan stok dan mutasi aset, pengembalian raket idempoten, ulasan pelanggan, serta ekspor laporan CSV dan PDF.</p>
      </div>
    </div>
  </section>

  <section class="sb-card">
    <div class="sb-card__header">
      <div>
        <h2 class="sb-card__title">Tim Pengembang Kelompok 3</h2>
        <p class="sb-card__sub">Mahasiswa S1 Teknik Informatika, Universitas Telkom Kampus Purwokerto.</p>
      </div>
      <span class="sb-badge sb-badge--success">4 Anggota</span>
    </div>

    <div class="sb-member-grid">
      <?php foreach ($members as $m): ?>
        <div class="sb-member-card">
          <span class="sb-member-card__avatar" aria-hidden="true"><?= e($m['initials']) ?></span>
          <div class="sb-member-card__info">
            <div class="sb-member-card__name"><?= e($m['nama']) ?></div>
            <div class="sb-member-card__nim">NIM <?= e($m['nim']) ?></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>
