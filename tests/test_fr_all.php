<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use ShuttleBook\Application\{
    AdminService,
    AuthService,
    BookingService,
    CartService,
    ExpiryService,
    InventoriService,
    LaporanService,
    RatingService,
    TransaksiService
};
use ShuttleBook\Infrastructure\{Database, PaymentGatewayMock, PdfInvoiceGenerator, SessionManager};
use ShuttleBook\Repository\{
    CourtScheduleRepository,
    InventoryRepository,
    PdoUserRepository,
    ReportRepository,
    ReservationRepository,
    TransactionRepository
};

$pdo = Database::connect();
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($dbName !== 'shuttlebook_test') {
    fwrite(STDERR, "Pengujian dihentikan. test_fr_all.php harus memakai shuttlebook_test. Basis data aktif '{$dbName}'.\n");
    exit(2);
}

$session = new SessionManager();
$userRepo = new PdoUserRepository($pdo);
$courtRepo = new CourtScheduleRepository($pdo);
$resRepo = new ReservationRepository($pdo);
$invRepo = new InventoryRepository($pdo);
$trxRepo = new TransactionRepository($pdo);
$repRepo = new ReportRepository($pdo);

$gateway = new PaymentGatewayMock();
$pdfGen = new PdfInvoiceGenerator();
$expiry = new ExpiryService($pdo, $resRepo, $courtRepo, $trxRepo);
$auth = new AuthService($userRepo, $session, $pdo);
$booking = new BookingService($pdo, $courtRepo, $resRepo, $trxRepo, $expiry);
$invService = new InventoriService($pdo, $invRepo);
$adminService = new AdminService($pdo, $courtRepo, $resRepo, $trxRepo, $booking);
$trxService = new TransaksiService($pdo, $trxRepo, $resRepo, $courtRepo, $invRepo, $expiry, $gateway, $pdfGen);
$ratingService = new RatingService($pdo, $resRepo);
$laporanService = new LaporanService($repRepo, $pdfGen);

$pass = 0;
$fail = 0;

function frAssert(bool $cond, string $id, string $msg = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] {$id}" . ($msg !== '' ? " - {$msg}" : '') . "\n";
    } else {
        $fail++;
        fwrite(STDERR, "[FAIL] {$id}" . ($msg !== '' ? " - {$msg}" : '') . "\n");
    }
}

$tag = date('His') . random_int(100, 999);
$adminId = 1; // admin_sb

// Batas waktu sesi gabungan dalam WIB, termasuk jeda antarjam.
$contoh = ['slots' => [
    ['tanggal' => '2026-12-16', 'jam_selesai' => '10:00:00'],
    ['tanggal' => '2026-12-16', 'jam_selesai' => '14:00:00'],
]];
$akhir = strtotime('2026-12-16 14:00:00 Asia/Jakarta');
foreach ([-7200, -1, 0, 1] as $selisih) {
    frAssert(ReservationRepository::hasEnded($contoh, $akhir + $selisih) === ($selisih >= 0), 'A04-' . $selisih);
}

// FR-01. Pendaftaran akun
$regBad = $auth->register([
    'nama_lengkap' => 'Uji Pendek',
    'email' => "duplicate_{$tag}@example.com", // Gunakan email baru agar pengujian hanya memeriksa nama pengguna yang sama.
    'no_telp' => '081234567890',
    'username' => 'admin_sb', // Nama pengguna sudah terdaftar.
    'password' => 'rahasia123',
    'password_confirm' => 'rahasia123',
]);
frAssert($regBad['ok'] === false && !empty($regBad['errors']['username']), 'FR-01a', 'Nama pengguna yang sudah terdaftar ditolak');

$uname = 'penyewa_' . $tag;
$uemail = "penyewa_{$tag}@test.local";
$regOk = $auth->register([
    'nama_lengkap' => "Penyewa Uji {$tag}",
    'email' => $uemail,
    'no_telp' => '081298765432',
    'username' => $uname,
    'password' => 'rahasia123',
    'password_confirm' => 'rahasia123',
]);
frAssert($regOk['ok'] === true && !empty($regOk['user_id']), 'FR-01b', "Akun terdaftar dengan user_id={$regOk['user_id']}");
$userId = (int) $regOk['user_id'];
$registeredUser = $userRepo->findById($userId);
frAssert($registeredUser && $registeredUser->getRole()->value === 'Penyewa', 'FR-01c', 'Peran awal adalah Penyewa');

