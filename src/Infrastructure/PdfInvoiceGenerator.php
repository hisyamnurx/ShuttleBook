<?php
declare(strict_types=1);

namespace ShuttleBook\Infrastructure;

use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

/**
 * Membuat invoice dan laporan operasional dalam format PDF dengan Dompdf.
 */
final class PdfInvoiceGenerator
{
    private string $storageDir;
    private string $logoPath;

    public function __construct(?string $storageDir = null, ?string $logoPath = null)
    {
        $root = dirname(__DIR__, 2);
        $this->storageDir = $storageDir ?? ($root . '/storage/invoices');
        $this->logoPath = $logoPath ?? ($root . '/public/assets/img/shuttlebook-logo.png');
        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0775, true);
        }
    }

    /**
     * Menyimpan invoice PDF dan mengembalikan lokasi relatifnya, misalnya invoices/INV-....pdf.
     *
     * @param array<string, mixed> $data
     */
    public function generateInvoicePdf(string $nomorInvoice, array $data, bool $exclusive = false): string
    {
        $html = $this->renderInvoiceHtml($nomorInvoice, $data);
        $bytes = $this->renderPdfBytes($html, 'A4', 'portrait');
        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $nomorInvoice) . '.pdf';
        $fullPath = $this->storageDir . '/' . $safeName;
        if ($exclusive) {
            $file = @fopen($fullPath, 'xb');
            if (!$file) throw new RuntimeException('Nomor invoice tidak tersedia. Coba lagi.');
            $written = fwrite($file, $bytes);
            fclose($file);
            if ($written !== strlen($bytes)) {
                unlink($fullPath);
                throw new RuntimeException('Penulisan invoice tidak lengkap.');
            }
        } elseif (file_put_contents($fullPath, $bytes) === false) {
            throw new RuntimeException('Gagal menulis berkas invoice PDF.');
        }
        return 'invoices/' . $safeName;
    }

    public function resolveAbsolutePath(string $relativePath): string
    {
        $clean = ltrim(str_replace(['..', '\\'], ['', '/'], $relativePath), '/');
        if (str_starts_with($clean, 'invoices/')) {
            $clean = substr($clean, strlen('invoices/'));
        }
        return $this->storageDir . '/' . basename($clean);
    }

    public function renderPdfBytes(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();
        return $dompdf->output();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderInvoiceHtml(string $nomorInvoice, array $data): string
    {
        $logoDataUri = '';
        if (is_file($this->logoPath)) {
            $raw = file_get_contents($this->logoPath);
            if ($raw !== false) {
                $logoDataUri = 'data:image/png;base64,' . base64_encode($raw);
            }
        }

        $txn = $data['transaction'];
        $res = $data['invoice_reservation'] ?? $data['reservation'] ?? null;
        $pay = $data['payment'] ?? null;
        $items = $data['items'] ?? [];
        $rentals = $data['rentals'] ?? [];
        $customer = $data['customer'] ?? [];

        $esc = e(...);

        $rowsHtml = '';
        if ($res) {
            foreach (($res['slots'] ?? []) ?: [$res] as $part) {
                $slotLabel = $esc(($part['court_name'] ?? 'Lapangan') . ' · ' . format_tanggal_id((string) $part['tanggal'], true) . ' (' . substr((string) $part['jam_mulai'], 0, 5) . '-' . substr((string) $part['jam_selesai'], 0, 5) . ')');
                $rowsHtml .= '<tr><td>Sewa Lapangan<br><small style="color:#526462">' . $slotLabel . ' · Kode: ' . $esc((string) $res['kode_booking']) . '</small></td>'
                    . '<td style="text-align:center">1 slot</td>'
                    . '<td style="text-align:right">' . $esc(rupiah((string) $part['total_lapangan'])) . '</td>'
                    . '<td style="text-align:right"><strong>' . $esc(rupiah((string) $part['total_lapangan'])) . '</strong></td></tr>';
            }
        }
        foreach ($rentals as $r) {
            $rName = $r['nama_item'] ?: ($r['racket_name'] ?? 'Sewa Raket');
            $rowsHtml .= '<tr><td>Sewa Raket: ' . $esc((string) $rName) . '</td>'
                . '<td style="text-align:center">' . (int) $r['qty'] . ' unit</td>'
                . '<td style="text-align:right">' . $esc(rupiah((string) $r['harga_satuan'])) . '</td>'
                . '<td style="text-align:right"><strong>' . $esc(rupiah((string) $r['subtotal'])) . '</strong></td></tr>';
        }
        foreach ($items as $it) {
            $rowsHtml .= '<tr><td>Produk: ' . $esc((string) $it['nama_item']) . '</td>'
                . '<td style="text-align:center">' . (int) $it['qty'] . '</td>'
                . '<td style="text-align:right">' . $esc(rupiah((string) $it['harga_satuan'])) . '</td>'
                . '<td style="text-align:right"><strong>' . $esc(rupiah((string) $it['subtotal'])) . '</strong></td></tr>';
        }

        $payInfo = '';
        if ($pay) {
            $payInfo = '<div class="meta-box"><div><strong>Metode Pembayaran:</strong> ' . $esc((string) $pay['metode']) . '</div>';
            if ($pay['metode'] === 'Cash') {
                $payInfo .= '<div><strong>Uang Diterima:</strong> ' . $esc(rupiah((string) $pay['uang_diterima'])) . '</div>'
                    . '<div><strong>Kembalian:</strong> ' . $esc(rupiah((string) $pay['kembalian'])) . '</div>';
            } elseif (!empty($pay['gateway_ref'])) {
                $payInfo .= '<div><strong>Ref. Gateway:</strong> ' . $esc((string) $pay['gateway_ref']) . '</div>';
            }
            $payInfo .= '<div><strong>Waktu Lunas:</strong> ' . $esc((string) ($pay['paid_at'] ?? $txn['created_at'])) . '</div></div>';
        }

        $logoTag = $logoDataUri !== '' ? '<img src="' . $logoDataUri . '" style="width:42px;height:42px;vertical-align:middle;margin-right:10px" alt="Logo">' : '';

        return '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>
        body { font-family: DejaVu Sans, sans-serif; color: #101B1A; font-size: 11px; margin: 24px; }
        .header { background: #063C39; color: #FFFFFF; padding: 18px 22px; border-radius: 10px; margin-bottom: 18px; }
        .header table { width: 100%; border-collapse: collapse; }
        .brand { font-size: 18px; font-weight: bold; }
        .badge-paid { display: inline-block; background: #FFA407; color: #101B1A; font-weight: bold; padding: 4px 10px; border-radius: 99px; font-size: 10px; }
        .grid { width: 100%; margin-bottom: 16px; border-collapse: collapse; }
        .grid td { vertical-align: top; width: 50%; padding: 6px 0; }
        .meta-box { background: #F4F7F6; border: 1px solid #DDE7E4; border-radius: 8px; padding: 10px 12px; line-height: 1.6; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th { background: #E3F4F0; color: #063C39; text-align: left; padding: 9px 10px; font-size: 10px; text-transform: uppercase; border-bottom: 2px solid #008981; }
        table.items td { padding: 9px 10px; border-bottom: 1px solid #DDE7E4; }
        .total-row { background: #F4F7F6; font-size: 13px; }
        .footer { margin-top: 26px; padding-top: 12px; border-top: 1px solid #DDE7E4; color: #647572; font-size: 9.5px; text-align: center; }
        </style></head><body>
        <div class="header"><table><tr>
            <td>' . $logoTag . '<span class="brand">ShuttleBook</span><div style="font-size:10px;color:#D1EEEA;margin-top:2px">Sistem Reservasi Lapangan Badminton · Purwokerto</div></td>
            <td style="text-align:right"><div style="font-size:14px;font-weight:bold">' . $esc($nomorInvoice) . '</div><div style="margin-top:4px"><span class="badge-paid">LUNAS / PAID</span></div></td>
        </tr></table></div>
        <table class="grid"><tr>
            <td style="padding-right:10px"><div class="meta-box">
                <div><strong>Nomor Transaksi:</strong> ' . $esc((string) $txn['nomor_transaksi']) . '</div>
                <div><strong>Tanggal Transaksi:</strong> ' . $esc((string) $txn['created_at']) . '</div>
                <div><strong>Penyewa / Pelanggan:</strong> ' . $esc((string) ($customer['nama_lengkap'] ?? '-')) . '</div>
                <div><strong>Email / Telp:</strong> ' . $esc((string) ($customer['email'] ?? '-')) . ' · ' . $esc((string) ($customer['no_telp'] ?? '-')) . '</div>
            </div></td>
            <td style="padding-left:10px">' . $payInfo . '</td>
        </tr></table>
        <table class="items"><thead><tr>
            <th>Rincian Layanan / Item</th><th style="text-align:center">Qty</th><th style="text-align:right">Harga Satuan</th><th style="text-align:right">Subtotal</th>
        </tr></thead><tbody>' . $rowsHtml . '
        <tr class="total-row"><td colspan="3" style="text-align:right;font-weight:bold;padding:12px 10px">Grand Total</td>
        <td style="text-align:right;font-weight:bold;color:#063C39;padding:12px 10px">' . $esc(rupiah((string) $txn['grand_total'])) . '</td></tr>
        </tbody></table>
        <div class="footer">Invoice ini diterbitkan secara resmi oleh sistem ShuttleBook untuk transaksi berstatus Lunas. Terima kasih telah bermain bersama ShuttleBook.</div>
        </body></html>';
    }
}
