<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use ShuttleBook\Application\{
    AdminService,
    BookingService,
    CartService,
    ExpiryService,
    InventoriService,
    TransaksiService
};
use ShuttleBook\Infrastructure\{Database, DecimalMath, PaymentGatewayMock, PdfInvoiceGenerator};
use ShuttleBook\Repository\{
    CourtScheduleRepository,
    InventoryRepository,
    ReservationRepository,
    TransactionRepository
};

$pdo = Database::connect();
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($dbName !== 'shuttlebook_test') {
    fwrite(STDERR, "Pengujian dihentikan. test_tugas9.php harus memakai shuttlebook_test. Basis data aktif '{$dbName}'.\n");
    exit(2);
}

$courtRepo = new CourtScheduleRepository($pdo);
$resRepo = new ReservationRepository($pdo);
$invRepo = new InventoryRepository($pdo);
$trxRepo = new TransactionRepository($pdo);
$expiry = new ExpiryService($pdo, $resRepo, $courtRepo, $trxRepo);
$booking = new BookingService($pdo, $courtRepo, $resRepo, $trxRepo, $expiry);
$invService = new InventoriService($pdo, $invRepo);
$adminService = new AdminService($pdo, $courtRepo, $resRepo, $trxRepo, $booking);
$trxService = new TransaksiService($pdo, $trxRepo, $resRepo, $courtRepo, $invRepo, $expiry, new PaymentGatewayMock(), new PdfInvoiceGenerator());

$pass = 0;
$fail = 0;

function t9Assert(bool $cond, string $id, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] {$id}" . ($detail !== '' ? " - {$detail}" : '') . "\n";
    } else {
        $fail++;
        fwrite(STDERR, "[FAIL] {$id}" . ($detail !== '' ? " - {$detail}" : '') . "\n");
    }
}

function t9ExpectThrow(callable $fn, string $id, string $expectedSubstr = ''): void
{
    try {
        $fn();
        t9Assert(false, $id, 'Pengecualian yang diharapkan tidak terjadi');
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        $match = $expectedSubstr === '' || stripos($msg, $expectedSubstr) !== false;
        t9Assert($msg !== '' && $match, $id, $match ? $msg : "Pesan tidak sesuai '{$msg}' (seharusnya '{$expectedSubstr}')");
    }
}

$tag = date('His') . random_int(100, 999);
$adminId = 1; // Akun contoh admin_sb di shuttlebook_test.
$userA = 2;   // rizky_r
$userB = 3;   // fajar_n
$futureDate = date('Y-m-d', strtotime('+5 days'));
$pastDate = date('Y-m-d', strtotime('-1 day'));

// Gunakan lapangan dan slot tersendiri untuk pengujian reservasi Tugas 9.
$courtId = $adminService->saveCourt(null, [
    'nama' => "Lapangan Uji T9 {$tag}",
    'deskripsi' => 'Lapangan khusus pengujian Tugas 9',
    'harga_per_jam' => '85000',
    'status' => 'Aktif',
], $adminId);
$maintCourtId = $adminService->saveCourt(null, [
    'nama' => "Lapangan Nonaktif T9 {$tag}",
    'deskripsi' => 'Lapangan nonaktif untuk uji pemesanan',
    'harga_per_jam' => '85000',
    'status' => 'Nonaktif',
], $adminId);

$slot18 = $adminService->saveSchedule(null, $courtId, $futureDate, '18:00:00', '19:00:00', 'Tersedia', $adminId);
$slot19Held = $adminService->saveSchedule(null, $courtId, $futureDate, '19:00:00', '20:00:00', 'Tersedia', $adminId);
$slot20Booked = $adminService->saveSchedule(null, $courtId, $futureDate, '20:00:00', '21:00:00', 'Tersedia', $adminId);
$slot21Maint = $adminService->saveSchedule(null, $courtId, $futureDate, '21:00:00', '22:00:00', 'Maintenance', $adminId);
$slotValidCtrl = $adminService->saveSchedule(null, $courtId, $futureDate, '16:00:00', '17:00:00', 'Tersedia', $adminId);