// FR-02 dan FR-03. Autentikasi dan profil
$loggedByEmail = $auth->login($uemail, 'rahasia123');
frAssert($loggedByEmail !== null && $loggedByEmail->getId() === $userId, 'FR-02a', 'Berhasil masuk dengan email');
frAssert($auth->login($uname, 'salah') === null, 'FR-02b', 'Kata sandi salah ditolak');
$inactiveId = $userRepo->createPenyewa('Nonaktif Uji', "off_{$tag}@test.local", '0811111111', "off_{$tag}", password_hash('rahasia123', PASSWORD_DEFAULT));
$pdo->prepare("UPDATE users SET status = 'Nonaktif' WHERE id = :id")->execute(['id' => $inactiveId]);
frAssert($auth->login("off_{$tag}", 'rahasia123') === null, 'FR-02c', 'Akun nonaktif ditolak');

$profUpd = $auth->updateProfile($registeredUser, ['nama_lengkap' => "Penyewa Baru {$tag}", 'email' => $uemail, 'no_telp' => '089988776655']);
frAssert($profUpd['ok'] === true, 'FR-03a', 'Profil diperbarui');
$pwdBad = $auth->changePassword($registeredUser, 'wrongold', 'newpass123', 'newpass123');
frAssert($pwdBad['ok'] === false, 'FR-03b', 'Kata sandi lama diperiksa');
$pwdOk = $auth->changePassword($registeredUser, 'rahasia123', 'newpass123', 'newpass123');
frAssert($pwdOk['ok'] === true && $auth->login($uname, 'newpass123') !== null, 'FR-03c', 'Kata sandi diubah dan diverifikasi');

// FR-17. Pengelolaan lapangan dan pembuatan jadwal massal oleh Admin
$courtId = $adminService->saveCourt(null, [
    'nama' => "Court FR {$tag}",
    'deskripsi' => 'Lantai karpet sintetis standar turnamen',
    'harga_per_jam' => '90000',
    'status' => 'Aktif',
], $adminId);
$d6 = date('Y-m-d', strtotime('+6 days'));
$d7 = date('Y-m-d', strtotime('+7 days'));
$createdSlots = $adminService->generateBatchSchedules($courtId, $d6, $d7, 17, 21, $adminId);
frAssert($createdSlots === 8, 'FR-17a', "Berhasil membuat {$createdSlots} slot sekaligus");

$slotsD6 = $courtRepo->listSchedulesByDate($d6, $courtId, true);
$s17 = (int) $slotsD6[0]['id'];
$s18 = (int) $slotsD6[1]['id'];
$s19 = (int) $slotsD6[2]['id'];
$s20 = (int) $slotsD6[3]['id'];

// Periksa jadwal yang bertumpang tindih.
$overlapCaught = false;
try {
    $adminService->saveSchedule(null, $courtId, $d6, '17:30:00', '18:30:00', 'Tersedia', $adminId);
} catch (InvalidArgumentException) {
    $overlapCaught = true;
}
frAssert($overlapCaught, 'FR-17b', 'Jadwal yang bertumpang tindih ditolak');
$adminService->saveSchedule($s20, $courtId, $d6, '20:00:00', '21:00:00', 'Maintenance', $adminId);

// FR-04. Status ketersediaan jadwal
$availAfter = $courtRepo->listSchedulesByDate($d6, $courtId, true);
frAssert($availAfter[0]['status_slot'] === 'Tersedia' && $availAfter[3]['status_slot'] === 'Maintenance', 'FR-04', 'Status Tersedia dan Maintenance sesuai dengan data MySQL');

// FR-05 dan FR-06. Pencegahan reservasi ganda secara serentak dan pelepasan slot kedaluwarsa
$phpBin = PHP_BINARY;
$worker = __DIR__ . '/concurrent_book_worker.php';
$startMs = (microtime(true) * 1000) + 350;
$cmd1 = [$phpBin, $worker, (string) $userId, (string) $s17, (string) $startMs];
$cmd2 = [$phpBin, $worker, '2', (string) $s17, (string) $startMs];
$desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$p1 = proc_open($cmd1, $desc, $pipes1, dirname(__DIR__));
$p2 = proc_open($cmd2, $desc, $pipes2, dirname(__DIR__));
$out1 = stream_get_contents($pipes1[1]);
$out2 = stream_get_contents($pipes2[1]);
foreach ([$pipes1, $pipes2] as $ps) {
    fclose($ps[0]);
    fclose($ps[1]);
    fclose($ps[2]);
}
proc_close($p1);
proc_close($p2);

