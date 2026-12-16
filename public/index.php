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
use ShuttleBook\Http\{
    AdminCourtController,
    AdminDashboardController,
    AdminInventoryController,
    AdminPosController,
    AdminReservationController,
    AuthController,
    BookingController,
    CatalogCartController,
    HomeController,
    PaymentInvoiceController,
    View
};
use ShuttleBook\Infrastructure\{
    CsrfToken,
    Database,
    PaymentGatewayMock,
    PdfInvoiceGenerator,
    SessionManager
};
use ShuttleBook\Repository\{
    CourtScheduleRepository,
    InventoryRepository,
    PdoUserRepository,
    ReportRepository,
    ReservationRepository,
    TransactionRepository
};

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

$session = new SessionManager();
$session->start();
$csrf = new CsrfToken();
$view = new View();

try {
    $pdo = Database::connect();
    $userRepo = new PdoUserRepository($pdo);
    $courtRepo = new CourtScheduleRepository($pdo);
    $resRepo = new ReservationRepository($pdo);
    $invRepo = new InventoryRepository($pdo);
    $trxRepo = new TransactionRepository($pdo);
    $repRepo = new ReportRepository($pdo);

    $gateway = new PaymentGatewayMock();
    $pdfGen = new PdfInvoiceGenerator();

    $authService = new AuthService($userRepo, $session, $pdo);
    $expiryService = new ExpiryService($pdo, $resRepo, $courtRepo, $trxRepo);
    $bookingService = new BookingService($pdo, $courtRepo, $resRepo, $trxRepo, $expiryService);
    $cartService = new CartService($invRepo);
    $trxService = new TransaksiService($pdo, $trxRepo, $resRepo, $courtRepo, $invRepo, $expiryService, $gateway, $pdfGen);
    $invService = new InventoriService($pdo, $invRepo);
    $adminService = new AdminService($pdo, $courtRepo, $resRepo, $trxRepo, $bookingService);
    $ratingService = new RatingService($pdo, $resRepo);
    $laporanService = new LaporanService($repRepo, $pdfGen);

    $authCtrl = new AuthController($authService, $session, $csrf, $view);
    $homeCtrl = new HomeController($authService, $session, $csrf, $view, $courtRepo, $resRepo, $invRepo, $expiryService, $cartService);
    $bookingCtrl = new BookingController($authService, $session, $csrf, $view, $bookingService, $ratingService, $expiryService, $resRepo, $courtRepo, $trxRepo, $cartService);
    $cartCtrl = new CatalogCartController($authService, $session, $csrf, $view, $invRepo, $resRepo, $cartService, $trxService, $expiryService, $bookingService);
    $payCtrl = new PaymentInvoiceController($authService, $session, $csrf, $view, $trxService, $expiryService, $gateway, $pdfGen, $cartService);

    $adminDashCtrl = new AdminDashboardController($authService, $session, $csrf, $view, $pdo, $laporanService, $resRepo, $courtRepo, $invRepo, $expiryService);
    $adminResCtrl = new AdminReservationController($authService, $session, $csrf, $view, $pdo, $resRepo, $courtRepo, $adminService, $bookingService, $expiryService);
    $adminCourtCtrl = new AdminCourtController($authService, $session, $csrf, $view, $pdo, $courtRepo, $adminService, $expiryService);
    $adminPosCtrl = new AdminPosController($authService, $session, $csrf, $view, $pdo, $trxRepo, $invRepo, $trxService, $expiryService);
    $adminInvCtrl = new AdminInventoryController($authService, $session, $csrf, $view, $pdo, $invRepo, $invService);

    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $badgeCount = $cartService->getTotalBadgeCount();

    $rejectMethod = static function (string $allow): void {
        http_response_code(405);
        header("Allow: {$allow}");
        echo "405 | Metode HTTP tidak diizinkan.";
    };

    switch ($path) {
        case '/':
        case '/penyewa':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $homeCtrl->home();
            break;

        case '/tentang':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $homeCtrl->about();
            break;

        case '/jadwal':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $homeCtrl->schedule();
            break;

        case '/api/jadwal':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $homeCtrl->apiSchedule();
            break;

        case '/login':
            if ($method === 'POST') { $authCtrl->login($_POST); break; }
            if ($method !== 'GET') { $rejectMethod('GET, POST'); break; }
            $authCtrl->showLogin($badgeCount);
            break;

        case '/register':
            if ($method === 'POST') { $authCtrl->register($_POST); break; }
            if ($method !== 'GET') { $rejectMethod('GET, POST'); break; }
            $authCtrl->showRegister($badgeCount);
            break;

        case '/logout':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $authCtrl->logout($_POST);
            break;

        case '/profil':
            if ($method === 'POST') { $authCtrl->updateProfile($_POST); break; }
            if ($method !== 'GET') { $rejectMethod('GET, POST'); break; }
            $authCtrl->showProfile($badgeCount);
            break;

        case '/profil/password':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $authCtrl->changePassword($_POST);
            break;

        case '/booking/create':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $bookingCtrl->create($_POST);
            break;

        case '/riwayat':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $bookingCtrl->history();
            break;

        case '/reservasi/detail':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $bookingCtrl->detail($trxService);
            break;

        case '/reservasi/reschedule':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $bookingCtrl->reschedule($_POST);
            break;

        case '/reservasi/cancel':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $bookingCtrl->cancel($_POST);
            break;

        case '/reservasi/rating':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $bookingCtrl->submitRating($_POST);
            break;

        case '/katalog':
        case '/pos':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $cartCtrl->catalog();
            break;

        case '/api/produk/lookup':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $cartCtrl->apiLookupProduct();
            break;

        case '/keranjang':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $cartCtrl->cart();
            break;

        case '/keranjang/add-product':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $cartCtrl->addProduct($_POST);
            break;

        case '/keranjang/add-racket':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $cartCtrl->addRacket($_POST);
            break;

        case '/keranjang/update':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $cartCtrl->updateItem($_POST);
            break;

        case '/keranjang/remove':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $cartCtrl->removeItem($_POST);
            break;

        case '/checkout':
            if ($method === 'POST') { $cartCtrl->processCheckout($_POST); break; }
            if ($method !== 'GET') { $rejectMethod('GET, POST'); break; }
            $cartCtrl->checkoutPage();
            break;

        case '/checkout/cancel':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $cartCtrl->cancelCheckout($_POST);
            break;

        case '/pembayaran':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $payCtrl->paymentPage();
            break;

        case '/pembayaran/metode':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $payCtrl->switchMethod($_POST);
            break;

        case '/pembayaran/simulate':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $payCtrl->simulateCallback($_POST);
            break;

        case '/api/payment/callback':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $payCtrl->apiWebhook();
            break;

        case '/invoice':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $payCtrl->invoiceView();
            break;

        case '/invoice/pdf':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $payCtrl->invoicePdf();
            break;

        // Rute Admin
        case '/admin':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $adminDashCtrl->dashboard();
            break;

        case '/admin/reservasi':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $adminResCtrl->index();
            break;

        case '/admin/reservasi/status':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminResCtrl->transition($_POST);
            break;

        case '/admin/reservasi/reschedule':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminResCtrl->reschedule($_POST);
            break;
        case '/admin/reservasi/refund':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminResCtrl->settleRefund($_POST);
            break;

        case '/admin/lapangan':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $adminCourtCtrl->index();
            break;

        case '/admin/lapangan/save':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminCourtCtrl->saveCourt($_POST);
            break;

        case '/admin/jadwal/save':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminCourtCtrl->saveSchedule($_POST);
            break;

        case '/admin/jadwal/batch':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminCourtCtrl->generateBatch($_POST);
            break;

        case '/admin/kasir':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $adminPosCtrl->index();
            break;

        case '/admin/kasir/bayar':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminPosCtrl->payPendingCash($_POST);
            break;

        case '/admin/kasir/pos-item':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminPosCtrl->adminPosAdd($_POST);
            break;

        case '/admin/kasir/pos-jual':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminPosCtrl->walkInPosSale($_POST);
            break;

        case '/admin/inventori':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $adminInvCtrl->index();
            break;

        case '/admin/inventori/produk':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminInvCtrl->saveProduct($_POST);
            break;

        case '/admin/inventori/raket':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminInvCtrl->saveRacket($_POST);
            break;

        case '/admin/inventori/mutasi':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminInvCtrl->adjustStock($_POST);
            break;

        case '/admin/inventori/kembali':
            if ($method !== 'POST') { $rejectMethod('POST'); break; }
            $adminInvCtrl->returnRacket($_POST);
            break;

        case '/admin/laporan':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $adminDashCtrl->reports();
            break;

        case '/admin/laporan/export':
            if ($method !== 'GET') { $rejectMethod('GET'); break; }
            $adminDashCtrl->exportReport();
            break;

        default:
            http_response_code(404);
            $view->render('errors/404', [
                'pageTitle' => '404 | Halaman Tidak Ditemukan',
                'currentUser' => $authService->currentUser(),
                'csrfToken' => $csrf->get(),
                'flashes' => $session->pullFlashes(),
                'cartCount' => $badgeCount,
            ], 'layouts/public');
            break;
    }
} catch (Throwable $error) {
    $logDir = dirname(__DIR__) . '/storage/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    @file_put_contents(
        $logDir . '/app_error.log',
        '[' . date('Y-m-d H:i:s') . '] ' . $error->getMessage() . ' in ' . $error->getFile() . ':' . $error->getLine() . "\n",
        FILE_APPEND
    );
    http_response_code(503);
    echo 'Layanan sementara tidak tersedia. Silakan coba beberapa saat lagi atau hubungi administrator.';
}