// Siapkan slot Ditahan dan slot Terpesan yang sudah dibayar tunai.
$booking->buatReservasi($userA, $slot19Held);
$res20 = $booking->buatReservasi($userA, $slot20Booked);
$txn20 = $trxService->checkout($userA, (int) $res20['id'], [], []);
$trxService->bayarCash((int) $txn20['id'], '85000', $adminId);

// Pemesanan lapangan (BK-01 sampai BK-09)
t9ExpectThrow(fn() => $booking->validateSelection($futureDate, null, $slotValidCtrl), 'BK-01', 'lapangan');
t9ExpectThrow(fn() => $booking->validateSelection('', $courtId, $slotValidCtrl), 'BK-02', 'tanggal');
t9ExpectThrow(fn() => $booking->validateSelection($futureDate, $courtId, null), 'BK-03', 'slot');

$listedSlots = $courtRepo->listSchedulesByDate($futureDate, $courtId, true);
$has22 = false;
foreach ($listedSlots as $ls) {
    if (substr((string) $ls['jam_mulai'], 0, 5) === '22:00') {
        $has22 = true;
    }
}
t9Assert(!$has22, 'BK-04', 'Jam 22.00-23.00 tidak tercantum dalam jadwal');

t9ExpectThrow(fn() => $booking->buatReservasi($userB, $slot19Held), 'BK-05', 'dipesan');
t9ExpectThrow(fn() => $booking->buatReservasi($userB, $slot20Booked), 'BK-06', 'dipesan');
t9ExpectThrow(fn() => $booking->buatReservasi($userB, $slot21Maint), 'BK-07', 'Maintenance');

// BK-08. Pengguna A memesan slot pukul 18.00-19.00 lebih dahulu. Permintaan B harus ditolak tanpa mengubah reservasi A.
$res18A = $booking->buatReservasi($userA, $slot18);
t9ExpectThrow(fn() => $booking->buatReservasi($userB, $slot18), 'BK-08', 'Slot sudah dipesan');
$res18Check = $resRepo->findDetailedById((int) $res18A['id']);
t9Assert($res18Check && $res18Check['status'] === 'Menunggu Pembayaran', 'BK-08-integrity', 'Reservasi pertama tetap utuh');

t9ExpectThrow(fn() => $booking->validateSelection($pastDate, $courtId, $slotValidCtrl), 'BK-09', 'lampau');
t9ExpectThrow(function () use ($courtRepo, $adminId, $maintCourtId, $futureDate, $booking, $userB): void {
    $sInactive = (int) $courtRepo->createSchedule($maintCourtId, $futureDate, '15:00:00', '16:00:00', 'Tersedia');
    $booking->buatReservasi($userB, $sInactive);
}, 'BK-court-inactive', 'tidak aktif');

// Uji pembanding dengan data reservasi yang sah.
$booking->validateSelection($futureDate, $courtId, $slotValidCtrl);
$resCtrl = $booking->buatReservasi($userB, $slotValidCtrl);
t9Assert(!empty($resCtrl['id']), 'BK-VALID-CTRL', 'Reservasi yang sah diterima: ' . $resCtrl['kode_booking']);

// Penjualan produk di kasir (PS-01 sampai PS-10)
$prod48Kode = "PRD-T9-{$tag}";
$prod48Id = $invService->saveProduct(null, [
    'kode' => $prod48Kode,
    'nama' => "Air Mineral Uji {$tag}",
    'satuan' => 'botol',
    'harga' => '5000',
    'stockmin' => 5,
    'stok' => 48,
    'status' => 'Aktif',
], $adminId);
$prodOffKode = "PRD-OFF-{$tag}";
$prodOffId = $invService->saveProduct(null, [
    'kode' => $prodOffKode,
    'nama' => "Produk Nonaktif {$tag}",
    'satuan' => 'unit',
    'harga' => '10000',
    'stockmin' => 1,
    'stok' => 10,
    'status' => 'Nonaktif',
], $adminId);

$cartMem = [];
$cart = new CartService($invRepo, $cartMem);