$j1 = json_decode(trim((string) $out1), true) ?: [];
$j2 = json_decode(trim((string) $out2), true) ?: [];
$winCount = ((int) !empty($j1['ok'])) + ((int) !empty($j2['ok']));
$failCount = ((int) empty($j1['ok'])) + ((int) empty($j2['ok']));
$activeOnSlot = (int) $pdo->query("SELECT COUNT(*) FROM reservations WHERE schedule_id = {$s17} AND active_schedule_id IS NOT NULL")->fetchColumn();
frAssert($winCount === 1 && $failCount === 1 && $activeOnSlot === 1, 'FR-06a', "Dua permintaan serentak, satu berhasil, satu ditolak, reservasi aktif={$activeOnSlot}");

// Uji pelepasan slot setelah batas pembayaran terlewati.
$expSlotRes = $booking->buatReservasi($userId, $s18);
$expResId = (int) $expSlotRes['id'];
$pdo->prepare("UPDATE reservations SET created_at = '2020-01-01 00:00:00', expires_at = '2020-01-01 00:15:00' WHERE id = :id")->execute(['id' => $expResId]);
$released = $expiry->releaseExpiredHolds($s18);
$s18After = $courtRepo->findScheduleWithCourt($s18);
$expCheck = $resRepo->findDetailedById($expResId);
frAssert($released >= 1 && $s18After['status_slot'] === 'Tersedia' && $expCheck['status'] === 'Kedaluwarsa', 'FR-06b', 'Slot kembali Tersedia setelah batas waktu terlewati');

// Buat reservasi aktif pada slot s18.
$resBook = $booking->buatReservasi($userId, $s18);
$resId = (int) $resBook['id'];
frAssert($resBook['status'] === 'Menunggu Pembayaran', 'FR-05', "Reservasi dibuat {$resBook['kode_booking']}");

// FR-07 dan FR-08. Perubahan jadwal dan pembatalan
// Perpindahan ke slot Maintenance harus ditolak tanpa mengubah reservasi pada s18.
$reschedFail = false;
try {
    $booking->reschedule($resId, $s20, $userId, false, 'Coba ke maintenance');
} catch (RuntimeException) {
    $reschedFail = true;
}
$checkStillS18 = $resRepo->findDetailedById($resId);
frAssert($reschedFail && (int) $checkStillS18['schedule_id'] === $s18, 'FR-07a', 'Jadwal awal tetap berlaku saat pemindahan gagal');

// Pindahkan reservasi dari s18 ke s19.
$booking->reschedule($resId, $s19, $userId, false, 'Pindah ke jam 19');
$checkMovedS19 = $resRepo->findDetailedById($resId);
frAssert((int) $checkMovedS19['schedule_id'] === $s19 && $courtRepo->findScheduleWithCourt($s18)['status_slot'] === 'Tersedia', 'FR-07b', 'Jadwal dipindahkan dari s18 ke s19');

// Uji pembatalan menggunakan reservasi lain pada s18.
$resCancel = $booking->buatReservasi($userId, $s18);
$booking->batalkan((int) $resCancel['id'], $userId, 'Jadwal bentrok');
$cancelCheck = $resRepo->findDetailedById((int) $resCancel['id']);
frAssert($cancelCheck['status'] === 'Dibatalkan' && $courtRepo->findScheduleWithCourt($s18)['status_slot'] === 'Tersedia', 'FR-08', 'Reservasi dibatalkan dan slot dilepas tanpa menghapus riwayat');

