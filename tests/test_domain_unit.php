<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use ShuttleBook\Domain\{
    AuditLog,
    DetailTransaksi,
    Invoice,
    ItemKeranjang,
    Jadwal,
    JenisItem,
    Keranjang,
    Lapangan,
    MetodeBayar,
    Pembayaran,
    PergerakanStok,
    Produk,
    Raket,
    Rating,
    Reservasi,
    RiwayatReservasi,
    Role,
    SewaRaket,
    StatusAktif,
    StatusBayar,
    StatusReservasi,
    StatusSlot,
    StatusTransaksi,
    Transaksi
};
use ShuttleBook\Infrastructure\DecimalMath;

$pass = 0;
$fail = 0;

function assertTrue(bool $cond, string $label): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

// 1. Pastikan tidak ada metode yang belum diimplementasikan dan masih melempar LogicException di src/.
$srcIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/src'));
$stubHits = [];
foreach ($srcIt as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $content = file_get_contents($file->getPathname()) ?: '';
        if (str_contains($content, 'LogicException')) {
            $stubHits[] = $file->getPathname();
        }
    }
}
assertTrue($stubHits === [], 'Jumlah metode dengan LogicException di src/ (' . count($stubHits) . ' ditemukan)');

// 2. Uji ketepatan perhitungan dan validasi DecimalMath.
assertTrue(DecimalMath::add('85000.00', '15000.50') === '100000.50', 'Hasil DecimalMath::add tepat');
assertTrue(DecimalMath::sub('100000.00', '85000.00') === '15000.00', 'Hasil DecimalMath::sub tepat');
assertTrue(DecimalMath::mulQty('25000.00', 3) === '75000.00', 'Hasil DecimalMath::mulQty tepat');
assertTrue(DecimalMath::cmp('84999.00', '85000.00') === -1, 'DecimalMath::cmp untuk nilai lebih kecil');
assertTrue(DecimalMath::computeSlotPrice('85000.00', '18:00:00', '19:30:00') === '127500.00', 'DecimalMath::computeSlotPrice untuk 1,5 jam');
assertTrue(DecimalMath::parseStrictMoney('85.000', false, false) === '85000.00', 'parseStrictMoney dengan pemisah ribuan Indonesia');
assertTrue(DecimalMath::parseStrictMoney('1.250.000,50', false, false) === '1250000.50', 'parseStrictMoney dengan pemisah ribuan dan desimal Indonesia');

foreach (['', 'seratus ribu', '85.000,,50', '-5000', '10000000000'] as $badMoney) {
    $threw = false;
    try {
        DecimalMath::parseStrictMoney($badMoney, true, false);
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    assertTrue($threw, "parseStrictMoney menolak '{$badMoney}'");
}

// 3. Uji perilaku objek domain dan enumerasi.
$now = new DateTimeImmutable('2026-12-10 10:00:00');
$jadwal = new Jadwal(1, 1, new DateTimeImmutable('2026-12-10'), '18:00:00', '19:00:00', StatusSlot::TERSEDIA);
assertTrue($jadwal->cekKetersediaan() === true, 'Jadwal Tersedia');
assertTrue($jadwal->ubahStatus(StatusSlot::DITAHAN)->cekKetersediaan() === false, 'Jadwal Ditahan tidak tersedia');

$res = new Reservasi(10, 'SB-20261210-ABC', 2, 1, StatusReservasi::MENUNGGU, '85000.00', $now, $now->modify('+15 minutes'));
assertTrue($res->konfirmasi()->getStatus() === StatusReservasi::CONFIRMED, 'Reservasi konfirmasi');
assertTrue($res->reschedule(5)->getScheduleId() === 5, 'Perubahan jadwal reservasi');
assertTrue($res->batalkan('Berhalangan')->getStatus() === StatusReservasi::DIBATALKAN, 'Reservasi batalkan');

$produk = new Produk(1, 'PRD-001', 'Air Mineral', 'botol', '5000.00', 10, 48, StatusAktif::AKTIF);
assertTrue($produk->cekStok(5) === true && $produk->cekStok(49) === false && $produk->diBawahMinimum() === false, 'Pemeriksaan stok produk');

$raket = new Raket(1, 'RKT-001', 'Yonex Astrox', '25000.00', 4, StatusAktif::AKTIF);
assertTrue($raket->cekStok(2) === true && $raket->cekStok(5) === false, 'Pemeriksaan stok raket');

$cart = new Keranjang('sess-1', 2, []);
$cart = $cart->tambahItem(new ItemKeranjang('P:1', JenisItem::PRODUK, 1, 2, '5000.00'));
$cart = $cart->tambahItem(new ItemKeranjang('P:1', JenisItem::PRODUK, 1, 3, '5000.00'));
$cart = $cart->tambahItem(new ItemKeranjang('R:1', JenisItem::RAKET, 1, 1, '25000.00'));
assertTrue($cart->hitungTotal() === '50000.00', 'Penggabungan isi keranjang dan hitungTotal');
$cart = $cart->hapusItem('R:1');
assertTrue($cart->hitungTotal() === '25000.00', 'Keranjang hapusItem');

$trx = new Transaksi(1, 'TRX-001', 2, 10, '110000.00', '110000.00', StatusTransaksi::PENDING, $now);
assertTrue($trx->hitungTotal() === '110000.00', 'Transaksi hitungTotal');
assertTrue($trx->finalisasi()->getStatus() === StatusTransaksi::LUNAS, 'Transaksi finalisasi');

$pay = new Pembayaran(1, 1, MetodeBayar::CASH, null, '110000.00', null, '0.00', StatusBayar::PENDING, null, null);
$cashPaid = $pay->prosesCash('150000.00', 1);
assertTrue($cashPaid->getStatus() === StatusBayar::PAID && $cashPaid->getKembalian() === '40000.00', 'Pembayaran prosesCash kembalian');

$digPay = new Pembayaran(2, 1, MetodeBayar::QRIS, 'SB-QRIS-1', '110000.00', null, '0.00', StatusBayar::PENDING, null, null);
assertTrue($digPay->validasiCallback(['gateway_ref' => 'SB-QRIS-1', 'nominal' => '110000.00', 'status' => 'Paid']), 'Pembayaran validasiCallback');

$inv = new Invoice(1, 1, 'INV-001', 'invoices/inv-001.pdf', true, $now);
assertTrue($inv->getIsActive() === true && $inv->generatePDF() === 'invoices/inv-001.pdf', 'Atribut Invoice dan generatePDF');

$rating = new Rating(1, 10, 2, 1, 5, 'Lapangan bersih', $now);
assertTrue($rating->getNilai() === 5, 'Penilaian pada kelas domain');

echo "Ringkasan uji domain dan unit: {$pass} lulus, {$fail} gagal.\n";
exit($fail > 0 ? 1 : 0);