t9ExpectThrow(fn() => $cart->addProductByCodeOrId('', null, 1), 'PS-01', 'kode produk');
t9ExpectThrow(fn() => $cart->addProductByCodeOrId("PRD-999-MISSING-{$tag}", null, 1), 'PS-02', 'Produk tidak tersedia');
t9ExpectThrow(fn() => $cart->addProductByCodeOrId($prod48Kode, null, ''), 'PS-03', 'wajib diisi');
t9ExpectThrow(fn() => $cart->addProductByCodeOrId($prod48Kode, null, 'dua'), 'PS-04', 'bilangan bulat positif');
t9ExpectThrow(fn() => $cart->addProductByCodeOrId($prod48Kode, null, '1,5'), 'PS-05', 'pecahan');
t9ExpectThrow(fn() => $cart->addProductByCodeOrId($prod48Kode, null, '0'), 'PS-06', 'minimal adalah 1');
t9ExpectThrow(fn() => $cart->addProductByCodeOrId($prod48Kode, null, '-1'), 'PS-07', 'negatif');
t9ExpectThrow(fn() => $cart->addProductByCodeOrId($prod48Kode, null, '49'), 'PS-08', '48');
t9ExpectThrow(fn() => $cart->addProductByCodeOrId($prodOffKode, null, '1'), 'PS-09', 'Produk tidak tersedia');

// PS-10. Tambahkan 30 botol senilai Rp150.000. Tambahan 20 botol melebihi stok 48 sehingga isi keranjang harus tetap 30 botol.
$added30 = $cart->addProductByCodeOrId($prod48Kode, null, 30);
t9Assert($added30['qty'] === 30 && $added30['subtotal'] === '150000.00', 'PS-10-setup', '30 botol = Rp150.000');
t9ExpectThrow(fn() => $cart->addProductByCodeOrId($prod48Kode, null, 20), 'PS-10', '30');
$summaryAfterPs10 = $cart->buildSummary();
t9Assert(
    count($summaryAfterPs10['products']) === 1
    && (int) $summaryAfterPs10['products'][0]['qty'] === 30
    && $summaryAfterPs10['product_total'] === '150000.00',
    'PS-10-preserved',
    'Keranjang tetap berisi 30 botol dengan subtotal Rp150.000'
);

// Uji pembanding dengan data penjualan yang sah.
$prodCheck = $invRepo->findProductById($prod48Id);
t9Assert((int) $prodCheck['stok'] === 48, 'PS-VALID-CTRL', 'Stok tetap 48 setelah masukan ditolak');

// Pembayaran tunai (BY-01 sampai BY-10)
// Siapkan tagihan reservasi baru senilai Rp85.000 untuk BY-01 sampai BY-06.
$slotBy = $adminService->saveSchedule(null, $courtId, $futureDate, '14:00:00', '15:00:00', 'Tersedia', $adminId);
$resBy = $booking->buatReservasi($userA, $slotBy);
$txnBy = $trxService->checkout($userA, (int) $resBy['id'], [], []);
$txnById = (int) $txnBy['id'];

t9ExpectThrow(fn() => $trxService->bayarCash($txnById, '', $adminId), 'BY-01', 'wajib diisi');
t9ExpectThrow(fn() => $trxService->bayarCash($txnById, 'seratus ribu', $adminId), 'BY-02a', 'Format nominal');
t9ExpectThrow(fn() => $trxService->bayarCash($txnById, '85.000,,50', $adminId), 'BY-02b', 'pemisah');
t9ExpectThrow(fn() => $trxService->bayarCash($txnById, '-85000', $adminId), 'BY-03', 'negatif');
t9ExpectThrow(fn() => $trxService->bayarCash($txnById, '0', $adminId), 'BY-04', 'Rp85.000');
t9ExpectThrow(fn() => $trxService->bayarCash($txnById, '84999', $adminId), 'BY-05', 'Rp1');
t9ExpectThrow(fn() => $trxService->bayarCash($txnById, '10000000000', $adminId), 'BY-06', 'batas maksimum');

// Pastikan transaksi tetap Pending setelah BY-01 sampai BY-06.
$txnByCheck = $trxRepo->findById($txnById);
t9Assert($txnByCheck && $txnByCheck['status'] === 'Pending', 'BY-01..06-integrity', 'Transaksi tetap Pending');