// FR-19, FR-09, FR-10, dan FR-11. Inventori, sewa raket, kasir, dan keranjang
$prodId = $invService->saveProduct(null, ['kode' => "POS-{$tag}", 'nama' => "Grip Raket {$tag}", 'satuan' => 'pcs', 'harga' => '25000', 'stockmin' => 2, 'stok' => 10, 'status' => 'Aktif'], $adminId);
$rktId = $invService->saveRacket(null, ['kode' => "RKT-{$tag}", 'nama' => "Raket Pro {$tag}", 'harga_sewa' => '30000', 'stok' => 5, 'status' => 'Aktif'], $adminId);
$invService->adjustStock('Produk', $prodId, 'Masuk', 2, 'Restok uji', $adminId);
$negCaught = false;
try {
    $invService->adjustStock('Produk', $prodId, 'Keluar', 99, 'Kurang paksa', $adminId);
} catch (InvalidArgumentException) {
    $negCaught = true;
}
frAssert($negCaught && (int) $invRepo->findProductById($prodId)['stok'] === 12, 'FR-19', 'Pengelolaan inventori dan pencegahan stok negatif');

$cartArr = [];
$cart = new CartService($invRepo, $cartArr);
$cart->attachReservation($resId);
$cart->addProductByCodeOrId("POS-{$tag}", null, 2);
$cart->addRacket($rktId, 2);
$sum = $cart->buildSummary($resRepo->findDetailedById($resId));
// 90000 + (2*25000) + (2*30000) = 200000.00
frAssert($sum['grand_total'] === '200000.00', 'FR-11', "Total keranjang = Rp{$sum['grand_total']}");

// Gabungkan reservasi, produk, dan sewa raket dalam satu transaksi.
$txn = $trxService->checkout($userId, $resId, [$prodId => 2], [$rktId => 2]);
$txnId = (int) $txn['id'];
// Uji transaksi kasir tanpa reservasi lapangan.
$txnStandalone = $trxService->checkout($userId, null, [$prodId => 1], []);
frAssert($txnStandalone['reservation_id'] === null && $txnStandalone['grand_total'] === '25000.00', 'FR-10', 'Transaksi kasir tanpa reservasi berhasil');

// FR-13. Simulasi pembayaran digital, pencegahan pelunasan ganda, kegagalan, dan kedaluwarsa
$init = $trxService->initiateDigitalPayment($txnId, $userId, 'QRIS');
$ref = (string) $init['payment']['gateway_ref'];
$badSigCaught = false;
try {
    $trxService->prosesCallback(['gateway_ref' => $ref, 'nominal' => '200000.00', 'status' => 'Paid'], 'invalid-hmac');
} catch (RuntimeException) {
    $badSigCaught = true;
}
frAssert($badSigCaught, 'FR-13a', 'Pesan pembayaran dengan HMAC tidak sah ditolak');

$sigPaid = $gateway->signPayload($ref, '200000.00', 'Paid');
$cb1 = $trxService->prosesCallback(['gateway_ref' => $ref, 'nominal' => '200000.00', 'status' => 'Paid'], $sigPaid);
$cb2 = $trxService->prosesCallback(['gateway_ref' => $ref, 'nominal' => '200000.00', 'status' => 'Paid'], $sigPaid);
frAssert($cb1['idempotent'] === false && $cb2['idempotent'] === true, 'FR-13b', 'Pembayaran digital dilunasi sekali dan pesan duplikat diabaikan');

// Uji hasil pembayaran Failed dan Expired pada transaksi lain.
$txnFailTest = $trxService->checkout($userId, null, [$prodId => 1], []);
$initFail = $trxService->initiateDigitalPayment((int) $txnFailTest['id'], $userId, 'E-Wallet');
$refFail = (string) $initFail['payment']['gateway_ref'];
$cbFail = $trxService->prosesCallback(['gateway_ref' => $refFail, 'nominal' => '25000.00', 'status' => 'Failed'], $gateway->signPayload($refFail, '25000.00', 'Failed'));
$initExp = $trxService->initiateDigitalPayment((int) $txnFailTest['id'], $userId, 'Transfer');
$refExp = (string) $initExp['payment']['gateway_ref'];
$cbExp = $trxService->prosesCallback(['gateway_ref' => $refExp, 'nominal' => '25000.00', 'status' => 'Expired'], $gateway->signPayload($refExp, '25000.00', 'Expired'));
frAssert($cbFail['status'] === 'Failed' && $cbExp['status'] === 'Expired', 'FR-13c', 'Hasil pembayaran Failed dan Expired diproses sesuai aturan');

