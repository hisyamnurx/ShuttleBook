<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use ShuttleBook\Infrastructure\PdfInvoiceGenerator;
use ShuttleBook\Repository\ReportRepository;

/**
 * Menyiapkan indikator dasbor Admin, lima jenis laporan, serta ekspor CSV dan PDF.
 */
final class LaporanService
{
    public function __construct(
        private readonly ReportRepository $reports,
        private readonly PdfInvoiceGenerator $pdf
    ) {}

    /** @return array<string, mixed> */
    public function getDashboardData(?string $today = null): array
    {
        $date = $today ?? date('Y-m-d');
        $snapshot = $this->reports->getDashboardOperationalSnapshot($date);
        $weekStart = date('Y-m-d', strtotime($date . ' -6 days'));
        $series = $this->reports->getDailyRevenueSeries($weekStart, $date);

        // Sertakan setiap hari dalam grafik tujuh hari, termasuk hari tanpa pendapatan.
        $byDate = [];
        foreach ($series as $row) {
            $byDate[$row['tgl']] = (float) $row['total'];
        }
        $daysId = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        $chart7Days = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime($date . " -{$i} days"));
            $w = (int) date('w', strtotime($d));
            $chart7Days[] = [
                'date' => $d,
                'label' => $daysId[$w],
                'total' => $byDate[$d] ?? 0.0,
            ];
        }

        return [
            'today' => $date,
            'snapshot' => $snapshot,
            'chart_7days' => $chart7Days,
        ];
    }

    /** @return array<string, mixed> */
    public function buildFullReport(string $dateFrom, string $dateTo, ?int $courtId = null, string $bookingStatus = '', ?int $productId = null, ?int $racketId = null): array
    {
        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'revenue' => $this->reports->getRevenueSummary($dateFrom, $dateTo),
            'adjustments' => $this->reports->getAdjustmentSummary($dateFrom, $dateTo),
            'daily_series' => $this->reports->getDailyRevenueSeries($dateFrom, $dateTo),
            'bookings' => $this->reports->getBookingReport($dateFrom, $dateTo, $courtId, $bookingStatus),
            'products' => $this->reports->getProductsSoldReport($dateFrom, $dateTo, $productId),
            'rackets' => $this->reports->getRacketRentalReport($dateFrom, $dateTo, $racketId),
            'utilization' => $this->reports->getCourtUtilizationReport($dateFrom, $dateTo, $courtId),
        ];
    }

    public function exportCsv(array $report): string
    {
        $fh = fopen('php://temp', 'r+');
        $put = static fn (array $row): int|false => fputcsv($fh, $row, ',', '"', '');
        $put(['LAPORAN OPERASIONAL SHUTTLEBOOK', $report['date_from'] . ' s/d ' . $report['date_to']]);
        $put([]);
        $put(['RINGKASAN PENDAPATAN (TRANSAKSI LUNAS)']);
        $put(['Pendapatan bruto mencakup semua transaksi Lunas dalam periode terpilih. Filter lapangan, produk, dan raket hanya berlaku pada rincian terkait.']);
        $put(['Total Transaksi Lunas', 'Pendapatan Booking', 'Pendapatan Produk', 'Pendapatan Sewa Raket', 'Total Pendapatan']);
        $rev = $report['revenue'];
        $put([
            $rev['total_transaksi_lunas'],
            $rev['pendapatan_booking'],
            $rev['pendapatan_produk'],
            $rev['pendapatan_sewa'],
            $rev['total_pendapatan'],
        ]);

        $put([]);
        $put(['PENYESUAIAN SIMULASI (DI LUAR PENDAPATAN LUNAS)']);
        $put(['Refund Menunggu Admin', 'Refund Selesai', 'Selisih Dibayar']);
        $put(array_values($report['adjustments']));
        $put([]);
        $put(['LAPORAN BOOKING PER LAPANGAN & STATUS']);
        $put(['Lapangan', 'Status', 'Jumlah Booking', 'Nilai Lapangan']);
        foreach ($report['bookings'] as $b) {
            $put([$b['court_name'], $b['status'], $b['jumlah'], $b['nilai_lapangan']]);
        }

        $put([]);
        $put(['LAPORAN PRODUK TERJUAL']);
        $put(['Kode', 'Nama Produk', 'Satuan', 'Qty Terjual', 'Total Nilai']);
        foreach ($report['products'] as $p) {
            $put([$p['kode'], $p['nama'], $p['satuan'], $p['total_qty'], $p['total_nilai']]);
        }

        $put([]);
        $put(['LAPORAN PENYEWAAN RAKET']);
        $put(['Kode', 'Nama Raket', 'Qty Disewa', 'Qty Dikembalikan', 'Total Nilai']);
        foreach ($report['rackets'] as $r) {
            $put([$r['kode'], $r['nama'], $r['total_sewa_qty'], $r['total_kembali_qty'], $r['total_nilai']]);
        }

        $put([]);
        $put(['LAPORAN UTILISASI LAPANGAN']);
        $put(['Lapangan', 'Total Slot', 'Slot Terpakai', 'Slot Tersedia', 'Maintenance']);
        foreach ($report['utilization'] as $u) {
            $put([$u['court_name'], $u['total_slot'], $u['slot_terpakai'], $u['slot_tersedia'], $u['slot_maintenance']]);
        }

        rewind($fh);
        $csv = stream_get_contents($fh) ?: '';
        fclose($fh);
        return $csv;
    }

    public function exportPdfBytes(array $report): string
    {
        $esc = e(...);
        $rev = $report['revenue'];

        $bkRows = '';
        foreach ($report['bookings'] as $b) {
            $bkRows .= '<tr><td>' . $esc($b['court_name']) . '</td><td>' . $esc($b['status']) . '</td><td style="text-align:center">' . (int) $b['jumlah'] . '</td><td style="text-align:right">' . $esc(rupiah($b['nilai_lapangan'])) . '</td></tr>';
        }
        if ($bkRows === '') {
            $bkRows = '<tr><td colspan="4" style="text-align:center;color:#647572">Tidak ada data booking pada periode ini.</td></tr>';
        }

        $prRows = '';
        foreach ($report['products'] as $p) {
            $prRows .= '<tr><td>' . $esc($p['kode']) . '</td><td>' . $esc($p['nama']) . '</td><td style="text-align:center">' . (int) $p['total_qty'] . ' ' . $esc($p['satuan']) . '</td><td style="text-align:right">' . $esc(rupiah($p['total_nilai'])) . '</td></tr>';
        }
        if ($prRows === '') {
            $prRows = '<tr><td colspan="4" style="text-align:center;color:#647572">Tidak ada penjualan produk pada periode ini.</td></tr>';
        }

        $racketRows = '';
        foreach ($report['rackets'] as $r) {
            $racketRows .= '<tr><td>' . $esc($r['kode']) . '</td><td>' . $esc($r['nama']) . '</td><td>' . (int) $r['total_sewa_qty'] . '</td><td>' . (int) $r['total_kembali_qty'] . '</td><td>' . $esc(rupiah($r['total_nilai'])) . '</td></tr>';
        }
        if ($racketRows === '') {
            $racketRows = '<tr><td colspan="5">Tidak ada penyewaan raket pada periode ini.</td></tr>';
        }
        $adjustmentText = 'Refund menunggu Admin ' . rupiah($report['adjustments']['refund_pending'])
            . ' · Refund selesai ' . rupiah($report['adjustments']['refund_applied'])
            . ' · Selisih dibayar ' . rupiah($report['adjustments']['extra_applied']);
        $utRows = '';
        foreach ($report['utilization'] as $u) {
            $tot = max(1, (int) $u['total_slot']);
            $pct = round(((int) $u['slot_terpakai'] / $tot) * 100, 1);
            $utRows .= '<tr><td>' . $esc($u['court_name']) . '</td><td style="text-align:center">' . (int) $u['total_slot'] . '</td><td style="text-align:center">' . (int) $u['slot_terpakai'] . '</td><td style="text-align:center">' . (int) $u['slot_maintenance'] . '</td><td style="text-align:right">' . $pct . '%</td></tr>';
        }

        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>
        body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#101B1A;margin:20px}
        .head{background:#063C39;color:#fff;padding:16px 20px;border-radius:8px;margin-bottom:16px}
        h1{margin:0;font-size:16px}
        .sub{font-size:10px;color:#D1EEEA;margin-top:4px}
        .kpis{width:100%;border-collapse:collapse;margin-bottom:16px}
        .kpis td{background:#F4F7F6;border:1px solid #DDE7E4;padding:10px;width:25%}
        .k-lbl{font-size:9px;color:#647572;text-transform:uppercase}
        .k-val{font-size:13px;font-weight:bold;color:#063C39;margin-top:4px}
        h2{font-size:12px;color:#063C39;margin:14px 0 6px}
        table.data{width:100%;border-collapse:collapse;margin-bottom:10px}
        table.data th{background:#E3F4F0;color:#063C39;padding:7px 8px;text-align:left;border-bottom:1.5px solid #008981;font-size:9.5px}
        table.data td{padding:6px 8px;border-bottom:1px solid #DDE7E4}
        </style></head><body>
        <div class="head"><h1>Laporan Operasional ShuttleBook</h1><div class="sub">Periode: ' . $esc($report['date_from']) . ' s/d ' . $esc($report['date_to']) . ' · Dicetak ' . date('Y-m-d H:i') . ' WIB</div></div>
        <table class="kpis"><tr>
            <td><div class="k-lbl">Pendapatan bruto periode (semua transaksi Lunas)</div><div class="k-val">' . $esc(rupiah($rev['total_pendapatan'])) . '</div></td>
            <td><div class="k-lbl">Transaksi Lunas</div><div class="k-val">' . (int) $rev['total_transaksi_lunas'] . '</div></td>
            <td><div class="k-lbl">Pendapatan Booking</div><div class="k-val">' . $esc(rupiah($rev['pendapatan_booking'])) . '</div></td>
            <td><div class="k-lbl">Produk & Sewa Raket</div><div class="k-val">' . $esc(rupiah((string) ((float) $rev['pendapatan_produk'] + (float) $rev['pendapatan_sewa']))) . '</div></td>
        </tr></table>
        <h2>Ringkasan Booking</h2>
        <table class="data"><thead><tr><th>Lapangan</th><th>Status</th><th style="text-align:center">Jumlah</th><th style="text-align:right">Nilai</th></tr></thead><tbody>' . $bkRows . '</tbody></table>
        <h2>Produk Terjual</h2>
        <table class="data"><thead><tr><th>Kode</th><th>Nama</th><th style="text-align:center">Qty</th><th style="text-align:right">Nilai</th></tr></thead><tbody>' . $prRows . '</tbody></table>
        <h2>Penyewaan Raket</h2>
        <table class="data"><thead><tr><th>Kode</th><th>Nama Raket</th><th>Qty</th><th>Kembali</th><th>Nilai</th></tr></thead><tbody>' . $racketRows . '</tbody></table>
        <h2>Penyesuaian Simulasi</h2><p>' . $esc($adjustmentText) . '</p>
        <h2>Utilisasi Lapangan</h2>
        <table class="data"><thead><tr><th>Lapangan</th><th style="text-align:center">Total Slot</th><th style="text-align:center">Terpakai</th><th style="text-align:center">Maintenance</th><th style="text-align:right">Utilisasi</th></tr></thead><tbody>' . $utRows . '</tbody></table>
        </body></html>';

        return $this->pdf->renderPdfBytes($html, 'A4', 'portrait');
    }
}