// BY-07 dan BY-08. Bayar 10 botol seharga Rp50.000 dengan Rp100.000 lalu kirim ulang konfirmasi.
$txnPosBy8 = $trxService->checkout($userA, null, [$prod48Id => 10], []);
$txnPosId = (int) $txnPosBy8['id'];
$paidRes = $trxService->bayarCash($txnPosId, '100000', $adminId);
t9Assert($paidRes['kembalian'] === '50000.00', 'BY-VALID-CTRL', 'Kembalian tunai tepat Rp50.000');
t9ExpectThrow(fn() => $trxService->bayarCash($txnPosId, '100000', $adminId), 'BY-07/BY-08', 'sudah Lunas');

$paidCount = (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE transaction_id = {$txnPosId} AND status = 'Paid'")->fetchColumn();
$invCount = (int) $pdo->query("SELECT COUNT(*) FROM invoices WHERE transaction_id = {$txnPosId} AND is_active = 1")->fetchColumn();
$stokAfterPay = (int) $invRepo->findProductById($prod48Id)['stok'];
t9Assert($paidCount === 1 && $invCount === 1 && $stokAfterPay === 38, 'BY-08-integrity', "Paid={$paidCount}, Inv={$invCount}, Stok={$stokAfterPay}");

// BY-09. Transaksi yang sudah dibatalkan tidak dapat dibayar.
$slotExp = $adminService->saveSchedule(null, $courtId, $futureDate, '13:00:00', '14:00:00', 'Tersedia', $adminId);
$resExp = $booking->buatReservasi($userA, $slotExp);
$txnExp = $trxService->checkout($userA, (int) $resExp['id'], [], []);
$txnExpId = (int) $txnExp['id'];
$booking->batalkan((int) $resExp['id'], $userA, 'Uji BY-09 batal');
t9ExpectThrow(fn() => $trxService->bayarCash($txnExpId, '85000', $adminId), 'BY-09', 'Batal');
$paidExp = (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE transaction_id = {$txnExpId} AND status = 'Paid'")->fetchColumn();
t9Assert($paidExp === 0, 'BY-09-integrity', 'Tidak ada pembayaran Paid pada transaksi Batal');

// BY-10. Pelunasan 17 botol harus ditolak jika pesanan lain telah menghabiskan stok.
$prodBy10Id = $invService->saveProduct(null, [
    'kode' => "PRD-BY10-{$tag}",
    'nama' => "Produk Stok Habis {$tag}",
    'satuan' => 'botol',
    'harga' => '5000',
    'stockmin' => 2,
    'stok' => 17,
    'status' => 'Aktif',
], $adminId);
$txnWant17 = $trxService->checkout($userA, null, [$prodBy10Id => 17], []);
$txnWant17Id = (int) $txnWant17['id'];
// Transaksi lain membeli seluruh 17 botol lebih dahulu.
$txnOther17 = $trxService->checkout($userB, null, [$prodBy10Id => 17], []);
$trxService->bayarCash((int) $txnOther17['id'], '85000', $adminId);
t9Assert((int) $invRepo->findProductById($prodBy10Id)['stok'] === 0, 'BY-10-setup', 'Stok produk habis karena pesanan lain');
t9ExpectThrow(fn() => $trxService->bayarCash($txnWant17Id, '100000', $adminId), 'BY-10', 'Stok');
$txnWantCheck = $trxRepo->findById($txnWant17Id);
$paidWant = (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE transaction_id = {$txnWant17Id} AND status = 'Paid'")->fetchColumn();
t9Assert(
    $txnWantCheck && $txnWantCheck['status'] === 'Pending' && $paidWant === 0 && (int) $invRepo->findProductById($prodBy10Id)['stok'] === 0,
    'BY-10-integrity',
    'Status tetap Pending, tanpa pembayaran Paid, dan stok tetap nol'
);

// Pastikan hanya Admin yang dapat mengesahkan pembayaran tunai.
t9ExpectThrow(fn() => $trxService->bayarCash($txnById, '100000', $userA), 'BY-RBAC', 'Admin');

echo "\nRingkasan pengujian Tugas 9: {$pass} pemeriksaan lulus, {$fail} gagal.\n";
exit($fail > 0 ? 1 : 0);