// FR-12 dan FR-09. Pembayaran tunai dan pengembalian raket
$cashOut = $trxService->bayarCash((int) $txnStandalone['id'], '50000', $adminId);
frAssert($cashOut['kembalian'] === '25000.00', 'FR-12', 'Penjualan tanpa reservasi dilunasi secara tunai');
frAssert((int) $invRepo->findProductById($prodId)['stok'] === 9 && (int) $invRepo->findRacketById($rktId)['stok'] === 3, 'FR-09a', 'Stok produk dan raket masing-masing berkurang sekali');

// Kembalikan dua raket dan pastikan pengembalian ulang ditolak.
$rentals = $trxRepo->listRacketRentals($txnId);
$sewaId = (int) $rentals[0]['id'];
$invService->kembalikanRaket($sewaId, 2, $adminId);
$dupReturnCaught = false;
try {
    $invService->kembalikanRaket($sewaId, 1, $adminId);
} catch (RuntimeException) {
    $dupReturnCaught = true;
}
frAssert($dupReturnCaught && (int) $invRepo->findRacketById($rktId)['stok'] === 5, 'FR-09b', 'Raket dikembalikan sekali dan pengembalian ulang ditolak');

// FR-14. Bukti pembayaran PDF
$invMeta = $trxService->terbitkanInvoice($txnId, $userId, false);
$pdfAbs = $pdfGen->resolveAbsolutePath((string) $invMeta['file_path']);
$pdfBytes = is_file($pdfAbs) ? (string) file_get_contents($pdfAbs) : '';
frAssert(str_starts_with($pdfBytes, '%PDF-') && strlen($pdfBytes) > 800, 'FR-14a', 'Bukti pembayaran PDF diterbitkan (' . strlen($pdfBytes) . ' bita)');

$unpaidBlocked = false;
try {
    $trxService->terbitkanInvoice((int) $txnFailTest['id'], $userId, false);
} catch (RuntimeException) {
    $unpaidBlocked = true;
}
$otherBlocked = false;
try {
    $trxService->terbitkanInvoice($txnId, 2, false);
} catch (RuntimeException) {
    $otherBlocked = true;
}
frAssert($unpaidBlocked && $otherBlocked, 'FR-14b', 'Akses bukti pembayaran ditolak untuk transaksi belum lunas atau pengguna lain');

// FR-15. Pembatasan riwayat berdasarkan pemilik
$ownRes = $resRepo->listFiltered($userId);
$allMine = true;
foreach ($ownRes as $or) {
    if ((int) $or['user_id'] !== $userId) {
        $allMine = false;
    }
}
frAssert($allMine && count($ownRes) >= 1, 'FR-15', 'Riwayat hanya memuat data milik pengguna yang masuk');

// FR-18 dan FR-16. Perubahan status oleh Admin dan penilaian oleh Penyewa
try {
    $adminService->transitionReservationStatus($resId, 'Selesai', $adminId);
    throw new RuntimeException('Sesi mendatang tidak boleh diselesaikan.');
} catch (InvalidArgumentException $e) {
    if (!str_contains($e->getMessage(), 'sesi')) throw $e;
}
// Simulasikan sesi yang telah berakhir pada data uji.
$pdo->prepare("UPDATE schedules SET tanggal=CURDATE()-INTERVAL 30 DAY WHERE id=(SELECT schedule_id FROM reservations WHERE id=?)")->execute([$resId]);
$adminService->transitionReservationStatus($resId, 'Selesai', $adminId, 'Pertandingan selesai');
$rId = $ratingService->submitRating($resId, $userId, 5, 'Penerangan lapangan sangat baik');
frAssert($rId > 0, 'FR-18/FR-16a', 'Admin menyelesaikan reservasi dan pemilik memberi lima bintang');

$dupRate = false;
try {
    $ratingService->submitRating($resId, $userId, 4, 'Ulang');
} catch (RuntimeException) {
    $dupRate = true;
}
$nonOwnerRate = false;
try {
    $ratingService->submitRating($resId, 2, 5, 'Bukan pemilik');
} catch (RuntimeException) {
    $nonOwnerRate = true;
}
frAssert($dupRate && $nonOwnerRate, 'FR-16b', 'Penilaian ulang dan penilaian oleh pengguna lain ditolak');

