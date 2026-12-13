<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use PDO;
use ShuttleBook\Application\{AuthService, ExpiryService, LaporanService};
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};
use ShuttleBook\Repository\{CourtScheduleRepository, InventoryRepository, ReservationRepository};

final class AdminDashboardController extends BaseController
{
    public function __construct(
        AuthService $auth,
        SessionManager $session,
        CsrfToken $csrf,
        View $view,
        private readonly PDO $pdo,
        private readonly LaporanService $laporan,
        private readonly ReservationRepository $reservations,
        private readonly CourtScheduleRepository $courts,
        private readonly InventoryRepository $inventory,
        private readonly ExpiryService $expiry
    ) {
        parent::__construct($auth, $session, $csrf, $view);
    }

    public function dashboard(): void
    {
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $this->expiry->releaseExpiredHolds();

        $data = $this->laporan->getDashboardData();
        $recentReservations = $this->reservations->listFiltered(null, '', '', '', '', 15);
        $pendingCount = (int) ($data['snapshot']['pending_transactions'] ?? 0);

        $this->view->render('admin/dashboard', array_merge(
            $this->sharedAdminData($admin, 'Dashboard Admin | ShuttleBook', 'dashboard', $pendingCount),
            [
                'dash' => $data,
                'recentReservations' => $recentReservations,
            ]
        ), 'layouts/admin');
    }

    public function reports(): void
    {
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $this->expiry->releaseExpiredHolds();

        $dateFrom = trim((string) ($_GET['dari'] ?? date('Y-m-d', strtotime('-30 days'))));
        $dateTo = trim((string) ($_GET['sampai'] ?? date('Y-m-d')));
        if ($dateFrom > $dateTo) {
            $tmp = $dateFrom;
            $dateFrom = $dateTo;
            $dateTo = $tmp;
        }

        $tab = trim((string) ($_GET['tab'] ?? 'pendapatan'));
        $courtId = isset($_GET['court_id']) && ctype_digit((string) $_GET['court_id']) ? (int) $_GET['court_id'] : null;
        $status = trim((string) ($_GET['status'] ?? ''));
        $productId = isset($_GET['product_id']) && ctype_digit((string) $_GET['product_id']) ? (int) $_GET['product_id'] : null;
        $racketId = isset($_GET['racket_id']) && ctype_digit((string) $_GET['racket_id']) ? (int) $_GET['racket_id'] : null;

        $report = $this->laporan->buildFullReport($dateFrom, $dateTo, $courtId, $status, $productId, $racketId);
        $pendingCount = (int) $this->pdo->query("SELECT COUNT(*) FROM transactions WHERE status = 'Pending'")->fetchColumn();

        $this->view->render('admin/reports', array_merge(
            $this->sharedAdminData($admin, 'Laporan Operasional | ShuttleBook', 'laporan', $pendingCount),
            [
                'tab' => $tab,
                'report' => $report,
                'courts' => $this->courts->listCourts(false),
                'products' => $this->inventory->listProducts(false),
                'rackets' => $this->inventory->listRackets(false),
                'filters' => [
                    'dari' => $dateFrom,
                    'sampai' => $dateTo,
                    'court_id' => $courtId,
                    'status' => $status,
                    'product_id' => $productId,
                    'racket_id' => $racketId,
                ],
            ]
        ), 'layouts/admin');
    }

    public function exportReport(): void
    {
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $dateFrom = trim((string) ($_GET['dari'] ?? date('Y-m-d', strtotime('-30 days'))));
        $dateTo = trim((string) ($_GET['sampai'] ?? date('Y-m-d')));
        $courtId = isset($_GET['court_id']) && ctype_digit((string) $_GET['court_id']) ? (int) $_GET['court_id'] : null;
        $status = trim((string) ($_GET['status'] ?? ''));
        $format = strtolower(trim((string) ($_GET['format'] ?? 'csv')));
        $productId = filter_var($_GET['product_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
        $racketId = filter_var($_GET['racket_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $report = $this->laporan->buildFullReport($dateFrom, $dateTo, $courtId, $status, $productId, $racketId);

        if ($format === 'pdf') {
            $bytes = $this->laporan->exportPdfBytes($report);
            header('Content-Type: application/pdf');
            header("Content-Disposition: attachment; filename=\"Laporan_ShuttleBook_{$dateFrom}_{$dateTo}.pdf\"");
            header('Content-Length: ' . strlen($bytes));
            echo $bytes;
            return;
        }

        $csv = $this->laporan->exportCsv($report);
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"Laporan_ShuttleBook_{$dateFrom}_{$dateTo}.csv\"");
        echo "\xEF\xBB\xBF" . $csv;
    }
}