// FR-20. Dasbor dan laporan operasional
$dash = $laporanService->getDashboardData(date('Y-m-d'));
$fullRep = $laporanService->buildFullReport(date('Y-m-d'), date('Y-m-d'));
$csv = $laporanService->exportCsv($fullRep);
$repPdf = $laporanService->exportPdfBytes($fullRep);
frAssert(
    (float) $fullRep['revenue']['total_pendapatan'] >= 225000.0
    && count($dash['chart_7days']) === 7
    && str_contains($csv, 'LAPORAN OPERASIONAL SHUTTLEBOOK')
    && str_starts_with($repPdf, '%PDF-'),
    'FR-20',
    'Pendapatan minimal Rp225.000, grafik tujuh hari, serta ekspor CSV dan PDF sesuai'
);

// Verifikasi hak akses, token CSRF, dan unduhan bukti pembayaran melalui HTTP
$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
$addr = stream_socket_get_name($listener, false);
fclose($listener);
$httpPort = (int) explode(':', (string) $addr)[1];
$rootDir = dirname(__DIR__);
$router = $rootDir . '/public/router.php';
$pubDir = $rootDir . '/public';
$cmdSrv = [$phpBin, '-d', 'opcache.enable=0', '-d', 'opcache.enable_cli=0', '-S', "127.0.0.1:{$httpPort}", '-t', $pubDir, $router];
$srvPipes = [];
$srvEnv = array_merge($_ENV, getenv() ?: [], [
    'SHUTTLEBOOK_ENV_FILE' => getenv('SHUTTLEBOOK_ENV_FILE') ?: ($rootDir . '/.env'),
    'DB_NAME' => 'shuttlebook_test',
]);
$srvProc = proc_open($cmdSrv, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $srvPipes, $rootDir, $srvEnv);

$cookieJarFile = tempnam(sys_get_temp_dir(), 'sbcookie_');

try {
    $base = "http://127.0.0.1:{$httpPort}";
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        usleep(100000);
        $ch = curl_init($base . '/login');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2]);
        $resPing = curl_exec($ch);
        $codePing = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);
        if ($resPing !== false && $codePing === 200) {
            $ready = true;
            break;
        }
    }
    frAssert($ready, 'HTTP-BOOT', "Server HTTP sementara siap di {$base}");

    if ($ready) {
        $httpReq = static function (string $url, string $method = 'GET', array $post = []) use ($cookieJarFile): array {
            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_COOKIEJAR => $cookieJarFile,
                CURLOPT_COOKIEFILE => $cookieJarFile,
                CURLOPT_TIMEOUT => 5,
            ];
            if ($method === 'POST') {
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
            }
            curl_setopt_array($ch, $opts);
            $raw = (string) curl_exec($ch);
            $hdrSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $rawHdr = substr($raw, 0, $hdrSize);
            $body = substr($raw, $hdrSize);
            unset($ch);
            $location = '';
            if (preg_match('/^Location:\s*(.+)$/im', $rawHdr, $lm)) {
                $location = trim($lm[1]);
            }
            return compact('status', 'body', 'location', 'contentType');
        };

        // 1. Tamu yang membuka /admin diarahkan ke /login dengan status 303 atau 302.
        $gAdmin = $httpReq($base . '/admin');
        frAssert(in_array($gAdmin['status'], [302, 303], true) && str_contains($gAdmin['location'], '/login'), 'HTTP-RBAC-1', "Tamu dialihkan ({$gAdmin['status']}) dari /admin ke /login");

        // 2. Ambil token CSRF, uji penolakan token yang salah (419), lalu masuk sebagai Penyewa (303 ke /).
        $loginPage = $httpReq($base . '/login');
        preg_match('/name="csrf"\s+value="([^"]+)"/', $loginPage['body'], $cm);
        $csrf = $cm[1] ?? '';
        $badCsrf = $httpReq($base . '/login', 'POST', ['csrf' => 'invalid', 'identitas' => $uname, 'password' => 'newpass123']);
        frAssert($badCsrf['status'] === 419, 'HTTP-CSRF', "Token CSRF salah menghasilkan status {$badCsrf['status']}");

        $loginPost = $httpReq($base . '/login', 'POST', ['csrf' => $csrf, 'identitas' => $uname, 'password' => 'newpass123']);
        frAssert(in_array($loginPost['status'], [302, 303], true) && $loginPost['location'] === '/', 'HTTP-LOGIN-PENYEWA', "Setelah masuk, Penyewa dialihkan ({$loginPost['status']}) ke {$loginPost['location']}");

        // 3. Penyewa yang membuka /admin mendapat respons 403.
        $pAdmin = $httpReq($base . '/admin');
        frAssert($pAdmin['status'] === 403, 'HTTP-RBAC-2', "Akses Penyewa ditolak dengan status {$pAdmin['status']} di /admin");

        // 4. Periksa data jadwal dalam format JSON.
        $apiJadwal = $httpReq($base . "/api/jadwal?tanggal={$d6}&court_id={$courtId}");
        $apiData = json_decode($apiJadwal['body'], true);
        frAssert($apiJadwal['status'] === 200 && !empty($apiData['ok']) && is_array($apiData['slots']), 'HTTP-API-JADWAL', '/api/jadwal menghasilkan JSON yang valid');

        // 5. Unduh PDF transaksi Lunas milik Penyewa yang sedang masuk.
        $pdfRes = $httpReq($base . "/invoice/pdf?id={$txnId}");
        frAssert($pdfRes['status'] === 200 && str_contains($pdfRes['contentType'], 'application/pdf') && str_starts_with($pdfRes['body'], '%PDF-'), 'HTTP-PDF', "GET /invoice/pdf?id={$txnId} menghasilkan application/pdf (" . strlen($pdfRes['body']) . ' bita)');

        // 6. Pembatalan pesanan melepas slot yang ditahan dan mengosongkan keranjang.
        $freeSlots = array_values(array_filter(
            $courtRepo->listSchedulesByDate($d6, $courtId, true),
            static fn (array $s): bool => $s['status_slot'] === 'Tersedia'
        ));
        $cancelSlotId = (int) ($freeSlots[0]['id'] ?? 0);
        $jadwalPage = $httpReq($base . "/jadwal?tanggal={$d6}&court_id={$courtId}");
        preg_match('/name="csrf"\s+value="([^"]+)"/', $jadwalPage['body'], $cm2);
        $csrf2 = $cm2[1] ?? '';
        $bookPost = $httpReq($base . '/booking/create', 'POST', [
            'csrf' => $csrf2,
            'tanggal' => $d6,
            'court_id' => $courtId,
            'schedule_id' => $cancelSlotId,
        ]);
        $coPage = $httpReq($base . '/checkout');
        preg_match('/name="reservation_id"\s+value="(\d+)"/', $coPage['body'], $rm);
        $coResId = (int) ($rm[1] ?? 0);
        $cancelPost = $httpReq($base . '/checkout/cancel', 'POST', [
            'csrf' => $csrf2,
            'reservation_id' => $coResId,
            'alasan' => 'Batal dari halaman checkout (uji HTTP)',
        ]);
        $coResAfter = $coResId > 0 ? $resRepo->findDetailedById($coResId) : null;
        $coSlotAfter = $cancelSlotId > 0 ? $courtRepo->findScheduleWithCourt($cancelSlotId) : null;
        frAssert(
            in_array($bookPost['status'], [302, 303], true)
            && $bookPost['location'] === '/checkout'
            && $coPage['status'] === 200
            && str_contains($coPage['body'], 'id="modalCancelCheckout"')
            && $coResId > 0
            && in_array($cancelPost['status'], [302, 303], true)
            && $cancelPost['location'] === '/jadwal'
            && $coResAfter !== null && $coResAfter['status'] === 'Dibatalkan'
            && $coSlotAfter !== null && $coSlotAfter['status_slot'] === 'Tersedia',
            'HTTP-CHECKOUT-CANCEL',
            "POST /checkout/cancel membatalkan reservasi #{$coResId} dan mengembalikan slot #{$cancelSlotId} ke status Tersedia"
        );
    }
} finally {
    if (is_file($cookieJarFile)) {
        @unlink($cookieJarFile);
    }
    foreach ($srvPipes as $sp) {
        if (is_resource($sp)) {
            @fclose($sp);
        }
    }
    @proc_terminate($srvProc);
    @proc_close($srvProc);
}

echo "\nRingkasan integrasi FR-01 sampai FR-20 dan HTTP: {$pass} pemeriksaan lulus, {$fail} gagal.\n";
exit($fail > 0 ? 1 : 0);
